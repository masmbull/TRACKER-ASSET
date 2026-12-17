//! WebSocket signaling client for the Rust engine.

use anyhow::{anyhow, Result};
use futures_util::{SinkExt, StreamExt};
use tokio::sync::mpsc;
use tokio_tungstenite::{
    connect_async,
    tungstenite::Message as WsMessage,
    MaybeTlsStream, WebSocketStream,
};
use tracker_remote_common::SignalingMessage;
use tracing::{debug, warn};

pub struct Signaling {
    pub incoming: mpsc::Receiver<SignalingMessage>,
    pub outgoing: mpsc::Sender<SignalingMessage>,
    task: tokio::task::JoinHandle<()>,
}

impl Signaling {
    pub async fn connect(url: &str, token: &str) -> Result<Self> {
        let url = format!("{}?token={}", url.trim_end_matches('/'), token);
        let (stream, _) = connect_async(&url).await.map_err(|e| anyhow!("signaling connect: {e}"))?;

        let (incoming_tx, incoming_rx) = mpsc::channel(32);
        let (outgoing_tx, mut outgoing_rx) = mpsc::channel(32);

        let task = tokio::spawn(async move {
            let mut stream: WebSocketStream<MaybeTlsStream<tokio::net::TcpStream>> = stream;
            loop {
                tokio::select! {
                    message = stream.next() => {
                        match message {
                            Some(Ok(WsMessage::Text(text))) => {
                                match SignalingMessage::from_json(&text) {
                                    Ok(SignalingMessage::Relayed { message, .. }) => {
                                        if incoming_tx.send(*message).await.is_err() {
                                            break;
                                        }
                                    }
                                    Ok(SignalingMessage::Hello { .. }) => {
                                        debug!("gateway accepted engine connection");
                                    }
                                    Ok(SignalingMessage::Error { message }) => {
                                        warn!(%message, "gateway rejected a message");
                                    }
                                    Ok(_) => {}
                                    Err(error) => warn!(%error, "invalid signaling frame"),
                                }
                            }
                            Some(Ok(WsMessage::Close(_))) | None => {
                                let _ = incoming_tx
                                    .send(SignalingMessage::Bye {
                                        reason: "signaling closed".to_string(),
                                    })
                                    .await;
                                break;
                            }
                            Some(Ok(_)) => {}
                            Some(Err(error)) => {
                                warn!(%error, "signaling error");
                                break;
                            }
                        }
                    }
                    message = outgoing_rx.recv() => {
                        let Some(message): Option<SignalingMessage> = message else { break };
                        if stream.send(WsMessage::Text(message.to_json().into())).await.is_err() {
                            break;
                        }
                    }
                }
            }
        });

        Ok(Self { incoming: incoming_rx, outgoing: outgoing_tx, task })
    }

    pub async fn send(&self, message: SignalingMessage) -> Result<()> {
        self.outgoing
            .send(message)
            .await
            .map_err(|_| anyhow!("signaling task stopped"))
    }
}
