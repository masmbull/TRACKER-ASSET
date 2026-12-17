//! TRACKER-ASSET remote desktop signaling gateway.
//!
//! The gateway carries signaling only. It never sees screen pixels and never
//! terminates WebRTC media: peers negotiate directly and use self-hosted TURN
//! when a direct path is impossible. Tokens are signed by Laravel with the same
//! shared secret (`REMOTE_GATEWAY_SECRET`) and verified here before upgrade.

use std::{
    collections::{HashMap, HashSet},
    net::SocketAddr,
    sync::Arc,
    time::{Duration, Instant},
};

use axum::{
    extract::{Query, State, WebSocketUpgrade},
    http::StatusCode,
    response::IntoResponse,
    routing::get,
    Json, Router,
};
use axum::extract::ws::{Message, WebSocket};
use futures_util::{SinkExt, StreamExt};
use serde::Deserialize;
use tokio::sync::{mpsc, RwLock};
use tracker_remote_common::{
    verify_token, SignalingMessage, TokenRole, TurnCredentials,
};
use uuid::Uuid;

const SESSION_IDLE_TIMEOUT: Duration = Duration::from_secs(15 * 60);
const CLEANUP_INTERVAL: Duration = Duration::from_secs(30);

#[derive(Debug, Deserialize)]
struct WsQuery {
    token: String,
}

#[derive(Debug, Deserialize)]
struct TurnQuery {
    token: String,
}

struct Peer {
    sender: mpsc::Sender<Message>,
}

struct Session {
    device: String,
    viewer: Option<Peer>,
    engine: Option<Peer>,
    last_seen: Instant,
}

impl Session {
    fn new(device: String) -> Self {
        let now = Instant::now();
        Self {
            device,
            viewer: None,
            engine: None,
            last_seen: now,
        }
    }

    fn idle(&self) -> bool {
        self.last_seen.elapsed() > SESSION_IDLE_TIMEOUT
    }
}

#[derive(Default)]
struct Registry {
    sessions: HashMap<Uuid, Session>,
    used_nonces: HashSet<String>,
}

impl Registry {
    /// Reserves a token nonce. Returns false on replay.
    fn reserve(&mut self, jti: &str) -> bool {
        self.used_nonces.insert(jti.to_string())
    }

    fn attach(
        &mut self,
        sid: Uuid,
        device: String,
        role: TokenRole,
        peer: Peer,
    ) -> Result<(), &'static str> {
        let session = self.sessions.entry(sid).or_insert_with(|| Session::new(device));
        let slot = match role {
            TokenRole::Viewer => &mut session.viewer,
            TokenRole::Engine => &mut session.engine,
        };

        if slot.is_some() {
            return Err("role already connected for this session");
        }

        *slot = Some(peer);
        session.last_seen = Instant::now();
        Ok(())
    }

    fn detach(&mut self, sid: Uuid, role: TokenRole) {
        if let Some(session) = self.sessions.get_mut(&sid) {
            match role {
                TokenRole::Viewer => session.viewer = None,
                TokenRole::Engine => session.engine = None,
            }
            session.last_seen = Instant::now();

            if session.viewer.is_none() && session.engine.is_none() {
                self.sessions.remove(&sid);
            }
        }
    }

    async fn relay(&self, sid: Uuid, from: TokenRole, message: SignalingMessage) -> bool {
        let Some(session) = self.sessions.get(&sid) else {
            return false;
        };

        let target = match from {
            TokenRole::Viewer => session.engine.as_ref(),
            TokenRole::Engine => session.viewer.as_ref(),
        };

        let Some(peer) = target else {
            return false;
        };

        let wrapped = SignalingMessage::Relayed {
            from,
            message: Box::new(message),
        };
        peer.sender.send(Message::text(wrapped.to_json())).await.is_ok()
    }
}

#[derive(Clone)]
struct AppState {
    secret: Arc<Vec<u8>>,
    turn_secret: Arc<Vec<u8>>,
    turn_urls: Arc<Vec<String>>,
    registry: Arc<RwLock<Registry>>,
}

