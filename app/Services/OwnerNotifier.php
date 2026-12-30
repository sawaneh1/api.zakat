<?php

namespace App\Services;

use App\Models\Campaign;
use App\Services\Sms\SmsSender;
use App\Support\PhoneNumber;
use Illuminate\Support\Facades\DB;

/**
 * Tells someone who asked for help that something changed, by SMS.
 *
 * Other people may see the phone, so a message never says what the request is
 * about or what was decided against it. The details are in the app.
 */
class OwnerNotifier
{
    /** One SMS covers every unread message, with a reminder after this long. */
    private const REMIND_AFTER_HOURS = 24;

    public function __construct(private readonly SmsSender $sms, private readonly AuditLogger $audit)
    {
    }

    /** Call before saving the new message, or it counts itself as unread. */
    public function newMessage(Campaign $campaign): void
    {
        $alreadyTold = $campaign->messages()
            ->unreadFrom(admin: true)
            ->where('created_at', '>', now()->subHours(self::REMIND_AFTER_HOURS))
            ->exists();

        if (! $alreadyTold) {
            $this->send($campaign, 'message', 'You have a new message about your request.');
        }
    }

    public function approved(Campaign $campaign): void
    {
        $this->send($campaign, 'approved', 'Good news. Your request is approved and people can give now.');
    }

    public function rejected(Campaign $campaign): void
    {
        $this->send($campaign, 'rejected', 'There is an answer to your request.');
    }

    private function send(Campaign $campaign, string $about, string $news): void
    {
        $owner = $campaign->owner;
        $phone = PhoneNumber::international($owner?->phone, $owner?->country?->phone_prefix);
        if ($phone === null) {
            return;
        }

        $text = "MyZakat: {$news} Open MyZakat to read more. We never ask for your PIN.";
        // Only once the change is saved, and after the response so the admin does not wait.
        DB::afterCommit(fn () => defer(function () use ($campaign, $phone, $text, $about) {
            $sent = $this->sms->send($phone, $text);
            // No number and no words: the log only shows whether it went out.
            $this->audit->log('campaign.owner_sms', $campaign, new: ['about' => $about, 'sent' => $sent]);
        }));
    }
}
