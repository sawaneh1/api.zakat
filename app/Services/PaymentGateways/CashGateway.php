<?php

namespace App\Services\PaymentGateways;

use App\Models\Donation;

/**
 * "Gateway" for cash received in person. There is no external provider to call —
 * a staff member records money already handed over, so charge()/verify() simply
 * mark the donation completed. This keeps DonationService uniform across methods.
 */
class CashGateway extends AbstractPaymentGateway
{
    public function method(): string
    {
        return 'cash';
    }

    public function charge(Donation $donation): PaymentResult
    {
        return PaymentResult::completed('CASH-'.strtoupper(substr($donation->id, 0, 8)), ['method' => 'cash']);
    }

    /** Cash is handed back in person; we only record that it happened. */
    public function refund(Donation $donation, string $reason): string
    {
        return 'CASH-REFUND-'.strtoupper(substr($donation->id, 0, 8));
    }

    public function verify(string $reference): PaymentResult
    {
        return PaymentResult::completed($reference, ['method' => 'cash']);
    }
}
