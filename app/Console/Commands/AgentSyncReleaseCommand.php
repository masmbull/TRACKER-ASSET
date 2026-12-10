<?php

namespace App\Console\Commands;

use App\Models\AgentRelease;
use Illuminate\Console\Command;

/**
 * Register the agent version baked into this image as the current release.
 *
 * The Releases page reads the agent_releases table, and that table used to be
 * filled only by uploading an exe by hand - so a deploy could ship a newer
 * agent while the page (and the "outdated" comparison built on it) still named
 * an older one. Running this at container start keeps the two in step: one
 * deploy, one version, everywhere.
 */
class AgentSyncReleaseCommand extends Command
{
    protected $signature = 'agent:sync-release';

    protected $description = 'Register the agent version built into this image as the current release';

    public function handle(): int
    {
        // The source ships inside the image (the Dockerfile copies the whole
        // project), so the version can be read without the build artifacts.
        $csproj = base_path('agent/TrackerAgent/TrackerAgent.csproj');

        if (! is_file($csproj)) {
            $this->info('No agent project in this image; nothing to sync.');

            return self::SUCCESS;
        }

        if (! preg_match('/<Version>([^<]+)<\/Version>/', (string) file_get_contents($csproj), $match)) {
            $this->warn('Version not found in TrackerAgent.csproj; nothing to sync.');

            return self::SUCCESS;
        }

        $version = trim($match[1]);
        $current = AgentRelease::current();

        // Idempotent: a restart or a redeploy of the same build must not add a
        // duplicate row (and must not unset the current one).
        if ($current !== null && AgentRelease::normalize($current->version) === AgentRelease::normalize($version)) {
            $this->info("Agent release {$version} is already current.");

            return self::SUCCESS;
        }

        AgentRelease::ship($version, 'Shipped in this deployment.');

        $this->info("Registered agent {$version} as the current release.");

        return self::SUCCESS;
    }
}
