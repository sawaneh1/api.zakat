<?php

namespace Database\Factories;

use App\Models\Donation;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Donation>
 */
class DonationFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => null,
            'guest_name' => null,
            'is_anonymous' => false,
            'donation_type' => Donation::TYPE_SADAQAH,
            'zakat_calculation_id' => null,
            'recipient_type' => Donation::RECIPIENT_GENERAL_FUND,
            'campaign_id' => null,
            'amount' => '500.00',
            'currency' => 'GMD',
            'payment_method' => 'qmoney',
            'payment_provider_ref' => null,
            'status' => Donation::STATUS_PENDING,
            'is_recurring' => false,
        ];
    }

    public function completed(): static
    {
        return $this->state(fn () => ['status' => Donation::STATUS_COMPLETED]);
    }

    public function anonymous(): static
    {
        return $this->state(fn () => ['is_anonymous' => true]);
    }
}
