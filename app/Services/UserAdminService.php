<?php

namespace App\Services;

use Illuminate\Auth\Access\AuthorizationException;
use App\Models\User;

/**
 * Super-admin user administration (currently role changes), audited.
 */
class UserAdminService
{
    public function __construct(private readonly AuditLogger $audit)
    {
    }

    public function updateRole(User $user, string $role, User $actor): User
    {
        if (! $actor->isSuperAdmin() && ($user->isAdmin() || ! $actor->administers($user->country_code))) {
            throw new AuthorizationException('Only the platform owner can change an admin.');
        }

        $old = ['role' => $user->role];
        $user->update(['role' => $role]);

        $this->audit->log('user.role_changed', $user, $old, ['role' => $role], $actor);

        return $user;
    }
}
