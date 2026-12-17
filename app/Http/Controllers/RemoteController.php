<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\AgentApiToken;
use App\Models\AgentCommand;
use App\Models\AgentRelease;
use App\Models\Asset;
use App\Models\RemoteEngineRelease;
use App\Models\RemoteSession;
use App\Support\RemoteSessionToken;
use App\Support\RemoteTools;
use App\Support\ScriptPresets;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * On-demand remote access, one tool at a time.
 *
 * The dropdown offers RustDesk, UltraViewer, MeshCentral and Rust Remote in
 * that order. Availability is read from the device's own telemetry and
 * inventory; nothing is installed from here. RustDesk and MeshCentral only need
 * a URL handed to the browser. UltraViewer still needs a read-only script on
 * the agent because its password changes every time the client starts and
 * cannot be stored. Rust Remote needs neither: it creates a RemoteSession and
 * returns the viewer page, where the browser does the WebRTC work.
 *
 * Live Fleet queues by agent token (a device may not be on the asset register
 * yet); the asset route queues by asset. Both paths end in the same decision
 * and the same progress dialog.
 */
class RemoteController extends Controller
{
    public function remote(Asset $asset, Request $request): JsonResponse
    {
        $this->authorize('audit', $asset);

        $tool = $this->validatedTool($request);

        $token = AgentApiToken::query()
            ->with('telemetry', 'fingerprint')
            ->whereHas('telemetry', fn ($q) => $q->where('asset_id', $asset->id))
            ->where('is_active', true)
            ->orderByDesc('last_used_at')
            ->first();

        if (! $token) {
            return response()->json([
                'ok' => false,
                'message' => 'No active agent is linked to this asset. Run an agent scan first, or open Live Fleet to enrol the device.',
            ], 422);
        }

        return $this->dispatch(
            $token,
            $tool,
            $asset,
            'assets',
            $asset->id,
            $asset->asset_id,
            'Remote',
            $request,
        );
    }

    /** Live Fleet row action. The device does not need an asset record. */
    public function remoteToken(AgentApiToken $token, Request $request): JsonResponse
    {
        Gate::authorize('manage-agents');

        abort_unless($token->isUsable(), 422, 'This agent is not active.');

        $token->loadMissing('telemetry', 'fingerprint');

        return $this->dispatch(
            $token,
            $this->validatedTool($request),
            null,
            'agent_tokens',
            $token->id,
            $token->name,
            'Live Fleet',
            $request,
        );
    }

    private function validatedTool(Request $request): string
    {
        $validated = $request->validate([
            'tool' => ['sometimes', 'string', Rule::in(RemoteTools::keys())],
        ]);

        return RemoteTools::normalize($validated['tool'] ?? null);
    }

    /**
     * One decision for both entry points: either a URL the browser can open now,
     * or a queued credential read the dialog will watch until it settles.
     *
     * `$request` is only read by the Rust Remote branch - the other three tools
     * never take input beyond the tool name.
     */
    private function dispatch(
        AgentApiToken $token,
        string $tool,
        ?Asset $asset,
        string $entityType,
        int|string $entityId,
        string $identifier,
        string $source,
        Request $request,
    ): JsonResponse {
        $plan = $this->plan($tool, RemoteTools::availability($token->telemetry, $token->fingerprint));

        if (isset($plan['error'])) {
            return response()->json(['ok' => false, 'message' => $plan['error']], 422);
        }

        ActivityLog::create([
            'actor_id' => auth()->id(),
            'action' => 'REMOTE',
            'entity_type' => $entityType,
            'entity_id' => $entityId,
            'entity_identifier' => $identifier,
            'source' => $source,
        ]);

        if (isset($plan['session'])) {
            return $this->startRustRemoteSession($token, $asset, $request);
        }

        if (isset($plan['url'])) {
            return response()->json([
                'ok' => true,
                'remote_tool' => $tool,
                'remote_url' => $plan['url'],
                'message' => $plan['message'],
            ]);
        }

        return $this->queued($this->queueCredentialRead($token, $asset), $tool, $plan['message']);
    }

