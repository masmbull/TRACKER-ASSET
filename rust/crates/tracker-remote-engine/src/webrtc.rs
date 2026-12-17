//! WebRTC DataChannel transport.
//!
//! Screen frames travel as binary DataChannel messages so they inherit WebRTC's
//! DTLS/SRTP/SCTP encryption and ICE transport (direct or TURN relay). Input
//! travels back as small JSON text messages. Using the DataChannel instead of
//! a custom UDP protocol avoids inventing cryptography or a signaling scheme.

use std::time::{Duration, Instant};

use anyhow::{anyhow, Result};
use str0m::{
    channel::{Channel, ChannelId},
    net::{Protocol, Receive},
    Candidate, Event, IceConnectionState, Input, Output, Rtc, RtcConfig,
};
use str0m::change::SdpOffer;
use tokio::net::UdpSocket;
use tracker_remote_common::SignalingMessage;
use tracing::{debug, info, warn};

use crate::{
    args::EngineArgs, capture::FramePacket, input, signaling::Signaling, turn::IceServer,
};

/// Frame wire format. A frame that fits in one DataChannel message:
/// `0x00 | width u16 LE | height u16 LE | len u32 LE | jpeg`.
///
/// Bigger frames are split, because a browser closes a DataChannel when a
/// message exceeds its `maxMessageSize` (64 KiB in the strictest
/// implementation) and str0m refuses to buffer more than 128 KiB at once:
/// `0x01 | frame_id u32 LE | seq u16 LE | total u16 LE | width u16 LE | height u16 LE | chunk`.
/// The channel is ordered, so chunks arrive in order and the viewer decodes a
/// frame once it has all `total` of them. Other binary messages are reserved
/// for future clipboard/file transfer.
pub const FRAME_SINGLE: u8 = 0x00;
pub const FRAME_CHUNK: u8 = 0x01;

/// Largest single message this engine writes, header included: under the
/// 64 KiB every browser must accept and under str0m's 128 KiB send buffer.
pub const MAX_MESSAGE_BYTES: usize = 48 * 1024;

const FRAME_HEADER_BYTES: usize = 9;
/// `0x01 | frame_id u32 | seq u16 | total u16 | width u16 | height u16`.
const CHUNK_HEADER_BYTES: usize = 13;

pub fn encode_frame(packet: &FramePacket) -> Vec<u8> {
    let mut out = Vec::with_capacity(FRAME_HEADER_BYTES + packet.jpeg.len());
    out.push(FRAME_SINGLE);
    out.extend_from_slice(&packet.width.to_le_bytes());
    out.extend_from_slice(&packet.height.to_le_bytes());
    out.extend_from_slice(&(packet.jpeg.len() as u32).to_le_bytes());
    out.extend_from_slice(&packet.jpeg);
    out
}

/// Every message needed to deliver one frame: the single-message form when it
/// fits, otherwise one or more `0x01` chunks carrying `frame_id`.
///
/// Frame ids are never reused within a connection, so a viewer that sees a new
/// id knows the previous frame was abandoned (the send buffer filled up) and
/// drops the partial instead of drawing it torn.
pub fn encode_frames(packet: &FramePacket, frame_id: u32) -> Vec<Vec<u8>> {
    let single = encode_frame(packet);
    if single.len() <= MAX_MESSAGE_BYTES {
        return vec![single];
    }

    let jpeg = &single[FRAME_HEADER_BYTES..];
    let per_message = MAX_MESSAGE_BYTES - CHUNK_HEADER_BYTES;
    // Bounded to u16 so the header always parses; a screen-sized JPEG is
    // orders of magnitude below the limit that would clip it.
    let total = jpeg.len().div_ceil(per_message).min(u16::MAX as usize);
    let per_chunk = jpeg.len().div_ceil(total);

    (0..total)
        .map(|seq| {
            let start = seq * per_chunk;
            let end = (start + per_chunk).min(jpeg.len());
            let mut out = Vec::with_capacity(CHUNK_HEADER_BYTES + (end - start));
            out.push(FRAME_CHUNK);
            out.extend_from_slice(&frame_id.to_le_bytes());
            out.extend_from_slice(&(seq as u16).to_le_bytes());
            out.extend_from_slice(&(total as u16).to_le_bytes());
            out.extend_from_slice(&packet.width.to_le_bytes());
            out.extend_from_slice(&packet.height.to_le_bytes());
            out.extend_from_slice(&jpeg[start..end]);
            out
        })
        .collect()
}

