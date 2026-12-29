<?php

namespace App\Services\Payouts;

use App\Models\Payout;
use App\Models\PayoutAccount;
use App\Services\PaymentGateways\Jokoor\JokoorClient;
use Illuminate\Support\Str;

/**
 * Moves the money for an approved payout and reports the resulting status:
 *
 *   bank account            → awaiting_transfer (staff transfer it manually)
 *   wallet + driver jokoor  → processing (Jokoor Wave/AfriMoney B2P)
 *   wallet + driver fake    → completed immediately (dev/tests)
 */
class PayoutDispatcher
{
    public function __construct(private readonly JokoorClient $jokoor)
    {
    }

    /** @return array{status: string, provider: string, provider_ref: ?string} */
    public function dispatch(Payout $payout): array
    {
        $account = $payout->account;

        // Jokoor only pays out in The Gambia; elsewhere an admin sends the money.
        if ($account->method === PayoutAccount::METHOD_BANK || $payout->country->payoutProvider() !== 'jokoor') {
            return ['status' => Payout::STATUS_AWAITING_TRANSFER, 'provider' => 'manual', 'provider_ref' => null];
        }

        if (config('zakat.payment_driver') !== 'jokoor') {
            return ['status' => Payout::STATUS_COMPLETED, 'provider' => 'fake', 'provider_ref' => 'FAKE-PAYOUT-'.Str::upper(Str::random(12))];
        }

        $recipientId = $this->ensureRecipient($account);
        $result = $this->jokoor->sendPayout(
            $recipientId,
            number_format((float) $payout->amount, 2, '.', ''),
            $payout->currency,
            'MyZakat payout '.$payout->id,
        );

        return [
            'status' => $this->mapStatus((string) ($result['status'] ?? 'processing')),
            'provider' => 'jokoor',
            'provider_ref' => isset($result['id']) ? (string) $result['id'] : null,
        ];
    }

    /** Re-read a Jokoor payout's status (webhook / manual refresh). */
    public function status(Payout $payout): string
    {
        $result = $this->jokoor->getPayout((string) $payout->provider_ref);

        return $this->mapStatus((string) ($result['status'] ?? ''));
    }

    public function mapStatus(string $status): string
    {
        return match (strtolower($status)) {
            'completed', 'succeeded', 'paid' => Payout::STATUS_COMPLETED,
            'failed', 'cancelled', 'canceled', 'reversed' => Payout::STATUS_FAILED,
            default => Payout::STATUS_PROCESSING, // pending / verified / processing
        };
    }

    private function ensureRecipient(PayoutAccount $account): string
    {
        if ($account->provider_recipient_id) {
            return $account->provider_recipient_id;
        }

        $recipient = $this->jokoor->createRecipient([
            'name' => $account->account_name,
            'payout_phone' => $account->phone,
            'payout_method' => $account->method,
            'recipient_type' => 'other',
            'internal_reference' => $account->payee_type.':'.$account->payee_id,
            'metadata' => ['payout_account_id' => $account->id],
        ]);

        $account->update(['provider_recipient_id' => (string) $recipient['id']]);

        return (string) $recipient['id'];
    }
}
