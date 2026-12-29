<?php

namespace Tests\Feature\Api;

use App\Models\CollectionCenter;
use App\Models\CollectionRequest;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class CollectionTest extends TestCase
{
    use RefreshDatabase;

    private function activeOrg(): Organization
    {
        return Organization::factory()->create(['accepts_in_kind' => true]);
    }

    // ---- Requesting ----------------------------------------------------------

    #[Test]
    public function a_guest_can_request_a_pickup_and_gets_a_reference(): void
    {
        $org = $this->activeOrg();

        $response = $this->postJson('/api/v1/collections', [
            'organization_id' => $org->id,
            'method' => 'pickup',
            'contact_phone' => '+2203001234',
            'address' => 'Farm Road, Brikama',
            'latitude' => 13.27,
            'longitude' => -16.64,
            'preferred_date' => now()->addDays(2)->toDateString(),
            'goods' => [
                ['category' => 'livestock', 'description' => 'Goats', 'quantity' => 5, 'unit' => 'head'],
            ],
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.status', 'requested')
            ->assertJsonPath('data.method', 'pickup');
        $this->assertStringStartsWith('COL-', $response->json('data.reference'));
        $this->assertDatabaseHas('audit_logs', ['action' => 'collection.requested']);
    }

    #[Test]
    public function self_delivery_requires_an_active_center(): void
    {
        $org = $this->activeOrg();

        $this->postJson('/api/v1/collections', [
            'organization_id' => $org->id,
            'method' => 'self_delivery',
            'contact_phone' => '+2203001234',
            'goods' => [['category' => 'crops']],
        ])->assertUnprocessable()->assertJsonValidationErrors('collection_center_id');

        $center = CollectionCenter::factory()->for($org)->create();

        $this->postJson('/api/v1/collections', [
            'organization_id' => $org->id,
            'method' => 'self_delivery',
            'collection_center_id' => $center->id,
            'contact_phone' => '+2203001234',
            'goods' => [['category' => 'crops', 'description' => 'Rice', 'quantity' => 100, 'unit' => 'kg']],
        ])->assertCreated();
    }

    #[Test]
    public function pickup_requires_a_location(): void
    {
        $org = $this->activeOrg();

        $this->postJson('/api/v1/collections', [
            'organization_id' => $org->id,
            'method' => 'pickup',
            'contact_phone' => '+2203001234',
            'goods' => [['category' => 'livestock']],
        ])->assertUnprocessable()->assertJsonValidationErrors('address');
    }

    #[Test]
    public function an_organization_that_refuses_in_kind_is_rejected(): void
    {
        $org = Organization::factory()->create(['accepts_in_kind' => false]);

        $this->postJson('/api/v1/collections', [
            'organization_id' => $org->id,
            'method' => 'pickup',
            'contact_phone' => '+2203001234',
            'address' => 'x',
            'goods' => [['category' => 'livestock']],
        ])->assertStatus(422);
    }

    #[Test]
    public function anyone_with_the_reference_can_track_a_collection(): void
    {
        $collection = CollectionRequest::factory()->create();

        $this->getJson("/api/v1/collections/{$collection->reference}")
            ->assertOk()
            ->assertJsonPath('data.reference', $collection->reference);
    }

    // ---- Lifecycle (pickup) --------------------------------------------------

    #[Test]
    public function the_full_pickup_lifecycle_runs_and_is_audited(): void
    {
        $org = $this->activeOrg();
        $orgAdmin = User::factory()->orgAdmin($org->id)->create();
        $collector = User::factory()->collector($org->id)->create();
        $collection = CollectionRequest::factory()->forOrganization($org)->create();

        // org admin schedules + assigns the collector
        Sanctum::actingAs($orgAdmin);
        $this->postJson("/api/v1/org/collections/{$collection->id}/transition", [
            'status' => 'scheduled',
            'scheduled_at' => now()->addDay()->toDateTimeString(),
            'assigned_collector_id' => $collector->id,
        ])->assertOk()->assertJsonPath('data.status', 'scheduled');

        // collector works the job
        Sanctum::actingAs($collector);
        $this->postJson("/api/v1/org/collections/{$collection->id}/transition", ['status' => 'in_progress'])
            ->assertOk();
        $this->postJson("/api/v1/org/collections/{$collection->id}/transition", [
            'status' => 'collected',
            'estimated_weight' => 120.5,
            'estimated_value' => 45000,
            'collector_notes' => 'Two healthy goats collected.',
        ])->assertOk()->assertJsonPath('data.status', 'collected');
        $this->postJson("/api/v1/org/collections/{$collection->id}/photos", [
            'url' => 'https://example.com/photo.jpg', 'caption' => 'Goats',
        ])->assertCreated();

        // org admin receives, verifies, distributes
        Sanctum::actingAs($orgAdmin);
        $this->postJson("/api/v1/org/collections/{$collection->id}/transition", ['status' => 'received'])->assertOk();
        $this->postJson("/api/v1/org/collections/{$collection->id}/transition", ['status' => 'verified'])->assertOk();
        $this->postJson("/api/v1/org/collections/{$collection->id}/transition", ['status' => 'distributed'])
            ->assertOk()->assertJsonPath('data.status', 'distributed');

        $fresh = $collection->fresh();
        $this->assertNotNull($fresh->collected_at);
        $this->assertNotNull($fresh->verified_at);
        $this->assertSame($orgAdmin->id, $fresh->verified_by);
        $this->assertSame('120.50', $fresh->estimated_weight);
        $this->assertDatabaseHas('audit_logs', ['action' => 'collection.distributed']);
        $this->assertDatabaseHas('collection_photos', ['collection_request_id' => $collection->id]);
    }

    #[Test]
    public function an_invalid_status_jump_is_rejected(): void
    {
        $org = $this->activeOrg();
        Sanctum::actingAs(User::factory()->orgAdmin($org->id)->create());
        $collection = CollectionRequest::factory()->forOrganization($org)->create(); // requested

        // requested -> verified is not allowed
        $this->postJson("/api/v1/org/collections/{$collection->id}/transition", ['status' => 'verified'])
            ->assertStatus(422);
    }

    #[Test]
    public function a_collector_cannot_perform_org_only_transitions(): void
    {
        $org = $this->activeOrg();
        $collector = User::factory()->collector($org->id)->create();
        $collection = CollectionRequest::factory()->forOrganization($org)->create([
            'status' => 'collected',
            'assigned_collector_id' => $collector->id,
        ]);

        Sanctum::actingAs($collector);
        // "received" is org-manage-only
        $this->postJson("/api/v1/org/collections/{$collection->id}/transition", ['status' => 'received'])
            ->assertForbidden();
    }

    #[Test]
    public function staff_from_another_org_cannot_touch_the_collection(): void
    {
        $org = $this->activeOrg();
        $collection = CollectionRequest::factory()->forOrganization($org)->create();
        $otherAdmin = User::factory()->orgAdmin(Organization::factory()->create()->id)->create();

        Sanctum::actingAs($otherAdmin);
        $this->postJson("/api/v1/org/collections/{$collection->id}/transition", ['status' => 'scheduled', 'scheduled_at' => now()->toDateTimeString()])
            ->assertForbidden();
    }

    #[Test]
    public function collectors_only_see_collections_assigned_to_them(): void
    {
        $org = $this->activeOrg();
        $collector = User::factory()->collector($org->id)->create();
        CollectionRequest::factory()->forOrganization($org)->create(['assigned_collector_id' => $collector->id]);
        CollectionRequest::factory()->forOrganization($org)->create(); // unassigned

        Sanctum::actingAs($collector);
        $this->getJson('/api/v1/org/collections')->assertOk()->assertJsonCount(1, 'data');
    }

    #[Test]
    public function a_guest_confirms_receipt_with_their_reference(): void
    {
        $collection = CollectionRequest::factory()->create(['user_id' => null, 'status' => 'collected']);

        $this->postJson("/api/v1/collections/{$collection->reference}/confirm")
            ->assertOk();

        $this->assertNotNull($collection->fresh()->payer_confirmed_at);
    }

    #[Test]
    public function a_registered_payers_confirmation_requires_the_owner(): void
    {
        $owner = User::factory()->create();
        $collection = CollectionRequest::factory()->create(['user_id' => $owner->id, 'status' => 'collected']);

        // a different user cannot confirm
        Sanctum::actingAs(User::factory()->create());
        $this->postJson("/api/v1/collections/{$collection->reference}/confirm")->assertForbidden();

        // the owner can
        Sanctum::actingAs($owner);
        $this->postJson("/api/v1/collections/{$collection->reference}/confirm")->assertOk();
    }

    #[Test]
    public function public_tracking_hides_personal_details_but_staff_and_owner_see_them(): void
    {
        $collection = \App\Models\CollectionRequest::factory()->create([
            'contact_phone' => '+2207654321', 'address' => '12 Kairaba Avenue',
        ]);

        $this->getJson("/api/v1/collections/{$collection->reference}")->assertOk()
            ->assertJsonPath('data.address', null)
            ->assertJsonPath('data.contact_phone', '•••321')
            ->assertJsonPath('data.organization.name', $collection->organization->name);

        Sanctum::actingAs(User::factory()->orgAdmin($collection->organization_id)->create());
        $this->getJson("/api/v1/collections/{$collection->reference}")
            ->assertJsonPath('data.address', '12 Kairaba Avenue')
            ->assertJsonPath('data.contact_phone', '+2207654321');
        $this->getJson("/api/v1/org/collections/{$collection->id}")->assertOk();
        $this->getJson('/api/v1/org/organization')->assertOk()->assertJsonPath('data.id', $collection->organization_id);
    }

    #[Test]
    public function a_payer_cannot_confirm_before_the_goods_are_handed_over(): void
    {
        $collection = \App\Models\CollectionRequest::factory()->create(['status' => 'requested', 'user_id' => null]);

        $this->postJson("/api/v1/collections/{$collection->reference}/confirm")->assertStatus(422);
    }
}
