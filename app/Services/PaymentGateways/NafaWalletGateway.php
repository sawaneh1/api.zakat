<?php

namespace App\Services\PaymentGateways;

class NafaWalletGateway extends AbstractPaymentGateway
{
    public function method(): string
    {
        return 'nafa_wallet';
    }
}
