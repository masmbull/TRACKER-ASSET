//! Command line contract used by the .NET agent.

use std::env;

use anyhow::{anyhow, Result};

#[derive(Debug, Clone)]
pub struct EngineArgs {
    pub session: uuid::Uuid,
    pub token: String,
    pub gateway: String,
    pub device: String,
    pub view_only: bool,
    pub monitor: usize,
    pub fps: u32,
    pub quality: u8,
    pub scale: f32,
}

impl EngineArgs {
    pub fn parse() -> Result<Self> {
        let mut session = None;
        let mut token = None;
        let mut gateway = None;
        let mut device = None;
        let mut view_only = false;
        let mut monitor = 1usize;
        let mut fps = 15u32;
        let mut quality = 55u8;
        let mut scale = 1.0f32;

        let mut iter = env::args().skip(1);
        while let Some(arg) = iter.next() {
            match arg.as_str() {
                "--session" => session = Some(next(&mut iter, "--session")?),
                "--token" => token = Some(next(&mut iter, "--token")?),
                "--gateway" => gateway = Some(next(&mut iter, "--gateway")?),
                "--device" => device = Some(next(&mut iter, "--device")?),
                "--view-only" => view_only = true,
                "--monitor" => monitor = next(&mut iter, "--monitor")?.parse()?,
                "--fps" => fps = next(&mut iter, "--fps")?.parse()?,
                "--quality" => quality = next(&mut iter, "--quality")?.parse()?,
                "--scale" => scale = next(&mut iter, "--scale")?.parse()?,
                "--help" => {
                    println!(
                        "tracker-remote-engine --session <uuid> --token <jwt> --gateway <ws-url> --device <id> \
                         [--view-only] [--monitor 1] [--fps 15] [--quality 55] [--scale 1.0]"
                    );
                    std::process::exit(0);
                }
                other => return Err(anyhow!("unknown argument: {other}")),
            }
        }

        if !(1..=60).contains(&fps) {
            return Err(anyhow!("--fps must be between 1 and 60"));
        }
        if !(1..=100).contains(&quality) {
            return Err(anyhow!("--quality must be between 1 and 100"));
        }
        if !(0.25..=1.0).contains(&scale) {
            return Err(anyhow!("--scale must be between 0.25 and 1.0"));
        }

        Ok(Self {
            session: session.ok_or_else(|| anyhow!("--session is required"))?.parse()?,
            token: token.ok_or_else(|| anyhow!("--token is required"))?,
            gateway: gateway.ok_or_else(|| anyhow!("--gateway is required"))?,
            device: device.ok_or_else(|| anyhow!("--device is required"))?,
            view_only,
            monitor,
            fps,
            quality,
            scale,
        })
    }

    /// HTTP base derived from the signaling WebSocket URL, used to fetch
    /// short-lived TURN credentials from the same gateway.
    pub fn gateway_http_base(&self) -> String {
        let rest = self
            .gateway
            .strip_prefix("wss://")
            .or_else(|| self.gateway.strip_prefix("ws://"))
            .unwrap_or(&self.gateway);
        let scheme = if self.gateway.starts_with("wss://") { "https" } else { "http" };
        format!("{scheme}://{}", rest.trim_end_matches('/'))
    }
}

fn next(iter: &mut impl Iterator<Item = String>, name: &str) -> Result<String> {
    iter.next().ok_or_else(|| anyhow!("{name} needs a value"))
}

#[cfg(test)]
mod tests {
    use super::*;

    #[test]
    fn gateway_http_base_matches_ws_scheme() {
        let args = EngineArgs {
            session: uuid::Uuid::new_v4(),
            token: "t".into(),
            gateway: "wss://remote.example.test/ws/engine".into(),
            device: "MITO-0001".into(),
            view_only: false,
            monitor: 1,
            fps: 15,
            quality: 55,
            scale: 1.0,
        };
        assert_eq!(
            args.gateway_http_base(),
            "https://remote.example.test/ws/engine"
        );
    }
}
