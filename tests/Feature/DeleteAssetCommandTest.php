<?php

namespace Tests\Feature;

use App\Models\Asset;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DeleteAssetCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_asset_is_deleted_after_exact_confirmation_and_audit_is_written(): void
    {
        $asset = Asset::factory()->create(['asset_id' => 'TEST-LAP-2099-0001']);

        $this->artisan('assets:delete', ['assetId' => $asset->asset_id])
            ->expectsQuestion("Type {$asset->asset_id} to permanently delete this asset", $asset->asset_id)
            ->expectsOutputToContain('permanently deleted')
            ->assertExitCode(0);

        $this->assertDatabaseMissing('assets', ['asset_id' => $asset->asset_id]);
        $this->assertDatabaseHas('activity_logs', [
            'action' => 'DELETE',
            'entity_type' => 'assets',
            'entity_identifier' => $asset->asset_id,
            'source' => 'Artisan CLI',
        ]);
    }

    public function test_asset_is_kept_when_confirmation_does_not_match(): void
    {
        $asset = Asset::factory()->create(['asset_id' => 'TEST-LAP-2099-0002']);

        $this->artisan('assets:delete', ['assetId' => $asset->asset_id])
            ->expectsQuestion("Type {$asset->asset_id} to permanently delete this asset", 'TEST-LAP-2099-9999')
            ->expectsOutputToContain('No changes were made.')
            ->assertExitCode(1);

        $this->assertDatabaseHas('assets', ['asset_id' => $asset->asset_id]);
        $this->assertDatabaseMissing('activity_logs', ['entity_identifier' => $asset->asset_id]);
    }

    public function test_asset_with_history_cannot_be_permanently_deleted(): void
    {
        $asset = Asset::factory()->create(['asset_id' => 'TEST-LAP-2099-0003']);

        DB::table('asset_audits')->insert([
            'asset_id' => $asset->getKey(),
            'audit_date' => now()->toDateString(),
            'result' => 'ok',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->artisan('assets:delete', ['assetId' => $asset->asset_id])
            ->expectsOutputToContain('1 catatan audit')
            ->assertExitCode(1);

        $this->assertDatabaseHas('assets', ['asset_id' => $asset->asset_id]);
        $this->assertDatabaseHas('asset_audits', ['asset_id' => $asset->getKey()]);
    }

    public function test_missing_asset_is_not_deleted(): void
    {
        $this->artisan('assets:delete', ['assetId' => 'TEST-LAP-2099-9999'])
            ->expectsOutputToContain('Asset not found')
            ->assertExitCode(1);
    }
}
