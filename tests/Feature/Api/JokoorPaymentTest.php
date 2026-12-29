<?php

namespace Tests\Feature\Api;

use App\Models\Campaign;
use App\Models\Donation;
use App\Services\PaymentGateways\Jokoor\JokoorSignature;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class JokoorPaymentTest extends TestCase
{
    use RefreshDatabase;

    private const API = 'https://api.jokoor.test/v1';
    private const SECRET = 'whsec_test_secret';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'zakat.payment_driver' => 'jokoor',
            'services.jokoor.base_url' => self::API,
            'services.jokoor.secret_key' => 'sk_live_key',
            'services.jokoor.webhook_secret' => self::SECRET,
            'services.jokoor.success_url' => 'https://myzakat.test/donate/return/{donation}',
            'services.jokoor.failure_url' => 'https://myzakat.test/donate/return/{donation}',
        ]);
    }

    /** Fake POST /checkouts and GET /checkouts/{id} with the given session status. */
    private function fakeJokoor(string $status = 'pending', ?string $amount = null, ?string $reference = null): void
    {
        Http::fake(function (Request $request) use ($status, $amount, $reference) {
            $body = $request->data();

            if ($request->method() === 'POST' && str_ends_with($request->url(), '/checkouts')) {
                return Http::response(['data' => [
                    'id' => 'cs_test_123',
                    'status' => 'pending',
                    'amount' => $body['amount'],
                    'currency' => $body['currency'],
                    'reference' => $body['reference'],
                    'payment_url' => 'https://pay.jokoor.com/checkout/cs_test_123',
                ]], 201);
            }

            if ($request->method() === 'GET' && str_contains($request->url(), '/checkouts/cs_test_123')) {
                $donation = Donation::query()->where('payment_provider_ref', 'cs_test_123')->first();

                return Http::response(['data' => [
                    'id' => 'cs_test_123',
                    'status' => $status,
                    'amount' => $amount ?? (string) $donation?->amount,
                    'currency' => 'GMD',
                    'reference' => $reference ?? $donation?->id,
                    'transaction' => ['id' => 'txn_abc'],
                ]]);
            }

            return Http::response(['error' => 'not found'], 404);
        });
    }

    private function initiate(array $overrides = []): \Illuminate\Testing\TestResponse
    {
        return $this->postJson('/api/v1/donations/initiate', array_merge([
            'donation_type' => 'sadaqah',
            'recipient_type' => 'general_fund',
            'amount' => 1000,
            'payment_method' => 'wave',
        ], $overrides));
    }

    private function webhook(array $event, ?string $signature = null): \Illuminate\Testing\TestResponse
    {
        $body = json_encode($event);
        $t = time();
        $signature ??= 't='.$t.',v1='.JokoorSignature::sign($body, $t, self::SECRET);

        return $this->call('POST', '/api/v1/webhooks/jokoor', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_JOKOOR_SIGNATURE' => $signature,
        ], $body);
    }

    private function succeededEvent(string $checkoutId = 'cs_test_123'): array
    {
        return [
            'id' => 'evt_1',
            'type' => 'payment.succeeded',
            'data' => ['object' => ['object_type' => 'checkout', 'object_id' => $checkoutId, 'status' => 'succeeded']],
        ];
    }

    #[Test]
    public function initiating_creates_a_pending_donation_with_a_jokoor_checkout_url(): void
    {
        $this->fakeJokoor();

        $response = $this->initiate()
            ->assertOk()
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.payment_url', 'https://pay.jokoor.com/checkout/cs_test_123');

        $id = $response->json('data.id');
        $this->assertDatabaseHas('donations', ['id' => $id, 'payment_provider_ref' => 'cs_test_123']);

        Http::assertSent(fn (Request $r) => $r->method() === 'POST'
            && $r->hasHeader('Authorization', 'Bearer sk_live_key')
            && $r['amount'] === '1000.00'
            && $r['currency'] === 'GMD'
            && $r['payment_method'] === 'wave'
            && $r['reference'] === $id
            && $r['idempotency_key'] === 'myzakat_donation_'.$id
            && $r['success_url'] === "https://myzakat.test/donate/return/{$id}");
    }

    #[Test]
    public function afromoney_is_sent_to_jokoor_as_afrimoney(): void
    {
        $this->fakeJokoor();

        $this->initiate(['payment_method' => 'afromoney'])->assertOk();

        Http::assertSent(fn (Request $r) => $r->method() === 'POST' && $r['payment_method'] === 'afrimoney');
    }

    #[Test]
    public function test_keys_use_the_hosted_page_for_wallets(): void
    {
        config(['services.jokoor.secret_key' => 'sk_test_key']);
        $this->fakeJokoor();

        $this->initiate()->assertOk();

        Http::assertSent(fn (Request $r) => $r->method() === 'POST'
            && ! isset($r['payment_method'])
            && $r['payment_method_types'] === ['wave']);
    }

    #[Test]
    public function a_paid_session_completes_even_while_the_checkout_object_still_says_pending(): void
    {
        // Jokoor's checkout lags; its payment-status endpoint already says succeeded.
        Http::fake(function (Request $r) {
            if (str_contains($r->url(), '/pay/status/cs_test_123')) {
                return Http::response(['data' => ['status' => 'succeeded', 'fee' => '10.00', 'transaction_id' => 'txn_late']]);
            }

            $donation = Donation::query()->latest()->first();

            return Http::response(['data' => ['id' => 'cs_test_123', 'status' => 'pending',
                'payment_url' => 'https://pay.jokoor.com/checkout/cs_test_123',
                'amount' => '1000.00', 'currency' => 'GMD', 'reference' => $donation?->id]], $r->method() === 'POST' ? 201 : 200);
        });
        $id = $this->initiate()->json('data.id');

        $this->postJson("/api/v1/donations/{$id}/confirm")->assertOk()->assertJsonPath('data.status', 'completed');
        $this->assertSame('10.00', Donation::find($id)->provider_fee);
    }

    #[Test]
    public function a_signed_success_webhook_completes_the_donation_and_raises_the_campaign_once(): void
    {
        $this->fakeJokoor('succeeded');
        $campaign = Campaign::factory()->active()->create(['raised_amount' => '0.00']);

        $id = $this->initiate([
            'recipient_type' => 'seeker',
            'campaign_id' => $campaign->id,
        ])->json('data.id');

        $this->assertSame('0.00', $campaign->fresh()->raised_amount, 'nothing counted before payment');

        $this->webhook($this->succeededEvent())->assertOk()->assertJsonPath('status', 'completed');
        $this->webhook($this->succeededEvent())->assertOk(); // Jokoor retries

        $this->assertSame('completed', Donation::find($id)->status);
        $this->assertSame('1000.00', $campaign->fresh()->raised_amount);
    }

    #[Test]
    public function a_webhook_with_a_bad_signature_is_rejected_and_changes_nothing(): void
    {
        $this->fakeJokoor('succeeded');
        $id = $this->initiate()->json('data.id');

        $this->webhook($this->succeededEvent(), 't='.time().',v1=forged')->assertStatus(401);

        $this->assertSame('pending', Donation::find($id)->status);
    }

    #[Test]
    public function the_webhook_fails_closed_when_no_secret_is_configured(): void
    {
        config(['services.jokoor.webhook_secret' => null]);

        $this->webhook($this->succeededEvent(), 't=1,v1=x')->assertStatus(503);
    }

    #[Test]
    public function webhook_status_is_reread_from_jokoor_not_trusted_from_the_payload(): void
    {
        // Payload claims success, but Jokoor's API says the session is still pending.
        $this->fakeJokoor('pending');
        $id = $this->initiate()->json('data.id');

        $this->webhook($this->succeededEvent())->assertOk();

        $this->assertSame('pending', Donation::find($id)->status);
    }

    #[Test]
    public function a_paid_amount_that_differs_from_the_donation_fails_it(): void
    {
        $this->fakeJokoor('succeeded', amount: '10.00');
        $id = $this->initiate()->json('data.id');

        $this->webhook($this->succeededEvent())->assertOk();

        $this->assertSame('failed', Donation::find($id)->status);
    }

    #[Test]
    public function a_late_failed_event_never_undoes_a_completed_donation(): void
    {
        $this->fakeJokoor('succeeded');
        $id = $this->initiate()->json('data.id');
        $this->webhook($this->succeededEvent())->assertOk();

        $this->fakeJokoor('failed');
        $this->webhook(['type' => 'payment.failed'] + $this->succeededEvent())->assertOk();

        $this->assertSame('completed', Donation::find($id)->status);
    }

    #[Test]
    public function confirm_polling_ignores_a_client_supplied_reference(): void
    {
        $this->fakeJokoor('pending');
        $id = $this->initiate()->json('data.id');

        $this->postJson("/api/v1/donations/{$id}/confirm", ['reference' => 'cs_someone_elses_paid_checkout'])
            ->assertOk()
            ->assertJsonPath('data.status', 'pending');

        Http::assertNotSent(fn (Request $r) => str_contains($r->url(), 'cs_someone_elses_paid_checkout'));
    }

    #[Test]
    public function a_jokoor_outage_returns_502_and_leaves_the_donation_pending(): void
    {
        Http::fake(['*' => Http::response(['error' => 'boom'], 500)]);

        $this->initiate()->assertStatus(502);

        $this->assertSame('pending', Donation::query()->latest()->first()->status);
    }

    #[Test]
    public function stub_only_methods_are_refused_in_live_mode_instead_of_auto_completing(): void
    {
        Http::fake();

        foreach (['bank_transfer', 'nafa_wallet'] as $method) {
            $this->initiate(['payment_method' => $method])->assertStatus(422);
        }

        Http::assertNothingSent();
        $this->assertDatabaseCount('donations', 0);
    }
}
