//! Shared protocol types for the TRACKER-ASSET remote desktop engine.
//!
//! This crate deliberately contains no networking and no Windows APIs. Both
//! the Rust gateway and the Windows engine depend on it, and the Laravel app
//! produces compatible tokens (see `app/Support/RemoteSessionToken.php`).

use std::time::{SystemTime, UNIX_EPOCH};

use base64::Engine as _;
use base64::engine::general_purpose::{STANDARD, URL_SAFE_NO_PAD};
use hmac::{digest::KeyInit, Hmac, Mac};
use serde::{Deserialize, Serialize};
use sha1::Sha1;
use sha2::Sha256;
use uuid::Uuid;

pub const TOKEN_VERSION: u8 = 1;
pub const DEFAULT_SESSION_TTL_SECONDS: u64 = 120;

pub fn unix_timestamp() -> u64 {
    SystemTime::now()
        .duration_since(UNIX_EPOCH)
        .unwrap_or_default()
        .as_secs()
}

#[derive(Debug, Clone, Copy, PartialEq, Eq, Serialize, Deserialize)]
#[serde(rename_all = "snake_case")]
pub enum TokenRole {
    Viewer,
    Engine,
}

impl TokenRole {
    pub fn as_str(self) -> &'static str {
        match self {
            TokenRole::Viewer => "viewer",
            TokenRole::Engine => "engine",
        }
    }
}

#[derive(Debug, Clone, PartialEq, Eq, Serialize, Deserialize)]
pub struct SessionToken {
    /// Protocol version; a future breaking change bumps this.
    pub v: u8,
    /// Remote session UUID. Reused by both viewer and engine tokens.
    pub sid: Uuid,
    /// Device identity from the existing agent registration (e.g. MITO-0001).
    pub device: String,
    /// viewer tokens are single-use in the gateway; engine tokens are per-session.
    pub role: TokenRole,
    /// Unix seconds after which the token is refused everywhere.
    pub exp: u64,
    /// Random nonce. The gateway tracks used nonces to stop replay.
    pub jti: String,
}

impl SessionToken {
    pub fn new(sid: Uuid, device: impl Into<String>, role: TokenRole, ttl_seconds: u64) -> Self {
        Self {
            v: TOKEN_VERSION,
            sid,
            device: device.into(),
            role,
            exp: unix_timestamp().saturating_add(ttl_seconds),
            jti: Uuid::new_v4().to_string(),
        }
    }

    pub fn is_expired(&self) -> bool {
        unix_timestamp() >= self.exp
    }
}

#[derive(Debug, thiserror::Error, PartialEq, Eq)]
pub enum TokenError {
    #[error("token is malformed")]
    Malformed,
    #[error("token signature is invalid")]
    InvalidSignature,
    #[error("token has expired")]
    Expired,
    #[error("unsupported token version {0}")]
    UnsupportedVersion(u8),
    #[error("wrong token role: expected {expected}, got {actual}")]
    WrongRole { expected: &'static str, actual: String },
}

fn mac(secret: &[u8], message: &[u8]) -> [u8; 32] {
    let mut signer = Hmac::<Sha256>::new_from_slice(secret)
        .expect("HMAC accepts any key length");
    signer.update(message);
    signer.finalize().into_bytes().into()
}

/// Signs a session token as `base64url(json).hex(hmac_sha256)`.
pub fn sign_token(token: &SessionToken, secret: &[u8]) -> String {
    let payload = serde_json::to_vec(token).expect("SessionToken is serializable");
    let encoded = URL_SAFE_NO_PAD.encode(payload);
    let signature = mac(secret, encoded.as_bytes());
    format!("{encoded}.{}", hex::encode(signature))
}

/// Decode the payload without checking the HMAC. Used by the Windows engine
/// so laptops never need `REMOTE_GATEWAY_SECRET` — the gateway still rejects
/// a forged token at the WebSocket handshake.
pub fn decode_token(token: &str, expected_role: TokenRole) -> Result<SessionToken, TokenError> {
    let (encoded, _signature) = token.split_once('.').ok_or(TokenError::Malformed)?;
    let bytes = URL_SAFE_NO_PAD.decode(encoded).map_err(|_| TokenError::Malformed)?;
    let token: SessionToken = serde_json::from_slice(&bytes).map_err(|_| TokenError::Malformed)?;

    if token.v != TOKEN_VERSION {
        return Err(TokenError::UnsupportedVersion(token.v));
    }
    if token.is_expired() {
        return Err(TokenError::Expired);
    }
    if token.role != expected_role {
        return Err(TokenError::WrongRole {
            expected: expected_role.as_str(),
            actual: token.role.as_str().to_string(),
        });
    }
    if token.sid.is_nil() || token.device.is_empty() || token.jti.is_empty() {
        return Err(TokenError::Malformed);
    }

    Ok(token)
}

/// Verifies signature, version, expiry and role. Replay protection (jti) is
/// enforced by the gateway session registry, not here.
pub fn verify_token(
    token: &str,
    secret: &[u8],
    expected_role: TokenRole,
) -> Result<SessionToken, TokenError> {
    let (encoded, signature) = token.split_once('.').ok_or(TokenError::Malformed)?;
    let supplied = hex::decode(signature).map_err(|_| TokenError::Malformed)?;
    let expected = mac(secret, encoded.as_bytes());

    // Constant-time verification through the HMAC implementation.
    let mut verifier = Hmac::<Sha256>::new_from_slice(secret)
        .expect("HMAC accepts any key length");
    verifier.update(encoded.as_bytes());
    if supplied.len() != expected.len() || verifier.verify_slice(&supplied).is_err() {
        return Err(TokenError::InvalidSignature);
    }

    // Signature checked; reuse the structural/expiry/role checks.
    let _ = expected;
    decode_token(token, expected_role)
}

/// Signaling messages exchanged over the gateway WebSocket. Media never goes
/// through the gateway: WebRTC handles DTLS/SRTP directly (or via TURN relay).
#[derive(Debug, Clone, Serialize, Deserialize)]
#[serde(tag = "type", rename_all = "snake_case")]
pub enum SignalingMessage {
    Hello {
        role: TokenRole,
        device: String,
    },
    Offer {
        sdp: String,
    },
    Answer {
        sdp: String,
    },
    Candidate {
        candidate: String,
        sdp_mid: Option<String>,
        sdp_mline_index: Option<u32>,
    },
    Status {
        state: String,
        detail: Option<String>,
    },
    Bye {
        reason: String,
    },
    Error {
        message: String,
    },
    /// Wrapped by the gateway so a peer knows who sent the inner message.
    Relayed {
        from: TokenRole,
        message: Box<SignalingMessage>,
    },
}

impl SignalingMessage {
    pub fn to_json(&self) -> String {
        serde_json::to_string(self).expect("signaling messages are serializable")
    }

