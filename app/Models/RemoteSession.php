<?php

namespace App\Models;

use App\Models\Scope\Scope;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Database\Eloquent\Model;

class RemoteSession extends Model
{
    protected $fillable = [
        'asset_id',
        'agent_api_token_id',
        'session_token',
        'role',
        'view_only',
        'active',
        'expires_at',
        'ip_address',
        'user_agent',
    ];

    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'active' => 'boolean',
            'ip_address' => 'string',
            'user_agent' => 'string',
        ];
    }

    /**
     * The asset associated with this remote session.
     */
    public function asset(): BelongsTo
    {
        return $this->belongsTo(Asset::class);
    }

    /**
     * The agent API token that created this session.
     */
    public function agentApiToken(): BelongsTo
    {
        return $this->belongsTo(AgentApiToken::class);
    }

    /**
     * Check if the session has expired.
     */
    public function isExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }

    /**
     * Check if the session is still active.
     */
    public function isActive(): bool
    {
        return $this->active && ! $this->isExpired();
    }

    /**
     * Get the session events for this remote session.
     */
    public function events(): HasMany
    {
        return $this->hasMany(RemoteSessionEvent::class)->latest('created_at');
    }
}