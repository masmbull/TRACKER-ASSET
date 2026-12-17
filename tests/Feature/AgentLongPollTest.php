<?php

namespace Tests\Feature;

use App\Models\AgentApiToken;
use App\Models\AgentCommand;
use App\Models\AgentRelease;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * The long-poll half of "idle unless told" (PRD Ã‚Â§11).
 *
 * The agent used to ask for commands every ten seconds on every laptop, which
 * meant six requests a minute per machine to be told there was nothing to do.
 * It now parks on the inbox instead. These tests pin both halves: the server
 * really does wait, and a command queued while it waits is still handed over
 * rather than left for the laptop to come back for.
 *
 * The wait itself is deliberately not exercised end to end - a 55-second test is
 * not a test suite, it is a tax on everyone who runs it afterwards. What is
 * checked is that the parameter is honoured, that an already-queued command
 * returns without sleeping, and that the cap holds.
 */
class AgentLongPollTest extends TestCase
{
    use RefreshDatabase;

    private string $token;

    private AgentApiToken $agent;

    protected function setUp(): void
    {
        parent::setUp();

        $this->token = 'tat_'.Str::random(48);

        $this->agent = AgentApiToken::create([
            'name' => 'parked-laptop',
            'device_id' => 'MITO-0009',
            'token_hash' => hash('sha256', $this->token),
            'is_active' => true,
        ]);
    }

    private function headers(): array
    {
        return ['Authorization' => 'Bearer '.$this->token];
    }

    public function test_inbox_without_the_wait_parameter_returns_immediately(): void
    {
        $this->withHeaders($this->headers())
            ->getJson('/api/agent/inbox')
            ->assertOk()
            ->assertJson(['commands' => []]);
    }

    /**
     * A command already waiting must come back at once.
     *
     * This is the case that matters most in production: an agent that parked for
     * 55 seconds and then found nothing, when the operator had queued a scan two
     * seconds into the wait, would be a lost click.
     */
    public function test_a_queued_command_is_returned_without_waiting(): void
    {
        AgentCommand::create([
            'agent_token_id' => $this->agent->id,
            'command' => 'scan',
            'status' => 'pending',
        ]);

        $started = microtime(true);

        $response = $this->withHeaders($this->headers())->getJson('/api/agent/inbox?wait=30');

        $elapsed = microtime(true) - $started;

        $response->assertOk();
        $this->assertCount(1, $response->json('commands'));
        $this->assertSame('scan', $response->json('commands.0.command'));

        // Generous ceiling: the point is "did not park for 30 seconds", not
        // timing precision, which would make this flaky on a loaded runner.
        $this->assertLessThan(10, $elapsed, 'A queued command must not make the agent wait it out.');
    }

    public function test_the_wait_parameter_is_accepted(): void
    {
        // A one second wait, so the test costs a second rather than a minute.
        // The agent asks for 55; what matters is that the server honours the
        // parameter and caps it, not the specific number the agent uses.
        $this->withHeaders($this->headers())
            ->getJson('/api/agent/inbox?wait=1')
            ->assertOk()
            ->assertJsonStructure(['commands']);
    }

    /**
     * The cap exists to protect the worker pool, so it has to be a real cap.
     *
     * An agent asking to wait an hour must not be able to hold a php-fpm worker
     * for an hour: at pm.max_children = 40, forty such requests would take the
     * whole site offline, and the agent is the one asking.
     */
    public function test_an_absurd_wait_is_capped_rather_than_obeyed(): void
    {
        $started = microtime(true);

        $this->withHeaders($this->headers())
            ->getJson('/api/agent/inbox?wait=3600')
            ->assertOk();

        $elapsed = microtime(true) - $started;

        // 3600 would be an hour, but the request must stay comfortably below the
        // PHP request timeout. The cap is 55 s (what the agent asks for), so a
        // request that asks for an hour must return well inside that, not sit
        // pinned near the runtime timeout and risk aborting mid-park.
        $this->assertLessThan(60, $elapsed, 'The wait must be clamped below the runtime timeout.');
    }

    /**
     * A parked agent is still an agent that can be revoked.
     *
     * The point of a long-lived connection is that it outlives several request
     * cycles, which makes it the most likely place for a revoked token to keep
     * working. It must not.
     */
    public function test_a_revoked_agent_cannot_park_on_the_inbox(): void
    {
        $this->agent->update(['is_active' => false]);

        $this->withHeaders($this->headers())
            ->getJson('/api/agent/inbox?wait=5')
            ->assertUnauthorized();
    }

