<?php

namespace App\Services;

use App\Exceptions\DomainException;
use App\Models\Campaign;
use App\Models\CampaignMessage;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * The conversation about a help request. A question puts the request on hold;
 * it returns to the reviewers by itself once every question has an answer.
 */
class CampaignMessageService
{
    public const DISK = 'local';

    /** Shown where only words fit, such as the note on the request. */
    private const SPOKEN = 'Voice message';

    /** Per side and request, so nobody can fill the disk. */
    private const MAX_VOICE_MESSAGES = 50;

    public function __construct(
        private readonly CampaignApprovalService $approvals,
        private readonly CampaignDocumentService $documents,
        private readonly AuditLogger $audit,
        private readonly OwnerNotifier $notifier,
    ) {
    }

    /**
     * A question the owner must answer, optionally asking for one kind of paper.
     *
     * @param  array{file: UploadedFile, seconds: int}|null  $voice
     */
    public function ask(Campaign $campaign, User $admin, ?string $body, ?string $documentType = null, ?array $voice = null): Campaign
    {
        return DB::transaction(function () use ($campaign, $admin, $body, $documentType, $voice) {
            $fresh = $this->lockOpen($campaign);
            $this->guardNotOwner($fresh, $admin);
            if ($fresh->status === Campaign::STATUS_NEEDS_INFO) {
                $fresh->update(['review_note' => $body ?? self::SPOKEN]);
            } else {
                $fresh = $this->approvals->requestInfo($fresh, $admin, $body ?? self::SPOKEN);
            }
            $this->notifier->newMessage($fresh);
            $this->record($fresh, $admin, true, ['body' => $body, 'document_type' => $documentType, 'needs_answer' => true], $voice);

            return $fresh;
        });
    }

    /**
     * A message that needs no answer, so nothing about the review changes.
     *
     * @param  array{file: UploadedFile, seconds: int}|null  $voice
     */
    public function tell(Campaign $campaign, User $admin, ?string $body, ?array $voice = null): Campaign
    {
        return DB::transaction(function () use ($campaign, $admin, $body, $voice) {
            $fresh = $this->lockOpen($campaign);
            $this->guardNotOwner($fresh, $admin);
            $this->notifier->newMessage($fresh);
            $this->record($fresh, $admin, true, ['body' => $body], $voice);

            return $fresh;
        });
    }

    /**
     * The owner writes, speaks, sends a paper, or all of them.
     *
     * @param  array{body?: string|null, type?: string|null, reply_to_id?: string|null}  $data
     * @param  array{file: UploadedFile, seconds: int}|null  $voice
     */
    public function reply(Campaign $campaign, User $owner, array $data, ?UploadedFile $file, ?array $voice = null): Campaign
    {
        return DB::transaction(function () use ($campaign, $owner, $data, $file, $voice) {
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
            ], $voice);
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

    /**
     * @param  array<string, mixed>  $attributes
     * @param  array{file: UploadedFile, seconds: int}|null  $voice
     */
    private function record(Campaign $campaign, User $sender, bool $fromAdmin, array $attributes, ?array $voice): CampaignMessage
    {
        if ($voice) {
            $attributes += $this->storeVoice($campaign, $fromAdmin, $voice);
        }
        $message = $campaign->messages()->create($attributes + ['user_id' => $sender->id, 'from_admin' => $fromAdmin]);
        // The words stay in the conversation; the log only shows that it happened.
        $this->audit->log('campaign.message_sent', $campaign, new: ['message_id' => $message->id], actor: $sender);

        return $message;
    }

    /**
     * @param  array{file: UploadedFile, seconds: int}  $voice
     * @return array<string, mixed>
     */
    private function storeVoice(Campaign $campaign, bool $fromAdmin, array $voice): array
    {
        $sent = $campaign->messages()->where('from_admin', $fromAdmin)->whereNotNull('voice_path')->count();
        if ($sent >= self::MAX_VOICE_MESSAGES) {
            throw new DomainException('There are too many voice messages here. Please write instead.');
        }

        // The file's own type can say "video", which some players refuse for a voice.
        $isMp3 = $voice['file']->getMimeType() === 'audio/mpeg';
        $path = $voice['file']->storeAs(
            "campaign-voices/{$campaign->id}",
            Str::uuid().($isMp3 ? '.mp3' : '.m4a'),
            self::DISK,
        );
        if ($path === false) {
            throw new DomainException('The voice message could not be saved. Please try again.');
        }
        // Nothing points to the file if the message is not saved after all.
        DB::afterRollBack(fn () => Storage::disk(self::DISK)->delete($path));

        return [
            'voice_path' => $path,
            'voice_mime' => $isMp3 ? 'audio/mpeg' : 'audio/mp4',
            'voice_seconds' => $voice['seconds'],
        ];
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