/// Writes a whole frame as binary messages, returning false when the SCTP
/// buffer filled up partway (the caller stops and retries the next frame).
///
/// Binary, not text: a JPEG is not valid UTF-8, and a text DataChannel
/// message is decoded as UTF-8 by the browser, which would corrupt every
/// frame before it reaches the decoder.
fn write_frame(
    channel: &mut Channel<'_>,
    packet: &FramePacket,
    frame_id: &mut u32,
) -> Result<bool> {
    let id = *frame_id;
    *frame_id = id.wrapping_add(1);

    for message in encode_frames(packet, id) {
        if !channel.write(true, &message)? {
            return Ok(false);
        }
    }

    Ok(true)
}

async fn drain(
    rtc: &mut Rtc,
    socket: &UdpSocket,
    signaling_out: &tokio::sync::mpsc::Sender<SignalingMessage>,
    channel_id: &mut Option<ChannelId>,
    view_only: bool,
) -> Result<Instant> {
    loop {
        match rtc.poll_output()? {
            Output::Transmit(transmit) => {
                if let Err(error) = socket.send_to(&transmit.contents, transmit.destination).await {
                    warn!(%error, "failed to send ICE packet");
                }
            }
            Output::Event(event) => match event {
                Event::ChannelOpen(id, _) => {
                    info!(?id, "remote data channel opened");
                    *channel_id = Some(id);
                }
                Event::ChannelData(data) if data.binary => {
                    debug!(bytes = data.data.len(), "ignoring unexpected binary input");
                }
                Event::ChannelData(data) => {
                    if view_only {
                        continue;
                    }
                    match serde_json::from_slice::<input::InputEvent>(&data.data) {
                        Ok(event) => {
                            if !input::apply(&event) {
                                let _ = signaling_out
                                    .send(SignalingMessage::Status {
                                        state: "input_ignored".to_string(),
                                        detail: Some("unsupported or out-of-range input".to_string()),
                                    })
                                    .await;
                            }
                        }
                        Err(error) => debug!(%error, "invalid input message from viewer"),
                    }
                }
                Event::IceConnectionStateChange(IceConnectionState::Disconnected) => {
                    return Err(anyhow!("WebRTC peer disconnected"));
                }
                Event::IceConnectionStateChange(state) => {
                    debug!(?state, "ICE state changed");
                }
                _ => {}
            },
            Output::Timeout(timeout) => return Ok(timeout),
        }
    }
}

