<?php

namespace App\Services\PaymentGateways;

class AfroMoneyGateway extends AbstractPaymentGateway
{
    public function method(): string
    {
        return 'afromoney';
    }
}
