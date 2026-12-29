<?php

namespace App\Services\Payouts;

use App\Models\Donation;
use App\Services\PaymentGateways\PaymentResult;

/**
 * Works out the provider fee withheld from a completed payment. Prefers the
 * fee Jokoor reports; otherwise applies the published rates. Non-Jokoor
 * payments (fake driver, cash) carry no fee.
 */
class FeeCalculator
{
    public function for(Donation $donation, PaymentResult $result): string
    {
        if (($result->meta['provider'] ?? null) !== 'jokoor') {
            return '0.00';
        }

        if (isset($result->meta['fee']) && is_numeric($result->meta['fee'])) {
            return bcadd((string) $result->meta['fee'], '0', 2);
        }

        $kind = $donation->payment_method === 'card' ? 'card' : 'mobile_money';
        $rate = (string) config("zakat.fees.{$kind}.rate", '0');
        $minimum = (string) config("zakat.fees.{$kind}.minimum", '0');

        // Round to the nearest Dalasi (half up).
        $fee = bcadd(bcmul((string) $donation->amount, $rate, 4), '0.5', 0);

        if (bccomp($fee, $minimum, 2) < 0) {
            $fee = $minimum;
        }

        // Never more than the payment itself.
        if (bccomp($fee, (string) $donation->amount, 2) > 0) {
            $fee = (string) $donation->amount;
        }

        return bcadd($fee, '0', 2);
    }
}
