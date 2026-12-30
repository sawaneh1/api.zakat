<?php

namespace App\Services;

use App\Exceptions\DomainException;
use App\Models\Campaign;
use App\Models\CampaignMessage;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/**
 * The conversation about a help request. A question puts the request on hold;
 * it returns to the reviewers by itself once every question has an answer.
 */
class CampaignMessageService
{
    public function __construct(
        private readonly CampaignApprovalService $approvals,
        private readonly CampaignDocumentService $documents,
        private readonly AuditLogger $audit,
        private readonly OwnerNotifier $notifier,
    ) {
    }

    /** A question the owner must answer, optionally asking for one kind of paper. */
    public function ask(Campaign $campaign, User $admin, string $body, ?string $documentType = null): Campaign
    {
        return DB::transaction(function () use ($campaign, $admin, $body, $documentType) {
            $fresh = $this->lockOpen($campaign);
            $this->guardNotOwner($fresh, $admin);
            if ($fresh->status === Campaign::STATUS_NEEDS_INFO) {
                $fresh->update(['review_note' => $body]);
            } else {
                $fresh = $this->approvals->requestInfo($fresh, $admin, $body);
            }
            $this->notifier->newMessage($fresh);
            $this->record($fresh, $admin, true, ['body' => $body, 'document_type' => $documentType, 'needs_answer' => true]);

            return $fresh;
        });
    }

    /** A message that needs no answer, so nothing about the review changes. */
    public function tell(Campaign $campaign, User $admin, string $body): Campaign
    {
        return DB::transaction(function () use ($campaign, $admin, $body) {
            $fresh = $this->lockOpen($campaign);
            $this->guardNotOwner($fresh, $admin);
            $this->notifier->newMessage($fresh);
            $this->record($fresh, $admin, true, ['body' => $body]);

            return $fresh;
        });
    }

    /**
     * The owner writes, sends a paper, or both.
     *
     * @param  array{body?: string|null, type?: string|null, reply_to_id?: string|null}  $data
     */
    public function reply(Campaign $campaign, User $owner, array $data, ?UploadedFile $file): Campaign
    {
        return DB::transaction(function () use ($campaign, $owner, $data, $file) {
            $fresh = $this->lockOpen($campaign);
            $question = isset($data['reply_to_id'])
                ? $fresh->messages()->where('needs_answer', true)->findOrFail($data['reply_to_id'])
                : $fresh->messages()->openQuestions()->first();

            $type = $file ? ($data['type'] ?? $question?->document_type ?? 'other') : null;
            $document = $file ? $this->documents->add($fresh, $file, $type, $owner) : null;

            $this->record($fresh, $owner, false, [
                'body' => $data['body'] ?? null,
                'document_type' => $type,
                'document_id' => $document?->id,
                'reply_to_id' => $question?->id,
            ]);
            if ($question && ! $question->answered_at) {
                $question->update(['answered_at' => now()]);
            }

            $allAnswered = $fresh->messages()->openQuestions()->doesntExist();

            return $fresh->status === Campaign::STATUS_NEEDS_INFO && $allAnswered
                ? $this->approvals->resubmit($fresh, $owner)
                : $fresh;
        });
    }

    /** The reader has seen everything the other side wrote. */
    public function markRead(Campaign $campaign, User $reader): void
    {
        $campaign->messages()
            ->unreadFrom(admin: $campaign->owner_id === $reader->id)
            ->update(['read_at' => now()]);
    }

    /** @param  array<string, mixed>  $attributes */
    private function record(Campaign $campaign, User $sender, bool $fromAdmin, array $attributes): CampaignMessage
    {
        $message = $campaign->messages()->create($attributes + ['user_id' => $sender->id, 'from_admin' => $fromAdmin]);
        // The words stay in the conversation; the log only shows that it happened.
        $this->audit->log('campaign.message_sent', $campaign, new: ['message_id' => $message->id], actor: $sender);

        return $message;
    }

    private function lockOpen(Campaign $campaign): Campaign
    {
        $fresh = Campaign::query()->lockForUpdate()->findOrFail($campaign->id);
        if (! $fresh->isUnderReview()) {
            throw new DomainException('This request has a final decision, so the conversation is closed.');
        }

        return $fresh;
    }

    private function guardNotOwner(Campaign $campaign, User $admin): void
    {
        if ($campaign->owner_id === $admin->id) {
            throw new DomainException('You cannot review your own request.');
        }
    }
}
