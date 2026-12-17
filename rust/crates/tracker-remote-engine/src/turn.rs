//! Fetch short-lived TURN credentials from the gateway and discover ICE
//! candidates the engine can advertise.
//!
//! Full TURN Allocate + ChannelData encapsulation (needed for a working
//! relayed path under symmetric NAT) lands with the coturn deploy slice.
//! This module already:
//!   1. GETs `/turn?token=` with the engine token
//!   2. Sends a STUN Binding request to each advertised host so a
//!      server-reflexive candidate can be added next to the host one
//!
//! That is enough for most cone-NAT / LAN sessions without shipping the
//! long-lived gateway secret onto the device.

use std::net::SocketAddr;
use std::time::Duration;

use anyhow::{anyhow, Context, Result};
use serde::Deserialize;
use tokio::net::UdpSocket;
use tracing::{debug, warn};

use crate::args::EngineArgs;

/// One ICE server block from the gateway (browser-compatible shape).
///
/// `username` / `credential` are kept for the upcoming TURN Allocate path
/// (coturn slice); STUN Binding only needs the host from `urls`.
#[derive(Debug, Clone)]
#[allow(dead_code)]
pub struct IceServer {
    pub urls: Vec<String>,
    pub username: String,
    pub credential: String,
}

#[derive(Debug, Deserialize)]
struct TurnResponse {
    username: String,
    password: String,
    #[serde(default)]
    urls: Vec<String>,
    #[allow(dead_code)]
    #[serde(default)]
    ttl: u64,
}

/// Derive `https://host/turn` from `wss://host/ws/engine` the way the viewer does.
pub fn turn_http_url(gateway_ws: &str) -> String {
    let http = gateway_ws
        .replacen("wss://", "https://", 1)
        .replacen("ws://", "http://", 1);
    if let Some(idx) = http.find("/ws/") {
        format!("{}/turn", &http[..idx])
    } else {
        let trimmed = http.trim_end_matches('/');
        format!("{trimmed}/turn")
    }
}

/// Ask the gateway for time-bounded TURN credentials. Empty `urls` means the
/// gateway has no TURN configured — callers continue with host ICE only.
pub async fn fetch_ice_servers(args: &EngineArgs) -> Result<Vec<IceServer>> {
    let url = format!(
        "{}?token={}",
        args.turn_http_url(),
        urlencoding_encode(&args.token)
    );

    let client = reqwest::Client::builder()
        .timeout(Duration::from_secs(5))
        .build()
        .context("build HTTP client for /turn")?;

    let response = client
        .get(&url)
        .header("Accept", "application/json")
        .send()
        .await
        .context("GET /turn")?;

    if !response.status().is_success() {
        let status = response.status();
        let body = response.text().await.unwrap_or_default();
        return Err(anyhow!("GET /turn returned {status}: {body}"));
    }

    let body: TurnResponse = response.json().await.context("decode /turn JSON")?;
    if body.urls.is_empty() {
        return Ok(Vec::new());
    }

    Ok(vec![IceServer {
        urls: body.urls,
        username: body.username,
        credential: body.password,
    }])
}

/// STUN Binding against the first UDP host in `servers`, returning the mapped
/// public address when the server answers. Best-effort: failures are logged
/// and ignored so a LAN session still starts.
pub async fn discover_srflx(
    socket: &UdpSocket,
    servers: &[IceServer],
) -> Option<(SocketAddr, SocketAddr)> {
    let local = socket.local_addr().ok()?;
    for server in servers {
        for url in &server.urls {
            let Some(host) = parse_turn_host(url) else {
                continue;
            };
            match stun_binding(socket, host).await {
                Ok(mapped) => {
                    debug!(%mapped, %host, "STUN Binding mapped address");
                    return Some((mapped, local));
                }
                Err(error) => {
                    warn!(%error, %host, "STUN Binding failed");
                }
            }
        }
    }
    None
}

fn parse_turn_host(url: &str) -> Option<SocketAddr> {
    // turn:host:3478?transport=udp  |  turns:host:443  |  host:3478
    let rest = url
        .strip_prefix("turns:")
        .or_else(|| url.strip_prefix("turn:"))
        .unwrap_or(url);
    let hostport = rest.split('?').next().unwrap_or(rest);
    if let Ok(addr) = hostport.parse::<SocketAddr>() {
        return Some(addr);
    }
    // host without port → default 3478
    let (host, port) = match hostport.rsplit_once(':') {
        Some((h, p)) => (h, p.parse().unwrap_or(3478)),
        None => (hostport, 3478u16),
    };
    use std::net::ToSocketAddrs;
    (host, port).to_socket_addrs().ok()?.next()
}