pub async fn run(
    _args: &EngineArgs,
    signaling: Signaling,
    mut frames: tokio::sync::mpsc::Receiver<FramePacket>,
    view_only: bool,
    ice_servers: Vec<IceServer>,
) -> Result<()> {
    let socket = UdpSocket::bind("0.0.0.0:0").await?;
    let local_addr = socket.local_addr()?;

    // Best-effort STUN mapped + TURN relayed addresses from the gateway's
    // /turn hosts. ChannelData refresh is still ops/coturn territory; Allocate
    // alone lets us advertise a relay candidate for symmetric NAT.
    let srflx = crate::turn::discover_srflx(&socket, &ice_servers).await;
    let relay = crate::turn::discover_relay(&socket, &ice_servers).await;

    let mut rtc: Option<Rtc> = None;
    let mut channel_id: Option<ChannelId> = None;
    // Identifies every frame written on this connection; never reused, so the
    // viewer can tell an abandoned frame from a complete one.
    let mut frame_id: u32 = 0;
    let mut buf = vec![0u8; 2000];
    let mut signaling_rx = signaling.incoming;
    let signaling_out = signaling.outgoing.clone();
    let start = Instant::now();

    loop {
        if start.elapsed() > Duration::from_secs(15 * 60) {
            return Err(anyhow!("session expired"));
        }

        let Some(rtc_state) = rtc.as_mut() else {
            match signaling_rx.recv().await {
                Some(SignalingMessage::Offer { sdp }) => {
                    let mut new_rtc = RtcConfig::new().build(Instant::now());
                    new_rtc
                        .add_local_candidate(Candidate::host(local_addr, "udp")?)
                        .ok_or_else(|| anyhow!("local ICE candidate was rejected"))?;

                    if let Some((mapped, base)) = srflx {
                        match Candidate::server_reflexive(mapped, base, "udp") {
                            Ok(candidate) => {
                                if new_rtc.add_local_candidate(candidate).is_none() {
                                    warn!(%mapped, "srflx ICE candidate was rejected");
                                } else {
                                    info!(%mapped, "added server-reflexive ICE candidate");
                                }
                            }
                            Err(error) => warn!(%error, "could not build srflx candidate"),
                        }
                    }

                    if let Some((relayed, local)) = relay {
                        match Candidate::relayed(relayed, local, "udp") {
                            Ok(candidate) => {
                                if new_rtc.add_local_candidate(candidate).is_none() {
                                    warn!(%relayed, "relay ICE candidate was rejected");
                                } else {
                                    info!(%relayed, "added TURN relayed ICE candidate");
                                }
                            }
                            Err(error) => warn!(%error, "could not build relay candidate"),
                        }
                    }

                    let offer = SdpOffer::from_sdp_string(&sdp)
                        .map_err(|error| anyhow!("invalid SDP offer: {error}"))?;
                    let answer = new_rtc
                        .sdp_api()
                        .accept_offer(offer)
                        .map_err(|error| anyhow!("could not accept offer: {error}"))?;

                    // Mutations must be drained before the next mutation.
                    drain(&mut new_rtc, &socket, &signaling_out, &mut channel_id, view_only).await?;

                    signaling_out
                        .send(SignalingMessage::Answer { sdp: answer.to_sdp_string() })
                        .await?;
                    signaling_out
                        .send(SignalingMessage::Status {
                            state: "connecting".to_string(),
                            detail: None,
                        })
                        .await?;

                    info!(%local_addr, "accepted WebRTC offer");
                    rtc = Some(new_rtc);
                }
                Some(SignalingMessage::Bye { reason }) => {
                    return Err(anyhow!("session ended before offer: {reason}"));
                }
                Some(SignalingMessage::Status { .. }) | Some(SignalingMessage::Candidate { .. }) => {
                    debug!("ignoring signaling message before offer");
                }
                None => return Err(anyhow!("signaling closed before offer")),
                other => {
                    warn!(?other, "unexpected signaling message before offer");
                }
            }
            continue;
        };

        // Drain everything the Rtc instance produced before mutating it again.
        let timeout = drain(rtc_state, &socket, &signaling_out, &mut channel_id, view_only).await?;

        // Send as many queued frames as the SCTP buffer accepts. Each write is
        // followed by a drain, satisfying str0m's single-mutation invariant.
        let mut sent_this_tick = 0;
        while let Ok(packet) = frames.try_recv() {
            let Some(id) = channel_id else { break };
            let capture_latency_ms = packet.captured_at.elapsed().as_millis();
            if capture_latency_ms > 1000 {
                debug!(capture_latency_ms, "frame spent too long queued");
            }
            let Some(mut channel) = rtc_state.channel(id) else { break };
            match write_frame(&mut channel, &packet, &mut frame_id)? {
                true => sent_this_tick += 1,
                false => break,
            }
            drain(rtc_state, &socket, &signaling_out, &mut channel_id, view_only).await?;
            if sent_this_tick >= 8 {
                break;
            }
        }

        let sleep_until = tokio::time::Instant::from_std(timeout);
        tokio::select! {
            packet = socket.recv_from(&mut buf) => {
                match packet {
                    Ok((len, source)) => {
                        let contents = buf[..len].to_vec();
                        let input = Input::Receive(
                            Instant::now(),
                            Receive {
                                proto: Protocol::Udp,
                                source,
                                destination: local_addr,
                                contents: contents.as_slice().try_into()?,
                            },
                        );
                        rtc_state.handle_input(input)?;
                    }
                    Err(error) => warn!(%error, "UDP receive failed"),
                }
            }
            message = signaling_rx.recv() => {
                match message {
                    Some(SignalingMessage::Candidate { candidate, .. }) => {
                        let parsed = Candidate::from_sdp_string(&candidate)
                            .map_err(|error| anyhow!("invalid ICE candidate: {error}"))?;
                        rtc_state.add_remote_candidate(parsed);
                    }
                    Some(SignalingMessage::Bye { reason }) => {
                        return Err(anyhow!("viewer ended the session: {reason}"));
                    }
                    Some(SignalingMessage::Offer { .. }) => {
                        debug!("ignoring duplicate offer");
                    }
                    Some(other) => debug!(?other, "unexpected signaling message"),
                    None => return Err(anyhow!("signaling closed")),
                }
            }
            Some(packet) = frames.recv() => {
                if let Some(id) = channel_id {
                    if let Some(mut channel) = rtc_state.channel(id) {
                        let _ = write_frame(&mut channel, &packet, &mut frame_id)?;
                    }
                }
            }
            _ = tokio::time::sleep_until(sleep_until) => {
                rtc_state.handle_input(Input::Timeout(Instant::now()))?;
            }
        }
    }
}

