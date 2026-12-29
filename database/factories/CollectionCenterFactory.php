<?php

namespace Database\Factories;

use App\Models\CollectionCenter;
use App\Models\Organization;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CollectionCenter>
 */
class CollectionCenterFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'organization_id' => Organization::factory(),
            'name' => fake()->streetName().' Center',
            'address' => fake()->address(),
            'latitude' => fake()->latitude(13.0, 13.6),
            'longitude' => fake()->longitude(-16.9, -16.5),
            'phone' => fake()->e164PhoneNumber(),
            'is_active' => true,
        ];
    }
}
