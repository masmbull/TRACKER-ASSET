<?php

namespace App\Console\Commands;

use App\Models\RemoteEngineRelease;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/**
 * Publish a built tracker-remote-engine.exe into private storage so the
 * fleet can download it centrally (no manual copy onto each laptop).
 *
 *   php artisan remote:publish-engine path/to/tracker-remote-engine.exe --version=0.1.0
 */
class PublishRemoteEngineCommand extends Command
{
    protected $signature = 'remote:publish-engine
        {path : Absolute path to tracker-remote-engine.exe}
        {--version= : Version label (defaults to file ProductVersion or 0.1.0)}
        {--notes= : Optional release notes}';

    protected $description = 'Ship a Rust Remote engine binary for agents to download';

    public function handle(): int
    {
        $path = (string) $this->argument('path');

        if (! is_file($path)) {
            $this->error("File not found: {$path}");

            return self::FAILURE;
        }

        $handle = fopen($path, 'rb');
        $magic = $handle ? fread($handle, 2) : false;
        if ($handle) {
            fclose($handle);
        }
        if ($magic !== 'MZ') {
            $this->error('Not a Windows PE executable (missing MZ header).');

            return self::FAILURE;
        }

        $version = trim((string) ($this->option('version') ?: '0.1.0'));
        if (RemoteEngineRelease::where('version', $version)->exists()) {
            $this->error("Version {$version} already exists.");

            return self::FAILURE;
        }

        $size = (int) filesize($path);
        $sha = (string) hash_file('sha256', $path);
        $dest = 'agent/engine/'.$version.'-'.substr($sha, 0, 12).'.exe';

        Storage::disk('local')->put($dest, fopen($path, 'rb'));
        RemoteEngineRelease::ship($version, $dest, $size, $sha, $this->option('notes'));

        $this->info("Published engine {$version} (".number_format($size / 1024 / 1024, 1).' MB, sha256='.substr($sha, 0, 12).'…).');
        $this->line('Download: '.route('agent.engine.download.latest'));

        return self::SUCCESS;
    }
}
