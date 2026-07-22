<?php

namespace Tests\Feature\Api;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class AdminUserTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function admin_can_list_users(): void
    {
        Sanctum::actingAs(User::factory()->superAdmin()->create());
        User::factory()->count(3)->create();

        $this->getJson('/api/v1/admin/users')
            ->assertOk()
            ->assertJsonStructure(['data', 'links', 'meta']);
    }

    #[Test]
    public function admin_can_update_a_user_role(): void
    {
        Sanctum::actingAs(User::factory()->superAdmin()->create());
        $user = User::factory()->create();

        $this->patchJson("/api/v1/admin/users/{$user->id}/status", ['role' => 'mosque_admin'])
            ->assertOk()
            ->assertJsonPath('data.role', 'mosque_admin');
    }

    #[Test]
    public function non_admins_cannot_manage_users(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->getJson('/api/v1/admin/users')->assertForbidden();
    }
}
