//! Fetch short-lived TURN credentials from the gateway and discover ICE
//! candidates the engine can advertise.
//!
//! 1. GET `/turn?token=` with the engine token
//! 2. STUN Binding → server-reflexive candidate (cone NAT / LAN)
//! 3. TURN Allocate (RFC 5766 long-term credentials) → relayed candidate
//!
//! ChannelData / permission refresh for sustained relay traffic still follows
//! a full coturn ops slice; Allocate alone is enough for str0m to advertise a
//! relay candidate so the browser can pair under symmetric NAT.

use std::net::SocketAddr;
use std::time::Duration;

use anyhow::{anyhow, Context, Result};
use serde::Deserialize;
use tokio::net::UdpSocket;
use tracing::{debug, warn};

use crate::args::EngineArgs;

/// One ICE server block from the gateway (browser-compatible shape).
#[derive(Debug, Clone)]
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

/// TURN Allocate (UDP) using long-term credentials from `/turn`.
///
/// Returns `(relayed_addr, local_addr)` for `Candidate::relayed`. Best-effort:
/// missing credentials or a 401 that cannot be completed leaves the session on
/// host/srflx only.
pub async fn discover_relay(
    socket: &UdpSocket,
    servers: &[IceServer],
) -> Option<(SocketAddr, SocketAddr)> {
    let local = socket.local_addr().ok()?;
    for server in servers {
        if server.username.is_empty() || server.credential.is_empty() {
            continue;
        }
        for url in &server.urls {
            // Prefer turn: over turns: for the UDP Allocate path this engine
            // speaks today (TLS TURN is a later slice).
            if url.starts_with("turns:") {
                continue;
            }
            let Some(host) = parse_turn_host(url) else {
                continue;
            };
            match turn_allocate(socket, host, &server.username, &server.credential).await {
                Ok(relayed) => {
                    info_relay(relayed, host);
                    return Some((relayed, local));
                }
                Err(error) => {
                    warn!(%error, %host, "TURN Allocate failed");
                }
            }
        }
    }
    None
}

fn info_relay(relayed: SocketAddr, host: SocketAddr) {
    tracing::info!(%relayed, %host, "TURN Allocate relayed address");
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

async fn turn_allocate(
    socket: &UdpSocket,
    server: SocketAddr,
    username: &str,
    password: &str,
) -> Result<SocketAddr> {
    // Unauthenticated Allocate → expect 401 Unauthorized with REALM + NONCE.
    let challenge = stun_exchange(socket, server, &allocate_request(None)).await?;
    let (realm, nonce) = parse_realm_nonce(&challenge)
        .ok_or_else(|| anyhow!("TURN Allocate challenge missing REALM/NONCE"))?;

    let authed = allocate_request(Some(AuthAttrs {
        username,
        realm: &realm,
        nonce: &nonce,
        password,
    }));
    let success = stun_exchange(socket, server, &authed).await?;
    parse_xor_relayed_address(&success).or_else(|_| parse_xor_mapped_address(&success, &txid_of(&success)))
}

struct AuthAttrs<'a> {
    username: &'a str,
    realm: &'a str,
    nonce: &'a str,
    password: &'a str,
}

fn allocate_request(auth: Option<AuthAttrs<'_>>) -> Vec<u8> {
    let mut txid = [0u8; 12];
    getrandom_txid(&mut txid);

    // REQUESTED-TRANSPORT = UDP (17)
    let mut attrs: Vec<u8> = Vec::new();
    attrs.extend_from_slice(&0x0019u16.to_be_bytes()); // REQUESTED-TRANSPORT
    attrs.extend_from_slice(&4u16.to_be_bytes());
    attrs.push(17); // UDP
    attrs.extend_from_slice(&[0, 0, 0]);

    if let Some(a) = auth {
        push_string_attr(&mut attrs, 0x0006, a.username); // USERNAME
        push_string_attr(&mut attrs, 0x0014, a.realm); // REALM
        push_string_attr(&mut attrs, 0x0015, a.nonce); // NONCE

        // Build header+attrs first (length without MESSAGE-INTEGRITY), then
        // append MI with the length field already accounting for the 24-byte MI.
        let body_without_mi = attrs.len();
        let mi_len = 24usize; // 4 header + 20 HMAC
        let mut msg = stun_header(0x0003, body_without_mi + mi_len, &txid); // Allocate
        msg.extend_from_slice(&attrs);

        let key = md5_key(a.username, a.realm, a.password);
        let mac = hmac_sha1(&key, &msg);
        msg.extend_from_slice(&0x0008u16.to_be_bytes()); // MESSAGE-INTEGRITY
        msg.extend_from_slice(&20u16.to_be_bytes());
        msg.extend_from_slice(&mac);
        return msg;
    }

    let mut msg = stun_header(0x0003, attrs.len(), &txid);
    msg.extend_from_slice(&attrs);
    msg
}

