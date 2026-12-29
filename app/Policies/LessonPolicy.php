<?php

namespace App\Policies;

use App\Models\User;

class LessonPolicy
{
    /** Authoring/editing Zakat lessons is restricted to super admins. */
    public function manage(User $user): bool
    {
        return $user->isSuperAdmin();
    }
}
