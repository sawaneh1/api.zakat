<?php

namespace Tests\Feature\Api;

use App\Models\CollectionRequest;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class CollectorTest extends TestCase
{
    use RefreshDatabase;

    // ---- Collector management (org admin) ------------------------------------

    #[Test]
    public function an_org_admin_can_register_a_collector(): void
    {
        $org = Organization::factory()->create();
        Sanctum::actingAs(User::factory()->orgAdmin($org->id)->create());

        $response = $this->postJson('/api/v1/org/collectors', [
            'name' => 'Lamin the Collector',
            'phone' => '+2203009999',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ]);

        $response->assertCreated()->assertJsonPath('data.role', 'collector');
        $this->assertDatabaseHas('users', [
            'name' => 'Lamin the Collector', 'role' => 'collector', 'organization_id' => $org->id,
        ]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'collector.registered']);
    }

    #[Test]
    public function a_plain_donor_cannot_register_collectors(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->postJson('/api/v1/org/collectors', [
            'name' => 'X', 'phone' => '+2203000000',
            'password' => 'password123', 'password_confirmation' => 'password123',
        ])->assertForbidden();
    }

    #[Test]
    public function an_org_admin_only_lists_their_own_collectors(): void
    {
        $org = Organization::factory()->create();
        $other = Organization::factory()->create();
        User::factory()->collector($org->id)->count(2)->create();
        User::factory()->collector($other->id)->create();

        Sanctum::actingAs(User::factory()->orgAdmin($org->id)->create());
        $this->getJson('/api/v1/org/collectors')->assertOk()->assertJsonCount(2, 'data');
    }

    #[Test]
    public function collector_performance_is_reported(): void
    {
        $org = Organization::factory()->create();
        $collector = User::factory()->collector($org->id)->create();
        CollectionRequest::factory()->forOrganization($org)->create([
            'assigned_collector_id' => $collector->id,
            'status' => 'distributed',
            'collector_confirmed_at' => now(),
            'estimated_value' => 5000,
        ]);

        Sanctum::actingAs(User::factory()->orgAdmin($org->id)->create());
        $this->getJson("/api/v1/org/collectors/{$collector->id}")
            ->assertOk()
            ->assertJsonPath('performance.assigned_total', 1)
            ->assertJsonPath('performance.distributed_total', 1)
            ->assertJsonPath('performance.value_collected', '5000.00');
    }

    #[Test]
    public function deactivating_a_collector_revokes_access(): void
    {
        $org = Organization::factory()->create();
        $collector = User::factory()->collector($org->id)->create();
        Sanctum::actingAs(User::factory()->orgAdmin($org->id)->create());

        $this->deleteJson("/api/v1/org/collectors/{$collector->id}")->assertOk();

        $collector->refresh();
        $this->assertSame('donor', $collector->role);
        $this->assertNull($collector->organization_id);
    }

    // ---- Collector self-service ----------------------------------------------

    #[Test]
    public function a_collector_sees_only_their_assignments_and_summary(): void
    {
        $org = Organization::factory()->create();
        $collector = User::factory()->collector($org->id)->create();
        CollectionRequest::factory()->forOrganization($org)->create(['assigned_collector_id' => $collector->id]);
        CollectionRequest::factory()->forOrganization($org)->create(); // someone else / unassigned

        Sanctum::actingAs($collector);
        $this->getJson('/api/v1/collector/assignments')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/collector/summary')->assertOk()->assertJsonPath('data.assigned_total', 1);
    }

    #[Test]
    public function non_collectors_cannot_use_the_collector_surface(): void
    {
        Sanctum::actingAs(User::factory()->create());
        $this->getJson('/api/v1/collector/assignments')->assertForbidden();
    }

    // ---- OTP / signature confirmation ---------------------------------------

    #[Test]
    public function the_payer_can_be_confirmed_by_otp(): void
    {
        $org = Organization::factory()->create();
        $collector = User::factory()->collector($org->id)->create();
        $collection = CollectionRequest::factory()->forOrganization($org)->create([
            'assigned_collector_id' => $collector->id,
            'status' => 'collected',
        ]);

        Sanctum::actingAs($collector);
        // issue (non-production returns the code)
        $otp = $this->postJson("/api/v1/org/collections/{$collection->id}/request-otp")
            ->assertOk()->json('otp');
        $this->assertNotNull($otp);

        // wrong code rejected
        $this->postJson("/api/v1/org/collections/{$collection->id}/confirm-otp", ['otp' => '000000'])
            ->assertStatus(422);

        // correct code confirms
        $this->postJson("/api/v1/org/collections/{$collection->id}/confirm-otp", ['otp' => $otp])
            ->assertOk()
            ->assertJsonPath('data.confirmation_method', 'otp');

        $this->assertNotNull($collection->fresh()->payer_confirmed_at);
    }

    #[Test]
    public function the_payer_can_be_confirmed_by_signature(): void
    {
        $org = Organization::factory()->create();
        $collector = User::factory()->collector($org->id)->create();
        $collection = CollectionRequest::factory()->forOrganization($org)->create([
            'assigned_collector_id' => $collector->id,
            'status' => 'collected',
        ]);

        Sanctum::actingAs($collector);
        $this->postJson("/api/v1/org/collections/{$collection->id}/confirm-signature", [
            'signature' => 'data:image/png;base64,iVBORw0KGgo=',
        ])->assertOk()->assertJsonPath('data.confirmation_method', 'signature');

        $this->assertNotNull($collection->fresh()->payer_confirmed_at);
    }

    #[Test]
    public function a_collector_cannot_confirm_a_collection_not_assigned_to_them(): void
    {
        $org = Organization::factory()->create();
        $collection = CollectionRequest::factory()->forOrganization($org)->create(['status' => 'collected']);
        $stranger = User::factory()->collector($org->id)->create();

        Sanctum::actingAs($stranger);
        $this->postJson("/api/v1/org/collections/{$collection->id}/request-otp")->assertForbidden();
    }
}
