<?php

namespace App\Policies;

use App\Models\Campaign;
use App\Models\User;

class CampaignPolicy
{
    /** Only mosque admins and individual seekers may create campaigns. */
    public function create(User $user): bool
    {
        return in_array($user->role, [
            User::ROLE_MOSQUE_ADMIN,
            User::ROLE_INDIVIDUAL_SEEKER,
        ], true);
    }

    /** The owner may edit their own campaign; admins may edit any. */
    public function update(User $user, Campaign $campaign): bool
    {
        return $user->administers($campaign->country_code) || $campaign->owner_id === $user->id;
    }

    /** Documents and review details: the owner and admins only. */
    public function viewReview(User $user, Campaign $campaign): bool
    {
        return $user->administers($campaign->country_code) || $campaign->owner_id === $user->id;
    }

    /** Only the owner adds or removes proof — admins must never do it for them. */
    public function manageDocuments(User $user, Campaign $campaign): bool
    {
        return $campaign->owner_id === $user->id;
    }

    /** Approving/rejecting is an admin-only action. */
    public function moderate(User $user): bool
    {
        return $user->isAdmin();
    }
}
