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
    public function __construct(private readonly AuditLogger $audit)
    {
    }

    public function approve(Campaign $campaign, User $admin): Campaign
    {
        return $this->transition($campaign, Campaign::STATUS_ACTIVE, $admin, 'campaign.approved');
    }

    public function reject(Campaign $campaign, User $admin): Campaign
    {
        return $this->transition($campaign, Campaign::STATUS_REJECTED, $admin, 'campaign.rejected');
    }

    private function transition(Campaign $campaign, string $status, User $admin, string $action): Campaign
    {
        $this->guardPending($campaign);

        $old = ['status' => $campaign->status];
        $campaign->update(['status' => $status, 'verified_by' => $admin->id]);

        $this->audit->log($action, $campaign, $old, ['status' => $status], $admin);

        return $campaign;
    }

    private function guardPending(Campaign $campaign): void
    {
        if ($campaign->status !== Campaign::STATUS_PENDING) {
            throw new DomainException('Only a pending campaign can be approved or rejected.');
        }
    }
}
