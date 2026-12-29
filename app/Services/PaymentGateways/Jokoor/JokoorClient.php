<?php

namespace App\Services\PaymentGateways\Jokoor;

use App\Exceptions\PaymentGatewayException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Thin HTTP wrapper around the Jokoor Pay REST API (https://docs.jokoor.com).
 * Only the calls MyZakat needs: checkouts, refunds, Wave B2P payouts, SMS.
 *
 * Every response is wrapped as {"data": {...}}; errors as {"error": "..."}.
 */
class JokoorClient
{
    /**
     * POST /checkouts — returns the checkout session (id, status, payment_url…).
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function createCheckout(array $payload): array
    {
        return $this->send('post', '/checkouts', $payload);
    }

    /**
     * GET /checkouts/{id} — the session's current status is the source of truth.
     *
     * @return array<string, mixed>
     */
    public function getCheckout(string $checkoutId): array
    {
        return $this->send('get', '/checkouts/'.rawurlencode($checkoutId));
    }

    /**
     * GET /pay/status/{session_id} — the payment session's live status. The
     * checkout object can lag behind it (still "pending" after the donor paid).
     *
     * @return array<string, mixed>
     */
    public function getPaymentStatus(string $sessionId): array
    {
        return $this->send('get', '/pay/status/'.rawurlencode($sessionId));
    }

    /**
     * POST /payouts/recipients — register a Wave/AfriMoney payout recipient.
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function createRecipient(array $payload): array
    {
        return $this->send('post', '/payouts/recipients', $payload);
    }

    /**
     * POST /payouts/recipients/send — Wave B2P transfer (minimum D100).
     *
     * @return array<string, mixed>
     */
    public function sendPayout(string $recipientId, string $amount, string $currency, ?string $notes = null): array
    {
        return $this->send('post', '/payouts/recipients/send', array_filter([
            'recipient_id' => $recipientId,
            'amount' => $amount,
            'currency' => $currency,
            'notes' => $notes,
        ], fn ($v) => $v !== null));
    }

    /** @return array<string, mixed> */
    public function getPayout(string $payoutId): array
    {
        return $this->send('get', '/payouts/recipients/payouts/'.rawurlencode($payoutId));
    }

    /**
     * POST /pay/transactions/{id}/refund — full refund when amount is null.
     *
     * @return array<string, mixed>
     */
    public function refund(string $transactionId, ?string $amount = null, ?string $reason = null): array
    {
        return $this->send('post', '/pay/transactions/'.rawurlencode($transactionId).'/refund', array_filter([
            'amount' => $amount,
            'reason' => $reason,
        ], fn ($v) => $v !== null));
    }

    /**
     * POST /sms — requires a LIVE secret key.
     *
     * @return array<string, mixed>
     */
    public function sendSms(string $phone, string $message, ?string $senderId = null): array
    {
        return $this->send('post', '/sms', array_filter([
            'recipient_phone' => $phone,
            'message_body' => $message,
            'sender_id' => $senderId,
        ], fn ($v) => $v !== null));
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function send(string $method, string $path, array $payload = []): array
    {
        try {
            /** @var Response $response */
            $response = $this->http()->{$method}($path, $payload);
        } catch (ConnectionException $e) {
            Log::warning('Jokoor API unreachable', ['path' => $path, 'error' => $e->getMessage()]);

            throw new PaymentGatewayException('The payment provider is unreachable. Please try again.');
        }

        if ($response->failed()) {
            // Log the provider's message, never the request (it holds donor details).
            Log::warning('Jokoor API error', [
                'path' => $path,
                'status' => $response->status(),
                'error' => $response->json('error'),
            ]);

            throw new PaymentGatewayException('The payment provider rejected the request.');
        }

        $data = $response->json('data');

        if (! is_array($data)) {
            throw new PaymentGatewayException('Unexpected response from the payment provider.');
        }

        return $data;
    }

    private function http(): PendingRequest
    {
        $key = (string) config('services.jokoor.secret_key');

        if ($key === '') {
            throw new PaymentGatewayException('Jokoor Pay is not configured (JOKOOR_SECRET_KEY is empty).');
        }

        return Http::baseUrl(rtrim((string) config('services.jokoor.base_url'), '/'))
            ->withToken($key)
            ->acceptJson()
            ->asJson()
            ->timeout((int) config('services.jokoor.timeout', 30));
    }
}
