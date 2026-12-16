//! Authorized keyboard and mouse injection into the interactive session.
//!
//! Only events received on the authenticated WebRTC DataChannel reach this
//! module. View-only sessions never call it.

use serde::Deserialize;
use tracing::debug;
use windows::Win32::UI::Input::KeyboardAndMouse::{
    SendInput, INPUT, INPUT_0, INPUT_KEYBOARD, INPUT_MOUSE, KEYBDINPUT, KEYBD_EVENT_FLAGS,
    KEYEVENTF_KEYUP, MOUSEEVENTF_ABSOLUTE, MOUSEEVENTF_LEFTDOWN, MOUSEEVENTF_LEFTUP,
    MOUSEEVENTF_MIDDLEDOWN, MOUSEEVENTF_MIDDLEUP, MOUSEEVENTF_MOVE, MOUSEEVENTF_RIGHTDOWN,
    MOUSEEVENTF_RIGHTUP, MOUSEEVENTF_VIRTUALDESK, MOUSEEVENTF_WHEEL, MOUSEINPUT,
    MOUSE_EVENT_FLAGS, VIRTUAL_KEY,
};
use windows::Win32::UI::WindowsAndMessaging::{
    GetSystemMetrics, SM_CXVIRTUALSCREEN, SM_CYVIRTUALSCREEN, SM_XVIRTUALSCREEN,
    SM_YVIRTUALSCREEN,
};

#[derive(Debug, Clone, Copy, Deserialize, PartialEq, Eq)]
#[serde(rename_all = "snake_case")]
pub enum MouseButton {
    Left,
    Middle,
    Right,
}

#[derive(Debug, Clone, Deserialize)]
#[serde(tag = "kind", rename_all = "snake_case")]
pub enum InputEvent {
    /// x/y are normalized 0.0-1.0 against the captured frame.
    MouseMove {
        x: f64,
        y: f64,
    },
    MouseButton {
        button: MouseButton,
        down: bool,
    },
    Wheel {
        /// Positive scrolls up. Browser deltas are typically +/-100.
        delta: i32,
    },
    Key {
        /// DOM-style key name, e.g. "a", "Enter", "Control", "ArrowLeft".
        key: String,
        down: bool,
    },
}

/// Applies one input event. Returns false for events that are ignored (for
/// example an unknown key) so the caller can report them to the viewer.
pub fn apply(event: &InputEvent) -> bool {
    match event {
        InputEvent::MouseMove { x, y } => mouse_move(*x, *y),
        InputEvent::MouseButton { button, down } => mouse_button(*button, *down),
        InputEvent::Wheel { delta } => wheel(*delta),
        InputEvent::Key { key, down } => send_key(key, *down),
    }
}

fn send(inputs: &[INPUT]) -> bool {
    if inputs.is_empty() {
        return false;
    }
    let size = size_of::<INPUT>() as i32;
    let sent = unsafe { SendInput(inputs, size) };
    if sent as usize != inputs.len() {
        debug!(sent, expected = inputs.len(), "SendInput was partially accepted");
        return false;
    }
    true
}

fn mouse_input(dx: i32, dy: i32, data: u32, flags: MOUSE_EVENT_FLAGS) -> INPUT {
    INPUT {
        r#type: INPUT_MOUSE,
        Anonymous: INPUT_0 {
            mi: MOUSEINPUT {
                dx,
                dy,
                mouseData: data,
                dwFlags: flags,
                time: 0,
                dwExtraInfo: 0,
            },
        },
    }
}

fn mouse_move(x: f64, y: f64) -> bool {
    if !(0.0..=1.0).contains(&x) || !(0.0..=1.0).contains(&y) {
        return false;
    }

    let virtual_x = unsafe { GetSystemMetrics(SM_XVIRTUALSCREEN) };
    let virtual_y = unsafe { GetSystemMetrics(SM_YVIRTUALSCREEN) };
    let virtual_width = unsafe { GetSystemMetrics(SM_CXVIRTUALSCREEN) };
    let virtual_height = unsafe { GetSystemMetrics(SM_CYVIRTUALSCREEN) };

    if virtual_width <= 0 || virtual_height <= 0 {
        return false;
    }

    // Absolute coordinates are normalized to the whole virtual desktop. The
    // selected monitor is just a viewport onto it, so multi-monitor setups
    // keep working without extra coordinate translation.
    let screen_x = virtual_x + (x * virtual_width as f64).round() as i32;
    let screen_y = virtual_y + (y * virtual_height as f64).round() as i32;
    let dx = ((screen_x as i64 * 65535) / virtual_width as i64) as i32;
    let dy = ((screen_y as i64 * 65535) / virtual_height as i64) as i32;

    let flags = MOUSEEVENTF_ABSOLUTE | MOUSEEVENTF_VIRTUALDESK | MOUSEEVENTF_MOVE;
    send(&[mouse_input(dx, dy, 0, flags)])
}

