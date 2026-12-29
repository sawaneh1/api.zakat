<?php

namespace App\Policies;

use App\Models\Organization;
use App\Models\User;

class OrganizationPolicy
{
    /** Any authenticated user may register an organization (goes to pending). */
    public function create(User $user): bool
    {
        return true;
    }

    /** Super admins, or the organization's own org_admin, may edit it. */
    public function update(User $user, Organization $organization): bool
    {
        return $user->administers($organization->country_code)
            || ($user->isOrgAdmin() && $user->belongsToOrganization($organization->id));
    }

    /** Managing collection centers follows the same rule as editing the org. */
    public function manageCenters(User $user, Organization $organization): bool
    {
        return $this->update($user, $organization);
    }
}
