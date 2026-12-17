<?php

namespace App\Support;

use App\Models\AgentRelease;
use Illuminate\Support\Facades\URL;

/**
 * The out-of-band agent replacement path, shared by the fleet controller and
 * the agent's ack endpoint.
 *
 * A device whose built-in updater fails must not need somebody to walk over to
 * it: the ack handler re-queues exactly this payload so the next poll performs
 * the proven SYSTEM swap instead.
 */
class AgentBootstrap
{
    /**
     * The oldest build whose own updater can be trusted for future versions.
     *
     * 1.7.52 is the first one that renames the running exe instead of killing
     * it, and that resets a stuck task with /End before /Run. Everything below
     * it gets this bootstrap instead: 1.7.44-1.7.46 could not swap at all, and
     * 1.7.47-1.7.51 could leave a machine with no tray or no daemon.
     */
    public const MIN_SELF_UPDATE_VERSION = '1.7.52';

    /** Payload for the bootstrap script command. */
    public static function payload(?string $createdBy = null): array
    {
        $url = self::downloadUrl();
        $body = str_replace('__TRACKER_SERVER_URL__', $url, ScriptPresets::AGENT_BOOTSTRAP);

        return [
            'script_name' => 'tracker-agent-bootstrap.ps1',
            'script_type' => 'powershell',
            'script_body' => $body,
            'working_directory' => 'C:\\Temp\\Scripts',
            // The swap stops the SYSTEM daemon and clears a deny ACL. A script
            // left at current-user was claimed by the tray and failed on both.
            'run_as' => 'system',
            'timeout_seconds' => 900,
            'sha256' => hash('sha256', $body),
            'trigger' => 'once',
            'notes' => 'agent-bootstrap',
            'created_by' => $createdBy ?? 'system',
        ];
    }

    /**
     * Download URL with a version marker, so a proxy cache can never serve an
     * old binary to an agent.
     *
     * The download route ignores unknown query parameters, but a CDN keys its
     * cache on the full URL. A marker derived from the build actually shipped
     * gives every release a distinct URL: the agent cannot hit the entry that
     * still holds the previous build. Combined with no-store headers on the
     * response, both an existing stale entry and a future one are bypassed.
     */
    public static function downloadUrl(?string $version = null): string
    {
        $version ??= self::shippedVersion() ?? 'unknown';

        return URL::route('agent.download.latest').'?v='.rawurlencode($version);
    }

    /** The version of the agent binary carried by this deployment. */
    public static function shippedVersion(): ?string
    {
        $csproj = base_path('agent/TrackerAgent/TrackerAgent.csproj');

        if (! is_file($csproj) ||
            ! preg_match('/<Version>([^<]+)<\/Version>/', (string) file_get_contents($csproj), $match)) {
            return null;
        }

        return AgentRelease::normalize(trim($match[1]));
    }

    /**
     * The version a self-update from this deployment will actually install.
     *
     * Mirrors the download route's resolution: a current release binary wins
     * only when it is at least as new as the image's csproj. A lagging registry
     * (1.7.55 still current while the image is 1.7.62) used to be served
     * verbatim — Live Fleet "Update" then offered a downgrade the agent refuses.
     *
     * '0' means unknown; callers must not treat it as a real version.
     */
    public static function servedVersion(): string
    {
        $shipped = static::shippedVersion() ?? '0';
        $current = AgentRelease::current();

        if ($current !== null && $current->hasBinary()) {
            $release = AgentRelease::normalize($current->version);
            // Only skip a lagging ProductVersion; unparseable test/stub tags stay.
            if ($release === '0' || $shipped === '0' || version_compare($release, $shipped, '>=')) {
                return $release !== '0' ? $release : AgentRelease::normalize((string) $current->version);
            }
        }

        if ($shipped !== '0') {
            return $shipped;
        }

        return AgentRelease::normalize((string) ($current?->version ?? ''));
    }

    /**
     * True when the current release row has a binary that is safe to serve
     * (exists on disk and is not older than the version baked into this image).
     */
    public static function currentReleaseIsServable(): bool
    {
        $current = AgentRelease::current();
        if ($current === null || ! $current->hasBinary()) {
            return false;
        }

        $shipped = static::shippedVersion() ?? '0';
        if ($shipped === '0') {
            return true;
        }

        $release = AgentRelease::normalize($current->version);
        // Stub / non-semver release tags (tests) are intentional registry rows.
        if ($release === '0') {
            return true;
        }

        return version_compare($release, $shipped, '>=');
    }
}
