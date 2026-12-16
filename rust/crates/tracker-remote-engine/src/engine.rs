//! Windows engine orchestration.

use anyhow::{anyhow, Result};
use tokio::sync::mpsc;
use tracker_remote_common::{verify_token, SignalingMessage, TokenRole};
use tracing::{error, info};

use crate::{args::EngineArgs, capture, signaling::Signaling, webrtc};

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

    let secret = std::env::var("REMOTE_GATEWAY_SECRET")
        .map_err(|_| anyhow!("REMOTE_GATEWAY_SECRET must be set"))?;
    let token = verify_token(&args.token, secret.as_bytes(), TokenRole::Engine)
        .map_err(|error| anyhow!("invalid engine token: {error}"))?;

    if token.sid != args.session {
        return Err(anyhow!("token session does not match --session"));
    }
    if token.device != args.device {
        return Err(anyhow!("token device does not match --device"));
    }

    info!(session = %token.sid, device = %token.device, "starting remote engine");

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

    let result = webrtc::run(&args, signaling, frame_rx, args.view_only).await;
    capture_control.stop().ok();

    result
}
