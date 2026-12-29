<?php

namespace App\Services;

use App\Exceptions\DomainException;
use App\Models\Campaign;
use App\Models\Mosque;
use App\Models\User;

/**
 * Create/update logic for campaigns. Admin approval lives separately in
 * CampaignApprovalService.
 */
class CampaignService
{
    public function __construct(private readonly AuditLogger $audit)
    {
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, User $owner): Campaign
    {
        if (($data['type'] ?? null) === Campaign::TYPE_MOSQUE) {
            $this->guardMosqueOwnership($data['mosque_id'] ?? null, $owner);
        }

        $campaign = Campaign::create([
            'type' => $data['type'],
            'owner_id' => $owner->id, // never trust a client-supplied owner
            'mosque_id' => $data['type'] === Campaign::TYPE_MOSQUE ? ($data['mosque_id'] ?? null) : null,
            'title' => $data['title'],
            'description' => $data['description'],
            'category' => $data['category'],
            'cover_image_url' => $data['cover_image_url'] ?? null,
            'goal_amount' => $data['goal_amount'],
            'is_urgent' => (bool) ($data['is_urgent'] ?? false),
            'accepts_zakat' => (bool) ($data['accepts_zakat'] ?? true),
            'status' => Campaign::STATUS_PENDING, // always starts pending
        ]);

        $this->audit->log('campaign.created', $campaign, actor: $owner, new: ['title' => $campaign->title]);

        return $campaign;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Campaign $campaign, array $data): Campaign
    {
        // Only whitelisted, non-privileged fields — status is never edited here.
        $campaign->fill(array_intersect_key($data, array_flip([
            'title', 'description', 'category', 'cover_image_url',
            'goal_amount', 'is_urgent', 'accepts_zakat',
        ])))->save();

        return $campaign;
    }

    private function guardMosqueOwnership(?string $mosqueId, User $owner): void
    {
        $mosque = $mosqueId ? Mosque::query()->find($mosqueId) : null;

        if (! $mosque || ($mosque->user_id !== $owner->id && ! $owner->isSuperAdmin())) {
            throw new DomainException('You can only create campaigns for a mosque you own.');
        }
    }
}