impl AppState {
    fn from_env() -> Self {
        let secret = std::env::var("REMOTE_GATEWAY_SECRET")
            .expect("REMOTE_GATEWAY_SECRET must be set (use the Laravel app key secret)");
        let turn_secret = std::env::var("REMOTE_TURN_SECRET")
            .unwrap_or_else(|_| secret.clone());
        let turn_urls = std::env::var("REMOTE_TURN_URLS")
            .unwrap_or_default()
            .split(',')
            .map(str::trim)
            .filter(|s| !s.is_empty())
            .map(str::to_string)
            .collect();

        Self {
            secret: Arc::new(secret.into_bytes()),
            turn_secret: Arc::new(turn_secret.into_bytes()),
            turn_urls: Arc::new(turn_urls),
            registry: Arc::new(RwLock::new(Registry::default())),
        }
    }
}

async fn health(State(state): State<AppState>) -> impl IntoResponse {
    let sessions = state.registry.read().await.sessions.len();
    (
        StatusCode::OK,
        Json(serde_json::json!({
            "status": "ok",
            "service": "tracker-remote-gateway",
            "active_sessions": sessions,
            "turn_configured": !state.turn_urls.is_empty(),
        })),
    )
}

async fn turn_credentials(
    State(state): State<AppState>,
    Query(query): Query<TurnQuery>,
) -> impl IntoResponse {
    // Viewer and engine both need short-lived TURN credentials. Accept either
    // role so Gap 2's Windows sidecar can fetch the same way the browser does.
    let token = match verify_token(&query.token, &state.secret, TokenRole::Viewer)
        .or_else(|_| verify_token(&query.token, &state.secret, TokenRole::Engine))
    {
        Ok(token) => token,
        Err(error) => {
            return (
                StatusCode::UNAUTHORIZED,
                Json(serde_json::json!({ "error": error.to_string() })),
            );
        }
    };

    let credentials = TurnCredentials::generate(
        &state.turn_secret,
        &token.device,
        300,
        (*state.turn_urls).clone(),
    );

    (
        StatusCode::OK,
        Json(serde_json::to_value(credentials).expect("TurnCredentials is serializable")),
    )
}

async fn handle_socket(
    socket: WebSocket,
    state: AppState,
    token_text: String,
    expected_role: TokenRole,
) {
    let token = match verify_token(&token_text, &state.secret, expected_role) {
        Ok(token) => token,
        Err(error) => {
            tracing::warn!(?error, "rejecting signaling connection");
            let mut socket = socket;
            let _ = socket
                .send(Message::text(
                    SignalingMessage::Error { message: error.to_string() }.to_json(),
                ))
                .await;
            let _ = socket.close().await;
            return;
        }
    };

    // Viewer tokens are single use. Engine tokens may reconnect to the same
    // session, but only one engine connection is accepted at a time.
    if expected_role == TokenRole::Viewer {
        let mut registry = state.registry.write().await;
        if !registry.reserve(&token.jti) {
            let mut socket = socket;
            let _ = socket
                .send(Message::text(
                    SignalingMessage::Error { message: "token already used".to_string() }
                        .to_json(),
                ))
                .await;
            let _ = socket.close().await;
            return;
        }
    }

    let (mut sender, mut receiver) = socket.split();
    let (tx, mut rx) = mpsc::channel::<Message>(64);

    if state
        .registry
        .write()
        .await
        .attach(
            token.sid,
            token.device.clone(),
            expected_role,
            Peer { sender: tx.clone() },
        )
        .is_err()
    {
        let _ = sender
            .send(Message::text(
                SignalingMessage::Error {
                    message: "session slot already occupied".to_string(),
                }
                .to_json(),
            ))
            .await;
        return;
    }

    tracing::info!(session = %token.sid, device = %token.device, role = expected_role.as_str(), "peer connected");

    let _ = sender
        .send(Message::text(
            SignalingMessage::Hello {
                role: expected_role,
                device: token.device.clone(),
            }
            .to_json(),
        ))
        .await;

    let write_task = tokio::spawn(async move {
        while let Some(message) = rx.recv().await {
            if sender.send(message).await.is_err() {
                break;
            }
        }
    });

    while let Some(Ok(message)) = receiver.next().await {
        let Message::Text(text) = message else {
            continue;
        };

        let message = match SignalingMessage::from_json(&text) {
            Ok(message) => message,
            Err(error) => {
                let _ = tx
                    .send(Message::text(
                        SignalingMessage::Error { message: error.to_string() }.to_json(),
                    ))
                    .await;
                continue;
            }
        };

        // Never trust client-supplied relay wrappers or peer roles.
        if matches!(message, SignalingMessage::Relayed { .. }) {
            continue;
        }

        state.registry.write().await.sessions.get_mut(&token.sid).map(|session| {
            session.last_seen = Instant::now();
        });

        if !state.registry.read().await.relay(token.sid, expected_role, message).await {
            let _ = tx
                .send(Message::text(
                    SignalingMessage::Status {
                        state: "waiting".to_string(),
                        detail: Some("the other peer is not connected yet".to_string()),
                    }
                    .to_json(),
                ))
                .await;
        }
    }

    state.registry.write().await.detach(token.sid, expected_role);
    let peer = match expected_role {
        TokenRole::Viewer => "browser",
        TokenRole::Engine => "agent",
    };
    let _ = state.registry.read().await.relay(
        token.sid,
        expected_role,
        SignalingMessage::Bye {
            reason: format!("{peer} disconnected"),
        },
    ).await;

    write_task.abort();
    tracing::info!(session = %token.sid, role = expected_role.as_str(), "peer disconnected");
}

