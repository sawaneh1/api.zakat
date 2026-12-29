<?php

namespace App\Services;

use App\Exceptions\DomainException;
use App\Models\Campaign;
use App\Models\Mosque;
use App\Models\User;
use Illuminate\Support\Facades\DB;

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
    public function update(Campaign $campaign, array $data, User $actor): Campaign
    {
        return DB::transaction(function () use ($campaign, $data, $actor) {
            $fresh = Campaign::query()->lockForUpdate()->findOrFail($campaign->id);
            $isReviewer = $actor->administers($fresh->country_code) && $fresh->owner_id !== $actor->id;
            // Between check and approval nobody may edit: the approver must see
            // exactly what the checker saw.
            if (! $fresh->isEditableByOwner() && (! $isReviewer || $fresh->status === Campaign::STATUS_VERIFIED)) {
                throw new DomainException('This request has been checked, so it can no longer be changed.');
            }

            // Only whitelisted, non-privileged fields — status is never edited here.
            $fresh->fill(array_intersect_key($data, array_flip([
                'title', 'description', 'category', 'cover_image_url',
                'goal_amount', 'is_urgent', 'accepts_zakat',
            ])));
            $new = $fresh->getDirty();
            $old = array_intersect_key($fresh->getOriginal(), $new);
            $fresh->save();
            if ($new !== []) {
                $this->audit->log('campaign.updated', $fresh, $old, $new, $actor);
            }

            return $fresh;
        });
    }

    private function guardMosqueOwnership(?string $mosqueId, User $owner): void
    {
        $mosque = $mosqueId ? Mosque::query()->find($mosqueId) : null;

        if (! $mosque || ($mosque->user_id !== $owner->id && ! $owner->administers($mosque->country_code))) {
            throw new DomainException('You can only create campaigns for a mosque you own.');
        }
    }
}