    pub fn from_json(raw: &str) -> Result<Self, serde_json::Error> {
        serde_json::from_str(raw)
    }
}

/// TURN credentials as coturn's `use-auth-secret` REST API expects them.
///
/// The password is `base64(HMAC-SHA1(static-auth-secret, username))` with the
/// standard alphabet and `=` padding - exactly what coturn recomputes
/// server-side in `get_user_key()` (userdb.c) before it derives the long-term
/// key. SHA1 and not SHA256, padded and not base64url: coturn accepts only a
/// 20-byte MESSAGE-INTEGRITY in that path, and any other construction yields
/// a password the relay refuses with 401 while direct P2P keeps working -
/// the failure mode nobody sees until a session crosses a NAT.
#[derive(Debug, Clone, Serialize, Deserialize, PartialEq, Eq)]
pub struct TurnCredentials {
    pub username: String,
    pub password: String,
    pub ttl: u64,
    pub urls: Vec<String>,
}

/// The coturn-compatible TURN password for one `username`.
fn turn_password(secret: &[u8], username: &str) -> String {
    let mut signer = Hmac::<Sha1>::new_from_slice(secret)
        .expect("HMAC accepts any key length");
    signer.update(username.as_bytes());
    STANDARD.encode(signer.finalize().into_bytes())
}

impl TurnCredentials {
    pub fn generate(secret: &[u8], user_id: &str, ttl_seconds: u64, urls: Vec<String>) -> Self {
        let exp = unix_timestamp().saturating_add(ttl_seconds);
        let username = format!("{exp}:{user_id}");
        let password = turn_password(secret, &username);
        Self { username, password, ttl: ttl_seconds, urls }
    }
}

#[cfg(test)]
mod tests {
    use super::*;

    fn secret() -> &'static [u8] {
        b"local-test-secret-not-a-real-key"
    }

    #[test]
    fn a_valid_token_round_trips() {
        let token = SessionToken::new(Uuid::new_v4(), "MITO-0001", TokenRole::Viewer, 120);
        let signed = sign_token(&token, secret());
        let verified = verify_token(&signed, secret(), TokenRole::Viewer).unwrap();
        assert_eq!(token.sid, verified.sid);
        assert_eq!(token.device, "MITO-0001");
    }

    #[test]
    fn a_tampered_token_is_refused() {
        let token = SessionToken::new(Uuid::new_v4(), "MITO-0001", TokenRole::Viewer, 120);
        let mut signed = sign_token(&token, secret());
        // Flip one hex character in the signature without changing its length.
        signed.replace_range(..1, if signed.starts_with('a') { "b" } else { "a" });
        assert_eq!(
            verify_token(&signed, secret(), TokenRole::Viewer),
            Err(TokenError::InvalidSignature)
        );
    }

