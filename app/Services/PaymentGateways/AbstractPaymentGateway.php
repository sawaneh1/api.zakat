<?php

namespace App\Services\PaymentGateways;

use App\Models\Donation;
use Illuminate\Support\Str;

/**
 * Shared fake implementation for all providers.
 *
 * STUB ONLY: while PAYMENT_DRIVER=fake, charge()/verify() immediately report the
 * donation as completed with a fake reference so the whole donation flow can be
 * exercised end-to-end without real gateway credentials. To go live, override
 * charge()/verify() in the concrete adapter with real API calls — DonationService
 * never changes because it only depends on PaymentGatewayInterface.
 */
abstract class AbstractPaymentGateway implements PaymentGatewayInterface
{
    public function charge(Donation $donation): PaymentResult
    {
        return PaymentResult::completed(
            $this->fakeReference(),
            ['fake' => true, 'provider' => $this->method()],
        );
    }

    public function verify(string $reference): PaymentResult
    {
        return PaymentResult::completed(
            $reference,
            ['fake' => true, 'provider' => $this->method()],
        );
    }

    protected function fakeReference(): string
    {
        return 'FAKE-'.strtoupper($this->method()).'-'.Str::upper(Str::random(16));
    }
}
