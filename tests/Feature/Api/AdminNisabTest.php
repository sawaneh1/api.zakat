<?php

namespace Tests\Feature\Api;

use App\Models\NisabRate;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class AdminNisabTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function non_admins_cannot_reach_admin_nisab(): void
    {
        Sanctum::actingAs(User::factory()->create()); // plain donor

        $this->getJson('/api/v1/admin/nisab')->assertForbidden();
    }

    #[Test]
    public function admin_can_list_history_including_pending_rows(): void
    {
        Sanctum::actingAs(User::factory()->superAdmin()->create());
        NisabRate::factory()->active()->create(['currency' => 'GMD']);
        NisabRate::factory()->pendingReview()->create(['currency' => 'GMD']);

        $this->getJson('/api/v1/admin/nisab')
            ->assertOk()
            ->assertJsonCount(2, 'data');
    }

    #[Test]
    public function admin_can_create_a_manual_rate_that_goes_active(): void
    {
        Sanctum::actingAs(User::factory()->superAdmin()->create());

        $this->postJson('/api/v1/admin/nisab', [
            'currency' => 'GMD',
            'gold_price_per_gram' => 4200,
            'silver_price_per_gram' => 52,
        ])->assertCreated()->assertJsonPath('data.status', 'active');

        $this->assertSame(1, NisabRate::forCurrency('GMD')->active()->count());
    }

    #[Test]
    public function admin_can_approve_a_pending_rate(): void
    {
        Sanctum::actingAs($admin = User::factory()->superAdmin()->create());
        NisabRate::factory()->active()->create(['currency' => 'GMD']);
        $pending = NisabRate::factory()->pendingReview()->create(['currency' => 'GMD']);

        $this->postJson("/api/v1/admin/nisab/{$pending->id}/approve")
            ->assertOk()
            ->assertJsonPath('data.status', 'active');

        $this->assertSame(1, NisabRate::forCurrency('GMD')->active()->count());
    }

    #[Test]
    public function admin_can_reject_a_pending_rate(): void
    {
        Sanctum::actingAs(User::factory()->superAdmin()->create());
        $pending = NisabRate::factory()->pendingReview()->create();

        $this->postJson("/api/v1/admin/nisab/{$pending->id}/reject")->assertOk();

        $this->assertDatabaseMissing('nisab_rates', ['id' => $pending->id]);
    }

    #[Test]
    public function creating_a_rate_requires_prices(): void
    {
        Sanctum::actingAs(User::factory()->superAdmin()->create());

        $this->postJson('/api/v1/admin/nisab', ['currency' => 'GMD'])
            ->assertUnprocessable();
    }
}
