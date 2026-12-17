<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

/**
 * One shipped build of tracker-remote-engine.exe (the Windows WebRTC sidecar).
 *
 * Mirrored after AgentRelease so the fleet can pull a centrally managed engine
 * the same way it pulls agent updates — no manual copy onto each laptop.
 */
class RemoteEngineRelease extends Model
{
    protected $fillable = [
        'version',
        'notes',
        'file_path',
        'file_size',
        'sha256',
        'is_current',
        'released_at',
    ];

    protected function casts(): array
    {
        return [
            'released_at' => 'datetime',
            'is_current' => 'boolean',
        ];
    }

    public static function current(): ?self
    {
        return static::query()->where('is_current', true)->latest('released_at')->first()
            ?? static::query()->latest('released_at')->first();
    }

    /**
     * Register a new engine build as current. Exactly one row stays current.
     */
    public static function ship(
        string $version,
        string $filePath,
        int $fileSize,
        string $sha256,
        ?string $notes = null,
    ): self {
        static::query()->update(['is_current' => false]);

        return static::create([
            'version' => $version,
            'notes' => $notes,
            'file_path' => $filePath,
            'file_size' => $fileSize,
            'sha256' => $sha256,
            'released_at' => now(),
            'is_current' => true,
        ]);
    }

    public function absolutePath(): ?string
    {
        if (blank($this->file_path)) {
            return null;
        }

        return Storage::disk('local')->path($this->file_path);
    }

    public function hasBinary(): bool
    {
        $path = $this->absolutePath();

        return $path !== null && is_file($path);
    }

    /** Public download URL agents use when ensuring the sidecar. */
    public function downloadUrl(): string
    {
        return route('agent.engine.download', $this).'?v='.rawurlencode($this->version);
    }
}
