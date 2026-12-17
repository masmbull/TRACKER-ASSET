<?php

namespace App\Http\Controllers;

use App\Models\AgentApiToken;
use App\Models\AgentCommand;
use App\Models\Asset;
use App\Models\RemoteSession;
use App\Support\RemoteSessionToken;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class RemoteSessionController extends Controller
{
    /**
     * List remote sessions for an asset or agent token.
     *
     * GET /assets/{asset}/remote-sessions
     * GET /agent-tokens/{token}/remote-sessions
     */
    public function index(?Asset $asset, Request $request): JsonResponse
    {
        $query = RemoteSession::with(['asset', 'agentApiToken']);

        if ($asset) {
            $this->authorize('viewAny', $asset);
            $query->where('asset_id', $asset->id);
        } else {
            $tokenId = $request->query('token_id');
            abort_unless($tokenId, 400, 'token_id query parameter is required when listing by agent token');

            $token = AgentApiToken::findOrFail($tokenId);
            $this->authorize('viewAny', $token);
            $query->where('agent_api_token_id', $token->id);
        }

        // Filter by active/filter
        if ($request->filled('active')) {
            $query->where('active', $request->boolean('active'));
        }

        $sessions = $query->latest('created_at')->get();

        return response()->json([
            'ok' => true,
            'data' => $sessions->map(function ($session) {
                return [
                    'id' => $session->id,
                    'role' => $session->role,
                    'view_only' => $session->view_only,
                    'active' => $session->isActive(),
                    'expires_at' => $session->expires_at,
                    'asset_id' => $session->asset_id,
                    'agent_token_id' => $session->agent_api_token_id,
                    'created_at' => $session->created_at,
                    'event_count' => $session->events->count(),
                ];
            }),
        ]);
    }

    /**
     * HTML list of every session - the /remote-sessions page.
     *
     * Separate from index() on purpose: index() answers JSON for the asset and
     * /api paths and needs an asset id or a token id to scope itself, while
     * this renders the management page for whoever may view sessions at all.
     */
    public function indexPage(): View
    {
        $this->authorize('viewAny', RemoteSession::class);

        // Events are eager-loaded because the list view counts them per row;
        // lazy loading would be one query per session.
        $sessions = RemoteSession::with(['asset', 'agentApiToken', 'events'])
            ->latest()
            ->get();

        return view('agent.remote-sessions.index', ['sessions' => $sessions]);
    }

    /**
     * Show a specific remote session with its events.
     *
     * GET /remote-sessions/{session}
     */
    public function show(RemoteSession $session): JsonResponse
    {
        $this->authorize('view', $session);

        return response()->json([
            'ok' => true,
            'data' => $session->load(['asset', 'agentApiToken', 'events' => function ($q) {
                $q->latest('created_at')->take(50);
            }]),
        ]);
    }

    /**
     * HTML detail page for one session - its audit trail and the rotate and
     * revoke controls. Separate from show(), which answers JSON for /api.
     */
    public function showPage(RemoteSession $session): View
    {
        $this->authorize('view', $session);

        $session->load(['asset.company', 'agentApiToken', 'events']);

        return view('agent.remote-sessions.show', ['session' => $session]);
    }

    /**
     * The WebRTC viewer page.
     *
     * A GET the operator can bookmark and reload: every load asks connect()
     * below for a fresh single-use gateway token, so a reload never reuses a
     * nonce the gateway has already seen.
     */
    public function viewer(RemoteSession $session): View
    {
        $this->authorize('view', $session);

        $session->load('asset');

        return view('agent.remote-sessions.viewer', [
            'session' => $session,
            'asset' => $session->asset,
        ]);
    }

    /**
     * Rotate (invalidate and replace) a session token.
     *
     * POST /remote-sessions/{session}/rotate
     */
    public function rotate(Request $request, RemoteSession $session): JsonResponse|RedirectResponse
    {
        $this->authorize('rotate', $session);

        $validated = $request->validate([
            'role' => ['sometimes', 'string', Rule::in(['viewer', 'controller'])],
        ]);

        // Invalidate old token
        $session->active = false;
        $session->save();

        // Generate new token
        $newToken = bin2hex(random_bytes(32));
        $session->session_token = $newToken;
        $session->role = $validated['role'] ?? 'viewer';
        $session->active = true;
        $session->expires_at = now()->addHours(24);
        $session->save();

        // Log the rotation
        $session->events()->create([
            'event_type' => 'error',
            'detail' => 'session token rotated',
            'metadata' => [
                'by_user' => auth()->id(),
                'new_role' => $session->role,
            ],
        ]);

        // The management page posts a plain form, so answer with a redirect
        // there; JSON callers (fleet dialog, tests) get the payload.
        if ($request->expectsJson()) {
            return response()->json([
                'ok' => true,
                'data' => [
                    'id' => $session->id,
                    'session_token' => $newToken,
                    'role' => $session->role,
                    'expires_at' => $session->expires_at,
                ],
                'message' => 'Session token rotated successfully',
            ]);
        }

        return back()->with('success', 'Token sesi berhasil dirotasi.');
    }

    /**
     * Revoke/terminate a remote session.
     *
     * POST /remote-sessions/{session}/revoke
     */
    public function revoke(Request $request, RemoteSession $session): JsonResponse|RedirectResponse
    {
        $this->authorize('revoke', $session);

        $session->active = false;
        $session->save();

        // Log the revocation
        $session->events()->create([
            'event_type' => 'error',
            'detail' => 'session revoked by administrator',
            'metadata' => [
                'by_user' => auth()->id(),
            ],
        ]);

        if ($request->expectsJson()) {
            return response()->json([
                'ok' => true,
                'message' => 'Remote session revoked successfully',
            ]);
        }

        return back()->with('success', 'Sesi remote dicabut.');
    }

    /**
     * Accept a remote session token from the viewer and initiate a WebRTC connection.
     *
     * POST /remote-sessions/{session}/connect
     */
    public function connect(Request $request, RemoteSession $session): JsonResponse
    {
        $this->authorize('view', $session);

        // A revoked or expired session must not mint another gateway token.
        // The gateway only ever sees the signed token, never this row, so this
        // is the one place the database's own expiry is enforced.
        abort_unless(
            $session->isActive(),
            410,
            'Sesi remote ini sudah kedaluwarsa atau dicabut. Mulai sesi baru dari Live Fleet.'
        );

        // The server records what it observes. This used to trust client-posted
        // `client_ip` / `client_user_agent` fields: spoofable, and - when the
        // caller simply omitted them - an undefined-index error that broke every
        // request which did not send them.
        $session->ip_address = $request->ip();
        $session->user_agent = $request->userAgent();
        $session->active = true;
        $session->save();

        // Log the connection attempt
        $session->events()->create([
            'event_type' => 'connection_started',
            'detail' => 'remote viewer initiated connection',
            'metadata' => [
                'client_ip' => $session->ip_address,
                'client_user_agent' => $session->user_agent,
            ],
        ]);

        // Latest remote_engine command for this session (Gap 2). The viewer
        // polls it so a failed download/launch is not stuck on "waiting".
        $engineCommand = AgentCommand::query()
            ->where('command', 'remote_engine')
            ->where('agent_token_id', $session->agent_api_token_id)
            ->where('payload->remote_session_id', $session->id)
            ->latest('id')
            ->first();

        // The browser opens the gateway WebSocket with this signed token; the
        // gateway verifies it against REMOTE_GATEWAY_SECRET. The row's own
        // session_token stays on the server - nothing in the viewer needs it,
        // so it is not put in the response.
        return response()->json([
            'ok' => true,
            'data' => [
                'viewer_token' => RemoteSessionToken::viewer($session),
                'sid' => $session->uuid,
                'gateway_ws' => self::gatewayWsUrl('viewer'),
                'role' => $session->role,
                'view_only' => $session->view_only,
                'expires_at' => $session->expires_at,
                'engine_command_id' => $engineCommand?->id,
                'engine_command_status' => $engineCommand?->status,
                'engine_command_message' => is_array($engineCommand?->result)
                    ? ($engineCommand->result['message'] ?? null)
                    : null,
                'engine_command_status_url' => $engineCommand
                    ? route('agent.commands.status', $engineCommand)
                    : null,
            ],
            'message' => 'Session ready for connection',
        ]);
    }

    /**
     * Gateway WebSocket URL for one role, e.g. wss://host/ws/viewer?token=...
     *
     * Defaults to this app's own origin because nginx proxies /ws/ straight to
     * the gateway; REMOTE_GATEWAY_WS_URL overrides it when the gateway runs on
     * another host.
     */
    /**
     * Public so Gap 2 can mint the engine WebSocket URL into the agent
     * command without duplicating the nginx-vs-override logic.
     */
    public static function gatewayWsUrl(string $role): string
    {
        $base = rtrim((string) config('services.remote.gateway_ws_url'), '/');

        if ($base === '') {
            $scheme = request()->secure() ? 'wss' : 'ws';
            $base = $scheme.'://'.request()->getHost().'/ws';
        }

        return $base.'/'.$role;
    }
}
