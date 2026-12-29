<?php

namespace App\Policies;

use App\Models\Mosque;
use App\Models\User;

class MosquePolicy
{
    /** Any authenticated user may register a mosque (goes to pending). */
    public function create(User $user): bool
    {
        return true;
    }

    /** The owning admin may edit their mosque; super admins may edit any. */
    public function update(User $user, Mosque $mosque): bool
    {
        return $user->administers($mosque->country_code) || $mosque->user_id === $user->id;
    }

    /** Verifying/rejecting a mosque is an admin-only action. */
    public function moderate(User $user): bool
    {
        return $user->isAdmin();
    }
}
