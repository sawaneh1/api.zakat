<?php

namespace Tests\Feature\Api;

use App\Models\NisabRate;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Uses real bearer tokens on purpose: Sanctum::actingAs() switches the default
 * guard and hides the bug where optional-auth routes ignored the token.
 */
class GuestFriendlyTokenTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private array $headers;

    protected function setUp(): void
    {
        parent::setUp();
        NisabRate::factory()->active()->create(['currency' => 'GMD']);
        $this->user = User::factory()->create();
        $this->headers = ['Authorization' => 'Bearer '.$this->user->createToken('phone')->plainTextToken];
    }

    #[Test]
    public function a_calculation_made_with_a_token_appears_in_history(): void
    {
        $this->postJson('/api/v1/zakat/calculate', ['cash_amount' => 50000], $this->headers)->assertCreated();

        $this->assertDatabaseHas('zakat_calculations', ['user_id' => $this->user->id]);
        $this->getJson('/api/v1/zakat/calculations/history', $this->headers)->assertOk()->assertJsonCount(1, 'data');
    }

    #[Test]
    public function a_donation_made_with_a_token_belongs_to_the_giver(): void
    {
        $this->postJson('/api/v1/donations/initiate', [
            'donation_type' => 'sadaqah',
            'recipient_type' => 'general_fund',
            'amount' => 100,
            'currency' => 'GMD',
            'payment_method' => 'wave',
        ], $this->headers)->assertSuccessful();

        $this->assertDatabaseHas('donations', ['user_id' => $this->user->id]);
    }

    #[Test]
    public function an_in_kind_request_made_with_a_token_belongs_to_the_giver(): void
    {
        $organization = Organization::factory()->create();

        $this->postJson('/api/v1/collections', [
            'organization_id' => $organization->id,
            'method' => 'pickup',
            'address' => 'Farm Road, Brikama',
            'contact_phone' => '+2203001234',
            'goods' => [['category' => 'livestock', 'description' => '1 cow', 'quantity' => 1, 'unit' => 'head']],
        ], $this->headers)->assertCreated();

        $this->assertDatabaseHas('collection_requests', ['user_id' => $this->user->id]);
    }

    #[Test]
    public function a_bad_token_is_still_treated_as_a_guest(): void
    {
        $this->postJson('/api/v1/zakat/calculate', ['cash_amount' => 50000], ['Authorization' => 'Bearer nope'])
            ->assertCreated();
        $this->assertDatabaseHas('zakat_calculations', ['user_id' => null]);
    }
}
