<?php

namespace App\Services\PaymentGateways;

class BankTransferGateway extends AbstractPaymentGateway
{
    public function method(): string
    {
        return 'bank_transfer';
    }
}
