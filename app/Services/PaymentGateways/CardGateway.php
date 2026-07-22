<?php

namespace App\Services\PaymentGateways;

class CardGateway extends AbstractPaymentGateway
{
    public function method(): string
    {
        return 'card';
    }
}
