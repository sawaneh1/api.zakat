<?php

namespace App\Services\PaymentGateways;

class YoonaGateway extends AbstractPaymentGateway
{
    public function method(): string
    {
        return 'yoona';
    }
}
