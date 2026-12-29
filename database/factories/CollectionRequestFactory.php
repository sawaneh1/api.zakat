<?php

namespace Database\Factories;

use App\Models\CollectionRequest;
use App\Models\Organization;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<CollectionRequest>
 */
class CollectionRequestFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'reference' => 'COL-'.strtoupper(Str::random(8)),
            'organization_id' => Organization::factory(),
            'user_id' => null,
            'guest_name' => fake()->name(),
            'contact_phone' => fake()->e164PhoneNumber(),
            'method' => CollectionRequest::METHOD_PICKUP,
            'goods' => [
                ['category' => 'livestock', 'description' => 'Sheep', 'quantity' => 2, 'unit' => 'head'],
            ],
            'address' => fake()->address(),
            'latitude' => fake()->latitude(13.0, 13.6),
            'longitude' => fake()->longitude(-16.9, -16.5),
            'status' => CollectionRequest::STATUS_REQUESTED,
        ];
    }

    public function forOrganization(Organization $organization): static
    {
        return $this->state(fn () => ['organization_id' => $organization->id]);
    }
}
