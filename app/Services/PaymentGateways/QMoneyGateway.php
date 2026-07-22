<?php

namespace App\Services\PaymentGateways;

class QMoneyGateway extends AbstractPaymentGateway
{
    public function method(): string
    {
        return 'qmoney';
    }
}
