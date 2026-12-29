<?php

namespace App\Services\PaymentGateways;

use App\Exceptions\PaymentGatewayException;
use App\Models\Donation;
use App\Services\PaymentGateways\Jokoor\JokoorClient;

/**
 * Jokoor Pay adapter — one aggregator for Wave, QMoney, AfriMoney, Yonna and
 * Visa/Mastercard in The Gambia.
 *
 * charge() opens a hosted checkout session and returns it as PENDING with the
 * payment_url the donor must visit. The donation only completes once verify()
 * reads the session back from Jokoor as succeeded — triggered by the signed
 * webhook or by the client polling /donations/{id}/confirm on return.
 */
class JokoorGateway implements PaymentGatewayInterface
{
    /**
     * MyZakat payment_method → Jokoor `payment_method`. Methods Jokoor can open
     * directly skip its method-picker page; anything else (e.g. yoona) lands on
     * the hosted page where the donor picks the wallet.
     */
    private const DIRECT_METHODS = [
        'wave' => 'wave',
        'qmoney' => 'qmoney',
        'afromoney' => 'afrimoney',
        'card' => 'card',
    ];

    private const SUCCEEDED = ['succeeded', 'paid', 'completed'];
    private const FAILED = ['failed', 'cancelled', 'canceled', 'expired'];

    public function __construct(private readonly JokoorClient $client)
    {
    }

    public function charge(Donation $donation): PaymentResult
    {
        $method = self::DIRECT_METHODS[$donation->payment_method] ?? null;

        // In test mode Jokoor's direct wallet links point at a mock provider
        // page that does not exist. Use Jokoor's hosted page (limited to the
        // chosen method) instead, so test payments can be completed.
        $testWallet = $method !== null && $method !== 'card'
            && str_starts_with((string) config('services.jokoor.secret_key'), 'sk_test_');

        $payload = array_filter([
            'amount' => number_format((float) $donation->amount, 2, '.', ''),
            'currency' => $donation->currency,
            'payment_method' => $testWallet ? null : $method,
            'payment_method_types' => $testWallet ? [$method] : null,
            'description' => $this->description($donation),
            // Our donation id: echoed back on the session so verify() can
            // prove a checkout belongs to this donation.
            'reference' => $donation->id,
            // One checkout per donation, even if initiate is retried.
            'idempotency_key' => 'myzakat_donation_'.$donation->id,
            'expires_in' => (int) config('services.jokoor.expires_in', 3600),
            'customer_email' => $donation->is_anonymous ? null : $donation->user?->email,
            'customer_name' => $donation->is_anonymous ? null : ($donation->user?->name ?? $donation->guest_name),
            'success_url' => $this->returnUrl('success_url', $donation),
            'failure_url' => $this->returnUrl('failure_url', $donation),
            'metadata' => [
                'donation_id' => $donation->id,
                'donation_type' => $donation->donation_type,
                'recipient_type' => $donation->recipient_type,
            ],
        ], fn ($value) => $value !== null && $value !== '');

        $session = $this->client->createCheckout($payload);

        return PaymentResult::pending(
            (string) $session['id'],
            $session['payment_url'] ?? null,
            $this->meta($session),
        );
    }

    public function verify(string $reference): PaymentResult
    {
        if ($reference === '') {
            return PaymentResult::failed(null, ['provider' => 'jokoor', 'reason' => 'missing_reference']);
        }

        $session = $this->client->getCheckout($reference);
        $status = strtolower((string) ($session['status'] ?? ''));
        $meta = $this->meta($session);

        // The checkout object can stay "pending" after the donor has paid, so
        // when it is not final, ask the payment-status endpoint as well. The
        // amount, currency and reference still come from the checkout itself.
        if (! in_array($status, [...self::SUCCEEDED, ...self::FAILED], true)) {
            try {
                $payment = $this->client->getPaymentStatus($reference);
                $paymentStatus = strtolower((string) ($payment['status'] ?? ''));

                if (in_array($paymentStatus, [...self::SUCCEEDED, ...self::FAILED], true)) {
                    $status = $paymentStatus;
                    $meta['provider_status'] = $paymentStatus;
                    $meta['fee'] ??= $payment['fee'] ?? null;
                    $meta['transaction_id'] ??= $payment['transaction_id'] ?? null;
                }
            } catch (PaymentGatewayException) {
                // Keep the checkout's own status; the next poll will retry.
            }
        }

        if (in_array($status, self::SUCCEEDED, true)) {
            return PaymentResult::completed($reference, $meta);
        }

        if (in_array($status, self::FAILED, true)) {
            return PaymentResult::failed($reference, $meta);
        }

        return PaymentResult::pending($reference, $session['payment_url'] ?? null, $meta);
    }

    public function refund(Donation $donation, string $reason): string
    {
        if (! $donation->payment_transaction_id) {
            throw new PaymentGatewayException('This payment has no Jokoor transaction id, so it cannot be refunded automatically.');
        }

        $refund = $this->client->refund($donation->payment_transaction_id, null, $reason);

        return (string) ($refund['id'] ?? '');
    }

    public function method(): string
    {
        return 'jokoor';
    }

    /**
     * Fields DonationService cross-checks against the donation (amount,
     * currency, reference) plus the transaction id for reconciliation.
     *
     * @param  array<string, mixed>  $session
     * @return array<string, mixed>
     */
    private function meta(array $session): array
    {
        $transaction = $session['transaction'] ?? null;

        return [
            'provider' => 'jokoor',
            'provider_status' => $session['status'] ?? null,
            'amount' => $session['amount'] ?? null,
            'currency' => $session['currency'] ?? null,
            'external_reference' => $session['reference'] ?? null,
            'transaction_id' => is_array($transaction) ? ($transaction['id'] ?? null) : $transaction,
            'fee' => is_array($transaction) ? ($transaction['fee'] ?? null) : null,
            'payment_method' => is_array($transaction) ? ($transaction['payment_method'] ?? null) : null,
            'livemode' => $session['livemode'] ?? null,
        ];
    }

    private function description(Donation $donation): string
    {
        return $donation->donation_type === Donation::TYPE_ZAKAT
            ? 'MyZakat — Zakat payment'
            : 'MyZakat — Sadaqah donation';
    }

    private function returnUrl(string $key, Donation $donation): ?string
    {
        $url = config("services.jokoor.{$key}");

        return $url ? str_replace('{donation}', $donation->id, (string) $url) : null;
    }
}