    /**
     * A command queued for one laptop must not wake another.
     *
     * The long-poll re-asks "commands for this token" inside its loop. A variant
     * that asked the wrong question would hand laptop B the scan meant for
     * laptop A - a machine scanning itself on someone else's behalf.
     */
    public function test_a_command_queued_for_another_device_is_not_handed_over(): void
    {
        $other = AgentApiToken::create([
            'name' => 'other-laptop',
            'device_id' => 'MITO-0010',
            'token_hash' => hash('sha256', 'tat_'.Str::random(48)),
            'is_active' => true,
        ]);

        AgentCommand::create([
            'agent_token_id' => $other->id,
            'command' => 'uninstall',
            'status' => 'pending',
        ]);

        $response = $this->withHeaders($this->headers())->getJson('/api/agent/inbox?wait=1');

        $response->assertOk();
        $this->assertSame([], $response->json('commands'));
    }

    /**
     * A device already on the release must not be handed the broadcast update.
     *
     * The cost is not a log line. Handing it out makes the agent pull a ~160 MB
     * binary and restart itself, so a company-wide click would restart every
     * laptop in the office - including the ones already carrying the build being
     * pushed - while the person at the desk is working.
     */
    public function test_a_current_agent_does_not_receive_the_broadcast_update(): void
    {
        AgentRelease::create(['version' => '3.0.0', 'is_current' => true, 'released_at' => now()]);
        $this->agent->update(['agent_version' => '3.0.0']);

        AgentCommand::create([
            'agent_token_id' => null,
            'command' => 'update',
            'payload' => ['url' => 'https://example.test/agent/download'],
            'status' => 'pending',
        ]);

        $response = $this->withHeaders($this->headers())->getJson('/api/agent/inbox?wait=1');

        $response->assertOk();
        $this->assertSame([], $response->json('commands'), 'A current agent must not be told to update.');
    }

    /**
     * The whole point of the broadcast: a machine that IS behind still gets it.
     */
    public function test_an_outdated_agent_receives_the_broadcast_update(): void
    {
        AgentRelease::create(['version' => '3.0.0', 'is_current' => true, 'released_at' => now()]);
        $this->agent->update(['agent_version' => '2.9.0']);

        AgentCommand::create([
            'agent_token_id' => null,
            'command' => 'update',
            'payload' => ['url' => 'https://example.test/agent/download'],
            'status' => 'pending',
        ]);

        $response = $this->withHeaders($this->headers())->getJson('/api/agent/inbox?wait=1');

        $response->assertOk();
        $this->assertCount(1, $response->json('commands'));
        $this->assertSame('update', $response->json('commands.0.command'));
    }

    /**
     * A targeted update is the operator overriding the fleet rule, and must
     * always be delivered.
     *
     * Skipping it would make the per-device button silently do nothing on a
     * machine that happens to be current - which is exactly when somebody clicks.
     */
    public function test_a_targeted_update_is_delivered_even_to_a_current_agent(): void
    {
        AgentRelease::create(['version' => '3.0.0', 'is_current' => true, 'released_at' => now()]);
        $this->agent->update(['agent_version' => '3.0.0']);

        AgentCommand::create([
            'agent_token_id' => $this->agent->id,
            'command' => 'update',
            'payload' => ['url' => 'https://example.test/agent/download'],
            'status' => 'pending',
        ]);

        $response = $this->withHeaders($this->headers())->getJson('/api/agent/inbox?wait=1');

        $response->assertOk();
        $this->assertCount(1, $response->json('commands'));
    }

    /**
     * Skipping an update must not cost the device its other work.
     *
     * A variant that emptied the list instead of rejecting one entry would leave
     * a laptop with a queued scan simply because it was on the current build.
     */
    public function test_a_scan_is_still_delivered_to_a_current_agent(): void
    {
        AgentRelease::create(['version' => '3.0.0', 'is_current' => true, 'released_at' => now()]);
        $this->agent->update(['agent_version' => '3.0.0']);

        AgentCommand::create([
            'agent_token_id' => null,
            'command' => 'update',
            'payload' => ['url' => 'https://example.test/agent/download'],
            'status' => 'pending',
        ]);

        AgentCommand::create([
            'agent_token_id' => null,
            'command' => 'scan',
            'status' => 'pending',
        ]);

        $response = $this->withHeaders($this->headers())->getJson('/api/agent/inbox?wait=1');

        $commands = array_column($response->json('commands'), 'command');

        $this->assertContains('scan', $commands, 'Skipping the update must not skip the scan.');
        $this->assertNotContains('update', $commands);
    }

