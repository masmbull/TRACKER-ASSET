<?php

namespace App\Console\Commands;

use App\Models\AgentRelease;
use App\Support\AgentBootstrap;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

/**
 * Download a published TrackerAgent.exe from the GitHub Release and register
 * it locally. This is the deployment counterpart to the agent-release workflow:
 * CI builds the binary, the server pulls it without needing a dotnet SDK.
 */
class AgentPullCommand extends Command
{
    protected $signature = 'agent:pull
        {version? : Release version (csproj or full ProductVersion); defaults to the image csproj}
        {--latest : Pull the newest agent-* GitHub Release regardless of local rows}';

    protected $description = 'Download a published TrackerAgent.exe and register it as the current release';

    public function handle(): int
    {
        $token = getenv('GITHUB_TOKEN') ?: getenv('GH_TOKEN') ?: null;
        $apiHeaders = [
            'Accept' => 'application/vnd.github+json',
            'User-Agent' => 'TRACKER-ASSET-agent-pull',
        ];
        if ($token) {
            $apiHeaders['Authorization'] = 'Bearer '.$token;
        }

        $requested = trim((string) ($this->argument('version') ?: ''));
        if ($requested === '') {
            $requested = (string) (AgentBootstrap::shippedVersion() ?? '');
        }

        if ($this->option('latest') || $requested === '') {
            $resolved = $this->resolveLatestGithubRelease($apiHeaders);
        } else {
            $resolved = $this->resolveGithubRelease($requested, $apiHeaders);
        }

        if ($resolved === null) {
            $this->error(
                $requested === ''
                    ? 'No agent-* GitHub Release found.'
                    : "No GitHub Release found for agent-{$requested} (exact or agent-{$requested}+…). Publish via agent-release.yml first."
            );

            return self::FAILURE;
        }

        [$tag, $version, $assetUrl] = $resolved;
        $this->info("Downloading TrackerAgent {$version} from GitHub Release {$tag}...");

        $downloadHeaders = [
            'Accept' => 'application/octet-stream',
            'User-Agent' => 'TRACKER-ASSET-agent-pull',
        ];
        if ($token) {
            $downloadHeaders['Authorization'] = 'Bearer '.$token;
        }

        $response = Http::withHeaders($downloadHeaders)->timeout(300)->get($assetUrl);

        if (! $response->successful()) {
            $this->error("Download failed with HTTP {$response->status()} from {$assetUrl}. The release may be private - set GITHUB_TOKEN.");

            return self::FAILURE;
        }

        $binary = $response->body();
        if (! str_starts_with($binary, 'MZ')) {
            $this->error('Downloaded file is not a Windows executable (no MZ header).');

            return self::FAILURE;
        }

        $sha = hash('sha256', $binary);
        $stored = 'agent/releases/'.$version.'-'.substr($sha, 0, 12).'.exe';
        Storage::disk('local')->put($stored, $binary);
        Storage::disk('local')->put('agent/TrackerAgent.exe', $binary);

        // Activate (or create) this version as current so /agent/download and
        // Live Fleet Update advertise the build we just pulled — not a lagging
        // 1.7.55 row that still had a file on disk.
        AgentRelease::query()->update(['is_current' => false]);
        $release = AgentRelease::query()->firstOrNew(['version' => $version]);
        $release->fill([
            'file_path' => $stored,
            'file_size' => strlen($binary),
            'sha256' => $sha,
            'is_current' => true,
            'released_at' => $release->released_at ?? now(),
            'notes' => $release->notes ?? 'Pulled from GitHub Release '.$tag,
        ]);
        $release->save();

        $this->info('Stored '.$version.' ('.number_format(strlen($binary) / 1024 / 1024, 1).' MB).');
        $this->line('SHA-256: '.$sha);
        $this->comment('The agent download route now serves this build.');

        return self::SUCCESS;
    }

    /**
     * @return array{0: string, 1: string, 2: string}|null tag, version, asset URL
     */
    private function resolveGithubRelease(string $requested, array $apiHeaders): ?array
    {
        $normalized = AgentRelease::normalize($requested);
        $exactTag = 'agent-'.$requested;

        // Exact tag first (agent-1.7.59 or agent-1.7.62+hash).
        $exact = $this->fetchReleaseByTag($exactTag, $apiHeaders);
        if ($exact !== null) {
            return $exact;
        }

        // CI tags ProductVersion with +SourceRevisionId while deploy/sync often
        // only know the csproj "1.7.62". List releases and take the newest match.
        try {
            $api = Http::withHeaders($apiHeaders)->timeout(30)
                ->get('https://api.github.com/repos/masmbull/TRACKER-ASSET/releases', [
                    'per_page' => 30,
                ]);
        } catch (\Throwable) {
            return null;
        }

        if (! $api->successful()) {
            return null;
        }

        $prefix = 'agent-'.$normalized;
        $match = collect($api->json() ?: [])
            ->filter(function (array $release) use ($prefix) {
                $tag = (string) ($release['tag_name'] ?? '');

                return $tag === $prefix || str_starts_with($tag, $prefix.'+');
            })
            ->sortByDesc(fn (array $release) => (string) ($release['published_at'] ?? ''))
            ->first();

        if (! is_array($match)) {
            return null;
        }

        return $this->releaseTuple($match);
    }

    /**
     * @return array{0: string, 1: string, 2: string}|null
     */
    private function resolveLatestGithubRelease(array $apiHeaders): ?array
    {
        try {
            $api = Http::withHeaders($apiHeaders)->timeout(30)
                ->get('https://api.github.com/repos/masmbull/TRACKER-ASSET/releases', [
                    'per_page' => 30,
                ]);
        } catch (\Throwable) {
            return null;
        }

        if (! $api->successful()) {
            return null;
        }

        $match = collect($api->json() ?: [])
            ->filter(fn (array $release) => str_starts_with((string) ($release['tag_name'] ?? ''), 'agent-'))
            ->sortByDesc(fn (array $release) => (string) ($release['published_at'] ?? ''))
            ->first();

        return is_array($match) ? $this->releaseTuple($match) : null;
    }

    /**
     * @return array{0: string, 1: string, 2: string}|null
     */
    private function fetchReleaseByTag(string $tag, array $apiHeaders): ?array
    {
        try {
            $api = Http::withHeaders($apiHeaders)->timeout(30)
                ->get('https://api.github.com/repos/masmbull/TRACKER-ASSET/releases/tags/'.$tag);
        } catch (\Throwable) {
            return null;
        }

        if (! $api->successful()) {
            return null;
        }

        $body = $api->json();

        return is_array($body) ? $this->releaseTuple($body) : null;
    }

    /**
     * @param  array<string, mixed>  $release
     * @return array{0: string, 1: string, 2: string}|null
     */
    private function releaseTuple(array $release): ?array
    {
        $tag = (string) ($release['tag_name'] ?? '');
        if ($tag === '' || ! str_starts_with($tag, 'agent-')) {
            return null;
        }

        $asset = collect($release['assets'] ?? [])
            ->first(fn ($a) => is_array($a) && strtolower((string) ($a['name'] ?? '')) === 'trackeragent.exe');

        if (! is_array($asset) || empty($asset['browser_download_url'])) {
            return null;
        }

        return [$tag, substr($tag, strlen('agent-')), (string) $asset['browser_download_url']];
    }
}
