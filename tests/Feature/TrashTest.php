<?php

namespace Tests\Feature;

use App\Models\AgentApiToken;
use App\Models\Asset;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The recycle bin is the second stage of delete: archived assets and revoked
 * devices wait here until an admin restores them or removes them for good.
 */
class TrashTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_admin_sees_archived_assets_and_revoked_devices(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $archived = Asset::factory()->create(['is_active' => false]);
        $live = Asset::factory()->create(['is_active' => true]);
        AgentApiToken::create([
            'name' => 'revoked-laptop',
            'device_id' => 'REVOKED-1',
            'token_hash' => hash('sha256', 'revoked'),
            'is_active' => false,
        ]);

        $this->actingAs($admin)
            ->get(route('trash.index'))
            ->assertOk()
            ->assertSee($archived->asset_id)
            ->assertDontSee($live->asset_id)
            ->assertSee('revoked-laptop')
            // The rail is the Admin one, not Home: trash belongs to the admin module.
            ->assertSee('Access Control');
    }

    public function test_non_admins_cannot_open_the_recycle_bin(): void
    {
        foreach (['support', 'technician', 'viewer'] as $role) {
            $this->actingAs(User::factory()->create(['role' => $role]))
                ->get(route('trash.index'))
                ->assertForbidden();
        }
    }

    public function test_an_admin_restores_an_archived_asset(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $asset = Asset::factory()->create(['is_active' => false]);

        $this->actingAs($admin)
            ->post(route('trash.assets.restore', $asset))
            ->assertRedirect();

        $this->assertTrue($asset->fresh()->is_active);
        $this->assertDatabaseHas('activity_logs', [
            'action' => 'RESTORE',
            'entity_type' => 'assets',
            'entity_id' => $asset->id,
        ]);
    }

    public function test_an_admin_restores_a_revoked_device(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $device = AgentApiToken::create([
            'name' => 'revoked-laptop',
            'device_id' => 'REVOKED-1',
            'token_hash' => hash('sha256', 'revoked'),
            'is_active' => false,
        ]);

        $this->actingAs($admin)
            ->post(route('trash.devices.restore', $device))
            ->assertRedirect();

        $this->assertTrue($device->fresh()->is_active);
    }

    public function test_a_support_user_cannot_restore(): void
    {
        $support = User::factory()->create(['role' => 'support']);
        $asset = Asset::factory()->create(['is_active' => false]);

        $this->actingAs($support)
            ->post(route('trash.assets.restore', $asset))
            ->assertForbidden();

        $this->assertFalse($asset->fresh()->is_active);
    }
}
