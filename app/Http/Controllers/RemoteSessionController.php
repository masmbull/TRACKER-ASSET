<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Asset;
use App\Models\RemoteSession;
use App\Models\RemoteSessionEvent;
use App\Policies\RemoteSessionPolicy;
use App\Support\RemoteTools;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class RemoteSessionController extends Controller
{
    /**
     * List remote sessions for an asset or agent token.
     *
     * GET /assets/{asset}/remote-sessions
     * GET /agent-tokens/{token}/remote-sessions
     */
    public function index(Asset $asset = null, Request $request): JsonResponse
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
                    'session_token' => $session->session_token,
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
     * Rotate (invalidate and replace) a session token.
     *
     * POST /remote-sessions/{session}/rotate
     */
    public function rotate(Request $request, RemoteSession $session): JsonResponse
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

    /**
     * Revoke/terminate a remote session.
     *
     * POST /remote-sessions/{session}/revoke
     */
    public function revoke(Request $request, RemoteSession $session): JsonResponse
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

        return response()->json([
            'ok' => true,
            'message' => 'Remote session revoked successfully',
        ]);
    }

    /**
     * Accept a remote session token from the viewer and initiate a WebRTC connection.
     *
     * POST /remote-sessions/{session}/connect
     */
    public function connect(Request $request, RemoteSession $session): JsonResponse
    {
        $this->authorize('view', $session);

        $validated = $request->validate([
            'client_ip' => ['sometimes', 'string'],
            'client_user_agent' => ['sometimes', 'string'],
        ]);

        // Update session with connection info
        if ($validated['client_ip']) {
            $session->ip_address = $validated['client_ip'];
        }
        if ($validated['client_user_agent']) {
            $session->user_agent = $validated['client_user_agent'];
        }
        $session->active = true;
        $session->save();

        // Log the connection attempt
        $session->events()->create([
            'event_type' => 'connection_started',
            'detail' => 'remote viewer initiated connection',
            'metadata' => [
                'client_ip' => $validated['client_ip'] ?? null,
                'client_user_agent' => $validated['client_user_agent'] ?? null,
            ],
        ]);

        return response()->json([
            'ok' => true,
            'data' => [
                'session_token' => $session->session_token,
                'role' => $session->role,
                'expires_at' => $session->expires_at,
            ],
            'message' => 'Session ready for connection',
        ]);
    }
}