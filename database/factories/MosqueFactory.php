<?php

namespace Database\Factories;

use App\Models\Mosque;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Mosque>
 */
class MosqueFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory()->mosqueAdmin(),
            'name' => fake()->company().' Mosque',
            'location' => fake()->city(),
            'registration_doc_url' => fake()->url(),
            'verification_status' => Mosque::STATUS_PENDING,
        ];
    }

    public function verified(): static
    {
        return $this->state(fn () => [
            'verification_status' => Mosque::STATUS_VERIFIED,
            'verified_at' => now(),
        ]);
    }
}
