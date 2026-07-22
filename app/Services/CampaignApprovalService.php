<?php

namespace App\Services;

use App\Exceptions\DomainException;
use App\Models\Campaign;
use App\Models\User;

/**
 * Handles the admin approval lifecycle for campaigns. A campaign may only move
 * out of pending once.
 */
class CampaignApprovalService
{
    public function approve(Campaign $campaign, User $admin): Campaign
    {
        $this->guardPending($campaign);

        $campaign->update([
            'status' => Campaign::STATUS_ACTIVE,
            'verified_by' => $admin->id,
        ]);

        return $campaign;
    }

    public function reject(Campaign $campaign, User $admin): Campaign
    {
        $this->guardPending($campaign);

        $campaign->update([
            'status' => Campaign::STATUS_REJECTED,
            'verified_by' => $admin->id,
        ]);

        return $campaign;
    }

    private function guardPending(Campaign $campaign): void
    {
        if ($campaign->status !== Campaign::STATUS_PENDING) {
            throw new DomainException('Only a pending campaign can be approved or rejected.');
        }
    }
}
