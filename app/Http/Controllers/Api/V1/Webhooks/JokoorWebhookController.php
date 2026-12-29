<?php

namespace App\Http\Controllers\Api\V1\Webhooks;

use App\Http\Controllers\Controller;
use App\Models\Donation;
use App\Models\Payout;
use App\Services\Payouts\PayoutService;
use App\Services\DonationService;
use App\Services\PaymentGateways\Jokoor\JokoorSignature;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Receives Jokoor Pay webhooks (payment.succeeded / payment.failed /
 * payment.canceled).
 *
 * The body is only a trigger: after checking the signature we look the
 * donation up by checkout id and let DonationService re-read the session from
 * Jokoor's API, so the final status always comes from Jokoor itself, never
 * from the webhook payload.
 */
class JokoorWebhookController extends Controller
{
    private const PAYMENT_EVENTS = ['payment.succeeded', 'payment.failed', 'payment.canceled', 'payment.cancelled'];
    private const PAYOUT_EVENTS = ['payout.completed', 'payout.failed'];

    public function __construct(
        private readonly DonationService $donations,
        private readonly PayoutService $payouts,
    ) {
    }

    public function __invoke(Request $request): JsonResponse
    {
        $secret = (string) config('services.jokoor.webhook_secret');

        if ($secret === '') {
            Log::error('Jokoor webhook received but JOKOOR_WEBHOOK_SECRET is not set');

            return response()->json(['message' => 'Webhook not configured.'], 503);
        }

        // Jokoor sends the same value in both headers.
        $header = $request->header('Jokoor-Signature') ?? $request->header('X-Jokoor-Signature');

        if (! JokoorSignature::verify(
            $request->getContent(),
            $header,
            $secret,
            (int) config('services.jokoor.webhook_tolerance', 300),
        )) {
            Log::warning('Jokoor webhook rejected: invalid signature');

            return response()->json(['message' => 'Invalid signature.'], 401);
        }

        $type = (string) $request->input('type');

        if (in_array($type, self::PAYOUT_EVENTS, true)) {
            return $this->handlePayout($request);
        }

        if (! in_array($type, self::PAYMENT_EVENTS, true)) {
            return $this->ignored('event type');
        }

        // Two payload shapes exist: the checkout fields directly on data.object,
        // or nested one level deeper under data.object.data.
        $object = (array) $request->input('data.object', []);
        if (isset($object['data']) && is_array($object['data']) && isset($object['data']['object_id'])) {
            $object = $object['data'];
        }

        $objectType = (string) ($object['object_type'] ?? '');
        if ($objectType !== '' && $objectType !== 'checkout') {
            return $this->ignored('object type');
        }

        $checkoutId = (string) ($object['object_id'] ?? $object['checkout_id'] ?? '');
        if ($checkoutId === '') {
            return $this->ignored('missing checkout id');
        }

        $donation = Donation::query()->where('payment_provider_ref', $checkoutId)->first();
        if (! $donation) {
            Log::warning('Jokoor webhook for unknown checkout', ['checkout_id' => $checkoutId]);

            return $this->ignored('unknown checkout');
        }

        $donation = $this->donations->confirm($donation);

        return response()->json(['received' => true, 'status' => $donation->status]);
    }

    /** Like payments, the status is re-read from Jokoor, never taken from the body. */
    private function handlePayout(Request $request): JsonResponse
    {
        $object = (array) $request->input('data.object', []);
        if (isset($object['data']) && is_array($object['data'])) {
            $object = $object['data'] + $object;
        }

        $payoutId = (string) ($object['object_id'] ?? $object['payout_id'] ?? $object['id'] ?? '');
        $payout = $payoutId !== '' ? Payout::query()->where('provider_ref', $payoutId)->first() : null;

        if (! $payout) {
            Log::warning('Jokoor payout webhook for unknown payout', ['payout_id' => $payoutId]);

            return $this->ignored('unknown payout');
        }

        $payout = $this->payouts->refresh($payout);

        return response()->json(['received' => true, 'status' => $payout->status]);
    }

    /** Acknowledge with 200 so Jokoor does not keep retrying events we skip. */
    private function ignored(string $reason): JsonResponse
    {
        return response()->json(['received' => true, 'ignored' => $reason]);
    }
}
