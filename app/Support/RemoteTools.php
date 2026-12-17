<?php

namespace App\Support;

use App\Models\AgentFingerprint;
use App\Models\AgentTelemetry;

/**
 * The remote tools offered by the fleet's Remote dropdown, in priority order.
 *
 * Only UltraViewer needs a credential read from the agent. RustDesk connects
 * through its own registered `rustdesk://` handler and MeshCentral through the
 * browser, so neither needs a script - and, importantly, neither needs a setup
 * script shipped from this app. The old RustDesk setup script carried a server
 * key in a public download; that mistake is not repeated here.
 *
 * Availability is an observation, never an installation: it is derived from
 * what the device already reported in telemetry and in its deep inventory. A
 * missing tool is shown as missing, not silently enabled or silently removed.
 *
 * rust_remote is ready only when the agent reports it in remote_tools (the
 * engine sidecar is present). Until then it stays "unknown" so an older agent
 * can still be asked to start a session — the command fails cleanly on the
 * device if the exe is missing, instead of the dropdown blocking the attempt.
 */
final class RemoteTools
{
    public const RUSTDESK = 'rustdesk';

    public const ULTRAVIEWER = 'ultraviewer';

    public const MESHCENTRAL = 'meshcentral';

    public const RUST_REMOTE = 'rust_remote';

    /** The order of the dropdown. Keep this list the single source of truth. */
    public const DEFINITIONS = [
        self::RUSTDESK => [
            'label' => 'RustDesk',
            'description' => 'Opens a session with the ID the device reported.',
        ],
        self::ULTRAVIEWER => [
            'label' => 'UltraViewer',
            'description' => 'Reads the live ID and password from the device.',
        ],
        self::MESHCENTRAL => [
            'label' => 'MeshCentral',
            'description' => 'Opens the device in the MeshCentral web console.',
        ],
        self::RUST_REMOTE => [
            'label' => 'Rust Remote',
            'description' => 'Browser-based remote desktop via WebRTC',
        ],
    ];

    /** Registry DisplayName fragments that mean a tool is installed. */
    private const SOFTWARE_SIGNATURES = [
        self::RUSTDESK => ['rustdesk'],
        self::ULTRAVIEWER => ['ultraviewer', 'duckfabulous'],
        self::MESHCENTRAL => ['meshcentral', 'mesh commander', 'mesh agent'],
    ];

    /** Only the original 3 tools have dedicated telemetry fields ({tool}_installed,
     *  {tool}_id). New tools show "unknown" until agents report them. */
    private const ORIGINAL_TOOLS = [
        self::RUSTDESK,
        self::ULTRAVIEWER,
        self::MESHCENTRAL,
    ];

    /** @return list<string> */
    public static function keys(): array
    {
        return array_keys(self::DEFINITIONS);
    }

    public static function isSupported(mixed $tool): bool
    {
        return is_string($tool) && array_key_exists(strtolower(trim($tool)), self::DEFINITIONS);
    }

    /**
     * Unknown or crafted tool values fall back to the long-standing default.
     * Callers validating input with `Rule::in` should never reach this path, but
     * an internal caller passing null still gets a usable tool.
     */
    public static function normalize(mixed $tool): string
    {
        $value = is_string($tool) ? strtolower(trim($tool)) : '';

        return self::isSupported($value) ? $value : self::ULTRAVIEWER;
    }

