<?php

namespace Database\Factories;

use App\Models\Organization;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Organization>
 */
class OrganizationFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = fake()->unique()->company().' Zakat Foundation';

        return [
            'name' => $name,
            'slug' => Str::slug($name).'-'.fake()->unique()->numberBetween(1, 999999),
            'description' => fake()->sentence(),
            'email' => fake()->companyEmail(),
            'phone' => fake()->e164PhoneNumber(),
            'address' => fake()->address(),
            'latitude' => fake()->latitude(13.0, 13.6),
            'longitude' => fake()->longitude(-16.9, -16.5),
            'services' => ['zakat_collection', 'distribution'],
            'areas_served' => ['Kanifing', 'Banjul'],
            'status' => Organization::STATUS_ACTIVE,
        ];
    }

    public function pending(): static
    {
        return $this->state(fn () => ['status' => Organization::STATUS_PENDING]);
    }

    public function suspended(): static
    {
        return $this->state(fn () => ['status' => Organization::STATUS_SUSPENDED]);
    }
}
