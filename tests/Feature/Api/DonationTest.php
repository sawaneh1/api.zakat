<?php

namespace Tests\Feature\Api;

use App\Models\Campaign;
use App\Models\Donation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\URL;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class DonationTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function a_guest_can_initiate_a_sadaqah_donation(): void
    {
        $response = $this->postJson('/api/v1/donations/initiate', [
            'donation_type' => 'sadaqah',
            'recipient_type' => 'general_fund',
            'amount' => 500,
            'payment_method' => 'qmoney',
        ]);

        $response->assertOk()
            ->assertJsonPath('data.status', 'completed')
            ->assertJsonStructure(['data' => ['id', 'receipt_url', 'donor_name']]);
    }

    #[Test]
    public function zakat_to_the_general_fund_is_rejected(): void
    {
        $this->postJson('/api/v1/donations/initiate', [
            'donation_type' => 'zakat',
            'recipient_type' => 'general_fund',
            'amount' => 500,
            'payment_method' => 'qmoney',
        ])->assertStatus(422);
    }

    #[Test]
    public function an_anonymous_donation_never_exposes_a_name(): void
    {
        $this->postJson('/api/v1/donations/initiate', [
            'donation_type' => 'sadaqah',
            'recipient_type' => 'general_fund',
            'amount' => 500,
            'payment_method' => 'qmoney',
            'is_anonymous' => true,
            'guest_name' => 'Secret Donor',
        ])->assertOk()->assertJsonPath('data.donor_name', 'Anonymous');

        $this->assertDatabaseHas('donations', ['guest_name' => null, 'is_anonymous' => true]);
    }

    #[Test]
    public function a_campaign_donation_updates_raised_amount(): void
    {
        $campaign = Campaign::factory()->active()->create(['raised_amount' => '0.00']);

        $this->postJson('/api/v1/donations/initiate', [
            'donation_type' => 'sadaqah',
            'recipient_type' => 'seeker',
            'campaign_id' => $campaign->id,
            'amount' => 1000,
            'payment_method' => 'wave',
        ])->assertOk();

        $this->assertSame('1000.00', $campaign->fresh()->raised_amount);
    }

    #[Test]
    public function confirm_webhook_is_idempotent(): void
    {
        $campaign = Campaign::factory()->active()->create(['raised_amount' => '0.00']);
        $donation = Donation::factory()->create([
            'recipient_type' => 'seeker',
            'campaign_id' => $campaign->id,
            'amount' => '1000.00',
            'status' => 'pending',
        ]);

        $this->postJson("/api/v1/donations/{$donation->id}/confirm")->assertOk();
        $this->postJson("/api/v1/donations/{$donation->id}/confirm")->assertOk();

        $this->assertSame('1000.00', $campaign->fresh()->raised_amount);
    }

    #[Test]
    public function donation_history_requires_auth(): void
    {
        $this->getJson('/api/v1/donations/history')->assertUnauthorized();
    }

    #[Test]
    public function a_user_sees_their_donation_history(): void
    {
        $user = User::factory()->create();
        Donation::factory()->count(2)->create(['user_id' => $user->id]);
        Sanctum::actingAs($user);

        $this->getJson('/api/v1/donations/history')
            ->assertOk()
            ->assertJsonCount(2, 'data');
    }

    #[Test]
    public function a_guest_receipt_is_accessible_via_a_signed_url(): void
    {
        $donation = Donation::factory()->completed()->create(['user_id' => null]);
        $url = URL::signedRoute('donations.receipt', ['donation' => $donation->id]);

        $this->getJson($url)->assertOk()->assertJsonPath('data.id', $donation->id);
    }

    #[Test]
    public function an_unsigned_receipt_request_is_forbidden_for_guests(): void
    {
        $donation = Donation::factory()->completed()->create(['user_id' => null]);

        $this->getJson("/api/v1/donations/{$donation->id}/receipt")->assertForbidden();
    }
}