    /**
     * What one device can actually open right now.
     *
     * `ready` means the device reported the tool, `missing` means it reported an
     * inventory that does not contain it, `unknown` means no inventory reached
     * us yet (older agents) and `unconfigured` means MeshCentral is installed but
     * this server has no console URL to open.
     *
     * New tools that have not yet been integrated with the agent will show as
     * "unknown" because there is no dedicated telemetry for them yet.
     *
     * @return array<string, array{state: string, label: string, id: ?string, hint: string}>
     */
    public static function availability(?AgentTelemetry $telemetry, ?AgentFingerprint $fingerprint = null): array
    {
        $payload = $telemetry?->payload ?? [];
        // The agent sends its inventory in the deep report and sometimes in the
        // heartbeat too. Both are observations of the same machine, so merge
        // them rather than trusting only one of the two paths.
        $inventory = array_merge(
            self::softwareNames($fingerprint?->payload ?? []),
            self::softwareNames($payload)
        );
        $hasInventory = $inventory !== [] || ($fingerprint?->software_count ?? 0) > 0;
        $reported = self::normalizeList($payload['remote_tools'] ?? null);

        $ids = [
            self::RUSTDESK => $payload['rustdesk_id'] ?? null,
            self::ULTRAVIEWER => $payload['ultraviewer_id'] ?? null,
            self::MESHCENTRAL => $payload['meshcentral_node_id'] ?? null,
        ];

        $result = [];
        foreach (self::DEFINITIONS as $tool => $definition) {
            // rust_remote (and any future sidecar tool) is advertised only via
            // remote_tools. Ready when reported; otherwise unknown so Gap 2 can
            // still queue a start against an agent that has not heartbeated the
            // engine yet. Never "missing" here — that would block the dropdown.
            if (! in_array($tool, self::ORIGINAL_TOOLS, true)) {
                $reportedTool = in_array($tool, $reported, true);
                $state = $reportedTool ? 'ready' : 'unknown';

                $result[$tool] = [
                    'state' => $state,
                    'label' => $definition['label'],
                    'id' => null,
                    'hint' => self::hint($state),
                ];

                continue;
            }

            $reportedTool = in_array($tool, $reported, true);

            $hasInstalledField = isset($payload[$tool.'_installed']) && $payload[$tool.'_installed'] === true;
            $idPresent = array_key_exists($tool, $ids) && $ids[$tool] !== null;
            $matchesSoftware = self::matchesSoftware($inventory, self::SOFTWARE_SIGNATURES[$tool]);

            $detected = $reportedTool
                || $hasInstalledField
                || $idPresent
                || $matchesSoftware;

            $state = match (true) {
                ! $detected && $hasInventory => 'missing',
                ! $detected => 'unknown',
                $tool === self::MESHCENTRAL && blank(config('services.remote.meshcentral_url')) => 'unconfigured',
                default => 'ready',
            };

            $result[$tool] = [
                'state' => $state,
                'label' => $definition['label'],
                'id' => $idPresent ? self::cleanId($ids[$tool], $tool) : null,
                'hint' => self::hint($state),
            ];
        }

        return $result;
    }

    /** RustDesk's own protocol handler starts a connection from an ID. */
    public static function rustDeskUrl(?string $id): ?string
    {
        if (blank($id)) {
            return null;
        }

        return 'rustdesk://'.$id;
    }

    /**
     * MeshCentral accepts a hex or encoded node id in `gotonode` (v0.6.20+).
     * Without an id the console still opens; the operator picks the device.
     */
    public static function meshCentralUrl(?string $nodeId = null): ?string
    {
        $base = rtrim(trim((string) config('services.remote.meshcentral_url')), '/');

        if ($base === '' || ! preg_match('#^https?://#i', $base)) {
            return null;
        }

        $query = ['viewmode' => 11];
        if (filled($nodeId)) {
            $query['gotonode'] = $nodeId;
        }

        return $base.(str_contains($base, '?') ? '&' : '?').http_build_query($query);
    }

    private static function cleanId(mixed $value, string $tool): ?string
    {
        if (! is_scalar($value)) {
            return null;
        }

        // MeshCentral node ids use @ and $ in their encoded form; RustDesk ids
        // are plain alphanumerics. Whitelisting keeps either out of a URL that
        // could otherwise become a different scheme or a query injection.
        $pattern = $tool === self::MESHCENTRAL ? '/[^A-Za-z0-9@$._-]/' : '/[^A-Za-z0-9_-]/';
        $cleaned = preg_replace($pattern, '', (string) $value);

        return $cleaned === '' || $cleaned === null ? null : $cleaned;
    }

    /** @param array<mixed> $payload */
    private static function softwareNames(array $payload): array
    {
        $names = [];
        foreach ([$payload['software'] ?? [], $payload['installed_software'] ?? []] as $list) {
            if (! is_array($list)) {
                continue;
            }

            foreach ($list as $entry) {
                if (is_string($entry)) {
                    $names[] = $entry;
                } elseif (is_array($entry)) {
                    $names[] = (string) ($entry['name'] ?? '');
                }
            }
        }

        return array_values(array_filter(array_map('trim', $names), static fn (string $name): bool => $name !== ''));
    }

    /** @return list<string> */
    private static function normalizeList(mixed $value): array
    {
        $items = match (true) {
            is_array($value) => $value,
            is_string($value) => preg_split('/[,\s]+/', $value) ?: [],
            default => [],
        };

        return array_values(array_filter(array_map(
            static fn (mixed $item): string => strtolower(trim((string) $item)),
            $items
        )));
    }

    /** @param list<string> $signatures */
    private static function matchesSoftware(array $inventory, array $signatures): bool
    {
        foreach ($inventory as $name) {
            $lower = strtolower($name);
            foreach ($signatures as $signature) {
                if (str_contains($lower, $signature)) {
                    return true;
                }
            }
        }

        return false;
    }

    private static function hint(string $state): string
    {
        return match ($state) {
            'ready' => 'Detected on device',
            'missing' => 'Not installed',
            'unconfigured' => 'Server not configured',
            default => 'No scan data yet',
        };
    }
}