    /** @param array<string, array{state: string, label: string, id: ?string, hint: string}> $availability */
    private function plan(string $tool, array $availability): array
    {
        $label = $availability[$tool]['label'] ?? RemoteTools::DEFINITIONS[$tool]['label'];
        $state = $availability[$tool]['state'] ?? 'unknown';

        if ($state === 'missing') {
            return ['error' => "{$label} tidak terdeteksi di perangkat ini. Pasang atau aktifkan {$label} di laptop target, lalu ulangi Remote."];
        }

        if ($tool === RemoteTools::MESHCENTRAL && blank(config('services.remote.meshcentral_url'))) {
            return ['error' => 'Server MeshCentral belum dikonfigurasi. Set MESHCENTRAL_URL di aplikasi, lalu ulangi Remote.'];
        }

        if ($tool === RemoteTools::RUSTDESK) {
            $id = $availability[$tool]['id'] ?? null;

            if (! $id) {
                return ['error' => 'RustDesk terdeteksi, tetapi ID belum dilaporkan agent. Tunggu scan terbaru, lalu ulangi Remote.'];
            }

            return [
                'url' => RemoteTools::rustDeskUrl($id),
                'message' => "Membuka RustDesk untuk perangkat {$id}.",
            ];
        }

        if ($tool === RemoteTools::MESHCENTRAL) {
            $url = RemoteTools::meshCentralUrl($availability[$tool]['id'] ?? null);

            if (! $url) {
                return ['error' => 'URL MeshCentral tidak valid. Periksa MESHCENTRAL_URL di aplikasi.'];
            }

            return [
                'url' => $url,
                'message' => 'Membuka perangkat ini di MeshCentral.',
            ];
        }

        // Rust Remote is the one tool that needs no script and no installed
        // client: dispatch() mints a session row and hands back the viewer
        // page, which does the WebRTC work in the browser. Without the shared
        // secret nothing can be signed, so say that now rather than failing
        // later on the viewer page.
        if ($tool === RemoteTools::RUST_REMOTE) {
            if (blank(config('services.remote.gateway_secret'))) {
                return ['error' => 'REMOTE_GATEWAY_SECRET belum dikonfigurasi di aplikasi. Setel dulu, lalu ulangi Remote.'];
            }

            return ['session' => true, 'message' => 'Menyiapkan sesi Rust Remote untuk perangkat ini.'];
        }

        return ['message' => 'Meminta kredensial UltraViewer terbaru dari agent.'];
    }

