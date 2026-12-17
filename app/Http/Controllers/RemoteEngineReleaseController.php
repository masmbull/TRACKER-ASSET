<?php

namespace App\Http\Controllers;

use App\Models\RemoteEngineRelease;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Centrally managed tracker-remote-engine.exe — upload from Releases and
 * download by agents when a Rust Remote session starts.
 */
class RemoteEngineReleaseController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'version' => ['required', 'string', 'max:64', 'regex:/\d+(?:\.\d+)*/'],
            'notes' => ['nullable', 'string', 'max:500'],
            'binary' => ['required', 'file', 'max:131072'],
        ], [
            'version.regex' => 'The version needs a number in it, like 0.1.0.',
            'binary.max' => 'The engine binary may not be larger than 128 MB.',
        ]);

        $upload = $request->file('binary');
        $real = $upload->getRealPath();

        if (! is_string($real) || ! $this->looksLikePe($real)) {
            return back()->withInput()->with('error', 'That file is not a Windows executable (no MZ header). Build tracker-remote-engine.exe and upload it.');
        }

        $version = trim((string) $validated['version']);

        if (RemoteEngineRelease::where('version', $version)->exists()) {
            return back()->withInput()->with('error', "Engine release {$version} already exists. Bump the version or delete the old one first.");
        }

        $size = (int) $upload->getSize();
        $sha = (string) hash_file('sha256', $real);
        $path = 'agent/engine/'.$version.'-'.substr($sha, 0, 12).'.exe';
        Storage::disk('local')->putFileAs('agent/engine', $upload, basename($path));

        RemoteEngineRelease::ship($version, $path, $size, $sha, $validated['notes'] ?? null);

        return redirect()->route('agent.releases')
            ->with('success', "Rust Remote engine {$version} uploaded (".number_format($size / 1024 / 1024, 1).' MB) and is now current.');
    }

    /**
     * Public download for agents (same pattern as agent releases).
     */
    public function download(Request $request, RemoteEngineRelease $engine): Response|StreamedResponse
    {
        $path = $engine->absolutePath();

        if ($path === null || ! is_file($path)) {
            return response("Engine release {$engine->version} has no stored binary.", 404);
        }

        set_time_limit(0);
        $size = filesize($path);

        return response()->streamDownload(function () use ($path) {
            $handle = fopen($path, 'rb');
            if ($handle === false) {
                return;
            }
            fpassthru($handle);
            fclose($handle);
        }, 'tracker-remote-engine.exe', [
            'Content-Type' => 'application/vnd.microsoft.portable-executable',
            'Content-Length' => $size,
            'X-Engine-Version' => $engine->version,
            'X-Engine-Sha256' => $engine->sha256,
            'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0',
            'Pragma' => 'no-cache',
            'Expires' => '0',
        ]);
    }

    /** Current engine shortcut used when the payload does not pin a release. */
    public function downloadCurrent(): Response|StreamedResponse
    {
        $current = RemoteEngineRelease::current();

        if ($current === null || ! $current->hasBinary()) {
            return response('No Rust Remote engine has been published yet.', 404);
        }

        return $this->download(request(), $current);
    }

    private function looksLikePe(string $path): bool
    {
        $handle = fopen($path, 'rb');
        if ($handle === false) {
            return false;
        }
        $magic = fread($handle, 2);
        fclose($handle);

        return $magic === 'MZ';
    }
}
