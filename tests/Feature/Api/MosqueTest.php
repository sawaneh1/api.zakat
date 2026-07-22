<?php

namespace Tests\Feature\Api;

use App\Models\Mosque;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class MosqueTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function anyone_can_list_verified_mosques(): void
    {
        Mosque::factory()->verified()->create();
        Mosque::factory()->create(); // pending, hidden

        $this->getJson('/api/v1/mosques')
            ->assertOk()
            ->assertJsonCount(1, 'data');
    }

    #[Test]
    public function anyone_can_view_a_mosque(): void
    {
        $mosque = Mosque::factory()->verified()->create();

        $this->getJson("/api/v1/mosques/{$mosque->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $mosque->id);
    }

    #[Test]
    public function registration_requires_authentication(): void
    {
        $this->postJson('/api/v1/mosques', [
            'name' => 'Central Mosque',
            'location' => 'Banjul',
        ])->assertUnauthorized();
    }

    #[Test]
    public function an_authenticated_user_can_register_a_mosque_and_becomes_mosque_admin(): void
    {
        $user = User::factory()->create(); // donor
        Sanctum::actingAs($user);

        $this->postJson('/api/v1/mosques', [
            'name' => 'Central Mosque',
            'location' => 'Banjul',
        ])->assertCreated()->assertJsonPath('data.verification_status', 'pending');

        $this->assertSame('mosque_admin', $user->fresh()->role);
    }

    #[Test]
    public function admin_can_verify_a_mosque(): void
    {
        Sanctum::actingAs(User::factory()->superAdmin()->create());
        $mosque = Mosque::factory()->create();

        $this->postJson("/api/v1/admin/mosques/{$mosque->id}/verify")
            ->assertOk()
            ->assertJsonPath('data.verification_status', 'verified');
    }

    #[Test]
    public function admin_can_reject_a_mosque(): void
    {
        Sanctum::actingAs(User::factory()->superAdmin()->create());
        $mosque = Mosque::factory()->create();

        $this->postJson("/api/v1/admin/mosques/{$mosque->id}/reject")
            ->assertOk()
            ->assertJsonPath('data.verification_status', 'rejected');
    }

    #[Test]
    public function non_admins_cannot_verify_mosques(): void
    {
        Sanctum::actingAs(User::factory()->create());
        $mosque = Mosque::factory()->create();

        $this->postJson("/api/v1/admin/mosques/{$mosque->id}/verify")->assertForbidden();
    }
}