fn mouse_button(button: MouseButton, down: bool) -> bool {
    let flags = match (button, down) {
        (MouseButton::Left, true) => MOUSEEVENTF_LEFTDOWN,
        (MouseButton::Left, false) => MOUSEEVENTF_LEFTUP,
        (MouseButton::Right, true) => MOUSEEVENTF_RIGHTDOWN,
        (MouseButton::Right, false) => MOUSEEVENTF_RIGHTUP,
        (MouseButton::Middle, true) => MOUSEEVENTF_MIDDLEDOWN,
        (MouseButton::Middle, false) => MOUSEEVENTF_MIDDLEUP,
    };
    send(&[mouse_input(0, 0, 0, flags)])
}

fn wheel(delta: i32) -> bool {
    // SendInput takes wheel movement in 120-unit "notches".
    let clamped = delta.clamp(-3600, 3600);
    send(&[mouse_input(0, 0, clamped as u32, MOUSEEVENTF_WHEEL)])
}

fn key_input(vk: VIRTUAL_KEY, up: bool) -> INPUT {
    INPUT {
        r#type: INPUT_KEYBOARD,
        Anonymous: INPUT_0 {
            ki: KEYBDINPUT {
                wVk: vk,
                wScan: 0,
                dwFlags: if up { KEYEVENTF_KEYUP } else { KEYBD_EVENT_FLAGS(0) },
                time: 0,
                dwExtraInfo: 0,
            },
        },
    }
}

fn send_key(name: &str, down: bool) -> bool {
    let Some(vk) = virtual_key(name) else {
        debug!(key = name, "ignoring unmapped key");
        return false;
    };
    send(&[key_input(vk, !down)])
}

/// Maps DOM `KeyboardEvent.key` values to Win32 virtual keys. Unmapped keys
/// are ignored rather than guessed - silently injecting the wrong key is
/// worse than leaving it out.
fn virtual_key(name: &str) -> Option<VIRTUAL_KEY> {
    let code = match name {
        " " | "Spacebar" => 0x20,
        "Enter" => 0x0D,
        "Escape" | "Esc" => 0x1B,
        "Backspace" => 0x08,
        "Tab" => 0x09,
        "Delete" => 0x2E,
        "Insert" => 0x2D,
        "Home" => 0x24,
        "End" => 0x23,
        "PageUp" => 0x21,
        "PageDown" => 0x22,
        "ArrowLeft" => 0x25,
        "ArrowUp" => 0x26,
        "ArrowRight" => 0x27,
        "ArrowDown" => 0x28,
        "Shift" => 0x10,
        "Control" => 0x11,
        "Alt" => 0x12,
        "Meta" | "OS" => 0x5B,
        "F1" => 0x70,
        "F2" => 0x71,
        "F3" => 0x72,
        "F4" => 0x73,
        "F5" => 0x74,
        "F6" => 0x75,
        "F7" => 0x76,
        "F8" => 0x77,
        "F9" => 0x78,
        "F10" => 0x79,
        "F11" => 0x7A,
        "F12" => 0x7B,
        // Printable ASCII maps directly to its virtual key.
        single if single.len() == 1 => {
            let ch = single.as_bytes()[0];
            match ch {
                b'a'..=b'z' => ch.to_ascii_uppercase() as u16,
                b'A'..=b'Z' => ch as u16,
                b'0'..=b'9' => ch as u16,
                b'.' => 0xBE,
                b',' => 0xBC,
                b'/' => 0xBF,
                b';' => 0xBA,
                b'\'' => 0xDE,
                b'[' => 0xDB,
                b']' => 0xDD,
                b'\\' => 0xDC,
                b'-' => 0xBD,
                b'=' => 0xBB,
                b'`' => 0xC0,
                _ => return None,
            }
        }
        _ => return None,
    };

    Some(VIRTUAL_KEY(code))
}

#[cfg(test)]
mod tests {
    use super::*;

    #[test]
    fn printable_ascii_maps_to_virtual_keys() {
        assert_eq!(virtual_key("a").map(|k| k.0), Some(b'A' as u16));
        assert_eq!(virtual_key("7").map(|k| k.0), Some(b'7' as u16));
        assert_eq!(virtual_key("Enter").map(|k| k.0), Some(0x0D));
    }

    #[test]
    fn unknown_keys_are_ignored() {
        assert_eq!(virtual_key("Unidentified"), None);
        assert_eq!(virtual_key("😀"), None);
    }

    #[test]
    fn out_of_range_mouse_coordinates_are_rejected() {
        // apply() would call SendInput for valid coordinates; only test the
        // guard path here so the unit test never moves a real cursor.
        assert!(!mouse_move(-0.1, 0.5));
        assert!(!mouse_move(0.5, 1.1));
    }
}
