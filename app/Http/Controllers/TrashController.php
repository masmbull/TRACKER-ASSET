<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\AgentApiToken;
use App\Models\Asset;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/**
 * Two-stage delete (the recycle bin).
 *
 * Nothing here deletes by itself: "Arsipkan" on an asset sets is_active=false
 * and "Revoke" on a device disables its token. This page is where those rows
 * land, so an admin can bring one back or drop it for good. Admin only - a
 * restored asset comes back into the register for everybody.
 */
class TrashController extends Controller
{
    public function index(Request $request): View
    {
        $this->authorize('manage-users');

        $assets = Asset::query()
            ->where('is_active', false)
            ->with(['category', 'status', 'company', 'currentUser', 'location'])
            ->orderByDesc('updated_at')
            ->paginate(20, ['*'], 'assets_page');

        $devices = AgentApiToken::query()
            ->where('is_active', false)
            ->with('telemetry')
            ->orderByDesc('updated_at')
            ->paginate(20, ['*'], 'devices_page');

        return view('trash.index', compact('assets', 'devices'));
    }

    public function restoreAsset(Asset $asset): RedirectResponse
    {
        $this->authorize('manage-users');

        abort_if($asset->is_active, 404);

        $asset->update(['is_active' => true]);

        ActivityLog::create([
            'actor_id' => Auth::id(),
            'action' => 'RESTORE',
            'entity_type' => 'assets',
            'entity_id' => $asset->id,
            'entity_identifier' => $asset->asset_id,
            'source' => 'Recycle Bin',
        ]);

        return back()->with('success', "Asset {$asset->asset_id} restored.");
    }

    public function restoreDevice(AgentApiToken $token): RedirectResponse
    {
        $this->authorize('manage-users');

        abort_if($token->is_active, 404);

        $token->update(['is_active' => true]);

        ActivityLog::create([
            'actor_id' => Auth::id(),
            'action' => 'RESTORE',
            'entity_type' => 'agent_tokens',
            'entity_id' => $token->id,
            'entity_identifier' => $token->name,
            'source' => 'Recycle Bin',
        ]);

        return back()->with('success', "Device {$token->name} restored.");
    }
}
