<?php

namespace App\Policies;

use App\Models\User;

class NisabPolicy
{
    /** All Nisab administration is restricted to super admins. */
    public function manage(User $user): bool
    {
        return $user->isSuperAdmin();
    }
}