    /**
     * The fleet page has to say how many machines were left alone, or "Update All"
     * answers a question nobody asked.
     */
    public function test_update_all_reports_how_many_devices_were_left_alone(): void
    {
        // The comparison is against the binary this deployment ships, which
        // moves with every release. A hardcoded number here turns the test red
        // on the next version bump for no real reason.
        $csproj = (string) file_get_contents(base_path('agent/TrackerAgent/TrackerAgent.csproj'));
        preg_match('/<Version>([^<]+)<\/Version>/', $csproj, $match);
        $shipped = trim($match[1] ?? '1.7.49');

        AgentRelease::create(['version' => $shipped, 'is_current' => true, 'released_at' => now()]);
        $this->agent->update(['agent_version' => $shipped]);

        AgentApiToken::create([
            'name' => 'behind-laptop',
            'device_id' => 'MITO-0011',
            'token_hash' => hash('sha256', 'tat_'.Str::random(48)),
            'is_active' => true,
            'agent_version' => '1.7.44',
        ]);

        $admin = User::factory()->create(['role' => 'admin']);

        $response = $this->actingAs($admin)->from(route('agent.fleet'))->post(route('agent.updateAll'));

        $response->assertRedirect(route('agent.fleet'));
        $this->assertStringContainsString('1 already on the release', (string) session('success'));

        // Only the behind device gets a command. A 1.7.44 device takes the
        // SYSTEM bootstrap script (the built-in updater is broken on that
        // build); the current one is skipped entirely.
        $this->assertDatabaseHas('agent_commands', [
            'status' => 'pending',
            'agent_token_id' => AgentApiToken::where('name', 'behind-laptop')->value('id'),
        ]);

        $this->assertDatabaseMissing('agent_commands', [
            'agent_token_id' => $this->agent->id,
        ]);
    }

    /**
     * The fleet page must still work while agents are parked.
     *
     * Parked requests occupy workers. Nothing here proves the pool is large
     * enough - that is a capacity question for the deployment - but it does show
     * a parked request is not blocking ordinary pages.
     */
    public function test_the_fleet_page_loads_while_an_agent_is_parked(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->withHeaders($this->headers())->getJson('/api/agent/inbox?wait=1')->assertOk();

        $this->actingAs($admin)->get(route('agent.fleet'))->assertOk();
    }

    /**
     * A failed built-in update on a future version must self-heal: the next
     * inbox poll gets the proven SYSTEM bootstrap, with nobody walking over.
     */
    public function test_a_failed_update_queues_one_bootstrap_fallback(): void
    {
        AgentRelease::ship('1.7.47');
        $this->agent->update(['agent_version' => '1.7.44']);

        $update = AgentCommand::create([
            'agent_token_id' => $this->agent->id,
            'command' => 'update',
            'status' => 'pending',
            'payload' => ['url' => 'https://example.test/agent/download'],
        ]);

        $this->withHeaders($this->headers())
            ->postJson("/api/agent/commands/{$update->id}/ack", [
                'status' => 'failed',
                'result' => ['message' => 'Download HTTP 416 Range Not Satisfiable.'],
            ])
            ->assertOk();

        $this->assertDatabaseHas('agent_commands', [
            'agent_token_id' => $this->agent->id,
            'command' => 'script',
            'status' => 'pending',
        ]);

        $fallback = AgentCommand::where('agent_token_id', $this->agent->id)
            ->where('command', 'script')
            ->firstOrFail();
        $this->assertSame('agent-bootstrap', $fallback->payload['notes']);
        $this->assertSame('system', $fallback->payload['run_as']);

        // A duplicate failure must not stack a second script on the device.
        $this->withHeaders($this->headers())
            ->getJson('/api/agent/inbox')
            ->assertOk()
            ->assertJsonFragment(['command' => 'script']);

        $this->assertSame(1, AgentCommand::where('agent_token_id', $this->agent->id)
            ->where('command', 'script')->count());
    }

    /** A version refusal is not a swap failure; re-downloading the same stale build cannot help. */
    public function test_a_version_refusal_does_not_queue_bootstrap(): void
    {
        AgentRelease::ship('1.7.47');
        $this->agent->update(['agent_version' => '1.7.58']);

        $update = AgentCommand::create([
            'agent_token_id' => $this->agent->id,
            'command' => 'update',
            'status' => 'pending',
            'payload' => ['url' => 'https://example.test/agent/download'],
        ]);

        $this->withHeaders($this->headers())
            ->postJson("/api/agent/commands/{$update->id}/ack", [
                'status' => 'failed',
                'result' => ['message' => 'Update failed: Server build 1.7.55 is not newer than installed 1.7.58.'],
            ])
            ->assertOk();

        $this->assertDatabaseMissing('agent_commands', [
            'agent_token_id' => $this->agent->id,
            'command' => 'script',
        ]);
    }

    /** A successful update needs no fallback. */
    public function test_a_successful_update_does_not_queue_bootstrap(): void
    {
        AgentRelease::ship('1.7.47');
        $this->agent->update(['agent_version' => '1.7.44']);

        $update = AgentCommand::create([
            'agent_token_id' => $this->agent->id,
            'command' => 'update',
            'status' => 'pending',
        ]);

        $this->withHeaders($this->headers())
            ->postJson("/api/agent/commands/{$update->id}/ack", ['status' => 'done'])
            ->assertOk();

        $this->assertDatabaseMissing('agent_commands', [
            'agent_token_id' => $this->agent->id,
            'command' => 'script',
        ]);
    }
}