    /**
     * Rust Remote: create the session the viewer page attaches to, and queue
     * the agent command that starts the Windows engine on the device (Gap 2).
     *
     * The JSON response deliberately omits `command_ids`: the fleet dialog
     * opens `remote_url` only when no command is being watched, and the viewer
     * must open immediately while the engine catches up on the gateway. The
     * queued command is audited on the agent_commands row instead.
     *
     * `view_only` defaults to true, matching the column default: a session
     * starts read-only and only takes control of the machine when the operator
     * explicitly asks for it.
     */
    private function startRustRemoteSession(AgentApiToken $token, ?Asset $asset, Request $request): JsonResponse
    {
        $this->authorize('create', RemoteSession::class);

        $validated = $request->validate([
            'view_only' => ['sometimes', 'boolean'],
            'role' => ['sometimes', 'string', Rule::in(['viewer', 'controller'])],
        ]);

        // Every signed token carries a device identity: the agent registration
        // number, falling back to the asset code. With neither, connect() would
        // throw while the viewer page asks for its token - refuse here with a
        // reason instead of a 500 over there.
        if (blank($token->device_id) && blank($asset?->asset_id)) {
            return response()->json([
                'ok' => false,
                'message' => 'Agent ini belum melaporkan device ID dan perangkat ini belum punya kode aset. Tunggu scan terbaru, lalu ulangi Remote.',
            ], 422);
        }

        $viewOnly = (bool) ($validated['view_only'] ?? true);

        $session = RemoteSession::create([
            'asset_id' => $asset?->id,
            'agent_api_token_id' => $token->id,
            'session_token' => bin2hex(random_bytes(32)),
            'role' => $validated['role'] ?? ($viewOnly ? 'viewer' : 'controller'),
            'view_only' => $viewOnly,
            'active' => true,
            'expires_at' => now()->addHours(24),
        ]);

        $session->loadMissing('agentApiToken', 'asset');

        // Centrally managed sidecar: agents download this when missing/outdated.
        // Without a published engine the viewer would wait forever — refuse now.
        $engine = RemoteEngineRelease::current();
        if ($engine === null || ! $engine->hasBinary()) {
            $session->update(['active' => false]);

            return response()->json([
                'ok' => false,
                'message' => 'Rust Remote engine belum dipublish di server. Upload tracker-remote-engine.exe di Agent → Releases, lalu ulangi Remote.',
            ], 422);
        }

        // Agents before 1.7.61 cannot download/verify the central engine — the
        // viewer would open and wait forever. Refuse with a clear update path.
        $agentVersion = AgentRelease::normalize((string) ($token->agent_version ?? ''));
        if ($agentVersion !== '0' && version_compare($agentVersion, '1.7.61', '<')) {
            $session->update(['active' => false]);

            return response()->json([
                'ok' => false,
                'message' => "Agent di perangkat masih {$token->agent_version}. Rust Remote butuh 1.7.61+ (disarankan 1.7.62). Update agent dari Live Fleet, lalu ulangi Remote.",
            ], 422);
        }

        // Short-lived capability for the engine only. The long-lived HMAC secret
        // never leaves the server; the agent just forwards this token to the
        // sidecar and the gateway verifies it on connect.
        AgentCommand::create([
            'agent_token_id' => $token->id,
            'command' => 'remote_engine',
            'status' => 'pending',
            'payload' => [
                'session' => $session->uuid,
                'token' => RemoteSessionToken::engine($session, RemoteSessionToken::ENGINE_TTL_SECONDS),
                'gateway' => RemoteSessionController::gatewayWsUrl('engine'),
                'device' => (string) ($token->device_id ?: $asset?->asset_id),
                'view_only' => $session->view_only,
                'remote_session_id' => $session->id,
                'remote_tool' => RemoteTools::RUST_REMOTE,
                'engine_url' => $engine->downloadUrl(),
                'engine_sha256' => $engine->sha256,
                'engine_version' => $engine->version,
            ],
        ]);

        // The viewer polls this command via connect() → engine_command_id so a
        // failed download/launch surfaces instead of "Menunggu perangkat…" forever.
        // command_ids stay omitted so the fleet dialog still opens the viewer.

        return response()->json([
            'ok' => true,
            'remote_tool' => RemoteTools::RUST_REMOTE,
            'remote_url' => route('remote-sessions.viewer', $session),
            'message' => 'Membuka pemirsa Rust Remote. Engine di perangkat sedang dijalankan.',
        ]);
    }

    private function queueCredentialRead(AgentApiToken $token, ?Asset $asset): AgentCommand
    {
        return AgentCommand::create([
            'agent_token_id' => $token->id,
            'command' => 'script',
            'status' => 'pending',
            'payload' => [
                'script_name' => 'tracker-ultraviewer-read.ps1',
                'script_type' => 'powershell',
                'script_body' => ScriptPresets::READ_ULTRAVIEWER_CREDENTIALS,
                'sha256' => hash('sha256', ScriptPresets::READ_ULTRAVIEWER_CREDENTIALS),
                'run_as' => 'current-user',
                'working_directory' => 'C:\\Temp\\Scripts',
                'timeout_seconds' => 60,
                'created_by' => auth()->user()?->name ?? 'system',
                'asset_id' => $asset?->id,
                'purpose' => 'Read the current UltraViewer ID and password for a remote session.',
                'remote_tool' => RemoteTools::ULTRAVIEWER,
            ],
        ]);
    }

