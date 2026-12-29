<?php

namespace Tests\Feature\Api;

use App\Models\Campaign;
use App\Models\Donation;
use App\Models\LedgerEntry;
use App\Models\Organization;
use App\Models\Payout;
use App\Models\PayoutAccount;
use App\Models\User;
use App\Services\PaymentGateways\Jokoor\JokoorSignature;
use App\Services\Payouts\Payee;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class PayoutTest extends TestCase
{
    use RefreshDatabase;

    private Organization $council;
    private User $admin;
    private User $secondAdmin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->council = Organization::factory()->create(['is_default_recipient' => true]);
        $this->admin = User::factory()->superAdmin()->create();
        $this->secondAdmin = User::factory()->superAdmin()->create();
    }

    private function donate(array $overrides = []): Donation
    {
        $id = $this->postJson('/api/v1/donations/initiate', array_merge([
            'donation_type' => 'sadaqah',
            'recipient_type' => 'general_fund',
            'amount' => 1000,
            'payment_method' => 'wave',
        ], $overrides))->assertOk()->json('data.id');

        return Donation::findOrFail($id);
    }

    private function balance(Payee $payee): string
    {
        return bcadd((string) LedgerEntry::query()
            ->where('payee_type', $payee->type)->where('payee_id', $payee->id)->sum('amount'), '0', 2);
    }

    private function verifiedAccount(Payee $payee, string $method = 'wave'): PayoutAccount
    {
        return PayoutAccount::create([
            'payee_type' => $payee->type,
            'payee_id' => $payee->id,
            'method' => $method,
            'account_name' => 'Test',
            'phone' => $method === 'bank' ? null : '+2207000001',
            'bank_name' => $method === 'bank' ? 'Trust Bank' : null,
            'account_number' => $method === 'bank' ? '0011223344' : null,
            'status' => 'verified',
            'verified_at' => now(),
        ]);
    }

    // ---- Ledger: who gets credited -------------------------------------

    #[Test]
    public function council_and_general_fund_donations_credit_the_council(): void
    {
        $this->donate();
        $this->donate(['donation_type' => 'zakat', 'recipient_type' => 'council', 'amount' => 500]);

        $this->assertSame('1500.00', $this->balance(Payee::of($this->council)));
    }

    #[Test]
    public function a_seeker_campaign_donation_credits_the_approved_seeker(): void
    {
        $campaign = Campaign::factory()->active()->create();

        $this->donate(['recipient_type' => 'seeker', 'campaign_id' => $campaign->id]);

        $this->assertSame('1000.00', $this->balance(new Payee(Payee::USER, $campaign->owner_id)));
        $this->assertSame('0.00', $this->balance(Payee::of($this->council)));
    }

    #[Test]
    public function a_mosque_campaign_donation_credits_the_verified_mosque(): void
    {
        $campaign = Campaign::factory()->active()->mosque()->create();

        $this->donate(['recipient_type' => 'mosque_campaign', 'campaign_id' => $campaign->id]);

        $this->assertSame('1000.00', $this->balance(new Payee(Payee::MOSQUE, $campaign->mosque_id)));
    }

    #[Test]
    public function a_split_donation_credits_each_target(): void
    {
        $campaign = Campaign::factory()->active()->create();

        $this->donate([
            'recipient_type' => 'split',
            'splits' => [
                ['target_type' => 'council', 'amount' => 400],
                ['target_type' => 'seeker', 'target_id' => $campaign->id, 'amount' => 600],
            ],
        ]);

        $this->assertSame('400.00', $this->balance(Payee::of($this->council)));
        $this->assertSame('600.00', $this->balance(new Payee(Payee::USER, $campaign->owner_id)));
    }

    #[Test]
    public function jokoor_fees_are_deducted_so_the_ledger_matches_the_real_balance(): void
    {
        config([
            'zakat.payment_driver' => 'jokoor',
            'services.jokoor.base_url' => 'https://api.jokoor.test/v1',
            'services.jokoor.secret_key' => 'sk_test',
            'services.jokoor.webhook_secret' => 'whsec_x',
        ]);
        Http::fake(function (Request $r) {
            if ($r->method() === 'POST') {
                return Http::response(['data' => ['id' => 'cs_'.substr(md5($r['reference']), 0, 8), 'status' => 'pending',
                    'payment_url' => 'https://pay.jokoor.com/x', 'amount' => $r['amount'], 'currency' => 'GMD', 'reference' => $r['reference']]], 201);
            }
            $d = Donation::query()->where('payment_provider_ref', basename($r->url()))->firstOrFail();

            return Http::response(['data' => ['id' => basename($r->url()), 'status' => 'succeeded',
                'amount' => (string) $d->amount, 'currency' => 'GMD', 'reference' => $d->id, 'transaction' => ['id' => 'txn_1']]]);
        });

        $wave = $this->donate(['amount' => 1000]);                          // 1%   = 10
        $card = $this->donate(['amount' => 50, 'payment_method' => 'card']); // 6.5% = 3.25 → min D6

        foreach ([$wave, $card] as $d) {
            $this->postJson("/api/v1/donations/{$d->id}/confirm")->assertOk();
        }

        $this->assertSame('10.00', $wave->fresh()->provider_fee);
        $this->assertSame('6.00', $card->fresh()->provider_fee);
        $this->assertSame('txn_1', $wave->fresh()->payment_transaction_id);
        $this->assertSame('1034.00', $this->balance(Payee::of($this->council))); // 990 + 44
    }

    #[Test]
    public function a_repeated_confirmation_never_credits_twice(): void
    {
        $donation = $this->donate();
        $this->postJson("/api/v1/donations/{$donation->id}/confirm")->assertOk();

        $this->assertSame(1, LedgerEntry::query()->where('donation_id', $donation->id)->count());
    }

    // ---- Payout accounts ------------------------------------------------

    #[Test]
    public function a_seeker_adds_a_payout_account_that_starts_pending_and_is_masked(): void
    {
        $seeker = User::factory()->seeker()->create();
        Sanctum::actingAs($seeker);

        $this->postJson('/api/v1/payout-accounts', [
            'payee_type' => 'user', 'payee_id' => $seeker->id,
            'method' => 'wave', 'account_name' => 'Awa Jallow', 'phone' => '+2207654321',
        ])->assertCreated()
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.destination', '+220•••4321');
    }

    #[Test]
    public function nobody_can_add_an_account_for_someone_elses_beneficiary(): void
    {
        $seeker = User::factory()->seeker()->create();
        Sanctum::actingAs(User::factory()->seeker()->create());

        $this->postJson('/api/v1/payout-accounts', [
            'payee_type' => 'user', 'payee_id' => $seeker->id,
            'method' => 'wave', 'account_name' => 'Thief', 'phone' => '+2207000000',
        ])->assertForbidden();
    }

    #[Test]
    public function bank_account_numbers_are_encrypted_at_rest(): void
    {
        $account = $this->verifiedAccount(Payee::of($this->council), 'bank');

        $raw = \DB::table('payout_accounts')->where('id', $account->id)->value('account_number');
        $this->assertNotSame('0011223344', $raw);
        $this->assertSame('0011223344', $account->fresh()->account_number);
    }

    #[Test]
    public function an_admin_cannot_verify_an_account_they_added_themselves(): void
    {
        Sanctum::actingAs($this->admin);
        $id = $this->postJson('/api/v1/admin/payout-accounts', [
            'payee_type' => 'organization', 'payee_id' => $this->council->id,
            'method' => 'bank', 'account_name' => 'SIC', 'bank_name' => 'Trust Bank', 'account_number' => '123456',
        ])->assertCreated()->json('data.id');

        $this->postJson("/api/v1/admin/payout-accounts/{$id}/verify")->assertStatus(422);

        Sanctum::actingAs($this->secondAdmin);
        $this->postJson("/api/v1/admin/payout-accounts/{$id}/verify")->assertOk()->assertJsonPath('data.status', 'verified');
    }

    // ---- Payouts -------------------------------------------------------

    #[Test]
    public function a_seeker_requests_a_payout_which_reserves_the_balance(): void
    {
        $campaign = Campaign::factory()->active()->create();
        $this->donate(['recipient_type' => 'seeker', 'campaign_id' => $campaign->id]);
        $payee = new Payee(Payee::USER, $campaign->owner_id);
        $this->verifiedAccount($payee);
        Sanctum::actingAs($campaign->owner);

        $this->postJson('/api/v1/payouts', ['payee_type' => 'user', 'payee_id' => $campaign->owner_id, 'amount' => 600])
            ->assertCreated()->assertJsonPath('data.status', 'requested');

        $this->assertSame('400.00', $this->balance($payee));

        $this->getJson('/api/v1/payouts/balances')->assertOk()
            ->assertJsonPath('data.0.balance', '400.00')
            ->assertJsonPath('data.0.pending_payouts', '600.00');
    }

    #[Test]
    public function a_payout_cannot_exceed_the_balance_or_go_below_the_minimum(): void
    {
        $this->donate(['amount' => 300]);
        $payee = Payee::of($this->council);
        $this->verifiedAccount($payee);
        Sanctum::actingAs($this->admin);

        $base = ['payee_type' => 'organization', 'payee_id' => $this->council->id];
        $this->postJson('/api/v1/admin/payouts', $base + ['amount' => 500])->assertStatus(422);
        $this->postJson('/api/v1/admin/payouts', $base + ['amount' => 50])->assertStatus(422);
        $this->assertSame(0, Payout::count());
    }

    #[Test]
    public function a_payout_needs_a_verified_account(): void
    {
        $this->donate();
        Sanctum::actingAs($this->admin);

        $this->postJson('/api/v1/admin/payouts', ['payee_type' => 'organization', 'payee_id' => $this->council->id, 'amount' => 500])
            ->assertStatus(422);
    }

    #[Test]
    public function the_requester_can_never_approve_their_own_payout(): void
    {
        $this->donate();
        $this->verifiedAccount(Payee::of($this->council));
        Sanctum::actingAs($this->admin);
        $id = $this->postJson('/api/v1/admin/payouts', ['payee_type' => 'organization', 'payee_id' => $this->council->id, 'amount' => 500])
            ->json('data.id');

        $this->postJson("/api/v1/admin/payouts/{$id}/approve")->assertStatus(422);

        Sanctum::actingAs($this->secondAdmin);
        $this->postJson("/api/v1/admin/payouts/{$id}/approve")->assertOk()->assertJsonPath('data.status', 'completed'); // fake driver
    }

    #[Test]
    public function rejecting_a_payout_returns_the_money(): void
    {
        $this->donate();
        $payee = Payee::of($this->council);
        $this->verifiedAccount($payee);
        Sanctum::actingAs($this->admin);
        $id = $this->postJson('/api/v1/admin/payouts', ['payee_type' => 'organization', 'payee_id' => $this->council->id, 'amount' => 500])
            ->json('data.id');

        Sanctum::actingAs($this->secondAdmin);
        $this->postJson("/api/v1/admin/payouts/{$id}/reject", ['reason' => 'Wrong amount'])->assertOk();

        $this->assertSame('1000.00', $this->balance($payee));
    }

    #[Test]
    public function a_bank_payout_waits_for_a_manual_transfer_reference(): void
    {
        $this->donate();
        $this->verifiedAccount(Payee::of($this->council), 'bank');
        Sanctum::actingAs($this->admin);
        $id = $this->postJson('/api/v1/admin/payouts', ['payee_type' => 'organization', 'payee_id' => $this->council->id, 'amount' => 800])
            ->json('data.id');

        Sanctum::actingAs($this->secondAdmin);
        $this->postJson("/api/v1/admin/payouts/{$id}/approve")->assertOk()->assertJsonPath('data.status', 'awaiting_transfer');
        $this->postJson("/api/v1/admin/payouts/{$id}/mark-transferred", ['reference' => 'TB-778899'])
            ->assertOk()->assertJsonPath('data.status', 'completed')->assertJsonPath('data.provider_ref', 'TB-778899');
    }

    #[Test]
    public function a_jokoor_wave_payout_is_sent_and_a_failure_webhook_returns_the_money(): void
    {
        config([
            'zakat.payment_driver' => 'jokoor',
            'services.jokoor.base_url' => 'https://api.jokoor.test/v1',
            'services.jokoor.secret_key' => 'sk_test',
            'services.jokoor.webhook_secret' => 'whsec_x',
        ]);
        $payee = Payee::of($this->council);
        LedgerEntry::create(['payee_type' => $payee->type, 'payee_id' => $payee->id, 'type' => 'donation',
            'amount' => '1000.00', 'currency' => 'GMD']);
        $account = $this->verifiedAccount($payee);

        $payoutStatus = 'processing';
        Http::fake(function (Request $r) use (&$payoutStatus) {
            return match (true) {
                str_ends_with($r->url(), '/payouts/recipients') => Http::response(['data' => ['id' => 'rcp_1']], 201),
                str_ends_with($r->url(), '/payouts/recipients/send') => Http::response(['data' => ['id' => 'rp_1', 'status' => 'processing']], 201),
                str_contains($r->url(), '/payouts/recipients/payouts/rp_1') => Http::response(['data' => ['id' => 'rp_1', 'status' => $payoutStatus]]),
                default => Http::response(['error' => 'nope'], 404),
            };
        });

        Sanctum::actingAs($this->admin);
        $id = $this->postJson('/api/v1/admin/payouts', ['payee_type' => 'organization', 'payee_id' => $this->council->id, 'amount' => 700])
            ->json('data.id');
        Sanctum::actingAs($this->secondAdmin);
        $this->postJson("/api/v1/admin/payouts/{$id}/approve")->assertOk()->assertJsonPath('data.status', 'processing');

        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/send') && $r['recipient_id'] === 'rcp_1' && $r['amount'] === '700.00');
        $this->assertSame('rcp_1', $account->fresh()->provider_recipient_id);
        $this->assertSame('300.00', $this->balance($payee));

        $payoutStatus = 'failed';
        $body = json_encode(['type' => 'payout.failed', 'data' => ['object' => ['id' => 'rp_1']]]);
        $t = time();
        $this->call('POST', '/api/v1/webhooks/jokoor', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_JOKOOR_SIGNATURE' => 't='.$t.',v1='.JokoorSignature::sign($body, $t, 'whsec_x'),
        ], $body)->assertOk()->assertJsonPath('status', 'failed');

        $this->assertSame('1000.00', $this->balance($payee));
    }

    #[Test]
    public function beneficiary_payout_endpoints_require_admin_for_approval(): void
    {
        Sanctum::actingAs(User::factory()->seeker()->create());

        $this->getJson('/api/v1/admin/payouts')->assertForbidden();
        $this->getJson('/api/v1/admin/beneficiaries')->assertForbidden();
    }

    // ---- Refunds -------------------------------------------------------

    #[Test]
    public function refunding_reverses_the_ledger_and_campaign_total(): void
    {
        $campaign = Campaign::factory()->active()->create(['raised_amount' => '0.00']);
        $donation = $this->donate(['recipient_type' => 'seeker', 'campaign_id' => $campaign->id]);
        Sanctum::actingAs($this->admin);

        $this->postJson("/api/v1/admin/donations/{$donation->id}/refund", ['reason' => 'Donor error'])
            ->assertOk()->assertJsonPath('data.status', 'refunded');

        $this->assertSame('0.00', $campaign->fresh()->raised_amount);
        $this->assertSame('0.00', $this->balance(new Payee(Payee::USER, $campaign->owner_id)));
    }

    #[Test]
    public function money_already_paid_out_cannot_be_refunded(): void
    {
        $donation = $this->donate();
        $payee = Payee::of($this->council);
        $this->verifiedAccount($payee);
        Sanctum::actingAs($this->admin);
        $this->postJson('/api/v1/admin/payouts', ['payee_type' => 'organization', 'payee_id' => $this->council->id, 'amount' => 1000])
            ->assertCreated();

        $this->postJson("/api/v1/admin/donations/{$donation->id}/refund", ['reason' => 'Too late'])->assertStatus(422);

        $this->assertSame('completed', $donation->fresh()->status);
    }
}
