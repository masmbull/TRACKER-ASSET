//! Windows engine orchestration.

use anyhow::{anyhow, Result};
use tokio::sync::mpsc;
use tracker_remote_common::{decode_token, SignalingMessage, TokenRole};
use tracing::{error, info, warn};

use crate::{args::EngineArgs, capture, signaling::Signaling, turn, webrtc};

pub fn run() {
    if let Err(error) = run_async() {
        error!(%error, "remote engine stopped with an error");
        eprintln!("tracker-remote-engine: {error}");
        std::process::exit(1);
    }
}

#[tokio::main]
async fn run_async() -> Result<()> {
    tracing_subscriber::fmt()
        .with_env_filter(
            tracing_subscriber::EnvFilter::try_from_default_env()
                .unwrap_or_else(|_| "info".into()),
        )
        .init();

    let args = EngineArgs::parse()?;

    // Structural check only — HMAC stays on the gateway so managed laptops
    // never hold REMOTE_GATEWAY_SECRET. A forged token dies at WS connect.
    let token = decode_token(&args.token, TokenRole::Engine)
        .map_err(|error| anyhow!("invalid engine token: {error}"))?;

    if token.sid != args.session {
        return Err(anyhow!("token session does not match --session"));
    }
    if token.device != args.device {
        return Err(anyhow!("token device does not match --device"));
    }

    info!(session = %token.sid, device = %token.device, "starting remote engine");

    let ice = match turn::fetch_ice_servers(&args).await {
        Ok(servers) => {
            info!(count = servers.len(), "TURN credentials fetched from gateway");
            servers
        }
        Err(error) => {
            warn!(%error, "TURN unavailable; continuing with host ICE only");
            Vec::new()
        }
    };

    let signaling = Signaling::connect(&args.gateway, &args.token).await?;
    signaling
        .send(SignalingMessage::Hello {
            role: TokenRole::Engine,
            device: token.device.clone(),
        })
        .await?;

    let monitors = capture::list_monitors()?;
    info!(count = monitors.len(), "capture monitors available");

    let (frame_tx, frame_rx) = mpsc::channel(16);
    let capture_control = capture::start_capture(&args, frame_tx, &monitors)?;

    let result = webrtc::run(&args, signaling, frame_rx, args.view_only, ice).await;
    capture_control.stop().ok();

    result
}