fn stun_header(method: u16, length: usize, txid: &[u8; 12]) -> Vec<u8> {
    let mut msg = Vec::with_capacity(20 + length);
    msg.extend_from_slice(&method.to_be_bytes());
    msg.extend_from_slice(&(length as u16).to_be_bytes());
    msg.extend_from_slice(&0x2112_A442u32.to_be_bytes());
    msg.extend_from_slice(txid);
    msg
}

fn push_string_attr(attrs: &mut Vec<u8>, atype: u16, value: &str) {
    let bytes = value.as_bytes();
    attrs.extend_from_slice(&atype.to_be_bytes());
    attrs.extend_from_slice(&(bytes.len() as u16).to_be_bytes());
    attrs.extend_from_slice(bytes);
    let pad = (4 - (bytes.len() % 4)) % 4;
    for _ in 0..pad {
        attrs.push(0);
    }
}

fn md5_key(username: &str, realm: &str, password: &str) -> [u8; 16] {
    // Long-term credential key = MD5(username:realm:password)
    use md5::{Digest, Md5};
    let input = format!("{username}:{realm}:{password}");
    let digest = Md5::digest(input.as_bytes());
    let mut out = [0u8; 16];
    out.copy_from_slice(&digest);
    out
}

fn hmac_sha1(key: &[u8], message: &[u8]) -> [u8; 20] {
    use hmac::{Hmac, Mac};
    use sha1::Sha1;
    let mut mac = Hmac::<Sha1>::new_from_slice(key).expect("HMAC key");
    mac.update(message);
    let result = mac.finalize().into_bytes();
    let mut out = [0u8; 20];
    out.copy_from_slice(&result);
    out
}

fn parse_realm_nonce(msg: &[u8]) -> Option<(String, String)> {
    let mut realm = None;
    let mut nonce = None;
    let mut i = 20usize;
    while i + 4 <= msg.len() {
        let atype = u16::from_be_bytes([msg[i], msg[i + 1]]);
        let alen = u16::from_be_bytes([msg[i + 2], msg[i + 3]]) as usize;
        i += 4;
        if i + alen > msg.len() {
            break;
        }
        let value = &msg[i..i + alen];
        if atype == 0x0014 {
            realm = Some(String::from_utf8_lossy(value).into_owned());
        } else if atype == 0x0015 {
            nonce = Some(String::from_utf8_lossy(value).into_owned());
        }
        i += alen;
        i = (i + 3) & !3;
    }
    Some((realm?, nonce?))
}

fn parse_xor_relayed_address(msg: &[u8]) -> Result<SocketAddr> {
    let txid = txid_of(msg);
    let mut i = 20usize;
    while i + 4 <= msg.len() {
        let atype = u16::from_be_bytes([msg[i], msg[i + 1]]);
        let alen = u16::from_be_bytes([msg[i + 2], msg[i + 3]]) as usize;
        i += 4;
        if i + alen > msg.len() {
            break;
        }
        // XOR-RELAYED-ADDRESS = 0x0016
        if atype == 0x0016 {
            return decode_xor_address(&msg[i..i + alen], &txid, true);
        }
        i += alen;
        i = (i + 3) & !3;
    }
    Err(anyhow!("TURN success had no XOR-RELAYED-ADDRESS"))
}

fn txid_of(msg: &[u8]) -> [u8; 12] {
    let mut txid = [0u8; 12];
    if msg.len() >= 20 {
        txid.copy_from_slice(&msg[8..20]);
    }
    txid
}

fn decode_xor_address(value: &[u8], txid: &[u8; 12], xor: bool) -> Result<SocketAddr> {
    if value.len() < 8 {
        return Err(anyhow!("address attribute too short"));
    }
    let family = value[1];
    let mut port_bytes = [value[2], value[3]];
    if xor {
        let magic = 0x2112_A442u32.to_be_bytes();
        port_bytes[0] ^= magic[0];
        port_bytes[1] ^= magic[1];
    }
    let port = u16::from_be_bytes(port_bytes);
    if family == 0x01 && value.len() >= 8 {
        let mut ip = [value[4], value[5], value[6], value[7]];
        if xor {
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
        if xor {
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
    Err(anyhow!("unsupported address family"))
}

async fn stun_exchange(socket: &UdpSocket, server: SocketAddr, req: &[u8]) -> Result<Vec<u8>> {
    if req.len() < 20 {
        return Err(anyhow!("STUN request too short"));
    }
    let txid = &req[8..20];
    socket.send_to(req, server).await?;

    let mut buf = [0u8; 1024];
    let deadline = tokio::time::Instant::now() + Duration::from_secs(3);
    loop {
        let remaining = deadline.saturating_duration_since(tokio::time::Instant::now());
        if remaining.is_zero() {
            return Err(anyhow!("STUN/TURN exchange timed out"));
        }
        let (n, from) = tokio::time::timeout(remaining, socket.recv_from(&mut buf))
            .await
            .map_err(|_| anyhow!("STUN/TURN exchange timed out"))??;
        if from != server || n < 20 {
            continue;
        }
        if &buf[8..20] != txid {
            continue;
        }
        return Ok(buf[..n].to_vec());
    }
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
