<?php

namespace App\Services;

use App\Services\Zakat\FitrZakatCalculator;
use App\Models\Country;
use App\Models\ZakatCalculation;
use App\Support\CurrentCountry;
use App\Exceptions\InvalidDonationException;
use App\Models\Campaign;
use App\Models\Donation;
use App\Models\DonationSplit;
use App\Models\Organization;
use App\Models\User;
use App\Services\PaymentGateways\PaymentGatewayFactory;
use App\Services\PaymentGateways\PaymentResult;
use App\Services\Payouts\FeeCalculator;
use App\Services\Payouts\LedgerService;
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
    public function __construct(
        private readonly PaymentGatewayFactory $gateways,
        private readonly AuditLogger $audit,
        private readonly LedgerService $ledger,
        private readonly FeeCalculator $fees,
        private readonly CurrentCountry $current,
    ) {
    }

    /**
     * Validate, persist as pending, then initiate payment. Fake gateways report
     * completion immediately; Jokoor leaves it pending with a checkout URL until
     * its signed webhook (or a confirm poll) verifies the payment.
     *
     * @param  array<string, mixed>  $data
     */
    public function initiate(array $data, ?User $user = null): Donation
    {
        $data['country_code'] = $this->countryFor($data);
        $this->guardCountry($data);
        $this->guardBusinessRules($data);

        $donation = DB::transaction(function () use ($data, $user) {
            $donation = Donation::create($this->buildAttributes($data, $user));

            if ($donation->recipient_type === Donation::RECIPIENT_SPLIT) {
                $this->createSplits($donation, $data['splits'] ?? []);
            }

            $this->audit->log('donation.initiated', $donation, actor: $user, new: [
                'donation_type' => $donation->donation_type,
                'recipient_type' => $donation->recipient_type,
                'amount' => (string) $donation->amount,
                'payment_method' => $donation->payment_method,
            ]);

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
        // The reference stored at initiate time always wins: confirm is a public
        // endpoint, so a caller must never be able to point a donation at some
        // other (already paid) checkout. A supplied reference is only used when
        // the gateway never issued one.
        $reference = $donation->payment_provider_ref ?? $reference;

        $result = $this->gateways->for($donation->payment_method)
            ->verify((string) $reference);

        return $this->applyResult($donation, $result);
    }

    private function applyResult(Donation $donation, PaymentResult $result): Donation
    {
        if ($result->successful) {
            if ($mismatch = $this->mismatch($donation, $result)) {
                $this->audit->log('donation.payment_mismatch', $donation, new: [
                    'reason' => $mismatch,
                    'provider_ref' => $result->reference,
                ]);

                return $this->markFailed($donation, $result->reference);
            }

            return $this->markCompleted($donation, $result);
        }

        if ($result->isPending()) {
            return $this->markAwaitingPayment($donation, $result);
        }

        return $this->markFailed($donation, $result->reference);
    }

    /**
     * The charge exists at the provider but the donor has not paid yet (hosted
     * checkout). Remember the provider ref + checkout URL; status stays pending.
     */
    private function markAwaitingPayment(Donation $donation, PaymentResult $result): Donation
    {
        if ($donation->status !== Donation::STATUS_PENDING) {
            return $donation;
        }

        $donation->update([
            'payment_provider_ref' => $result->reference ?? $donation->payment_provider_ref,
            'payment_checkout_url' => $result->redirectUrl ?? $donation->payment_checkout_url,
        ]);

        // Fresh instance, like the completed/failed paths, so the HTTP status
        // (200) is the same whichever gateway driver is active.
        return $donation->fresh();
    }

    /**
     * Only a still-pending donation can fail. Providers retry webhooks, so a
     * late "failed" can arrive after "succeeded" — it must never undo a
     * completed donation (that would leave raised_amount over-counted).
     */
    private function markFailed(Donation $donation, ?string $reference): Donation
    {
        return DB::transaction(function () use ($donation, $reference) {
            /** @var Donation $fresh */
            $fresh = Donation::query()->whereKey($donation->getKey())->lockForUpdate()->firstOrFail();

            if ($fresh->status !== Donation::STATUS_PENDING) {
                return $fresh;
            }

            $fresh->update([
                'status' => Donation::STATUS_FAILED,
                'payment_provider_ref' => $reference ?? $fresh->payment_provider_ref,
            ]);

            $this->audit->log('donation.failed', $fresh, new: ['status' => Donation::STATUS_FAILED]);

            return $fresh;
        });
    }

    /**
     * When the gateway reports what was actually paid, it must match the
     * donation exactly. Returns the reason for a mismatch, or null if it is fine.
     */
    private function mismatch(Donation $donation, PaymentResult $result): ?string
    {
        $meta = $result->meta;

        if (isset($meta['amount']) && bccomp((string) $meta['amount'], (string) $donation->amount, 2) !== 0) {
            return 'amount';
        }

        if (isset($meta['currency']) && strtoupper((string) $meta['currency']) !== strtoupper((string) $donation->currency)) {
            return 'currency';
        }

        if (! empty($meta['external_reference']) && $meta['external_reference'] !== $donation->id) {
            return 'reference';
        }

        return null;
    }

    /**
     * Flip to completed and update campaign totals — atomically and idempotently.
     * A row lock plus the "already completed?" guard makes repeated webhooks safe.
     */
    private function markCompleted(Donation $donation, PaymentResult $result): Donation
    {
        $reference = $result->reference;

        return DB::transaction(function () use ($donation, $reference, $result) {
            /** @var Donation $fresh */
            $fresh = Donation::query()->whereKey($donation->getKey())->lockForUpdate()->firstOrFail();

            if ($fresh->status === Donation::STATUS_COMPLETED) {
                return $fresh; // idempotent: never double-count raised_amount
            }

            $fresh->update([
                'status' => Donation::STATUS_COMPLETED,
                'payment_provider_ref' => $reference ?? $fresh->payment_provider_ref,
                'payment_transaction_id' => $result->meta['transaction_id'] ?? $fresh->payment_transaction_id,
                'provider_fee' => $this->fees->for($fresh, $result),
            ]);

            $this->applyRaisedAmount($fresh);

            // Credit each beneficiary's payout balance (net of the provider fee).
            $this->ledger->creditDonation($fresh->load('splits'));

            $this->audit->log('donation.completed', $fresh,
                old: ['status' => Donation::STATUS_PENDING],
                new: ['status' => Donation::STATUS_COMPLETED, 'amount' => (string) $fresh->amount],
            );

            return $fresh;
        });
    }

    /**
     * Refund a completed donation: return the money through the provider,
     * reverse the beneficiaries' credits and the campaign totals. Refused once
     * the money has been paid out to a beneficiary.
     */
    public function refund(Donation $donation, string $reason, \App\Models\User $admin): Donation
    {
        return DB::transaction(function () use ($donation, $reason, $admin) {
            /** @var Donation $fresh */
            $fresh = Donation::query()->whereKey($donation->getKey())->lockForUpdate()->firstOrFail();

            if ($fresh->status !== Donation::STATUS_COMPLETED) {
                throw new InvalidDonationException('Only completed donations can be refunded.');
            }

            // Ledger first: it throws if the money was already paid out, before
            // we ask the provider to send anything back.
            $this->ledger->reverseDonation($fresh);
            $this->applyRaisedAmount($fresh->load('splits'), negate: true);

            $refundRef = $this->gateways->for($fresh->payment_method)->refund($fresh, $reason);

            $fresh->update(['status' => Donation::STATUS_REFUNDED]);
            $this->audit->log('donation.refunded', $fresh, actor: $admin,
                old: ['status' => Donation::STATUS_COMPLETED],
                new: ['status' => Donation::STATUS_REFUNDED, 'reason' => $reason, 'refund_ref' => $refundRef],
            );

            return $fresh;
        });
    }

    private function applyRaisedAmount(Donation $donation, bool $negate = false): void
    {
        if (
            in_array($donation->recipient_type, [Donation::RECIPIENT_SEEKER, Donation::RECIPIENT_MOSQUE_CAMPAIGN], true)
            && $donation->campaign_id
        ) {
            $this->incrementCampaign($donation->campaign_id, $this->signed((string) $donation->amount, $negate));
        }

        if ($donation->recipient_type === Donation::RECIPIENT_SPLIT) {
            foreach ($donation->splits as $split) {
                if (
                    in_array($split->target_type, [DonationSplit::TARGET_SEEKER, DonationSplit::TARGET_MOSQUE_CAMPAIGN], true)
                    && $split->target_id
                ) {
                    $this->incrementCampaign($split->target_id, $this->signed((string) $split->amount, $negate));
                }
            }
        }
    }

    private function signed(string $amount, bool $negate): string
    {
        return $negate ? bcmul($amount, '-1', 2) : $amount;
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
        $country = Country::query()->findOrFail($data['country_code']);
        $fitr = $type === Donation::TYPE_FITR
            ? (new FitrZakatCalculator())->calculate($country, (int) $data['fitr_people'])
            : null;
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
            'fitr_people' => $fitr['people'] ?? null,
            'fitr_food_kg' => $fitr['total_kg'] ?? null,
            // zakat_calculation_id only meaningful for zakat donations.
            'zakat_calculation_id' => $type === Donation::TYPE_ZAKAT
                ? ($data['zakat_calculation_id'] ?? null)
                : null,
            'recipient_type' => $recipientType,
            'campaign_id' => $directsToCampaign ? ($data['campaign_id'] ?? null) : null,
            'organization_id' => $recipientType === Donation::RECIPIENT_ORGANIZATION ? $data['organization_id'] : null,
            'amount' => $data['amount'],
            'currency' => $country->currency,
            'country_code' => $data['country_code'],
            'payment_method' => $data['payment_method'],
            'status' => Donation::STATUS_PENDING,
            // Zakat al-Fitr is given once, at the end of Ramadan.
            'is_recurring' => $type !== Donation::TYPE_FITR && ($data['is_recurring'] ?? false),
        ];
    }

    /**
     * Cash is given where the organization is; otherwise the current country.
     * The platform owner has no current country, so a campaign decides for them.
     *
     * @param  array<string, mixed>  $data
     */
    private function countryFor(array $data): string
    {
        return $data['country_code']
            ?? $this->current->code()
            ?? Campaign::query()->whereKey($data['campaign_id'] ?? null)->value('country_code')
            ?? $this->current->codeOrDefault();
    }

    /**
     * Money may only move inside one open country, in its own currency.
     *
     * @param  array<string, mixed>  $data
     */
    private function guardCountry(array $data): void
    {
        $country = Country::query()->findOrFail($data['country_code']);

        if (! $country->isOpen()) {
            throw new InvalidDonationException("Giving in {$country->name} is not open yet.");
        }
        if (! empty($data['currency']) && $data['currency'] !== $country->currency) {
            throw new InvalidDonationException("Donations in {$country->name} are made in {$country->currency}.");
        }
        if ($data['payment_method'] !== 'cash' && ! in_array($data['payment_method'], $country->onlinePaymentMethods(), true)) {
            throw new InvalidDonationException("That payment method is not available in {$country->name}.");
        }
        if (! empty($data['zakat_calculation_id'])
            && ! ZakatCalculation::query()->where('country_code', $country->code)->whereKey($data['zakat_calculation_id'])->exists()) {
            throw new InvalidDonationException('That Zakat calculation belongs to another country.');
        }
        if ($data['donation_type'] === Donation::TYPE_FITR) {
            $this->guardFitrAmount($data, $country);
        }
    }

    /**
     * The money must be enough to buy the food for everyone it is given for.
     *
     * @param  array<string, mixed>  $data
     */
    private function guardFitrAmount(array $data, Country $country): void
    {
        $due = (new FitrZakatCalculator())->calculate($country, (int) ($data['fitr_people'] ?? 0))['cash_value'];

        if ($due === null) {
            throw new InvalidDonationException("Zakat al-Fitr is given as food in {$country->name}, not as money.");
        }
        if (empty($data['fitr_people']) || bccomp((string) $data['amount'], $due, 2) < 0) {
            throw new InvalidDonationException("Zakat al-Fitr for this many people is at least {$country->currency} {$due}.");
        }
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

        if ($type === Donation::TYPE_FITR && $recipientType === Donation::RECIPIENT_MOSQUE_CAMPAIGN) {
            throw new InvalidDonationException('Zakat al-Fitr is for poor people, not for mosque projects.');
        }

        if (in_array($recipientType, [Donation::RECIPIENT_SEEKER, Donation::RECIPIENT_MOSQUE_CAMPAIGN], true)) {
            $this->guardCampaignRecipient($data, $type, $recipientType);
        }

        if ($recipientType === Donation::RECIPIENT_ORGANIZATION
            && ! Organization::query()->active()->where('country_code', $data['country_code'])->whereKey($data['organization_id'] ?? null)->exists()) {
            throw new InvalidDonationException('The selected organization cannot receive donations.');
        }

        if ($recipientType === Donation::RECIPIENT_SPLIT) {
            $this->guardSplitTotals($data);
            $this->guardSplitTargets($data, $type);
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

        if (! $campaign || $campaign->country_code !== $data['country_code'] || $campaign->status !== Campaign::STATUS_ACTIVE) {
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

        if ($type === Donation::TYPE_FITR
            && (! $campaign->accepts_zakat || ! in_array($campaign->zakat_category, ['poor', 'needy'], true))) {
            throw new InvalidDonationException('Zakat al-Fitr can only go to a person checked as poor or needy.');
        }
    }

    /**
     * Each campaign in a split follows the same rules as a direct donation.
     *
     * @param  array<string, mixed>  $data
     */
    private function guardSplitTargets(array $data, string $type): void
    {
        foreach ($data['splits'] as $split) {
            if ($split['target_type'] === DonationSplit::TARGET_GENERAL_FUND && $type !== Donation::TYPE_SADAQAH) {
                throw new InvalidDonationException('Zakat cannot be sent to the general fund — only Sadaqah may use general_fund.');
            }
            if ($split['target_type'] === DonationSplit::TARGET_MOSQUE_CAMPAIGN && $type === Donation::TYPE_FITR) {
                throw new InvalidDonationException('Zakat al-Fitr is for poor people, not for mosque projects.');
            }
            if (in_array($split['target_type'], [DonationSplit::TARGET_SEEKER, DonationSplit::TARGET_MOSQUE_CAMPAIGN], true)) {
                $this->guardCampaignRecipient(
                    ['campaign_id' => $split['target_id'] ?? null, 'country_code' => $data['country_code']],
                    $type,
                    $split['target_type'],
                );
            }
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
