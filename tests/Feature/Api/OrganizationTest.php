<?php

namespace Tests\Feature\Api;

use App\Models\CollectionCenter;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class OrganizationTest extends TestCase
{
    use RefreshDatabase;

    // ---- Public directory -----------------------------------------------------

    #[Test]
    public function the_directory_lists_only_active_organizations(): void
    {
        Organization::factory()->create(['name' => 'Active Org']);
        Organization::factory()->pending()->create(['name' => 'Pending Org']);

        $this->getJson('/api/v1/organizations')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'Active Org');
    }

    #[Test]
    public function anyone_can_view_an_active_organization_with_its_centers(): void
    {
        $org = Organization::factory()->create(['slug' => 'gambia-zakat']);
        CollectionCenter::factory()->for($org)->create(['name' => 'Main Center']);
        CollectionCenter::factory()->for($org)->create(['is_active' => false]);

        $this->getJson('/api/v1/organizations/gambia-zakat')
            ->assertOk()
            ->assertJsonPath('data.slug', 'gambia-zakat')
            ->assertJsonCount(1, 'data.centers'); // inactive center hidden
    }

    #[Test]
    public function a_pending_organization_is_not_publicly_visible(): void
    {
        $org = Organization::factory()->pending()->create(['slug' => 'hidden-org']);

        $this->getJson('/api/v1/organizations/hidden-org')->assertNotFound();
    }

    #[Test]
    public function the_public_centers_endpoint_returns_active_centers(): void
    {
        $org = Organization::factory()->create(['slug' => 'centers-org']);
        CollectionCenter::factory()->for($org)->count(2)->create();

        $this->getJson('/api/v1/organizations/centers-org/centers')
            ->assertOk()
            ->assertJsonCount(2, 'data');
    }

    // ---- Registration ---------------------------------------------------------

    #[Test]
    public function registration_requires_authentication(): void
    {
        $this->postJson('/api/v1/organizations', ['name' => 'X'])->assertUnauthorized();
    }

    #[Test]
    public function a_user_can_register_an_organization_and_becomes_its_admin(): void
    {
        $user = User::factory()->create(); // donor
        Sanctum::actingAs($user);

        $this->postJson('/api/v1/organizations', [
            'name' => 'Kanifing Zakat Trust',
            'email' => 'info@kzt.gm',
            'services' => ['zakat_collection'],
        ])->assertCreated()->assertJsonPath('data.status', 'pending');

        $user->refresh();
        $this->assertSame('org_admin', $user->role);
        $this->assertNotNull($user->organization_id);
        $this->assertDatabaseHas('audit_logs', ['action' => 'organization.registered']);
    }

    // ---- Org admin management -------------------------------------------------

    #[Test]
    public function an_org_admin_can_update_their_own_organization(): void
    {
        $org = Organization::factory()->create();
        Sanctum::actingAs(User::factory()->orgAdmin($org->id)->create());

        $this->patchJson("/api/v1/organizations/{$org->id}", ['phone' => '+2201112222'])
            ->assertOk()
            ->assertJsonPath('data.phone', '+2201112222');
    }

    #[Test]
    public function an_org_admin_cannot_update_a_different_organization(): void
    {
        $org = Organization::factory()->create();
        $other = Organization::factory()->create();
        Sanctum::actingAs(User::factory()->orgAdmin($other->id)->create());

        $this->patchJson("/api/v1/organizations/{$org->id}", ['phone' => 'x'])->assertForbidden();
    }

    #[Test]
    public function an_org_admin_can_add_a_collection_center(): void
    {
        $org = Organization::factory()->create();
        Sanctum::actingAs(User::factory()->orgAdmin($org->id)->create());

        $this->postJson("/api/v1/organizations/{$org->id}/centers", [
            'name' => 'Serrekunda Branch',
            'address' => 'Serrekunda',
        ])->assertCreated()->assertJsonPath('data.name', 'Serrekunda Branch');

        $this->assertDatabaseCount('collection_centers', 1);
    }

    #[Test]
    public function a_stranger_cannot_add_a_center_to_someone_elses_org(): void
    {
        $org = Organization::factory()->create();
        Sanctum::actingAs(User::factory()->create()); // plain donor

        $this->postJson("/api/v1/organizations/{$org->id}/centers", ['name' => 'X'])
            ->assertForbidden();
    }

    // ---- Super-admin oversight ------------------------------------------------

    #[Test]
    public function super_admin_can_list_all_organizations_including_pending(): void
    {
        Sanctum::actingAs(User::factory()->superAdmin()->create());
        Organization::factory()->create();
        Organization::factory()->pending()->create();

        $this->getJson('/api/v1/admin/organizations')->assertOk()->assertJsonCount(2, 'data');
    }

    #[Test]
    public function super_admin_can_approve_an_organization_and_it_is_audited(): void
    {
        Sanctum::actingAs(User::factory()->superAdmin()->create());
        $org = Organization::factory()->pending()->create();

        $this->postJson("/api/v1/admin/organizations/{$org->id}/approve")
            ->assertOk()
            ->assertJsonPath('data.status', 'active');

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'organization.approved',
            'auditable_id' => $org->id,
        ]);
    }

    #[Test]
    public function super_admin_can_suspend_an_organization(): void
    {
        Sanctum::actingAs(User::factory()->superAdmin()->create());
        $org = Organization::factory()->create();

        $this->postJson("/api/v1/admin/organizations/{$org->id}/suspend")
            ->assertOk()
            ->assertJsonPath('data.status', 'suspended');
    }

    #[Test]
    public function illegal_organization_transitions_are_refused_and_reasons_are_audited(): void
    {
        Sanctum::actingAs(User::factory()->superAdmin()->create());
        $pending = Organization::factory()->pending()->create();

        $this->postJson("/api/v1/admin/organizations/{$pending->id}/suspend")->assertStatus(422);

        $this->postJson("/api/v1/admin/organizations/{$pending->id}/reject", ['reason' => 'Missing registration certificate'])
            ->assertOk()->assertJsonPath('data.status', 'rejected');

        $this->assertDatabaseHas('audit_logs', ['action' => 'organization.rejected', 'auditable_id' => $pending->id]);
        $this->getJson('/api/v1/admin/audit-logs?action=organization.rejected')
            ->assertJsonPath('data.0.new_values.reason', 'Missing registration certificate');

        $this->getJson("/api/v1/admin/organizations/{$pending->id}")->assertOk()->assertJsonPath('data.status', 'rejected');
    }

    #[Test]
    public function non_admins_cannot_access_organization_oversight_or_audit_logs(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->getJson('/api/v1/admin/organizations')->assertForbidden();
        $this->getJson('/api/v1/admin/audit-logs')->assertForbidden();
    }

    #[Test]
    public function super_admin_can_read_the_audit_log(): void
    {
        $admin = User::factory()->superAdmin()->create();
        Sanctum::actingAs($admin);
        $org = Organization::factory()->pending()->create();
        $this->postJson("/api/v1/admin/organizations/{$org->id}/approve");

        $this->getJson('/api/v1/admin/audit-logs?action=organization.approved')
            ->assertOk()
            ->assertJsonPath('data.0.action', 'organization.approved');
    }
}
