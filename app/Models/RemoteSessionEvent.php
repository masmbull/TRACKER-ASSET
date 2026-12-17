<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RemoteSessionEvent extends Model
{
    /**
     * The table only records when an event happened (`created_at`); events are
     * append-only, so there is nothing an `updated_at` could ever describe.
     */
    public const UPDATED_AT = null;

    protected $fillable = [
        'remote_session_id',
        'event_type',
        'detail',
        'metadata',
    ];

    protected function casts(): array
    {
        return [
            'metadata' => 'json',
        ];
    }

    /**
     * The remote session this event belongs to.
     */
    public function remoteSession(): BelongsTo
    {
        return $this->belongsTo(RemoteSession::class);
    }
}
