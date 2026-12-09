<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\AgentApiToken;
use App\Models\AgentCommand;
use App\Models\Asset;
use App\Models\AssetAudit;
use App\Models\AssetRepair;
use App\Models\AssetTransfer;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    public function index()
    {
        $statusCounts = Asset::query()
            ->join('asset_statuses', 'asset_statuses.id', '=', 'assets.asset_status_id')
            ->select('asset_statuses.name as status_name', DB::raw('count(*) as total'))
            ->groupBy('asset_statuses.name')
            ->pluck('total', 'status_name');

        $totalAssets = Asset::count();
        $activeAssets = (int) ($statusCounts['Active'] ?? 0);
        $availableAssets = (int) ($statusCounts['Available'] ?? 0);
        $assignedAssets = (int) ($statusCounts['Assigned'] ?? 0);
        $repairAssets = (int) ($statusCounts['Repair'] ?? 0);
        $retiredAssets = (int) ($statusCounts['Retired'] ?? 0);
        $disposedAssets = (int) ($statusCounts['Disposed'] ?? 0);

        $openRepairs = AssetRepair::whereIn('status', ['open', 'in_progress'])->count();
        $totalRepairs = AssetRepair::count();

        $recentTransfers = AssetTransfer::with(['fromUser', 'toUser'])
            ->orderByDesc('transfer_date')
            ->limit(5)
            ->get();

        $assetsByCategory = $this->groupCount('asset_categories', 'category_id');
        $assetsByLocation = $this->groupCount('locations', 'location_id');
        $assetsByCompany = $this->groupCount('companies', 'company_id');

        $warnings = $this->warnings();

        $fleet = $this->fleetStatus();

        $recentActivity = ActivityLog::with('actor')
            ->orderByDesc('created_at')
            ->limit(10)
            ->get();

        return view('dashboard.index', compact(
            'totalAssets', 'activeAssets', 'availableAssets', 'assignedAssets', 'repairAssets',
            'retiredAssets', 'disposedAssets',
            'openRepairs', 'totalRepairs', 'recentTransfers',
            'assetsByCategory', 'assetsByLocation', 'assetsByCompany', 'statusCounts',
            'warnings', 'fleet', 'recentActivity'
        ));
    }

    /**
     * Agent fleet health (PRD §11): how many resident agents are reporting.
     *
     * @return array{online:int, stale:int, offline:int, pending_commands:int, recent_audits:int}
     */
    private function fleetStatus(): array
    {
        // Counted in the database instead of loading every token and looping
        // over it in PHP: this runs on every dashboard visit, and the fleet can
        // be hundreds of rows. A token that has never reported stays offline.
        $cutoff = now()->subMinutes(5);

        $counts = AgentApiToken::query()
            ->where('is_active', true)
            ->selectRaw(
                'count(*) as total,
                 coalesce(sum(case when last_used_at > ? then 1 else 0 end), 0) as online,
                 coalesce(sum(case when last_used_at is not null and last_used_at <= ? then 1 else 0 end), 0) as stale',
                [$cutoff, $cutoff]
            )
            ->first();

        $online = (int) $counts->online;
        $stale = (int) $counts->stale;

        return [
            'online' => $online,
            'stale' => $stale,
            'offline' => (int) $counts->total - $online - $stale,
            'pending_commands' => AgentCommand::where('status', 'pending')->count(),
            'recent_audits' => ActivityLog::where('source', 'Audit Agent')
                ->where('created_at', '>=', now()->subDay())
                ->count(),
        ];
    }

    /**
     * Count assets grouped by a related lookup table (PRD §21 charts).
     */
    private function groupCount(string $lookupTable, string $foreignKey)
    {
        return Asset::query()
            ->join($lookupTable, "{$lookupTable}.id", '=', "assets.{$foreignKey}")
            ->select("{$lookupTable}.name as name", DB::raw('count(*) as total'))
            ->groupBy("{$lookupTable}.name")
            ->orderByDesc('total')
            ->get();
    }

    /**
     * Dashboard warnings (PRD §21).
     */
    private function warnings(): array
    {
        $duplicateSerials = Asset::query()
            ->select('serial_number', DB::raw('count(*) as total'))
            ->whereNotNull('serial_number')
            ->where('serial_number', '!=', '')
            ->where('serial_number', '!=', 'N/A')
            ->groupBy('serial_number')
            ->havingRaw('count(*) > 1')
            ->get();

        // The four plain counters used to be four separate full scans of the
        // assets table. They are independent conditions on the same rows, so
        // one scan with conditional sums returns all four.
        $counts = Asset::query()->selectRaw(
            'sum(case when warranty_until is not null and warranty_until between ? and ? then 1 else 0 end) as warranty_expiring,
             sum(case when serial_number is null or serial_number = \'\' then 1 else 0 end) as missing_serial,
             sum(case when asset_id is null or asset_id = \'\' then 1 else 0 end) as missing_asset_id,
             sum(case when purchase_year is not null and (purchase_year + coalesce(useful_life_years, 0)) <= ? then 1 else 0 end) as retirement_due',
            [now()->startOfDay(), now()->addDays(60), now()->year]
        )->first();

        return [
            'warranty_expiring' => (int) $counts->warranty_expiring,
            'not_audited' => Asset::doesntHave('audits')->count(),
            'audit_mismatch' => AssetAudit::where('result', '!=', 'MATCH')
                ->distinct()
                ->count('asset_id'),
            'missing_serial' => (int) $counts->missing_serial,
            'missing_asset_id' => (int) $counts->missing_asset_id,
            'duplicate_serial' => $duplicateSerials->count(),
            'retirement_due' => (int) $counts->retirement_due,
            'audit_stale' => Asset::has('audits')
                ->whereDoesntHave('audits', fn ($q) => $q->where('audit_date', '>=', now()->subMonths(6)))
                ->count(),
        ];
    }
}
