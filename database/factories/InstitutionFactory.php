<?php

namespace Database\Factories;

use App\Models\Institution;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Institution>
 */
class InstitutionFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->company(),
            'description' => fake()->sentence(),
            'logo_url' => null,
            'is_default_zakat_recipient' => false,
        ];
    }

    public function default(): static
    {
        return $this->state(fn () => ['is_default_zakat_recipient' => true]);
    }
}
