<?php

namespace Tests\Feature\Api;

use App\Models\NisabRate;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ZakatTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        NisabRate::factory()->active()->create(['currency' => 'GMD']);
    }

    #[Test]
    public function anyone_can_read_the_current_nisab(): void
    {
        $this->getJson('/api/v1/zakat/nisab-current?currency=GMD')
            ->assertOk()
            ->assertJsonPath('data.currency', 'GMD')
            ->assertJsonPath('data.status', 'active');
    }

    #[Test]
    public function reading_nisab_for_an_unconfigured_currency_fails_cleanly(): void
    {
        $this->getJson('/api/v1/zakat/nisab-current?currency=ZZZ')
            ->assertStatus(409);
    }

    #[Test]
    public function a_guest_can_calculate_zakat(): void
    {
        $response = $this->postJson('/api/v1/zakat/calculate', [
            'currency' => 'GMD',
            'cash_amount' => 50000,
            'guest_name' => 'Guest Giver',
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.meets_nisab', true)
            ->assertJsonPath('data.zakat_due_amount', '1250.00');

        $this->assertDatabaseHas('zakat_calculations', ['guest_name' => 'Guest Giver', 'user_id' => null]);
    }

    #[Test]
    public function an_authenticated_user_calculation_is_linked_to_them(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $this->postJson('/api/v1/zakat/calculate', ['cash_amount' => 50000])
            ->assertCreated();

        $this->assertDatabaseHas('zakat_calculations', ['user_id' => $user->id]);
    }

    #[Test]
    public function a_farmer_and_trader_can_calculate_all_categories_at_once(): void
    {
        $response = $this->postJson('/api/v1/zakat/calculate', [
            'currency' => 'GMD',
            'cash_amount' => 50000,                                   // monetary -> 1250
            'agriculture' => [
                ['crop' => 'Rice', 'harvest_value' => 10000, 'irrigation' => 'natural'], // -> 1000
            ],
            'livestock' => [
                'sheep' => 40, 'sheep_value' => 5000,                 // 1 sheep -> cash equiv 5000
            ],
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.zakat_due_amount', '1250.00')       // monetary only
            ->assertJsonPath('data.total_due_amount', '7250.00')       // 1250 + 1000 + 5000
            ->assertJsonCount(2, 'data.items');                        // agriculture + livestock_sheep

        $this->assertDatabaseHas('zakat_calculation_items', [
            'category' => 'livestock_sheep',
            'due_in_kind' => '1 sheep/goat(s)',
            'cash_equivalent' => '5000.00',
        ]);
        $this->assertDatabaseHas('zakat_calculation_items', [
            'category' => 'agriculture',
            'due_amount' => '1000.00',
        ]);
    }

    #[Test]
    public function livestock_without_a_value_is_owed_in_kind_only(): void
    {
        $response = $this->postJson('/api/v1/zakat/calculate', [
            'livestock' => ['cattle' => 40],   // 1 musinnah, no cash equivalent
        ]);

        $response->assertCreated()
            // No cash value supplied, so grand total stays at the monetary due (0).
            ->assertJsonPath('data.total_due_amount', '0.00')
            ->assertJsonPath('data.items.0.category', 'livestock_cattle')
            ->assertJsonPath('data.items.0.due_in_kind', '1 musinnah (2yr)')
            ->assertJsonPath('data.items.0.cash_equivalent', null);
    }

    #[Test]
    public function calculation_history_requires_authentication(): void
    {
        $this->getJson('/api/v1/zakat/calculations/history')->assertUnauthorized();
    }

    #[Test]
    public function a_user_sees_only_their_own_calculation_history(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);
        $this->postJson('/api/v1/zakat/calculate', ['cash_amount' => 50000]);

        $this->getJson('/api/v1/zakat/calculations/history')
            ->assertOk()
            ->assertJsonCount(1, 'data');
    }
}
