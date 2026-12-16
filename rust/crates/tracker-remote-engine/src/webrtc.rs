//! WebRTC DataChannel transport.
//!
//! Screen frames travel as binary DataChannel messages so they inherit WebRTC's
//! DTLS/SRTP/SCTP encryption and ICE transport (direct or TURN relay). Input
//! travels back as small JSON text messages. Using the DataChannel instead of
//! a custom UDP protocol avoids inventing cryptography or a signaling scheme.

use std::time::{Duration, Instant};

use anyhow::{anyhow, Result};
use str0m::{
    channel::ChannelId,
    net::{Protocol, Receive},
    Candidate, Event, IceConnectionState, Input, Output, Rtc, RtcConfig,
};
use str0m::change::SdpOffer;
use tokio::net::UdpSocket;
use tracker_remote_common::SignalingMessage;
use tracing::{debug, info, warn};

use crate::{args::EngineArgs, capture::FramePacket, input, signaling::Signaling};

/// Frame wire format: `0x00 | width u16 LE | height u16 LE | len u32 LE | jpeg`.
/// Other binary messages are reserved for future clipboard/file transfer.
pub fn encode_frame(packet: &FramePacket) -> Vec<u8> {
    let mut out = Vec::with_capacity(9 + packet.jpeg.len());
    out.push(0);
    out.extend_from_slice(&packet.width.to_le_bytes());
    out.extend_from_slice(&packet.height.to_le_bytes());
    out.extend_from_slice(&(packet.jpeg.len() as u32).to_le_bytes());
    out.extend_from_slice(&packet.jpeg);
    out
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
) -> Result<()> {
    let socket = UdpSocket::bind("0.0.0.0:0").await?;
    let local_addr = socket.local_addr()?;

    let mut rtc: Option<Rtc> = None;
    let mut channel_id: Option<ChannelId> = None;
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
            let bytes = encode_frame(&packet);
            let capture_latency_ms = packet.captured_at.elapsed().as_millis();
            if capture_latency_ms > 1000 {
                debug!(capture_latency_ms, "frame spent too long queued");
            }
            let Some(channel) = rtc_state.channel(id) else { break };
            let mut channel = channel;
            match channel.write(false, &bytes)? {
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
                    if let Some(channel) = rtc_state.channel(id) {
                        let mut channel = channel;
                        let _ = channel.write(false, &encode_frame(&packet))?;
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
}