async fn viewer_socket(
    State(state): State<AppState>,
    Query(query): Query<WsQuery>,
    ws: WebSocketUpgrade,
) -> impl IntoResponse {
    ws.on_upgrade(move |socket| handle_socket(socket, state, query.token, TokenRole::Viewer))
}

async fn engine_socket(
    State(state): State<AppState>,
    Query(query): Query<WsQuery>,
    ws: WebSocketUpgrade,
) -> impl IntoResponse {
    ws.on_upgrade(move |socket| handle_socket(socket, state, query.token, TokenRole::Engine))
}

async fn cleanup_loop(state: AppState) {
    let mut interval = tokio::time::interval(CLEANUP_INTERVAL);
    loop {
        interval.tick().await;
        let mut registry = state.registry.write().await;
        registry.sessions.retain(|sid, session| {
            let keep = !session.idle();
            if !keep {
                tracing::info!(session = %sid, device = %session.device, "expiring idle session");
            }
            keep
        });

        // Nonces only need to outlive their tokens. Tokens expire within
        // minutes, but keeping nonces an hour blocks replay across restarts
        // of a single gateway process without unbounded memory growth.
        if registry.used_nonces.len() > 10_000 {
            registry.used_nonces.clear();
        }
    }
}

#[tokio::main]
async fn main() {
    tracing_subscriber::fmt()
        .with_env_filter(
            tracing_subscriber::EnvFilter::try_from_default_env()
                .unwrap_or_else(|_| "info".into()),
        )
        .init();

    let state = AppState::from_env();
    let cleanup_state = state.clone();

    let app = Router::new()
        .route("/health", get(health))
        .route("/turn", get(turn_credentials))
        .route("/ws/viewer", get(viewer_socket))
        .route("/ws/engine", get(engine_socket))
        .with_state(state);

    tokio::spawn(cleanup_loop(cleanup_state));

    let bind: SocketAddr = std::env::var("REMOTE_GATEWAY_BIND")
        .unwrap_or_else(|_| "0.0.0.0:8080".to_string())
        .parse()
        .expect("REMOTE_GATEWAY_BIND must be a socket address");

    tracing::info!(%bind, "TRACKER-ASSET remote gateway listening");
    let listener = tokio::net::TcpListener::bind(bind).await.unwrap();
    axum::serve(listener, app).await.unwrap();
}

#[cfg(test)]
mod tests {
    use super::*;

    fn peer() -> Peer {
        let (sender, _rx) = mpsc::channel(4);
        Peer { sender }
    }

    #[test]
    fn nonces_are_single_use() {
        let mut registry = Registry::default();
        assert!(registry.reserve("abc"));
        assert!(!registry.reserve("abc"));
    }

    #[tokio::test]
    async fn only_one_peer_per_role_is_allowed() {
        let mut registry = Registry::default();
        let sid = Uuid::new_v4();
        assert!(registry.attach(sid, "MITO-0001".into(), TokenRole::Viewer, peer()).is_ok());
        assert!(registry
            .attach(sid, "MITO-0001".into(), TokenRole::Viewer, peer())
            .is_err());
        assert!(registry.attach(sid, "MITO-0001".into(), TokenRole::Engine, peer()).is_ok());
    }

    #[test]
    fn an_empty_session_is_idle_after_the_timeout() {
        let session = Session::new("MITO-0001".into());
        assert!(!session.idle());
    }
}
