<?php

namespace App\Services\Payouts;

use App\Models\Campaign;
use App\Models\Donation;
use App\Models\DonationSplit;
use App\Models\Organization;

/**
 * Decides who ultimately receives a donation's money:
 *
 *   council / general_fund → the main organization of the donation's country
 *   seeker                 → the approved seeker who owns the campaign
 *   mosque_campaign        → the verified mosque (or the campaign owner if the
 *                            campaign is not linked to a mosque record)
 *   split                  → each allocation resolved as above
 */
class BeneficiaryResolver
{
    /**
     * Gross amount per payee, keyed by Payee::key().
     *
     * @return array<string, array{payee: Payee, amount: string}>
     */
    public function allocate(Donation $donation): array
    {
        $shares = [];

        if ($donation->recipient_type === Donation::RECIPIENT_SPLIT) {
            foreach ($donation->splits as $split) {
                $payee = match ($split->target_type) {
                    DonationSplit::TARGET_SEEKER, DonationSplit::TARGET_MOSQUE_CAMPAIGN => $this->campaignPayee($split->target_id),
                    default => $this->councilPayee($donation->country_code),
                };
                $this->add($shares, $payee, (string) $split->amount);
            }

            return $shares;
        }

        $payee = match ($donation->recipient_type) {
            Donation::RECIPIENT_SEEKER, Donation::RECIPIENT_MOSQUE_CAMPAIGN => $this->campaignPayee($donation->campaign_id),
            Donation::RECIPIENT_ORGANIZATION => new Payee(Payee::ORGANIZATION, $donation->organization_id),
            default => $this->councilPayee($donation->country_code),
        };
        $this->add($shares, $payee, (string) $donation->amount);

        return $shares;
    }

    public function councilPayee(string $countryCode): ?Payee
    {
        $council = Organization::acrossCountries()
            ->where('country_code', $countryCode)
            ->where('is_default_recipient', true)
            ->orderBy('created_at')
            ->first();

        return $council ? Payee::of($council) : null;
    }

    private function campaignPayee(?string $campaignId): ?Payee
    {
        /** @var Campaign|null $campaign */
        $campaign = $campaignId ? Campaign::query()->find($campaignId) : null;

        if (! $campaign) {
            return null;
        }

        if ($campaign->type === Campaign::TYPE_MOSQUE && $campaign->mosque_id) {
            return new Payee(Payee::MOSQUE, $campaign->mosque_id);
        }

        return $campaign->owner_id ? new Payee(Payee::USER, $campaign->owner_id) : null;
    }

    /**
     * @param  array<string, array{payee: Payee, amount: string}>  $shares
     */
    private function add(array &$shares, ?Payee $payee, string $amount): void
    {
        // An unresolvable target is kept under a "null" key so the ledger can
        // flag it instead of silently dropping money.
        $key = $payee?->key() ?? 'unallocated';
        $current = $shares[$key]['amount'] ?? '0';

        $shares[$key] = [
            'payee' => $payee,
            'amount' => bcadd($current, $amount, 2),
        ];
    }
}
