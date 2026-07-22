<?php

namespace Database\Factories;

use App\Models\NisabRate;
use App\Models\User;
use App\Models\ZakatCalculation;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ZakatCalculation>
 */
class ZakatCalculationFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'guest_name' => null,
            'nisab_rate_id' => NisabRate::factory(),
            'cash_amount' => '50000.00',
            'gold_grams' => '0.0000',
            'silver_grams' => '0.0000',
            'investments_amount' => '0.00',
            'business_assets_amount' => '0.00',
            'debts_amount' => '0.00',
            'total_zakatable_amount' => '50000.00',
            'zakat_due_amount' => '1250.00',
            'meets_nisab' => true,
        ];
    }

    public function guest(): static
    {
        return $this->state(fn () => [
            'user_id' => null,
            'guest_name' => fake()->name(),
        ]);
    }
}