    #[test]
    fn an_expired_token_is_refused() {
        let mut token = SessionToken::new(Uuid::new_v4(), "MITO-0001", TokenRole::Viewer, 120);
        token.exp = unix_timestamp() - 1;
        let signed = sign_token(&token, secret());
        assert_eq!(
            verify_token(&signed, secret(), TokenRole::Viewer),
            Err(TokenError::Expired)
        );
    }

    #[test]
    fn a_wrong_role_is_refused() {
        let token = SessionToken::new(Uuid::new_v4(), "MITO-0001", TokenRole::Engine, 120);
        let signed = sign_token(&token, secret());
        assert!(matches!(
            verify_token(&signed, secret(), TokenRole::Viewer),
            Err(TokenError::WrongRole { .. })
        ));
    }

    #[test]
    fn decode_token_skips_the_hmac_so_the_engine_needs_no_secret() {
        let token = SessionToken::new(Uuid::new_v4(), "MITO-0001", TokenRole::Engine, 900);
        let signed = sign_token(&token, secret());
        // Tamper the signature: decode_token still accepts the payload, while
        // verify_token (gateway) refuses it.
        let (encoded, _) = signed.split_once('.').unwrap();
        let forged = format!("{encoded}.{}", "00".repeat(32));
        let decoded = decode_token(&forged, TokenRole::Engine).unwrap();
        assert_eq!(decoded.sid, token.sid);
        assert_eq!(
            verify_token(&forged, secret(), TokenRole::Engine),
            Err(TokenError::InvalidSignature)
        );
    }

    #[test]
    fn a_php_minted_token_verifies() {
        // Golden vector produced by app/Support/RemoteSessionToken.php (the
        // viewer signing path) with secret(). If this fails, Laravel and the
        // gateway no longer agree on the wire format and every token the app
        // issues would be refused at the gateway.
        const PHP_SIGNED: &str = "eyJ2IjoxLCJzaWQiOiIxMTExMTExMS0yMjIyLTQzMzMtODQ0NC01NTU1NTU1NTU1NTUiLCJkZXZpY2UiOiJNSVRPLTAwMDEiLCJyb2xlIjoidmlld2VyIiwiZXhwIjo0MTAyNDQ0ODAwLCJqdGkiOiJhYWFhYWFhYS1iYmJiLTRjY2MtOGRkZC1lZWVlZWVlZWVlZWUifQ.8ff3d27c6c462752867fa593a52368c4f5c31c571bad1270b4fc9a2ebad364e4";

        let token = verify_token(PHP_SIGNED, secret(), TokenRole::Viewer).unwrap();
        assert_eq!(token.sid.to_string(), "11111111-2222-4333-8444-555555555555");
        assert_eq!(token.device, "MITO-0001");
        assert_eq!(token.jti, "aaaaaaaa-bbbb-4ccc-8ddd-eeeeeeeeeeee");
    }

    #[test]
    fn turn_password_matches_coturn() {
        // Golden vector produced by PHP's
        //     base64_encode(hash_hmac('sha1', $username, $secret, true))
        // which is the exact expression coturn evaluates in get_user_key()
        // (userdb.c) when use-auth-secret is on: standard base64 with padding,
        // HMAC-SHA1 over the full "exp:user" username. If this test fails, the
        // TURN relay will 401 every allocation this gateway authorizes while
        // direct P2P keeps working - a failure that only shows up when a
        // session crosses a NAT.
        let password = turn_password(b"local-test-secret-not-a-real-key", "1700000000:MITO-0001");
        assert_eq!(password, "bdvp4fgUjk6Knze1xTJi9Cm5LcE=");
    }

    #[test]
    fn turn_credentials_are_time_bounded() {
        let creds = TurnCredentials::generate(
            secret(),
            "MITO-0001",
            300,
            vec!["turn:127.0.0.1:3478".to_string()],
        );
        let (exp, user) = creds.username.split_once(':').unwrap();
        assert!(exp.parse::<u64>().unwrap() > unix_timestamp());
        assert_eq!(user, "MITO-0001");
        assert_eq!(creds.urls.len(), 1);
    }

    #[test]
    fn signaling_messages_round_trip() {
        let message = SignalingMessage::Relayed {
            from: TokenRole::Engine,
            message: Box::new(SignalingMessage::Answer {
                sdp: "v=0".to_string(),
            }),
        };
        let json = message.to_json();
        let decoded = SignalingMessage::from_json(&json).unwrap();
        assert!(matches!(
            decoded,
            SignalingMessage::Relayed {
                from: TokenRole::Engine,
                ..
            }
        ));
    }
}
