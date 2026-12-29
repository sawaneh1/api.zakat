<?php

namespace Tests\Feature\Api;

use App\Models\Campaign;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class CampaignTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function anyone_can_list_active_campaigns(): void
    {
        Campaign::factory()->active()->create();
        Campaign::factory()->create(); // pending, should be hidden

        $this->getJson('/api/v1/campaigns')
            ->assertOk()
            ->assertJsonCount(1, 'data');
    }

    #[Test]
    public function anyone_can_view_a_campaign(): void
    {
        $campaign = Campaign::factory()->active()->create();

        $this->getJson("/api/v1/campaigns/{$campaign->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $campaign->id);
    }

    #[Test]
    public function a_seeker_can_create_a_campaign_which_starts_pending(): void
    {
        Sanctum::actingAs(User::factory()->seeker()->create());

        $this->postJson('/api/v1/campaigns', [
            'type' => 'individual',
            'title' => 'Medical help',
            'description' => 'Please help',
            'category' => 'medical',
            'goal_amount' => 50000,
        ])->assertCreated()->assertJsonPath('data.status', 'pending');
    }

    #[Test]
    public function a_plain_donor_cannot_create_a_campaign(): void
    {
        Sanctum::actingAs(User::factory()->create()); // donor

        $this->postJson('/api/v1/campaigns', [
            'type' => 'individual',
            'title' => 'X',
            'description' => 'Y',
            'category' => 'medical',
            'goal_amount' => 50000,
        ])->assertForbidden();
    }

    #[Test]
    public function the_owner_can_update_their_campaign(): void
    {
        $owner = User::factory()->seeker()->create();
        $campaign = Campaign::factory()->create(['owner_id' => $owner->id]);
        Sanctum::actingAs($owner);

        $this->patchJson("/api/v1/campaigns/{$campaign->id}", ['title' => 'Updated'])
            ->assertOk()
            ->assertJsonPath('data.title', 'Updated');
    }

    #[Test]
    public function a_stranger_cannot_update_someone_elses_campaign(): void
    {
        $campaign = Campaign::factory()->create();
        Sanctum::actingAs(User::factory()->seeker()->create());

        $this->patchJson("/api/v1/campaigns/{$campaign->id}", ['title' => 'Hacked'])
            ->assertForbidden();
    }

    #[Test]
    public function a_second_admin_can_approve_a_verified_campaign(): void
    {
        Sanctum::actingAs(User::factory()->superAdmin()->create());
        $campaign = Campaign::factory()->verified()->create();

        $this->postJson("/api/v1/admin/campaigns/{$campaign->id}/approve")
            ->assertOk()
            ->assertJsonPath('data.status', 'active');
    }

    #[Test]
    public function admin_can_reject_a_pending_campaign(): void
    {
        Sanctum::actingAs(User::factory()->superAdmin()->create());
        $campaign = Campaign::factory()->create();

        $this->postJson("/api/v1/admin/campaigns/{$campaign->id}/reject", ['reason' => 'Not genuine'])
            ->assertOk()
            ->assertJsonPath('data.status', 'rejected');
    }

    #[Test]
    public function non_admins_cannot_approve_campaigns(): void
    {
        Sanctum::actingAs(User::factory()->seeker()->create());
        $campaign = Campaign::factory()->create();

        $this->postJson("/api/v1/admin/campaigns/{$campaign->id}/approve")->assertForbidden();
    }
}
