<?php

namespace App\Console\Commands;

use App\Models\ActivityLog;
use App\Models\Asset;
use App\Support\AssetHistoryGuard;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class DeleteAssetCommand extends Command
{
    protected $signature = 'assets:delete {assetId : Asset number to permanently delete}';

    protected $description = 'Permanently delete an asset after typed confirmation';

    public function handle(): int
    {
        $assetId = (string) $this->argument('assetId');
        $asset = Asset::query()->where('asset_id', $assetId)->first();

        if ($asset === null) {
            $this->error("Asset not found: {$assetId}");

            return self::FAILURE;
        }

        $this->table(
            ['Asset ID', 'Brand', 'Model', 'Serial number', 'State'],
            [[
                $asset->asset_id,
                $asset->brand ?: '-',
                $asset->model ?: '-',
                $asset->serial_number ?: '-',
                $asset->is_active ? 'Active' : 'Archived',
            ]],
        );

        $blocking = AssetHistoryGuard::blockingCounts($asset);

        if ($blocking !== []) {
            $this->error($this->historyMessage($assetId, $blocking));

            return self::FAILURE;
        }

        $confirmation = (string) $this->ask("Type {$assetId} to permanently delete this asset");

        if (! hash_equals((string) $asset->asset_id, $confirmation)) {
            $this->warn('Confirmation did not match. No changes were made.');

            return self::FAILURE;
        }

        $result = DB::transaction(function () use ($asset, $assetId): array {
            $lockedAsset = Asset::query()->lockForUpdate()->find($asset->getKey());

            if ($lockedAsset === null) {
                return ['status' => 'missing'];
            }

            if ($lockedAsset->asset_id !== $assetId) {
                return ['status' => 'changed'];
            }

            $blocking = AssetHistoryGuard::blockingCounts($lockedAsset);

            if ($blocking !== []) {
                return ['status' => 'blocked', 'blocking' => $blocking];
            }

            if (! $lockedAsset->delete()) {
                return ['status' => 'failed'];
            }

            ActivityLog::query()->create([
                'actor_id' => null,
                'action' => 'DELETE',
                'entity_type' => 'assets',
                'entity_id' => $lockedAsset->getKey(),
                'entity_identifier' => $lockedAsset->asset_id,
                'old_value' => $lockedAsset->asset_id,
                'source' => 'Artisan CLI',
            ]);

            return ['status' => 'deleted', 'asset_id' => $lockedAsset->asset_id];
        });

        if ($result['status'] === 'missing') {
            $this->error("Asset {$assetId} no longer exists.");

            return self::FAILURE;
        }

        if ($result['status'] === 'blocked') {
            $this->error($this->historyMessage($assetId, $result['blocking']));

            return self::FAILURE;
        }

        if ($result['status'] === 'changed') {
            $this->error("Asset {$assetId} changed while waiting for confirmation. No changes were made; run the command again.");

            return self::FAILURE;
        }

        if ($result['status'] === 'failed') {
            $this->error("Asset {$assetId} could not be deleted. No audit entry was written.");

            return self::FAILURE;
        }

        $this->info("Asset {$result['asset_id']} permanently deleted.");

        return self::SUCCESS;
    }

    /**
     * @param  array<string, int>  $blocking
     */
    private function historyMessage(string $assetId, array $blocking): string
    {
        $summary = collect($blocking)
            ->map(fn (int $count, string $label) => "{$count} {$label}")
            ->implode(', ');

        return "Asset {$assetId} cannot be deleted because it has history: {$summary}. Archive it to preserve the history.";
    }
}
