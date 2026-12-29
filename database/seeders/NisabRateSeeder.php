<?php

namespace Database\Seeders;

use App\Models\NisabRate;
use Illuminate\Database\Seeder;

class NisabRateSeeder extends Seeder
{
    /**
     * Default active GMD Nisab row: 87.48g gold / 612.36g silver / 2.5% rate.
     * threshold = min(gold value, silver value) = min(367,416.00, 31,842.72).
     */
    public function run(): void
    {
        NisabRate::query()->updateOrCreate(
            ['country_code' => 'GM', 'currency' => 'GMD', 'status' => NisabRate::STATUS_ACTIVE],
            [
                'gold_price_per_gram' => '4200.0000',
                'silver_price_per_gram' => '52.0000',
                'nisab_gold_grams' => '87.4800',
                'nisab_silver_grams' => '612.3600',
                'nisab_threshold_amount' => '31842.72',
                'zakat_rate_percent' => '2.50',
                'source' => NisabRate::SOURCE_MANUAL,
                'effective_from' => now(),
                'set_by' => null,
            ]
        );
    }
}
