<?php

namespace Database\Factories;

use App\Models\NisabRate;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<NisabRate>
 */
class NisabRateFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        // gold value 87.48 * 4200 = 367,416; silver value 612.36 * 52 = 31,842.72
        return [
            'currency' => 'GMD',
            'gold_price_per_gram' => '4200.0000',
            'silver_price_per_gram' => '52.0000',
            'nisab_gold_grams' => '87.4800',
            'nisab_silver_grams' => '612.3600',
            'nisab_threshold_amount' => '31842.72',
            'zakat_rate_percent' => '2.50',
            'source' => NisabRate::SOURCE_MANUAL,
            'status' => NisabRate::STATUS_ACTIVE,
            'effective_from' => now(),
        ];
    }

    public function active(): static
    {
        return $this->state(fn () => [
            'status' => NisabRate::STATUS_ACTIVE,
            'effective_from' => now(),
        ]);
    }

    public function pendingReview(): static
    {
        return $this->state(fn () => [
            'status' => NisabRate::STATUS_PENDING_REVIEW,
            'source' => NisabRate::SOURCE_AUTO_FETCHED,
            'effective_from' => null,
            'set_by' => null,
        ]);
    }

    public function superseded(): static
    {
        return $this->state(fn () => [
            'status' => NisabRate::STATUS_SUPERSEDED,
            'effective_to' => now(),
        ]);
    }
}
