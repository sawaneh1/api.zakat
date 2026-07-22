<?php

namespace App\Services\PaymentGateways;

class WaveGateway extends AbstractPaymentGateway
{
    public function method(): string
    {
        return 'wave';
    }
}
