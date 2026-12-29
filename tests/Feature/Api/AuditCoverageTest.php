<?php

namespace Tests\Feature\Api;

use App\Models\Campaign;
use App\Models\Donation;
use App\Models\Mosque;
use App\Models\NisabRate;
use App\Models\User;
use App\Services\DonationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Phase 5: confirms the audit trail now spans the consequential actions across
 * the platform, not just organizations/collections/cash.
 */
class AuditCoverageTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function completing_a_donation_is_audited(): void
    {
        app(DonationService::class)->initiate([
            'donation_type' => 'sadaqah',
            'recipient_type' => 'general_fund',
            'amount' => '500',
            'payment_method' => 'qmoney',
        ]);

        $this->assertDatabaseHas('audit_logs', ['action' => 'donation.initiated']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'donation.completed']);
    }

    #[Test]
    public function nisab_create_and_approve_are_audited(): void
    {
        Sanctum::actingAs(User::factory()->superAdmin()->create());

        $this->postJson('/api/v1/admin/nisab', [
            'currency' => 'GMD', 'gold_price_per_gram' => 4200, 'silver_price_per_gram' => 52,
        ])->assertCreated();
        $this->assertDatabaseHas('audit_logs', ['action' => 'nisab.created']);

        $pending = NisabRate::factory()->pendingReview()->create(['currency' => 'GMD']);
        $this->postJson("/api/v1/admin/nisab/{$pending->id}/approve")->assertOk();
        $this->assertDatabaseHas('audit_logs', ['action' => 'nisab.approved']);
    }

    #[Test]
    public function campaign_approval_is_audited(): void
    {
        Sanctum::actingAs(User::factory()->superAdmin()->create());
        $campaign = Campaign::factory()->verified()->create();

        $this->postJson("/api/v1/admin/campaigns/{$campaign->id}/approve")->assertOk();

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'campaign.approved', 'auditable_id' => $campaign->id,
        ]);
    }

    #[Test]
    public function mosque_verification_is_audited(): void
    {
        Sanctum::actingAs(User::factory()->superAdmin()->create());
        $mosque = Mosque::factory()->create();

        $this->postJson("/api/v1/admin/mosques/{$mosque->id}/verify")->assertOk();

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'mosque.verified', 'auditable_id' => $mosque->id,
        ]);
    }

    #[Test]
    public function a_user_role_change_is_audited(): void
    {
        Sanctum::actingAs(User::factory()->superAdmin()->create());
        $user = User::factory()->create();

        $this->patchJson("/api/v1/admin/users/{$user->id}/status", ['role' => 'mosque_admin'])->assertOk();

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'user.role_changed', 'auditable_id' => $user->id,
        ]);
    }

    #[Test]
    public function the_audit_log_records_actor_and_before_after_values(): void
    {
        $admin = User::factory()->superAdmin()->create();
        Sanctum::actingAs($admin);
        $campaign = Campaign::factory()->create();

        $this->postJson("/api/v1/admin/campaigns/{$campaign->id}/reject", ['reason' => 'Not genuine'])->assertOk();

        $log = \App\Models\AuditLog::query()->where('action', 'campaign.rejected')->first();
        $this->assertNotNull($log);
        $this->assertSame($admin->id, $log->user_id);
        $this->assertSame('super_admin', $log->actor_role);
        $this->assertSame('pending', $log->old_values['status']);
        $this->assertSame('rejected', $log->new_values['status']);
    }
}
