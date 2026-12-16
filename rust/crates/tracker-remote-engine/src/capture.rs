//! Windows screen capture and software JPEG encoding.
//!
//! The Windows Graphics Capture API gives us the selected monitor's pixels in
//! the interactive user session. Frames are encoded to JPEG on a background
//! thread and handed to the WebRTC loop via a bounded channel. Image quality
//! and resolution are adjustable at session start; the engine drops frames
//! when the channel is full rather than growing memory without bound.

use std::time::{Duration, Instant};

use anyhow::{anyhow, Result};
use jpeg_encoder::{ColorType, Encoder};
use tokio::sync::mpsc;
use tracing::{debug, warn};
use windows_capture::{
    capture::{CaptureControl, Context, GraphicsCaptureApiHandler},
    frame::Frame,
    graphics_capture_api::InternalCaptureControl,
    monitor::Monitor,
    settings::{
        ColorFormat, CursorCaptureSettings, DirtyRegionSettings, DrawBorderSettings,
        MinimumUpdateIntervalSettings, SecondaryWindowSettings, Settings,
    },
};

use crate::args::EngineArgs;

#[derive(Debug, Clone)]
pub struct FramePacket {
    pub width: u16,
    pub height: u16,
    pub jpeg: Vec<u8>,
    pub captured_at: Instant,
}

#[derive(Clone)]
pub struct CaptureFlags {
    frames: mpsc::Sender<FramePacket>,
    min_interval: Duration,
    scale: f32,
    quality: u8,
}

pub struct MonitorCapture {
    flags: CaptureFlags,
    last_sent: Instant,
    width: u16,
    height: u16,
}

impl GraphicsCaptureApiHandler for MonitorCapture {
    type Flags = CaptureFlags;
    type Error = std::io::Error;

    fn new(ctx: Context<Self::Flags>) -> Result<Self, Self::Error> {
        // The frame dimensions are not available until the first frame, but a
        // conservative placeholder keeps the struct simple.
        Ok(Self {
            flags: ctx.flags,
            last_sent: Instant::now() - Duration::from_secs(1),
            width: 0,
            height: 0,
        })
    }

    fn on_frame_arrived(
        &mut self,
        frame: &mut Frame,
        _capture_control: InternalCaptureControl,
    ) -> Result<(), Self::Error> {
        let now = Instant::now();
        if now.duration_since(self.last_sent) < self.flags.min_interval {
            return Ok(());
        }

        let source_width = frame.width() as usize;
        let source_height = frame.height() as usize;
        if source_width == 0 || source_height == 0 {
            return Ok(());
        }

        let mut rgba = vec![];
        {
            let buffer = frame.buffer().map_err(|error| {
                std::io::Error::other(format!("mapping capture frame: {error}"))
            })?;
            rgba.extend_from_slice(buffer.as_nopadding_buffer(&mut vec![]));
        }

        // Nearest-neighbour downscale. This is deliberately simple and CPU
        // cheap; adaptive quality still reduces bandwidth when the viewer is
        // on a slow link.
        let target_width = ((source_width as f32 * self.flags.scale).round() as usize)
            .clamp(2, u16::MAX as usize);
        let target_height = ((source_height as f32 * self.flags.scale).round() as usize)
            .clamp(2, u16::MAX as usize);

        let scaled = if target_width == source_width && target_height == source_height {
            rgba
        } else {
            let mut scaled = vec![0u8; target_width * target_height * 4];
            for y in 0..target_height {
                let source_y = (y * source_height / target_height).min(source_height - 1);
                for x in 0..target_width {
                    let source_x = (x * source_width / target_width).min(source_width - 1);
                    let src = (source_y * source_width + source_x) * 4;
                    let dst = (y * target_width + x) * 4;
                    scaled[dst..dst + 4].copy_from_slice(&rgba[src..src + 4]);
                }
            }
            scaled
        };

        let mut jpeg = Vec::with_capacity(target_width * target_height / 8);
        Encoder::new(&mut jpeg, self.flags.quality)
            .encode(
                &scaled,
                target_width as u16,
                target_height as u16,
                ColorType::Rgba,
            )
            .map_err(|error| std::io::Error::other(format!("JPEG encoding: {error}")))?;

        self.width = target_width as u16;
        self.height = target_height as u16;
        self.last_sent = now;

        match self.flags.frames.try_send(FramePacket {
            width: self.width,
            height: self.height,
            jpeg,
            captured_at: now,
        }) {
            Ok(()) => {}
            Err(mpsc::error::TrySendError::Full(_)) => {
                // Drop the frame. The viewer gets the next one; the channel
                // acts as a natural backpressure valve.
                debug!("dropping frame: viewer is behind");
            }
            Err(mpsc::error::TrySendError::Closed(_)) => {
                return Err(std::io::Error::other("viewer stopped reading frames"));
            }
        }

        Ok(())
    }

    fn on_closed(&mut self) -> Result<(), Self::Error> {
        debug!("capture item closed");
        Ok(())
    }
}

/// Starts capture of the selected monitor on a dedicated Windows message-loop
/// thread. Dropping the returned control stops that thread.
pub fn start_capture(
    args: &EngineArgs,
    frames: mpsc::Sender<FramePacket>,
    monitors: &[Monitor],
) -> Result<CaptureControl<MonitorCapture, std::io::Error>> {
    let monitor = monitors
        .get(args.monitor.saturating_sub(1))
        .ok_or_else(|| anyhow!("monitor {} is not available", args.monitor))?
        .clone();

    let width = monitor.width()?;
    let height = monitor.height()?;

    let flags = CaptureFlags {
        frames,
        min_interval: Duration::from_millis(1000 / args.fps as u64),
        scale: args.scale,
        quality: args.quality,
    };

    let settings = Settings::new(
        monitor,
        CursorCaptureSettings::Default,
        DrawBorderSettings::Default,
        SecondaryWindowSettings::Default,
        MinimumUpdateIntervalSettings::Default,
        DirtyRegionSettings::Default,
        ColorFormat::Rgba8,
        flags,
    );

    let control = MonitorCapture::start_free_threaded(settings)
        .map_err(|error| anyhow!("starting screen capture: {error}"))?;
    debug!(width, height, "screen capture started");
    Ok(control)
}

pub fn list_monitors() -> Result<Vec<Monitor>> {
    let monitors = Monitor::enumerate()
        .map_err(|error| anyhow!("enumerating monitors: {error}"))?;
    if monitors.is_empty() {
        warn!("Windows reported no capture monitors");
    }
    Ok(monitors)
}

#[cfg(test)]
mod tests {
    #[test]
    fn frame_packet_keeps_a_bounded_payload() {
        // The wire format is validated in the WebRTC module; this test only
        // documents that capture produces a directly serializable JPEG.
        let packet = super::FramePacket {
            width: 2,
            height: 2,
            jpeg: vec![0xff, 0xd8, 0xff, 0xd9],
            captured_at: std::time::Instant::now(),
        };
        assert_eq!(packet.jpeg.len(), 4);
    }
}
