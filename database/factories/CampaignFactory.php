<?php

namespace Database\Factories;

use App\Models\Campaign;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Campaign>
 */
class CampaignFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'type' => Campaign::TYPE_INDIVIDUAL,
            'owner_id' => User::factory()->seeker(),
            'mosque_id' => null,
            'title' => fake()->sentence(4),
            'description' => fake()->paragraph(),
            'category' => 'general',
            'cover_image_url' => null,
            'goal_amount' => '100000.00',
            'raised_amount' => '0.00',
            'is_urgent' => false,
            'status' => Campaign::STATUS_PENDING,
            'accepts_zakat' => true,
        ];
    }

    /** Checked by one admin, waiting for a different one to approve. */
    public function verified(): static
    {
        return $this->state(fn () => [
            'status' => Campaign::STATUS_VERIFIED,
            'checked_by' => User::factory()->superAdmin(),
            'checked_at' => now(),
        ]);
    }

    public function active(): static
    {
        return $this->state(fn () => ['status' => Campaign::STATUS_ACTIVE]);
    }

    public function mosque(): static
    {
        return $this->state(fn () => [
            'type' => Campaign::TYPE_MOSQUE,
            'mosque_id' => \App\Models\Mosque::factory()->verified(),
        ]);
    }

    public function sadaqahOnly(): static
    {
        return $this->state(fn () => ['accepts_zakat' => false]);
    }
}
