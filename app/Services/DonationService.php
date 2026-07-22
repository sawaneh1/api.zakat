<?php

namespace App\Services;

use App\Exceptions\InvalidDonationException;
use App\Models\Campaign;
use App\Models\Donation;
use App\Models\DonationSplit;
use App\Models\User;
use App\Services\PaymentGateways\PaymentGatewayFactory;
use App\Services\PaymentGateways\PaymentResult;
use Illuminate\Support\Facades\DB;

/**
 * Initiates and confirms donations for BOTH zakat and sadaqah, for guest and
 * authenticated users. Business rules live here, never in the controller.
 *
 * campaign.raised_amount is only ever changed inside the same DB transaction as
 * a donation's status flip to completed, and that flip is idempotent so a
 * duplicate webhook can never double-count.
 */
class DonationService
{
    public function __construct(private readonly PaymentGatewayFactory $gateways)
    {
    }

    /**
     * Validate, persist as pending, then initiate payment. Fake gateways report
     * completion immediately; real gateways would leave it pending until the
     * provider calls the confirm webhook.
     *
     * @param  array<string, mixed>  $data
     */
    public function initiate(array $data, ?User $user = null): Donation
    {
        $this->guardBusinessRules($data);

        $donation = DB::transaction(function () use ($data, $user) {
            $donation = Donation::create($this->buildAttributes($data, $user));

            if ($donation->recipient_type === Donation::RECIPIENT_SPLIT) {
                $this->createSplits($donation, $data['splits'] ?? []);
            }

            return $donation;
        });

        $result = $this->gateways->for($donation->payment_method)->charge($donation);

        return $this->applyResult($donation, $result);
    }

    /**
     * Confirm a donation from a provider webhook/callback by verifying the
     * charge with the gateway and applying the final status.
     */
    public function confirm(Donation $donation, ?string $reference = null): Donation
    {
        $reference ??= $donation->payment_provider_ref;

        $result = $this->gateways->for($donation->payment_method)
            ->verify((string) $reference);

        return $this->applyResult($donation, $result);
    }

    private function applyResult(Donation $donation, PaymentResult $result): Donation
    {
        if ($result->successful) {
            return $this->markCompleted($donation, $result->reference);
        }

        $donation->update([
            'status' => Donation::STATUS_FAILED,
            'payment_provider_ref' => $result->reference ?? $donation->payment_provider_ref,
        ]);

        return $donation;
    }

    /**
     * Flip to completed and update campaign totals — atomically and idempotently.
     * A row lock plus the "already completed?" guard makes repeated webhooks safe.
     */
    private function markCompleted(Donation $donation, ?string $reference): Donation
    {
        return DB::transaction(function () use ($donation, $reference) {
            /** @var Donation $fresh */
            $fresh = Donation::query()->whereKey($donation->getKey())->lockForUpdate()->firstOrFail();

            if ($fresh->status === Donation::STATUS_COMPLETED) {
                return $fresh; // idempotent: never double-count raised_amount
            }

            $fresh->update([
                'status' => Donation::STATUS_COMPLETED,
                'payment_provider_ref' => $reference ?? $fresh->payment_provider_ref,
            ]);

            $this->applyRaisedAmount($fresh);

            return $fresh;
        });
    }

    private function applyRaisedAmount(Donation $donation): void
    {
        if (
            in_array($donation->recipient_type, [Donation::RECIPIENT_SEEKER, Donation::RECIPIENT_MOSQUE_CAMPAIGN], true)
            && $donation->campaign_id
        ) {
            $this->incrementCampaign($donation->campaign_id, (string) $donation->amount);
        }

        if ($donation->recipient_type === Donation::RECIPIENT_SPLIT) {
            foreach ($donation->splits as $split) {
                if (
                    in_array($split->target_type, [DonationSplit::TARGET_SEEKER, DonationSplit::TARGET_MOSQUE_CAMPAIGN], true)
                    && $split->target_id
                ) {
                    $this->incrementCampaign($split->target_id, (string) $split->amount);
                }
            }
        }
    }