async fn stun_binding(socket: &UdpSocket, server: SocketAddr) -> Result<SocketAddr> {
    // RFC 5389 Binding request: type 0x0001, length 0, magic cookie, 12-byte txid.
    let mut txid = [0u8; 12];
    getrandom_txid(&mut txid);
    let mut req = [0u8; 20];
    req[0] = 0x00;
    req[1] = 0x01; // Binding
    req[2] = 0x00;
    req[3] = 0x00; // length
    req[4..8].copy_from_slice(&0x2112_A442u32.to_be_bytes());
    req[8..20].copy_from_slice(&txid);

    socket.send_to(&req, server).await?;

    let mut buf = [0u8; 512];
    let deadline = tokio::time::Instant::now() + Duration::from_secs(2);
    loop {
        let remaining = deadline.saturating_duration_since(tokio::time::Instant::now());
        if remaining.is_zero() {
            return Err(anyhow!("STUN Binding timed out"));
        }
        let (n, from) = tokio::time::timeout(remaining, socket.recv_from(&mut buf))
            .await
            .map_err(|_| anyhow!("STUN Binding timed out"))??;
        if from != server || n < 20 {
            continue;
        }
        // Success response type 0x0101
        if buf[0] != 0x01 || buf[1] != 0x01 {
            continue;
        }
        if buf[8..20] != txid {
            continue;
        }
        return parse_xor_mapped_address(&buf[..n], &txid);
    }
}

fn parse_xor_mapped_address(msg: &[u8], txid: &[u8; 12]) -> Result<SocketAddr> {
    let mut i = 20usize;
    while i + 4 <= msg.len() {
        let atype = u16::from_be_bytes([msg[i], msg[i + 1]]);
        let alen = u16::from_be_bytes([msg[i + 2], msg[i + 3]]) as usize;
        i += 4;
        if i + alen > msg.len() {
            break;
        }
        let value = &msg[i..i + alen];
        // XOR-MAPPED-ADDRESS = 0x0020; fall back to MAPPED-ADDRESS = 0x0001
        if atype == 0x0020 || atype == 0x0001 {
            if value.len() < 8 {
                break;
            }
            let family = value[1];
            let mut port_bytes = [value[2], value[3]];
            if atype == 0x0020 {
                let magic = 0x2112_A442u32.to_be_bytes();
                port_bytes[0] ^= magic[0];
                port_bytes[1] ^= magic[1];
            }
            let port = u16::from_be_bytes(port_bytes);
            if family == 0x01 && value.len() >= 8 {
                let mut ip = [value[4], value[5], value[6], value[7]];
                if atype == 0x0020 {
                    let magic = 0x2112_A442u32.to_be_bytes();
                    for (b, m) in ip.iter_mut().zip(magic.iter()) {
                        *b ^= *m;
                    }
                }
                return Ok(SocketAddr::from((ip, port)));
            }
            if family == 0x02 && value.len() >= 20 {
                let mut ip = [0u8; 16];
                ip.copy_from_slice(&value[4..20]);
                if atype == 0x0020 {
                    let magic = 0x2112_A442u32.to_be_bytes();
                    for (b, m) in ip[..4].iter_mut().zip(magic.iter()) {
                        *b ^= *m;
                    }
                    for (b, t) in ip[4..].iter_mut().zip(txid.iter()) {
                        *b ^= *t;
                    }
                }
                return Ok(SocketAddr::from((ip, port)));
            }
        }
        i += alen;
        // attributes are 32-bit aligned
        i = (i + 3) & !3;
    }
    Err(anyhow!("STUN response had no mapped address"))
}

fn getrandom_txid(out: &mut [u8; 12]) {
    // STUN only needs an unpredictable-enough transaction id for matching
    // the response on this socket; wall-clock nanos are fine here.
    let nanos = std::time::SystemTime::now()
        .duration_since(std::time::UNIX_EPOCH)
        .map(|d| d.as_nanos())
        .unwrap_or(0);
    for (i, b) in out.iter_mut().enumerate() {
        *b = ((nanos >> (i * 8)) as u8).wrapping_add((i as u8).wrapping_mul(37));
    }
}

/// Minimal URL-encoding for the token query value (base64url + hex is already
/// mostly safe; encode the separators anyway).
fn urlencoding_encode(value: &str) -> String {
    let mut out = String::with_capacity(value.len());
    for b in value.bytes() {
        match b {
            b'A'..=b'Z' | b'a'..=b'z' | b'0'..=b'9' | b'-' | b'_' | b'.' | b'~' => {
                out.push(b as char);
            }
            _ => out.push_str(&format!("%{b:02X}")),
        }
    }
    out
}

#[cfg(test)]
mod tests {
    use super::*;

    #[test]
    fn turn_url_strips_ws_role_path() {
        assert_eq!(
            turn_http_url("wss://remote.example.test/ws/engine"),
            "https://remote.example.test/turn"
        );
        assert_eq!(
            turn_http_url("ws://localhost:9090/ws/viewer"),
            "http://localhost:9090/turn"
        );
    }
}
