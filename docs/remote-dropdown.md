# Remote dropdown (RustDesk → UltraViewer → MeshCentral → Rust Remote)

The **Remote** action in Live Fleet is a dropdown, not a single button. The order is
fixed: RustDesk, UltraViewer, MeshCentral, Rust Remote. RDP is no longer offered as a remote
connection path — there is no `.rdp` download route, and the fleet UI has no RDP
entry. The `rdp_enabled` fingerprint finding and the explicit Enable/Disable
Remote Desktop *scripts* remain: those are security-posture tools, not ways to
open a session.

## How availability is decided

Each option carries a state derived from what the device already reported. Nothing
is installed or configured on the target from the web app.

| State | Meaning |
|---|---|
| `ready` | The device reported the tool (inventory name, reported ID, or `remote_tools` list). |
| `unknown` | No inventory reached this server yet — older agents look like this. |
| `missing` | An inventory exists and does not contain the tool. |
| `unconfigured` | MeshCentral is present but this server has no console URL. |

Signals read from `AgentTelemetry.payload`:

- `remote_tools` — array or comma/space list of keys (`rustdesk`, `ultraviewer`, `meshcentral`).
- `rustdesk_id`, `ultraviewer_id`, `meshcentral_node_id` — reported identifiers.
- `<tool>_installed` — boolean shortcut an agent can report.

And from the deep-inventory `AgentFingerprint.payload['software']` (or the
`AgentSoftware` rows it produces): any DisplayName containing `RustDesk`,
`UltraViewer`/`DucFabulous`, or `MeshCentral`/`Mesh Commander`/`Mesh Agent`.

Agent **1.7.56** also reports `remote_tools` and `rustdesk_id` in its heartbeat:
the first is a comma list of tools found at standard install paths or running as
processes; the second is read from the device's own `RustDesk2.toml`. The agent
never launches a client or sends a relay key/password to discover this. Devices
on older builds still work through the software inventory above.

`app/Support/RemoteTools.php` is the single source of truth for the order, the
labels, detection and URL building.

## What each option does

- **RustDesk** — opens `rustdesk://<id>` when the device reported an ID. RustDesk's
  own installed protocol handler starts the session. No credentials, no setup
  script and no server key are shipped from this app: the old public RustDesk
  setup script was removed deliberately because it exposed a server key.
- **UltraViewer** — the original flow: queue a read-only PowerShell script that
  reads the live ID/password, then show them in the result dialog with a signed
  `tracker-remote:` URL, a `.bat` launcher and the one-time `.reg` browser setup.
- **MeshCentral** — opens `MESHCENTRAL_URL` with `viewmode=11`, plus
  `gotonode=<node id>` when the device reported one. The node-id form has been
  supported since MeshCentral v0.6.20. Without a node id the console opens and
  the operator picks the device.
- **Rust Remote** — creates a `RemoteSession`, opens the browser WebRTC viewer,
  and queues a `remote_engine` inbox command. Requires a published engine on
  **Agent → Releases → Upload Engine** (or `php artisan remote:publish-engine`).
  Agent **1.7.61+** (recommend **1.7.62**) downloads that build (SHA-256 verified)
  into `%LocalAppData%\TRACKER\` and starts it in the interactive user session
  with a short-lived engine token; the long-lived `REMOTE_GATEWAY_SECRET` never
  leaves the server. Without a published engine, or on agents older than 1.7.61,
  Remote answers `422` instead of opening a viewer that waits forever.
  Availability is `ready` when telemetry lists `rust_remote` (sidecar present),
  otherwise `unknown`. The viewer polls the `remote_engine` command so a failed
  download/launch surfaces instead of stalling on “Menunggu perangkat…”.

## Setup

Set the console address in `.env` (non-secret, a browser URL only):

```dotenv
MESHCENTRAL_URL=https://mesh.example.com/meshcentral
```

RustDesk and UltraViewer need no server setting. UltraViewer's browser shortcut
still needs the one-time **Setup sekali** download on the *operator's* machine.

## API shape

`POST /agent/{token}/remote` and `POST /assets/{asset}/remote` accept an optional
`tool` field. Omitting it keeps the historic UltraViewer default.

- A queued tool answers `{ ok, remote_tool, message, command_ids: [...] }` and the
  dialog watches the command.
- A URL tool answers `{ ok, remote_tool, remote_url, message }` with no command;
  the browser opens the URL immediately and the dialog shows a clickable fallback.
- An unavailable tool answers `422 { ok: false, message }` with an Indonesian,
  actionable explanation.

`GET /agent/commands/{command}/status` now also returns `remote_tool`, so the
result dialog names the tool the operator actually chose.
