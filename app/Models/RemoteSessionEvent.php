<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Database\Eloquent\Model;

class RemoteSessionEvent extends Model
{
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