    private function incrementCampaign(string $campaignId, string $amount): void
    {
        /** @var Campaign|null $campaign */
        $campaign = Campaign::query()->whereKey($campaignId)->lockForUpdate()->first();

        if (! $campaign) {
            return;
        }

        $campaign->update([
            'raised_amount' => bcadd((string) $campaign->raised_amount, $amount, 2),
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function buildAttributes(array $data, ?User $user): array
    {
        $isAnonymous = (bool) ($data['is_anonymous'] ?? false);
        $type = $data['donation_type'];
        $recipientType = $data['recipient_type'];
        $directsToCampaign = in_array(
            $recipientType,
            [Donation::RECIPIENT_SEEKER, Donation::RECIPIENT_MOSQUE_CAMPAIGN],
            true
        );

        return [
            'user_id' => $user?->id,
            // is_anonymous ALWAYS overrides guest_name, even if one was supplied.
            'guest_name' => ($user || $isAnonymous) ? null : ($data['guest_name'] ?? null),
            'is_anonymous' => $isAnonymous,
            'donation_type' => $type,
            // zakat_calculation_id only meaningful for zakat donations.
            'zakat_calculation_id' => $type === Donation::TYPE_ZAKAT
                ? ($data['zakat_calculation_id'] ?? null)
                : null,
            'recipient_type' => $recipientType,
            'campaign_id' => $directsToCampaign ? ($data['campaign_id'] ?? null) : null,
            'amount' => $data['amount'],
            'currency' => $data['currency'] ?? config('zakat.default_currency', 'GMD'),
            'payment_method' => $data['payment_method'],
            'status' => Donation::STATUS_PENDING,
            'is_recurring' => (bool) ($data['is_recurring'] ?? false),
        ];
    }

    /**
     * Enforce recipient/type rules that the DB cannot express on its own.
     *
     * @param  array<string, mixed>  $data
     */
    private function guardBusinessRules(array $data): void
    {
        $type = $data['donation_type'];
        $recipientType = $data['recipient_type'];

        // Only Sadaqah may use the undirected general fund.
        if ($recipientType === Donation::RECIPIENT_GENERAL_FUND && $type !== Donation::TYPE_SADAQAH) {
            throw new InvalidDonationException(
                'Zakat cannot be sent to the general fund — only Sadaqah may use general_fund.'
            );
        }

        if (in_array($recipientType, [Donation::RECIPIENT_SEEKER, Donation::RECIPIENT_MOSQUE_CAMPAIGN], true)) {
            $this->guardCampaignRecipient($data, $type, $recipientType);
        }

        if ($recipientType === Donation::RECIPIENT_SPLIT) {
            $this->guardSplitTotals($data);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function guardCampaignRecipient(array $data, string $type, string $recipientType): void
    {
        $campaignId = $data['campaign_id'] ?? null;

        if (! $campaignId) {
            throw new InvalidDonationException('A campaign_id is required for this recipient type.');
        }

        /** @var Campaign|null $campaign */
        $campaign = Campaign::query()->find($campaignId);

        if (! $campaign || $campaign->status !== Campaign::STATUS_ACTIVE) {
            throw new InvalidDonationException('The selected campaign is not open for donations.');
        }

        $expectedType = $recipientType === Donation::RECIPIENT_SEEKER
            ? Campaign::TYPE_INDIVIDUAL
            : Campaign::TYPE_MOSQUE;

        if ($campaign->type !== $expectedType) {
            throw new InvalidDonationException('The recipient type does not match the campaign type.');
        }

        if ($type === Donation::TYPE_ZAKAT && ! $campaign->accepts_zakat) {
            throw new InvalidDonationException('This campaign does not accept Zakat.');
        }
    }

    /**
     * The split allocations must add up exactly to the donation amount.
     *
     * @param  array<string, mixed>  $data
     */
    private function guardSplitTotals(array $data): void
    {
        $splits = $data['splits'] ?? [];

        if (empty($splits)) {
            throw new InvalidDonationException('A split donation requires at least one allocation.');
        }

        $sum = '0';
        foreach ($splits as $split) {
            $sum = bcadd($sum, (string) ($split['amount'] ?? '0'), 2);
        }

        if (bccomp($sum, (string) $data['amount'], 2) !== 0) {
            throw new InvalidDonationException('Split allocations must add up to the donation amount.');
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $splits
     */
    private function createSplits(Donation $donation, array $splits): void
    {
        foreach ($splits as $split) {
            $donation->splits()->create([
                'target_type' => $split['target_type'],
                'target_id' => $split['target_id'] ?? null,
                'amount' => $split['amount'],
            ]);
        }
    }
}
