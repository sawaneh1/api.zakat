<?php

namespace App\Services;

use App\Exceptions\DomainException;
use App\Models\Campaign;
use App\Models\CampaignDocument;
use App\Models\Mosque;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Review lifecycle of a help request. Two different admins are always needed:
 *
 *   pending ──verify──▶ verified ──approve (someone else)──▶ active
 *      ▲  └─request info─▶ needs_info ──owner resubmits──┐
 *      └─────────────────────────────────────────────────┘
 *
 * Rejection is possible at any point before it is active.
 */
class CampaignApprovalService
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly OwnerNotifier $notifier,
    ) {
    }

    /**
     * First pair of eyes: the story and documents were checked.
     *
     * @param  array{method: string, notes: string, zakat_eligible: bool, zakat_category?: string|null}  $data
     */
    public function verify(Campaign $campaign, User $admin, array $data): Campaign
    {
        return $this->step($campaign, [Campaign::STATUS_PENDING], 'verified', $admin, function (Campaign $c) use ($admin, $data) {
            $this->guardNotOwner($c, $admin);
            $this->guardProof($c);

            return [
                'status' => Campaign::STATUS_VERIFIED,
                'checked_by' => $admin->id,
                'checked_at' => now(),
                'review_note' => null,
                // Zakat may only go to the eight groups. An owner's own "no" is kept.
                'accepts_zakat' => $c->accepts_zakat && $data['zakat_eligible'],
                'zakat_category' => $data['zakat_eligible'] ? ($data['zakat_category'] ?? null) : null,
            ];
        }, $data['notes'], $data['method']);
    }

    /** Second pair of eyes: makes it public. */
    public function approve(Campaign $campaign, User $admin): Campaign
    {
        return $this->step($campaign, [Campaign::STATUS_VERIFIED], 'approved', $admin, function (Campaign $c) use ($admin) {
            $this->guardNotOwner($c, $admin);
            // Null means the checker's account was deleted: it must be checked again.
            if ($c->checked_by === null) {
                throw new DomainException('The person who checked this request no longer exists. Send it back and check it again.');
            }
            if ($c->checked_by === $admin->id) {
                throw new DomainException('You checked this request, so a different admin must approve it.');
            }

            return ['status' => Campaign::STATUS_ACTIVE, 'verified_by' => $admin->id];
        });
    }

    /** Send it back to the owner with a message they will read. */
    public function requestInfo(Campaign $campaign, User $admin, string $message): Campaign
    {
        return $this->step(
            $campaign,
            [Campaign::STATUS_PENDING, Campaign::STATUS_VERIFIED],
            'needs_info',
            $admin,
            fn () => [
                'status' => Campaign::STATUS_NEEDS_INFO,
                'review_note' => $message,
                'checked_by' => null,
                'checked_at' => null,
            ],
            $message,
        );
    }

    public function reject(Campaign $campaign, User $admin, string $reason): Campaign
    {
        return $this->step(
            $campaign,
            [Campaign::STATUS_PENDING, Campaign::STATUS_NEEDS_INFO, Campaign::STATUS_VERIFIED],
            'rejected',
            $admin,
            fn () => ['status' => Campaign::STATUS_REJECTED, 'review_note' => $reason, 'verified_by' => $admin->id],
            $reason,
        );
    }

    /** The owner answered; back to the queue. */
    public function resubmit(Campaign $campaign, User $owner): Campaign
    {
        return $this->step(
            $campaign,
            [Campaign::STATUS_NEEDS_INFO],
            'resubmitted',
            $owner,
            function (Campaign $c) {
                // The owner says they are done, even if they answered by editing the request.
                $c->messages()->openQuestions()->update(['answered_at' => now()]);

                return ['status' => Campaign::STATUS_PENDING, 'review_note' => null];
            },
        );
    }

    /**
     * @param  array<int, string>  $from
     * @param  \Closure(Campaign): array<string, mixed>  $changes
     */
    private function step(
        Campaign $campaign,
        array $from,
        string $outcome,
        User $actor,
        \Closure $changes,
        ?string $notes = null,
        ?string $method = null,
    ): Campaign {
        return DB::transaction(function () use ($campaign, $from, $outcome, $actor, $changes, $notes, $method) {
            // Lock so two admins clicking at once cannot both act on it.
            $fresh = Campaign::query()->lockForUpdate()->findOrFail($campaign->id);
            if (! in_array($fresh->status, $from, true)) {
                throw new DomainException("This request is \"{$fresh->status}\", so that step is not possible now.");
            }

            $old = ['status' => $fresh->status];
            $fresh->update($changes($fresh));
            $fresh->checks()->create([
                'user_id' => $actor->id, 'outcome' => $outcome, 'method' => $method, 'notes' => $notes,
            ]);
            $this->audit->log("campaign.{$outcome}", $fresh, $old, ['status' => $fresh->status], $actor);
            match ($outcome) {
                'approved' => $this->notifier->approved($fresh),
                'rejected' => $this->notifier->rejected($fresh),
                default => null,
            };

            return $fresh;
        });
    }

    private function guardNotOwner(Campaign $campaign, User $admin): void
    {
        if ($campaign->owner_id === $admin->id) {
            throw new DomainException('You cannot review your own request.');
        }
    }

    private function guardProof(Campaign $campaign): void
    {
        if ($campaign->type === Campaign::TYPE_MOSQUE) {
            if ($campaign->mosque?->verification_status !== Mosque::STATUS_VERIFIED) {
                throw new DomainException('Verify the mosque first, then this request.');
            }

            return;
        }

        $types = $campaign->documents()->pluck('type');
        if (! $types->contains(CampaignDocument::TYPE_IDENTITY)) {
            throw new DomainException('An identity document is needed first. Ask the owner to add one.');
        }
        if ($types->reject(fn ($t) => $t === CampaignDocument::TYPE_IDENTITY)->isEmpty()) {
            throw new DomainException('Proof of the need is missing (for example a bill or medical paper).');
        }
    }
}