#[cfg(test)]
mod tests {
    use super::*;
    use crate::capture::FramePacket;

    #[test]
    fn frame_header_is_fixed_size_and_little_endian() {
        let packet = FramePacket {
            width: 1280,
            height: 720,
            jpeg: vec![0xff, 0xd8, 0xff, 0xd9],
            captured_at: Instant::now(),
        };
        let bytes = encode_frame(&packet);
        assert_eq!(bytes[0], 0);
        assert_eq!(&bytes[1..3], &1280u16.to_le_bytes());
        assert_eq!(&bytes[3..5], &720u16.to_le_bytes());
        assert_eq!(&bytes[5..9], &4u32.to_le_bytes());
        assert_eq!(&bytes[9..], &packet.jpeg[..]);
    }

    #[test]
    fn a_small_frame_is_one_message() {
        let packet = FramePacket {
            width: 800,
            height: 600,
            jpeg: vec![0xAA; 4096],
            captured_at: Instant::now(),
        };
        let messages = encode_frames(&packet, 3);
        assert_eq!(messages.len(), 1);
        assert_eq!(messages[0][0], FRAME_SINGLE);
    }

    #[test]
    fn a_large_frame_is_split_and_reassembles_byte_for_byte() {
        let packet = FramePacket {
            width: 1920,
            height: 1080,
            jpeg: vec![0xAB; 200_000],
            captured_at: Instant::now(),
        };
        let messages = encode_frames(&packet, 7);
        assert!(messages.len() > 1, "a 200 KB frame must not be one message");

        let mut reassembled = Vec::new();
        for (index, message) in messages.iter().enumerate() {
            assert!(message.len() <= MAX_MESSAGE_BYTES);
            assert_eq!(message[0], FRAME_CHUNK);
            assert_eq!(u32::from_le_bytes([message[1], message[2], message[3], message[4]]), 7);
            assert_eq!(u16::from_le_bytes([message[5], message[6]]), index as u16);
            assert_eq!(
                u16::from_le_bytes([message[7], message[8]]),
                messages.len() as u16
            );
            assert_eq!(u16::from_le_bytes([message[9], message[10]]), 1920);
            assert_eq!(u16::from_le_bytes([message[11], message[12]]), 1080);
            reassembled.extend_from_slice(&message[CHUNK_HEADER_BYTES..]);
        }

        assert_eq!(reassembled, packet.jpeg);
    }
}