    private function queued(AgentCommand $command, string $tool, string $message): JsonResponse
    {
        return response()->json([
            'ok' => true,
            'remote_tool' => $tool,
            'message' => $message,
            'command_ids' => [$command->id],
        ]);
    }

    /** Download a silent launcher for the credentials the agent just reported. */
    public function launcher(AgentCommand $command): Response
    {
        $this->authorizeLauncher($command);

        abort_unless(
            ($command->payload['remote_tool'] ?? RemoteTools::ULTRAVIEWER) === RemoteTools::ULTRAVIEWER,
            404,
            'This remote tool does not use a launcher file.'
        );

        $credentials = self::credentials($command);

        abort_unless($credentials !== null, 404, 'No UltraViewer credentials were returned by this command.');

        $id = self::safeArgument($credentials['id']);
        $password = self::safeArgument($credentials['password']);

        $bat = "@echo off\r\n"
            ."rem UltraViewer one-click launcher generated by TRACKER-ASSET\r\n"
            ."set \"UV=C:\\Program Files (x86)\\UltraViewer\\UltraViewer_Desktop.exe\"\r\n"
            ."if not exist \"%UV%\" set \"UV=C:\\Program Files\\UltraViewer\\UltraViewer_Desktop.exe\"\r\n"
            ."if not exist \"%UV%\" (\r\n"
            ."  echo UltraViewer_Desktop.exe was not found. Check the install path.\r\n"
            ."  exit /b 1\r\n"
            .")\r\n"
            ."start \"\" \"%UV%\" -i:$id -p:$password\r\n"
            ."exit /b 0\r\n";

        return response($bat, 200)
            ->header('Content-Type', 'application/bat')
            ->header('Content-Disposition', 'attachment; filename="tracker-remote-'.$command->id.'.bat"')
            ->header('Cache-Control', 'no-store');
    }

    /**
     * One-time setup for the operator's own browser machine.
     *
     * A web page cannot start a local .exe by itself. Registering a private
     * URL protocol lets the browser hand a signed, one-use connection URL to a
     * tiny PowerShell handler, which starts UltraViewer with -i/-p. RustDesk
     * registers its own `rustdesk://` handler when installed, and MeshCentral
     * opens in the browser, so neither needs anything from this .reg file.
     */
    public function protocol(): Response
    {
        Gate::authorize('manage-agents');

        $secret = (string) config('app.key');
        $psSecret = str_replace("'", "''", $secret);

        $script = implode("\r\n", [
            'param([string]$Url)',
            '$ErrorActionPreference = "Stop"',
            'try {',
            '  $payload = $Url.Substring($Url.IndexOf(":") + 1).Trim("/")',
            '  $parts = $payload.Split(".")',
            '  if ($parts.Length -ne 2) { exit 1 }',
            '  $hmac = New-Object System.Security.Cryptography.HMACSHA256',
            '  $hmac.Key = [System.Text.Encoding]::UTF8.GetBytes(\''.$psSecret.'\')',
            '  $expected = [Convert]::ToBase64String($hmac.ComputeHash([System.Text.Encoding]::UTF8.GetBytes($parts[0])))',
            '  if ($expected -ne $parts[1]) { exit 1 }',
            '  $json = [System.Text.Encoding]::UTF8.GetString([Convert]::FromBase64String($parts[0]))',
            '  $creds = $json | ConvertFrom-Json',
            '  $uv = Join-Path ${env:ProgramFiles(x86)} "UltraViewer\\UltraViewer_Desktop.exe"',
            '  if (-not (Test-Path $uv)) { $uv = Join-Path $env:ProgramFiles "UltraViewer\\UltraViewer_Desktop.exe" }',
            '  if (Test-Path $uv) { Start-Process -FilePath $uv -ArgumentList @("-i:$($creds.id)", "-p:$($creds.password)") }',
            '} catch { exit 1 }',
        ]);

        $encoded = base64_encode(mb_convert_encoding($script, 'UTF-16LE', 'UTF-8'));
        $command = 'powershell.exe -NoProfile -WindowStyle Hidden -ExecutionPolicy Bypass -EncodedCommand '.$encoded;

        $reg = "Windows Registry Editor Version 5.00\r\n\r\n"
            ."[HKEY_CURRENT_USER\\Software\\Classes\\tracker-remote]\r\n"
            ."@=\"URL:TRACKER Remote\"\r\n"
            ."\"URL Protocol\"=\"\"\r\n\r\n"
            ."[HKEY_CURRENT_USER\\Software\\Classes\\tracker-remote\\shell\\open\\command]\r\n"
            .'@="'.$command."\"\r\n";

        return response($reg, 200)
            ->header('Content-Type', 'application/regedit')
            ->header('Content-Disposition', 'attachment; filename="tracker-remote-setup.reg"')
            ->header('Cache-Control', 'no-store');
    }

