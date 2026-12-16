<?php

use App\Http\Controllers\Api\AgentCommandApiController;
use App\Http\Controllers\Api\AgentFingerprintController;
use App\Http\Controllers\Api\AgentRegistrationController;
use App\Http\Controllers\Api\AgentSyncApiController;
use App\Http\Controllers\Api\AuditApiController;
use App\Http\Controllers\Api\InternalScriptCommandController;
use App\Http\Controllers\RemoteSessionController;
use App\Http\Middleware\AuthenticateAuditAgent;
use Illuminate\Support\Facades\Route;

/*
|---------------------------------------------------------------------------
| Audit Agent API (PRD section 11)
|---------------------------------------------------------------------------
|
| Resident daemon polls GET /api/agent/inbox every N seconds, acks commands.
| Browser audit POST /api/audits (one-shot collector).
| All endpoints use Bearer tokens issued via /agent page.
*/

// Public endpoints (no auth required)
Route::get('/health', fn () => response()->json(['status' => 'ok']));
Route::get('/agent/register/options', [AgentRegistrationController::class, 'options']);
Route::post('/agent/register', [AgentRegistrationController::class, 'register']);

Route::middleware(AuthenticateAuditAgent::class)->group(function () {
    Route::post('/audits', [AuditApiController::class, 'submit']);
    Route::post('/agent/bootstrap-asset', [AgentRegistrationController::class, 'bootstrapAsset']);

    // Telemetry heartbeat: the daemon pings this on its own schedule so Live
    // Fleet reflects reality without anyone pressing "Scan Now".
    Route::post('/agent/heartbeat', [AuditApiController::class, 'heartbeat']);

    // Deep inventory (software, security posture, licensing). Separate from the
    // heartbeat on purpose: this is a registry + WMI walk costing seconds, so
    // the agent posts it at install and then daily, never every minute.
    Route::post('/agent/fingerprint', [AgentFingerprintController::class, 'store']);

    Route::get('/agent/inbox', [AgentCommandApiController::class, 'inbox']);
    Route::post('/agent/commands/{command}/ack', [AgentCommandApiController::class, 'ack']);

    // Progress for long-running work. The agent owns the stage vocabulary, so
    // these take a free-text sentence rather than a server-side enum.
    Route::post('/agent/commands/{command}/progress', [AgentCommandApiController::class, 'progress']);
    Route::post('/agent/install-progress', [AgentCommandApiController::class, 'installProgress']);

    // Fleet sync endpoints: manual status push (agent-authenticated).
    Route::post('/agent/sync', [AgentSyncApiController::class, 'sync']);

    // Remote session management API
    Route::get('/remote-sessions', [RemoteSessionController::class, 'index']);
    Route::get('/remote-sessions/{session}', [RemoteSessionController::class, 'show']);
    Route::post('/remote-sessions/{session}/rotate', [RemoteSessionController::class, 'rotate']);
    Route::post('/remote-sessions/{session}/revoke', [RemoteSessionController::class, 'revoke']);
    Route::post('/remote-sessions/{session}/connect', [RemoteSessionController::class, 'connect']);
});

// Fleet sync endpoints called from the web UI (session auth, not agent Bearer token).
Route::middleware('auth')->group(function () {
    Route::get('/agent/health/{token}', [AgentSyncApiController::class, 'health']);
    Route::post('/agent/commands/broadcast', [AgentSyncApiController::class, 'broadcast']);
});

// Internal API for script dispatch (uses services.internal.script_token)
Route::post('/internal/agent/commands/script', [InternalScriptCommandController::class, 'dispatch']);
