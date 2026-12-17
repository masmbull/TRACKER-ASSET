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
use App\Models\RemoteEngineRelease;
use App\Models\RemoteSession;
use App\Models\User;
use App\Support\RemoteSessionToken;
use App\Support\RemoteTools;
use App\Support\ScriptPresets;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class RemoteTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Asset $asset;

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.remote.gateway_secret' => 'test-gateway-secret']);

        Company::create(['name' => 'Test Co', 'code' => 'TC', 'address' => '']);
        AssetCategory::create(['name' => 'Laptop']);
        Location::create(['name' => 'Jakarta', 'status' => 'active']);
        AssetStatus::create(['name' => 'Active']);

        $this->admin = User::factory()->create(['role' => 'admin']);
        $this->asset = Asset::factory()->create(['serial_number' => 'SN-REMOTE-01']);
    }

    private function enrollAgent(array $payload = []): AgentApiToken
    {
        $plain = 'tat_'.Str::random(48);
        $token = AgentApiToken::create([
            'name' => 'remote-laptop',
            'device_id' => 'ZGV2aWNlLXJlbW90ZQ==',
            'platform' => 'Windows 11',
            'token_hash' => hash('sha256', $plain),
            'token_plain' => $plain,
        ]);

        AgentTelemetry::create([
            'agent_token_id' => $token->id,
            'asset_id' => $this->asset->id,
            'device_id' => $token->device_id,
            'hostname' => 'HOST-REMOTE-01',
            'payload' => $payload,
            'reported_at' => now(),
        ]);

        return $token;
    }

    public function test_remote_defaults_to_ultraviewer_and_queues_a_credential_read(): void
    {
        $token = $this->enrollAgent();

        $response = $this->actingAs($this->admin)
            ->postJson(route('assets.remote', $this->asset))
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('remote_tool', RemoteTools::ULTRAVIEWER);

        $command = AgentCommand::findOrFail($response->json('command_ids.0'));
        $this->assertSame($token->id, $command->agent_token_id);
        $this->assertSame('script', $command->command);
        $this->assertSame(ScriptPresets::READ_ULTRAVIEWER_CREDENTIALS, $command->payload['script_body']);
        $this->assertSame('current-user', $command->payload['run_as']);
        $this->assertSame($this->asset->id, $command->payload['asset_id']);
        $this->assertSame(RemoteTools::ULTRAVIEWER, $command->payload['remote_tool']);
    }

    public function test_an_explicit_ultraviewer_selection_uses_the_same_credential_flow(): void
    {
        $this->enrollAgent();

        $response = $this->actingAs($this->admin)
            ->postJson(route('assets.remote', $this->asset), ['tool' => 'ultraviewer'])
            ->assertOk()
            ->assertJsonPath('remote_tool', RemoteTools::ULTRAVIEWER);

        $this->assertCount(1, $response->json('command_ids'));
    }

    public function test_an_unknown_tool_is_rejected(): void
    {
        $this->enrollAgent();

        $this->actingAs($this->admin)
            ->postJson(route('assets.remote', $this->asset), ['tool' => 'teamviewer'])
            ->assertStatus(422);

        $this->assertSame(0, AgentCommand::count());
    }

    public function test_remote_requires_an_enrolled_agent(): void
    {
        $this->actingAs($this->admin)
            ->postJson(route('assets.remote', $this->asset))
            ->assertStatus(422)
            ->assertJsonPath('ok', false);
    }

    public function test_rustdesk_opens_a_protocol_url_without_queueing_a_script(): void
    {
        $token = $this->enrollAgent([
            'software' => [['name' => 'RustDesk 1.4.0']],
            'rustdesk_id' => '123456789',
        ]);

        $response = $this->actingAs($this->admin)
            ->postJson(route('agent.remote', $token), ['tool' => 'rustdesk'])
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('remote_tool', RemoteTools::RUSTDESK)
            ->assertJsonPath('remote_url', 'rustdesk://123456789');

        $this->assertNull($response->json('command_ids'));
        $this->assertSame(0, AgentCommand::count());
    }

    public function test_rustdesk_without_a_reported_id_explains_what_is_missing(): void
    {
        $this->enrollAgent(['software' => [['name' => 'RustDesk 1.4.0']]]);

        $this->actingAs($this->admin)
            ->postJson(route('assets.remote', $this->asset), ['tool' => 'rustdesk'])
            ->assertStatus(422)
            ->assertJsonPath('ok', false)
            ->assertJsonPath('message', 'RustDesk terdeteksi, tetapi ID belum dilaporkan agent. Tunggu scan terbaru, lalu ulangi Remote.');
    }

    public function test_a_tool_absent_from_the_inventory_is_refused(): void
    {
        $this->enrollAgent(['software' => [['name' => 'Google Chrome']]]);

        $this->actingAs($this->admin)
            ->postJson(route('assets.remote', $this->asset), ['tool' => 'rustdesk'])
            ->assertStatus(422)
            ->assertJsonPath('ok', false)
            ->assertJsonFragment(['message' => 'RustDesk tidak terdeteksi di perangkat ini. Pasang atau aktifkan RustDesk di laptop target, lalu ulangi Remote.']);
    }

    public function test_meshcentral_opens_the_console_at_the_reported_node(): void
    {
        config()->set('services.remote.meshcentral_url', 'https://mesh.example.com/meshcentral');
        $this->enrollAgent([
            'software' => [['name' => 'MeshCentral Agent']],
            'meshcentral_node_id' => 'abcd@mesh$id',
        ]);

        $response = $this->actingAs($this->admin)
            ->postJson(route('assets.remote', $this->asset), ['tool' => 'meshcentral'])
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('remote_tool', RemoteTools::MESHCENTRAL);

        $url = $response->json('remote_url');
        $this->assertStringStartsWith('https://mesh.example.com/meshcentral?', $url);
        $this->assertStringContainsString('viewmode=11', $url);
        $this->assertStringContainsString(rawurlencode('abcd@mesh$id'), $url);
        $this->assertSame(0, AgentCommand::count());
    }

    public function test_meshcentral_without_a_configured_server_explains_the_setup_step(): void
    {
        config()->set('services.remote.meshcentral_url', null);
        $this->enrollAgent(['software' => [['name' => 'MeshCentral Agent']]]);

        $this->actingAs($this->admin)
            ->postJson(route('assets.remote', $this->asset), ['tool' => 'meshcentral'])
            ->assertStatus(422)
            ->assertJsonPath('ok', false)
            ->assertJsonPath('message', 'Server MeshCentral belum dikonfigurasi. Set MESHCENTRAL_URL di aplikasi, lalu ulangi Remote.');
    }

    public function test_launcher_uses_the_credentials_reported_by_the_agent(): void
    {
        $token = $this->enrollAgent();
        $command = AgentCommand::create([
            'agent_token_id' => $token->id,
            'command' => 'script',
            'status' => 'done',
            'payload' => ['asset_id' => $this->asset->id, 'remote_tool' => RemoteTools::ULTRAVIEWER],
            'result' => ['stdout' => "UV_ID=12345678\nUV_PASS=Abc123!\nUV_RAW=WINDOW: UltraViewer"],
        ]);

        $response = $this->actingAs($this->admin)->get(route('agent.commands.launcher', $command));
        $response->assertOk()->assertHeader('Content-Disposition', 'attachment; filename="tracker-remote-'.$command->id.'.bat"');
        $response->assertSee('UltraViewer_Desktop.exe', false);
        $response->assertSee('-i:12345678', false);
        $response->assertSee('-p:Abc123', false);
        $response->assertDontSee('!', false); // shell metacharacters are stripped
    }

    public function test_a_non_ultraviewer_command_has_no_launcher(): void
    {
        $token = $this->enrollAgent();
        $command = AgentCommand::create([
            'agent_token_id' => $token->id,
            'command' => 'script',
            'status' => 'done',
            'payload' => ['asset_id' => $this->asset->id, 'remote_tool' => RemoteTools::RUSTDESK],
            'result' => ['stdout' => ''],
        ]);

        $this->actingAs($this->admin)
            ->get(route('agent.commands.launcher', $command))
            ->assertNotFound();
    }

    public function test_command_status_exposes_credentials_for_the_dialog(): void
    {
        $token = $this->enrollAgent();
        $command = AgentCommand::create([
            'agent_token_id' => $token->id,
            'command' => 'script',
            'status' => 'done',
            'payload' => ['remote_tool' => RemoteTools::ULTRAVIEWER],
            'result' => ['stdout' => "UV_ID=87654321\nUV_PASS=Pass123\n"],
        ]);

        $this->actingAs($this->admin)
            ->getJson(route('agent.commands.status', $command))
            ->assertOk()
            ->assertJsonPath('remote_tool', RemoteTools::ULTRAVIEWER)
            ->assertJsonPath('credentials.id', '87654321')
            ->assertJsonPath('credentials.password', 'Pass123');
    }

    public function test_fleet_remote_queues_a_credential_read_for_one_device(): void
    {
        $token = $this->enrollAgent();

        $response = $this->actingAs($this->admin)
            ->postJson(route('agent.remote', $token), ['tool' => 'ultraviewer'])
            ->assertOk()
            ->assertJsonPath('ok', true);

        $command = AgentCommand::findOrFail($response->json('command_ids.0'));
        $this->assertSame($token->id, $command->agent_token_id);
        $this->assertSame(ScriptPresets::READ_ULTRAVIEWER_CREDENTIALS, $command->payload['script_body']);
        $this->assertDatabaseHas('activity_logs', [
            'action' => 'REMOTE',
            'entity_type' => 'agent_tokens',
            'entity_id' => $token->id,
        ]);
    }

    public function test_command_status_exposes_a_signed_protocol_url(): void
    {
        $token = $this->enrollAgent();
        $command = AgentCommand::create([
            'agent_token_id' => $token->id,
            'command' => 'script',
            'status' => 'done',
            'payload' => [],
            'result' => ['stdout' => "UV_ID=12345678\nUV_PASS=Abc123\n"],
        ]);

        $url = $this->actingAs($this->admin)
            ->getJson(route('agent.commands.status', $command))
            ->assertOk()
            ->json('remote_url');

        $this->assertStringStartsWith('tracker-remote:', $url);
        [$encoded, $signature] = explode('.', substr($url, strlen('tracker-remote:')));
        $this->assertSame(
            base64_encode(hash_hmac('sha256', $encoded, config('app.key'), true)),
            $signature
        );
    }

    public function test_protocol_setup_registers_the_browser_handler(): void
    {
        $response = $this->actingAs($this->admin)->get(route('agent.remote.protocol'));

        $response->assertOk()
            ->assertHeader('Content-Disposition', 'attachment; filename="tracker-remote-setup.reg"');
        $response->assertSee('[HKEY_CURRENT_USER\\Software\\Classes\\tracker-remote]', false);
        $response->assertSee('"URL Protocol"=""', false);
        $response->assertSee('-EncodedCommand', false);
    }

    public function test_remote_reports_why_no_credentials_were_found(): void
    {
        $token = $this->enrollAgent();
        $command = AgentCommand::create([
            'agent_token_id' => $token->id,
            'command' => 'script',
            'status' => 'done',
            'payload' => ['script_name' => 'tracker-ultraviewer-read.ps1'],
            'result' => ['stdout' => "UV_ID=\nUV_PASS=\nUV_FOUND=0 UltraViewer process(es)\n", 'message' => 'Script completed successfully.'],
        ]);

        $this->actingAs($this->admin)
            ->getJson(route('agent.commands.status', $command))
            ->assertOk()
            ->assertJsonPath('is_remote', true)
            ->assertJsonPath('credentials', null)
            ->assertJsonPath('remote_url', null)
            ->assertJsonPath('remote_message', 'UltraViewer tidak sedang berjalan di laptop ini. Buka UltraViewer di laptop target, lalu klik Remote lagi.');
    }

    public function test_fleet_page_offers_all_four_remote_tools_and_no_rdp_file(): void
    {
        $token = $this->enrollAgent();

        $this->actingAs($this->admin)
            ->get(route('agent.fleet'))
            ->assertOk()
            ->assertSee('action="'.route('agent.remote', $token).'"', false)
            ->assertSee('data-modal-action', false)
            ->assertSee('name="tool" value="rustdesk"', false)
            ->assertSee('name="tool" value="ultraviewer"', false)
            ->assertSee('name="tool" value="meshcentral"', false)
            ->assertSee('name="tool" value="rust_remote"', false)
            ->assertDontSee('/agent/'.$token->id.'/rdp', false);
    }

    // ---------------------------------------------------------- Rust Remote

    /**
     * The gateway signs viewer tokens with this secret; without it nothing in
     * the Rust Remote flow can run, which is exactly what plan() reports.
     */
    private function configureGateway(): void
    {
        config(['services.remote.gateway_secret' => 'test-gateway-secret']);
    }

    /** Publish a fake PE so Gap 2 can queue remote_engine against a central build. */
    private function publishEngine(string $version = '0.1.0'): RemoteEngineRelease
    {
        Storage::disk('local')->makeDirectory('agent/engine');
        $path = 'agent/engine/'.$version.'-testhash12.exe';
        // Minimal MZ header so hasBinary() is enough for session start.
        Storage::disk('local')->put($path, "MZ\0\0fake-engine-for-tests");

        return RemoteEngineRelease::ship(
            $version,
            $path,
            (int) Storage::disk('local')->size($path),
            hash('sha256', Storage::disk('local')->get($path)),
            'test engine'
        );
    }

    private function startRustSession(array $attributes = []): RemoteSession
    {
        return RemoteSession::create(array_merge([
            'asset_id' => $this->asset->id,
            'session_token' => 'row-secret-'.Str::random(32),
            'role' => 'viewer',
            'view_only' => true,
            'active' => true,
            'expires_at' => now()->addHours(24),
        ], $attributes));
    }

    public function test_rust_remote_dispatch_creates_a_session_and_returns_the_viewer_url(): void
    {
        $this->configureGateway();
        $engine = $this->publishEngine();
        $token = $this->enrollAgent();

        $response = $this->actingAs($this->admin)
            ->postJson(route('assets.remote', $this->asset), ['tool' => 'rust_remote'])
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('remote_tool', RemoteTools::RUST_REMOTE);

        $session = RemoteSession::firstOrFail();
        $this->assertSame(route('remote-sessions.viewer', $session), $response->json('remote_url'));
        $this->assertSame($this->asset->id, $session->asset_id);
        $this->assertSame($token->id, $session->agent_api_token_id);
        $this->assertTrue($session->view_only);
        $this->assertSame('viewer', $session->role);
        $this->assertTrue($session->active);
        $this->assertTrue($session->expires_at->greaterThan(now()->addHours(23)));

        // Gap 2: queue remote_engine so the agent starts the Windows sidecar,
        // but omit command_ids from the JSON so the fleet dialog opens the
        // viewer immediately instead of watching the inbox row.
        $this->assertNull($response->json('command_ids'));
        $command = AgentCommand::query()->where('command', 'remote_engine')->firstOrFail();
        $this->assertSame($token->id, $command->agent_token_id);
        $this->assertSame('pending', $command->status);
        $this->assertSame($session->uuid, $command->payload['session']);
        $this->assertSame($token->device_id, $command->payload['device']);
        $this->assertTrue($command->payload['view_only']);
        $this->assertStringContainsString('/ws/engine', $command->payload['gateway']);
        $this->assertSame($engine->sha256, $command->payload['engine_sha256']);
        $this->assertStringContainsString('/agent/engine/', $command->payload['engine_url']);
        $claims = RemoteSessionToken::verify($command->payload['token'], RemoteSessionToken::ROLE_ENGINE);
        $this->assertSame($session->uuid, $claims['sid']);

        // connect() exposes the engine command so the viewer can poll failures.
        $connect = $this->actingAs($this->admin)
            ->postJson(route('remote-sessions.connect', $session))
            ->assertOk()
            ->json('data');
        $this->assertSame($command->id, $connect['engine_command_id']);
        $this->assertSame('pending', $connect['engine_command_status']);
        $this->assertSame(
            route('agent.commands.status', $command),
            $connect['engine_command_status_url']
        );
    }

    public function test_rust_remote_refuses_without_a_published_engine(): void
    {
        $this->configureGateway();
        $this->enrollAgent();

        $this->actingAs($this->admin)
            ->postJson(route('assets.remote', $this->asset), ['tool' => 'rust_remote'])
            ->assertStatus(422)
            ->assertJsonPath('ok', false);

        $this->assertSame(0, AgentCommand::query()->where('command', 'remote_engine')->count());
    }

    public function test_rust_remote_refuses_agents_older_than_1_7_61(): void
    {
        $this->configureGateway();
        $this->publishEngine();
        $token = $this->enrollAgent();
        $token->update(['agent_version' => '1.7.55']);

        $this->actingAs($this->admin)
            ->postJson(route('assets.remote', $this->asset), ['tool' => 'rust_remote'])
            ->assertStatus(422)
            ->assertJsonPath('ok', false)
            ->assertJsonFragment(['message' => 'Agent di perangkat masih 1.7.55. Rust Remote butuh 1.7.61+ (disarankan 1.7.62). Update agent dari Live Fleet, lalu ulangi Remote.']);

        $this->assertSame(0, AgentCommand::query()->where('command', 'remote_engine')->count());
    }

    public function test_rust_remote_starts_read_only_unless_control_is_asked_for(): void
    {
        $this->configureGateway();
        $this->publishEngine();
        $this->enrollAgent();

        $this->actingAs($this->admin)
            ->postJson(route('assets.remote', $this->asset), [
                'tool' => 'rust_remote',
                'view_only' => false,
            ])
            ->assertOk();

        $session = RemoteSession::firstOrFail();
        $this->assertFalse($session->view_only);
        $this->assertSame('controller', $session->role);
    }

    public function test_rust_remote_refuses_to_start_without_a_gateway_secret(): void
    {
        config(['services.remote.gateway_secret' => null]);
        $this->enrollAgent();

        $this->actingAs($this->admin)
            ->postJson(route('assets.remote', $this->asset), ['tool' => 'rust_remote'])
            ->assertStatus(422)
            ->assertJsonPath('ok', false)
            ->assertJsonPath('message', 'REMOTE_GATEWAY_SECRET belum dikonfigurasi di aplikasi. Setel dulu, lalu ulangi Remote.');

        $this->assertSame(0, RemoteSession::count());
    }

    public function test_the_viewer_page_renders_the_session_without_leaking_the_row_secret(): void
    {
        $this->configureGateway();
        $session = $this->startRustSession();

        $response = $this->actingAs($this->admin)
            ->get(route('remote-sessions.viewer', $session))
            ->assertOk()
            ->assertSee('id="screen"', false)
            ->assertSee(route('remote-sessions.connect', $session), false)
            ->assertSee($session->uuid, false)
            ->assertDontSee($session->session_token);
    }

    public function test_connect_hands_the_browser_a_signed_gateway_token_and_keeps_the_row_secret(): void
    {
        $this->configureGateway();
        $session = $this->startRustSession();

        $response = $this->actingAs($this->admin)
            ->postJson(route('remote-sessions.connect', $session))
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('data.sid', $session->uuid)
            ->assertJsonPath('data.view_only', true)
            ->assertJsonPath('data.role', 'viewer');

        $data = $response->json('data');
        $this->assertArrayNotHasKey('session_token', $data);
        $this->assertNotSame($session->session_token, $data['viewer_token']);
        $this->assertStringEndsWith('/ws/viewer', $data['gateway_ws']);

        // Sessions created outside Live Fleet have no engine command; the keys
        // are still present so the viewer can poll when Gap 2 queued one.
        $this->assertArrayHasKey('engine_command_id', $data);
        $this->assertArrayHasKey('engine_command_status_url', $data);

        // The token the gateway will verify: signature, role and sid all check
        // out against this session's row.
        $claims = RemoteSessionToken::verify($data['viewer_token'], 'viewer');
        $this->assertSame($session->uuid, $claims['sid']);

        $this->assertDatabaseHas('remote_session_events', [
            'remote_session_id' => $session->id,
            'event_type' => 'connection_started',
        ]);
    }

    public function test_connect_refuses_a_session_that_is_no_longer_active(): void
    {
        $this->configureGateway();
        $session = $this->startRustSession(['active' => false]);

        $this->actingAs($this->admin)
            ->postJson(route('remote-sessions.connect', $session))
            ->assertStatus(410);
    }

    public function test_rotate_and_revoke_redirect_plain_form_posts(): void
    {
        $session = $this->startRustSession();

        $this->actingAs($this->admin)
            ->post(route('remote-sessions.rotate', $session))
            ->assertRedirect();

        $this->actingAs($this->admin)
            ->post(route('remote-sessions.revoke', $session))
            ->assertRedirect();

        $this->assertFalse(RemoteSession::find($session->id)->active);
    }

    public function test_rotate_still_answers_json_for_xhr_callers(): void
    {
        $session = $this->startRustSession();

        $this->actingAs($this->admin)
            ->postJson(route('remote-sessions.rotate', $session))
            ->assertOk()
            ->assertJsonPath('ok', true);

        $this->assertNotSame($session->session_token, RemoteSession::find($session->id)->session_token);
    }

    public function test_the_session_management_pages_render(): void
    {
        $session = $this->startRustSession();

        $this->actingAs($this->admin)
            ->get(route('remote-sessions.index'))
            ->assertOk()
            ->assertSee($session->uuid, false)
            ->assertDontSee($session->session_token);

        $this->actingAs($this->admin)
            ->get(route('remote-sessions.show', $session))
            ->assertOk()
            ->assertSee($session->uuid, false)
            ->assertDontSee($session->session_token)
            ->assertSee(route('remote-sessions.viewer', $session), false);
    }
}