    /** Signed URL handed to the browser's registered UltraViewer handler. */
    public static function urlFor(array $credentials): string
    {
        $encoded = base64_encode(json_encode([
            'id' => $credentials['id'],
            'password' => $credentials['password'],
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?: '{}');

        $signature = base64_encode(hash_hmac('sha256', $encoded, (string) config('app.key'), true));

        return 'tracker-remote:'.$encoded.'.'.$signature;
    }

    /** @return array{id: string, password: string}|null */
    public static function credentials(AgentCommand $command): ?array
    {
        $id = null;
        $password = null;

        foreach (preg_split('/\R/u', (string) ($command->result['stdout'] ?? '')) ?: [] as $line) {
            if (preg_match('/^UV_ID=(.+)$/', trim($line), $m)) {
                $id = trim($m[1]);
            } elseif (preg_match('/^UV_PASS=(.+)$/', trim($line), $m)) {
                $password = trim($m[1]);
            }
        }

        if (! $id || $id === '—' || ! $password || $password === '—') {
            return null;
        }

        return ['id' => $id, 'password' => $password];
    }

    /**
     * Why a remote command finished without credentials.
     *
     * The probe prints UV_ID=/UV_PASS= with empty values when UltraViewer is not
     * running, and older agents do not capture stdout at all. Both still ack
     * "done", so the dialog needs a reason instead of "Action complete".
     */
    public static function diagnose(AgentCommand $command): string
    {
        $stdout = (string) ($command->result['stdout'] ?? '');

        if ($stdout === '') {
            return 'Agent belum mengirim hasil pembacaan UltraViewer. Perbarui agent ke versi terbaru dari Live Fleet, lalu ulangi Remote.';
        }

        if (preg_match('/^UV_FOUND=(\d+)/m', $stdout, $m) && (int) $m[1] === 0) {
            return 'UltraViewer tidak sedang berjalan di laptop ini. Buka UltraViewer di laptop target, lalu klik Remote lagi.';
        }

        if (! str_contains($stdout, 'UV_ID=')) {
            return 'Agent belum mengirim hasil pembacaan UltraViewer. Perbarui agent ke versi terbaru, lalu ulangi Remote.';
        }

        return 'UltraViewer berjalan, tetapi ID/password belum berhasil dibaca. Restart UltraViewer di laptop target lalu ulangi Remote.';
    }

    private function authorizeLauncher(AgentCommand $command): void
    {
        $assetId = $command->payload['asset_id'] ?? null;

        if ($assetId) {
            $this->authorize('audit', Asset::findOrFail((int) $assetId));

            return;
        }

        Gate::authorize('manage-agents');
    }

    private static function safeArgument(string $value): string
    {
        // The value is embedded in a .bat command line: strip anything that
        // could break out of the argument (OWASP injection hygiene).
        return preg_replace('/[^A-Za-z0-9._@-]/', '', $value) ?: '';
    }
}
