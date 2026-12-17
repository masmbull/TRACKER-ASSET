<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\AgentApiToken;
use App\Models\AgentCommand;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * Fleet sync endpoints (PRD §11).
 *
 * These make the agent and the web UI stay in sync without waiting for the
 * next scheduled heartbeat or long-poll:
 *
 * - POST /agent/sync      — agent pushes a status snapshot on demand.
 * - GET  /agent/health/{token} — web checks whether one device is still alive.
 * - POST /agent/commands/broadcast — web queues one command on many devices at once.
 */
class AgentSyncApiController extends Controller
{
    /** How recently a device must have been seen to count as online. */
    private const HEALTH_ONLINE_SECONDS = 120;

    /**
     * Agent-driven on-demand sync.
     *
     * The agent calls this when it wants the fleet page to see its latest
     * state immediately instead of waiting for the next 60 s heartbeat.
     * The AuthenticateAuditAgent middleware already refreshed last_seen_at and
     * agent_version; here we only mirror whatever telemetry the agent chose to
     * send and return a compact status the agent can act on.
     */
    public function sync(Request $request)
    {
        $tokenId = (int) $request->attributes->get('agent_token_id');
        $token = AgentApiToken::find($tokenId);

        if (! $token) {
            return response()->json(['message' => 'Token not found.'], 404);
        }

        $telemetry = $token->telemetry;
        $fingerprint = $token->fingerprint;

        $outdated = $token->isOutdated();

        // Pending/running operations the page needs to know about right now.
        $operation = AgentCommand::query()
            ->where('agent_token_id', $tokenId)
            ->whereIn('status', ['pending', 'in_progress'])
            ->whereIn('command', ['scan', 'update', 'elevate', 'uninstall', 'script', 'power', 'remote_engine'])
            ->orderByDesc('id')
            ->first();

        return response()->json([
            'ok' => true,
            'token_id' => $token->id,
            'device_id' => $token->device_id,
            'name' => $token->name,
            'agent_version' => $token->agent_version,
            'is_outdated' => $outdated,
            'is_usable' => $token->isUsable(),
            'last_seen_at' => $token->last_seen_at?->toIso8601String(),
            'telemetry' => [
                'reported_at' => $telemetry?->reported_at?->toIso8601String(),
                'ip_address' => $telemetry?->ip_address,
                'hostname' => $telemetry?->hostname,
                'os' => $telemetry?->os,
                'battery_percent' => $telemetry?->battery_percent,
                'disk_free_percent' => $telemetry?->disk_free_percent,
                'agent_mode' => $telemetry?->payload['agent_mode'] ?? null,
            ],
            'fingerprint' => [
                'collected_at' => $fingerprint?->collected_at?->toIso8601String(),
                'rdp_enabled' => $fingerprint?->rdp_enabled,
                'antivirus_enabled' => $fingerprint?->antivirus_enabled,
                'firewall_enabled' => $fingerprint?->firewall_enabled,
            ],
            'operation' => $operation ? [
                'id' => $operation->id,
                'command' => $operation->command,
                'status' => $operation->status,
                'progress' => $operation->progress,
                'stage' => $operation->stage,
                'stalled' => $operation->isStalled(),
            ] : null,
        ]);
    }

    /**
     * Per-device health check for the web UI.
     *
     * $token may be the numeric token id or the plaintext Bearer token. The
     * web UI calls this to answer "is this device still alive?" without
     * waiting for the next heartbeat window.
     */
    public function health(Request $request, string $token)
    {
        $model = AgentApiToken::find($token);

        // Not a numeric id: try matching the plaintext token (SHA-256 hash).
        if (! $model && ctype_digit($token) === false) {
            $model = AgentApiToken::where('token_hash', hash('sha256', $token))->first();
        }

        if (! $model) {
            return response()->json(['message' => 'Device not found.'], 404);
        }

        $telemetry = $model->telemetry;
        $now = Carbon::now();
        $online = $model->isUsable()
            && (
                ($telemetry && $telemetry->reported_at && $telemetry->reported_at->gt($now->subSeconds(self::HEALTH_ONLINE_SECONDS)))
                || ($model->last_seen_at && $model->last_seen_at->gt($now->subSeconds(self::HEALTH_ONLINE_SECONDS)))
            );

        return response()->json([
            'token_id' => $model->id,
            'device_id' => $model->device_id,
            'name' => $model->name,
            'is_active' => $model->is_active,
            'is_usable' => $model->isUsable(),
            'online' => (bool) $online,
            'agent_version' => $model->agent_version,
            'is_outdated' => $model->isOutdated(),
            'last_seen_at' => $model->last_seen_at?->toIso8601String(),
            'last_reported_at' => $telemetry?->reported_at?->toIso8601String(),
            'ip_address' => $telemetry?->ip_address,
            'hostname' => $telemetry?->hostname,
        ]);
    }

    /**
     * Queue one command on many devices at once.
     *
     * Called from the web UI (session auth), not the agent. Accepts a list of
     * device ids or token ids plus the command name and optional payload. One
     * AgentCommand row is created per target so each device can ack
     * independently and the fleet page can show per-device progress.
     */
    public function broadcast(Request $request)
    {
        $validated = $request->validate([
            'command' => ['required', 'string', 'in:scan,update,elevate,uninstall,script,power,remote_engine'],
            'targets' => ['required', 'array', 'min:1'],
            'targets.*' => ['required', 'string'],
            'payload' => ['nullable', 'array'],
        ]);

        $command = $validated['command'];
        $payload = $validated['payload'] ?? [];

        // Resolve each target (device_id or token id) to an AgentApiToken.
        $targetIds = collect($validated['targets'])
            ->map(fn ($target) => AgentApiToken::where('device_id', $target)
                ->orWhere('id', $target)
                ->where('is_active', true)
                ->first()?->id)
            ->filter()
            ->unique()
            ->values()
            ->all();

        if ($targetIds === []) {
            return response()->json([
                'message' => 'No active devices matched the given targets.',
            ], 422);
        }

        $created = [];
        foreach ($targetIds as $tokenId) {
            $row = AgentCommand::create([
                'agent_token_id' => $tokenId,
                'command' => $command,
                'payload' => $payload,
                'status' => 'pending',
            ]);
            $created[] = [
                'id' => $row->id,
                'agent_token_id' => $tokenId,
                'command' => $row->command,
                'status' => $row->status,
            ];
        }

        // Activity trail so an operator can see who queued what on which fleet.
        ActivityLog::create([
            'actor_id' => $request->user()?->id,
            'action' => strtoupper($command).'_BROADCAST',
            'entity_type' => 'agent_commands',
            'entity_id' => null,
            'entity_identifier' => 'broadcast_'.strtoupper($command),
            'new_value' => json_encode([
                'command' => $command,
                'target_count' => count($created),
                'targets' => $targetIds,
                'payload' => $payload,
            ]),
            'source' => 'Web UI',
        ]);

        return response()->json([
            'ok' => true,
            'command' => $command,
            'queued' => count($created),
            'commands' => $created,
        ], 201);
    }
}
