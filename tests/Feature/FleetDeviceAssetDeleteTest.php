<?php

namespace Tests\Feature;

use App\Models\AgentApiToken;
use App\Models\AgentCommand;
use App\Models\AgentTelemetry;
use App\Models\Asset;
use App\Models\AssetCategory;
use App\Models\AssetStatus;
use App\Models\Company;
use App\Models\Location;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Deletion boundary between a fleet device and its register asset.
 *
 * Two rules, both directions:
 *
 * 1. Deleting a device from Live Fleet never deletes the asset it is enrolled
 *    against - the asset and its history stay, only the fleet rows go.
 * 2. Permanently deleting an asset deletes every device enrolled against it -
 *    a device has no meaning without the asset it reports to, so its token,
 *    telemetry, fingerprint and queued commands go with the asset.
 */
class FleetDeviceAssetDeleteTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create(['role' => 'admin']);
    }

    private function asset(string $assetId = 'MITO-LAP-2026-0001'): Asset
    {
        $company = Company::firstOrCreate(['name' => 'PT. Mahakarya Sukses Indonesia'], ['code' => 'MITO']);
        $category = AssetCategory::firstOrCreate(['name' => 'Laptop'], ['code' => 'LAP']);

        return Asset::create([
            'asset_id' => $assetId,
            'company_id' => $company->id,
            'category_id' => $category->id,
            'brand' => 'Dell',
            'model' => 'Latitude 3420',
            'serial_number' => 'SN-'.uniqid(),
            'hostname' => 'PC-'.uniqid(),
            'location_id' => Location::firstOrCreate(['name' => 'HQ'], ['code' => 'HQ'])->id,
            'asset_status_id' => AssetStatus::firstOrCreate(['name' => 'Active'], ['code' => 'ACT'])->id,
            'is_active' => true,
        ]);
    }

    private function device(string $name, ?Asset $asset = null): AgentApiToken
    {
        $token = AgentApiToken::create([
            'name' => $name,
            'token_hash' => hash('sha256', $name),
            'token_plain' => $name,
        ]);

        if ($asset) {
            AgentTelemetry::create([
                'agent_token_id' => $token->id,
                'asset_id' => $asset->id,
                'hostname' => 'HOST-'.strtoupper($name),
                'reported_at' => now(),
            ]);
        }

        return $token;
    }

    /** Deleting a device from the fleet removes its fleet rows, but its asset stays. */
    public function test_deleting_a_device_keeps_its_asset(): void
    {
        $admin = $this->admin();
        $asset = $this->asset();
        $token = $this->device('field-laptop', $asset);

        AgentCommand::create([
            'agent_token_id' => $token->id,
            'command' => 'scan',
            'status' => 'pending',
        ]);

        $this->actingAs($admin)
            ->from(route('agent.fleet'))
            ->post(route('agent.destroy', $token))
            ->assertRedirect(route('agent.fleet'))
            ->assertSessionHas('success', "Device 'field-laptop' deleted from the fleet.");

        $this->assertDatabaseMissing('agent_api_tokens', ['id' => $token->id]);
        $this->assertDatabaseMissing('agent_commands', ['agent_token_id' => $token->id]);
        $this->assertDatabaseMissing('agent_telemetries', ['agent_token_id' => $token->id]);

        // The asset and its history are untouched.
        $this->assertDatabaseHas('assets', ['asset_id' => $asset->asset_id, 'id' => $asset->id]);
    }

    /** Permanently deleting an asset deletes every device enrolled against it. */
    public function test_force_deleting_an_asset_deletes_its_devices(): void
    {
        $admin = $this->admin();
        $asset = $this->asset();
        $device = $this->device('field-laptop', $asset);
        $unrelated = $this->device('spare-laptop');

        $this->actingAs($admin)
            ->delete(route('assets.force-destroy', $asset), ['confirm_asset_id' => $asset->asset_id])
            ->assertRedirect(route('assets.index'))
            ->assertSessionHas('success');

        $this->assertDatabaseMissing('assets', ['id' => $asset->id]);
        $this->assertDatabaseMissing('agent_api_tokens', ['id' => $device->id]);
        $this->assertDatabaseMissing('agent_telemetries', ['agent_token_id' => $device->id]);

        // A device enrolled against a different asset is not dragged along.
        $this->assertDatabaseHas('agent_api_tokens', ['id' => $unrelated->id]);

        // The deletion of each enrolled device is recorded in the activity log.
        $this->assertDatabaseHas('activity_logs', [
            'action' => 'DELETE',
            'entity_type' => 'agent_tokens',
            'entity_identifier' => 'field-laptop',
            'source' => 'Asset deletion',
        ]);
    }

    /** An asset without enrolled devices is still permanently deletable. */
    public function test_force_deleting_an_asset_without_devices_still_works(): void
    {
        $admin = $this->admin();
        $asset = $this->asset();

        $this->actingAs($admin)
            ->delete(route('assets.force-destroy', $asset), ['confirm_asset_id' => $asset->asset_id])
            ->assertRedirect(route('assets.index'))
            ->assertSessionHas('success');

        $this->assertDatabaseMissing('assets', ['id' => $asset->id]);
    }
}
