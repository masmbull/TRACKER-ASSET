<?php

namespace App\Policies;

use App\Models\RemoteSession;
use App\Models\User;

/**
 * Authorization rules for remote session records (PRD §27, §28).
 *
 * Roles:
 *  - admin      : full access (view, create, rotate, revoke)
 *  - support    : view, create, rotate
 *  - technician : view own sessions, input events
 *  - viewer     : read-only (no input, no revocation)
 */
class RemoteSessionPolicy
{
    /**
     * View any remote sessions.
     */
    public function viewAny(User $user): bool
    {
        return $user->hasRole('admin', 'support', 'technician', 'viewer');
    }

    /**
     * View a specific remote session.
     */
    public function view(User $user, RemoteSession $session): bool
    {
        return $this->viewAny($user);
    }

    /**
     * Create a new remote session.
     */
    public function create(User $user): bool
    {
        return $user->hasRole('admin', 'support');
    }

    /**
     * Rotate the session token.
     */
    public function rotate(User $user, RemoteSession $session): bool
    {
        return $user->hasRole('admin', 'support');
    }

    /**
     * Revoke/terminate a remote session.
     */
    public function revoke(User $user, RemoteSession $session): bool
    {
        return $user->hasRole('admin');
    }

    /**
     * Export session event logs.
     */
    public function exportLogs(User $user, RemoteSession $session): bool
    {
        return $user->hasRole('admin', 'support');
    }

    /**
     * Audit remote session events.
     */
    public function audit(User $user, RemoteSession $session): bool
    {
        return $user->hasRole('admin', 'support', 'technician');
    }
}
