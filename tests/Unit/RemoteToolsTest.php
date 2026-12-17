<?php

namespace Tests\Unit;

use App\Models\AgentFingerprint;
use App\Models\AgentTelemetry;
use App\Support\RemoteTools;
use Tests\TestCase;

class RemoteToolsTest extends TestCase
{
    /** @param array<string, mixed> $payload */
    private function tools(array $payload = [], ?AgentFingerprint $fingerprint = null): array
    {
        return RemoteTools::availability(
            new AgentTelemetry(['payload' => $payload]),
            $fingerprint
        );
    }

    public function test_the_dropdown_order_is_rustdesk_ultraviewer_meshcentral(): void
    {
        $this->assertSame(
            [RemoteTools::RUSTDESK, RemoteTools::ULTRAVIEWER, RemoteTools::MESHCENTRAL, RemoteTools::RUST_REMOTE],
            RemoteTools::keys()
        );
        $this->assertSame(RemoteTools::ULTRAVIEWER, RemoteTools::normalize(null));
        $this->assertSame(RemoteTools::RUSTDESK, RemoteTools::normalize(' RUSTDESK '));
        $this->assertFalse(RemoteTools::isSupported('teamviewer'));
    }

    public function test_an_explicit_agent_report_marks_a_tool_ready(): void
    {
        config()->set('services.remote.meshcentral_url', 'https://mesh.example.com');

        $tools = $this->tools(['remote_tools' => ['rustdesk', 'meshcentral', 'rust_remote']]);

        $this->assertSame('ready', $tools[RemoteTools::RUSTDESK]['state']);
        $this->assertSame('ready', $tools[RemoteTools::MESHCENTRAL]['state']);
        $this->assertSame('unknown', $tools[RemoteTools::ULTRAVIEWER]['state']);
        $this->assertSame('ready', $tools[RemoteTools::RUST_REMOTE]['state']);
    }

    public function test_installed_software_is_enough_to_detect_a_tool(): void
    {
        $fingerprint = new AgentFingerprint([
            'software_count' => 120,
            'payload' => ['software' => [
                ['name' => 'RustDesk 1.4.0'],
                ['name' => 'UltraViewer 6.5'],
                ['name' => 'Google Chrome'],
            ]],
        ]);

        $tools = $this->tools([], $fingerprint);

        $this->assertSame('ready', $tools[RemoteTools::RUSTDESK]['state']);
        $this->assertSame('ready', $tools[RemoteTools::ULTRAVIEWER]['state']);
        $this->assertSame('missing', $tools[RemoteTools::MESHCENTRAL]['state']);
        $this->assertSame('unknown', $tools[RemoteTools::RUST_REMOTE]['state']);
    }

    public function test_an_inventory_without_the_tool_says_missing_but_no_inventory_says_unknown(): void
    {
        $scanned = $this->tools(['software' => [['name' => 'Google Chrome']]]);
        $unscanned = $this->tools();

        $this->assertSame('missing', $scanned[RemoteTools::ULTRAVIEWER]['state']);
        $this->assertSame('unknown', $unscanned[RemoteTools::ULTRAVIEWER]['state']);
        $this->assertSame('No scan data yet', $unscanned[RemoteTools::ULTRAVIEWER]['hint']);
        $this->assertSame('unknown', $unscanned[RemoteTools::RUST_REMOTE]['state']);
    }

    public function test_a_reported_id_marks_the_tool_ready_and_is_whitelisted(): void
    {
        $tools = $this->tools(['rustdesk_id' => '12 34–56']);

        $this->assertSame('ready', $tools[RemoteTools::RUSTDESK]['state']);
        $this->assertSame('123456', $tools[RemoteTools::RUSTDESK]['id']);
    }

    public function test_meshcentral_needs_a_configured_console(): void
    {
        config()->set('services.remote.meshcentral_url', null);
        $this->assertSame('unconfigured', $this->tools(['meshcentral_installed' => true])[RemoteTools::MESHCENTRAL]['state']);

        config()->set('services.remote.meshcentral_url', 'https://mesh.example.com/');
        $this->assertSame('ready', $this->tools(['meshcentral_installed' => true])[RemoteTools::MESHCENTRAL]['state']);
        $this->assertSame('unknown', $this->tools(['meshcentral_installed' => true])[RemoteTools::RUST_REMOTE]['state']);
    }

    public function test_connection_urls_are_built_without_credentials(): void
    {
        config()->set('services.remote.meshcentral_url', 'https://mesh.example.com/meshcentral');

        $this->assertSame('rustdesk://123456789', RemoteTools::rustDeskUrl('123456789'));
        $this->assertNull(RemoteTools::rustDeskUrl(null));
        $this->assertSame(
            'https://mesh.example.com/meshcentral?viewmode=11&gotonode=abcd%40node',
            RemoteTools::meshCentralUrl('abcd@node')
        );
        $this->assertSame(
            'https://mesh.example.com/meshcentral?viewmode=11',
            RemoteTools::meshCentralUrl()
        );
    }

    public function test_a_non_http_meshcentral_url_is_ignored(): void
    {
        config()->set('services.remote.meshcentral_url', 'javascript:alert(1)');

        $this->assertNull(RemoteTools::meshCentralUrl('abcd'));
    }
}
