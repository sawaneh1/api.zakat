<?php

namespace Tests\Feature\Api;

use App\Models\Campaign;
use App\Models\CashPayment;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class CashPaymentTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function org_staff_can_record_a_cash_donation(): void
    {
        $org = Organization::factory()->create();
        Sanctum::actingAs(User::factory()->orgAdmin($org->id)->create());

        $response = $this->postJson('/api/v1/org/cash-payments', [
            'organization_id' => $org->id,
            'donation_type' => 'sadaqah',
            'recipient_type' => 'general_fund',
            'amount' => 500,
            'guest_name' => 'Walk-in Donor',
            'payment_location' => 'Banjul Head Office',
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.donation.status', 'completed')
            ->assertJsonPath('data.donation.payment_method', 'cash')
            ->assertJsonPath('data.amount', '500.00');
        $this->assertStringStartsWith('RCP-', $response->json('data.receipt_number'));

        $this->assertDatabaseHas('donations', ['payment_method' => 'cash', 'status' => 'completed']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'cash_payment.recorded']);
    }

    #[Test]
    public function a_cash_donation_to_a_campaign_updates_raised_amount(): void
    {
        $org = Organization::factory()->create();
        $campaign = Campaign::factory()->active()->create(['raised_amount' => '0.00']);
        Sanctum::actingAs(User::factory()->orgAdmin($org->id)->create());

        $this->postJson('/api/v1/org/cash-payments', [
            'organization_id' => $org->id,
            'donation_type' => 'sadaqah',
            'recipient_type' => 'seeker',
            'campaign_id' => $campaign->id,
            'amount' => 1500,
        ])->assertCreated();

        $this->assertSame('1500.00', $campaign->fresh()->raised_amount);
    }

    #[Test]
    public function cash_zakat_to_the_general_fund_is_still_rejected(): void
    {
        $org = Organization::factory()->create();
        Sanctum::actingAs(User::factory()->orgAdmin($org->id)->create());

        $this->postJson('/api/v1/org/cash-payments', [
            'organization_id' => $org->id,
            'donation_type' => 'zakat',
            'recipient_type' => 'general_fund',
            'amount' => 500,
        ])->assertStatus(422);
    }

    #[Test]
    public function staff_cannot_record_cash_for_a_different_organization(): void
    {
        $org = Organization::factory()->create();
        $other = Organization::factory()->create();
        Sanctum::actingAs(User::factory()->orgAdmin($other->id)->create());

        $this->postJson('/api/v1/org/cash-payments', [
            'organization_id' => $org->id,
            'donation_type' => 'sadaqah',
            'recipient_type' => 'council',
            'amount' => 500,
        ])->assertForbidden();
    }

    #[Test]
    public function a_plain_donor_cannot_record_cash(): void
    {
        $org = Organization::factory()->create();
        Sanctum::actingAs(User::factory()->create());

        $this->postJson('/api/v1/org/cash-payments', [
            'organization_id' => $org->id,
            'donation_type' => 'sadaqah',
            'recipient_type' => 'council',
            'amount' => 500,
        ])->assertForbidden();
    }

    #[Test]
    public function cash_payments_are_scoped_to_the_staff_organization(): void
    {
        $org = Organization::factory()->create();
        $admin = User::factory()->orgAdmin($org->id)->create();
        Sanctum::actingAs($admin);
        $this->postJson('/api/v1/org/cash-payments', [
            'organization_id' => $org->id, 'donation_type' => 'sadaqah',
            'recipient_type' => 'council', 'amount' => 100,
        ]);

        // A payment for another org must not show up.
        $otherOrg = Organization::factory()->create();
        CashPayment::query()->create([
            'donation_id' => \App\Models\Donation::factory()->create()->id,
            'organization_id' => $otherOrg->id,
            'received_by' => User::factory()->orgAdmin($otherOrg->id)->create()->id,
            'receipt_number' => 'RCP-OTHER01',
            'amount' => '999.00', 'currency' => 'GMD', 'received_at' => now(),
        ]);

        $this->getJson('/api/v1/org/cash-payments')->assertOk()->assertJsonCount(1, 'data');
    }

    #[Test]
    public function cash_appears_in_admin_reports_by_payment_method(): void
    {
        $org = Organization::factory()->create();
        Sanctum::actingAs(User::factory()->orgAdmin($org->id)->create());
        $this->postJson('/api/v1/org/cash-payments', [
            'organization_id' => $org->id, 'donation_type' => 'sadaqah',
            'recipient_type' => 'council', 'amount' => 700,
        ])->assertCreated();

        Sanctum::actingAs(User::factory()->superAdmin()->create());
        $response = $this->getJson('/api/v1/admin/reports/summary')->assertOk();

        $methods = collect($response->json('data.by_payment_method'))->pluck('key');
        $this->assertContains('cash', $methods->all());
    }
}
