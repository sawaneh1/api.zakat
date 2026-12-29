<?php

namespace App\Services;

use App\Support\CurrentCountry;
use App\Exceptions\InvalidNisabTransitionException;
use App\Exceptions\NoActiveNisabException;
use App\Models\NisabRate;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Owns the lifecycle of nisab_rates: reading the active rate, creating manual
 * rates (which go active immediately), proposing auto-fetched rates (which wait
 * for admin approval), and approving/rejecting pending rows.
 *
 * Invariant enforced here (and backstopped by a partial unique index):
 * only ONE row per currency may have status = active at a time.
 */
class NisabService
{
    /** Standard Nisab thresholds in grams (admin-editable per row). */
    public const DEFAULT_GOLD_GRAMS = '87.48';
    public const DEFAULT_SILVER_GRAMS = '612.36';
    public const DEFAULT_ZAKAT_RATE = '2.50';

    public function __construct(
        private readonly AuditLogger $audit,
        private readonly CurrentCountry $current,
    ) {
    }

    public function activeRate(string $currency, ?string $country = null): ?NisabRate
    {
        // Named explicitly: countries can share a currency but never a rate.
        return NisabRate::acrossCountries()
            ->where('country_code', $country ?? $this->current->codeOrDefault())
            ->forCurrency($currency)
            ->active()
            ->first();
    }

    public function activeRateOrFail(string $currency): NisabRate
    {
        return $this->activeRate($currency)
            ?? throw NoActiveNisabException::forCurrency($currency);
    }

    /**
     * Admin submits gold/silver prices manually. The new row is created as
     * active immediately and the previous active row is superseded — atomically.
     *
     * @param  array<string, mixed>  $data
     */
    public function createManual(array $data, User $admin): NisabRate
    {
        return DB::transaction(function () use ($data, $admin) {
            $country = $this->current->forNewRecord();
            $this->supersedeActive($data['currency'], $country);

            $rate = NisabRate::create($this->buildAttributes($data) + [
                'country_code' => $country,
                'source' => NisabRate::SOURCE_MANUAL,
                'status' => NisabRate::STATUS_ACTIVE,
                'effective_from' => now(),
                'set_by' => $admin->id,
            ]);

            $this->audit->log('nisab.created', $rate, actor: $admin, new: [
                'currency' => $rate->currency,
                'nisab_threshold_amount' => (string) $rate->nisab_threshold_amount,
                'source' => $rate->source,
            ]);

            return $rate;
        });
    }

    /**
     * Create an auto-fetched row that waits for admin review. It NEVER goes live
     * on its own — set_by stays null and status stays pending_review.
     *
     * @param  array<string, mixed>  $data
     */
    public function proposeAutoFetched(array $data): NisabRate
    {
        $rate = NisabRate::create($this->buildAttributes($data) + [
            'country_code' => $data['country_code'] ?? $this->current->codeOrDefault(),
            'source' => NisabRate::SOURCE_AUTO_FETCHED,
            'status' => NisabRate::STATUS_PENDING_REVIEW,
            'effective_from' => null,
            'set_by' => null,
        ]);

        $this->audit->log('nisab.auto_fetched', $rate, new: ['currency' => $rate->currency]);

        return $rate;
    }

    /**
     * Approve a pending_review row: supersede the current active row and flip
     * this one to active — atomically.
     */
    public function approve(NisabRate $rate, User $admin): NisabRate
    {
        if ($rate->status !== NisabRate::STATUS_PENDING_REVIEW) {
            throw new InvalidNisabTransitionException(
                'Only a pending_review Nisab rate can be approved.'
            );
        }

        return DB::transaction(function () use ($rate, $admin) {
            $this->supersedeActive($rate->currency, $rate->country_code);

            $rate->update([
                'status' => NisabRate::STATUS_ACTIVE,
                'effective_from' => now(),
                'set_by' => $admin->id,
            ]);

            $this->audit->log('nisab.approved', $rate, ['status' => NisabRate::STATUS_PENDING_REVIEW],
                ['status' => NisabRate::STATUS_ACTIVE], $admin);

            return $rate->refresh();
        });
    }

    /** Discard a pending_review row. Only pending rows may be rejected. */
    public function reject(NisabRate $rate, ?User $admin = null): void
    {
        if ($rate->status !== NisabRate::STATUS_PENDING_REVIEW) {
            throw new InvalidNisabTransitionException(
                'Only a pending_review Nisab rate can be rejected.'
            );
        }

        $this->audit->log('nisab.rejected', $rate, actor: $admin);

        $rate->delete();
    }

    /** Mark the current active row for a currency as superseded, if one exists. */
    private function supersedeActive(string $currency, string $country): void
    {
        $current = $this->activeRate($currency, $country);

        $current?->update([
            'status' => NisabRate::STATUS_SUPERSEDED,
            'effective_to' => now(),
        ]);
    }

    /**
     * Build the price/threshold attributes shared by every creation path,
     * computing nisab_threshold_amount = min(gold value, silver value).
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function buildAttributes(array $data): array
    {
        $goldGrams = (string) ($data['nisab_gold_grams'] ?? self::DEFAULT_GOLD_GRAMS);
        $silverGrams = (string) ($data['nisab_silver_grams'] ?? self::DEFAULT_SILVER_GRAMS);
        $goldPrice = (string) $data['gold_price_per_gram'];
        $silverPrice = (string) $data['silver_price_per_gram'];

        $goldValue = bcmul($goldGrams, $goldPrice, 2);
        $silverValue = bcmul($silverGrams, $silverPrice, 2);
        $threshold = bccomp($goldValue, $silverValue, 2) <= 0 ? $goldValue : $silverValue;

        return [
            'currency' => $data['currency'],
            'gold_price_per_gram' => $goldPrice,
            'silver_price_per_gram' => $silverPrice,
            'nisab_gold_grams' => $goldGrams,
            'nisab_silver_grams' => $silverGrams,
            'nisab_threshold_amount' => $threshold,
            'zakat_rate_percent' => (string) ($data['zakat_rate_percent'] ?? self::DEFAULT_ZAKAT_RATE),
        ];
    }
}
