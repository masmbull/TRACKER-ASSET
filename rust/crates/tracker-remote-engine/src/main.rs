//! TRACKER-ASSET Windows remote desktop engine.
//!
//! The real implementation lives in the `engine` module. This stub keeps the
//! workspace compiling across platforms while that module is built out.

fn main() {
    #[cfg(windows)]
    engine::run();

    #[cfg(not(windows))]
    {
        eprintln!("tracker-remote-engine only runs on Windows");
        std::process::exit(2);
    }
}

#[cfg(windows)]
mod args;
#[cfg(windows)]
mod capture;
#[cfg(windows)]
mod engine;
#[cfg(windows)]
mod input;
#[cfg(windows)]
mod signaling;
#[cfg(windows)]
mod turn;
#[cfg(windows)]
mod webrtc;
