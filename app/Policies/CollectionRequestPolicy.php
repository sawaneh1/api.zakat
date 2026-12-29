<?php

namespace App\Policies;

use App\Models\CollectionRequest;
use App\Models\User;

class CollectionRequestPolicy
{
    /** Org-level management (schedule, receive, verify, distribute). */
    public function manage(User $user, CollectionRequest $collection): bool
    {
        return $user->administers($collection->country_code)
            || ($user->isOrgAdmin() && $user->belongsToOrganization($collection->organization_id));
    }

    /** Field work (record collection, add photos) — the assigned collector too. */
    public function fieldWork(User $user, CollectionRequest $collection): bool
    {
        return $this->manage($user, $collection)
            || ($user->isCollector() && $collection->assigned_collector_id === $user->id);
    }

    /** Viewing a single collection (staff or the payer). */
    public function view(User $user, CollectionRequest $collection): bool
    {
        return $this->fieldWork($user, $collection)
            || ($collection->user_id !== null && $collection->user_id === $user->id);
    }
}
