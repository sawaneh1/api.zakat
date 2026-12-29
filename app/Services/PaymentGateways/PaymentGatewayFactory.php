<?php

namespace App\Services\PaymentGateways;

use App\Exceptions\InvalidDonationException;

/**
 * Resolves a payment_method value to its gateway adapter. This is the ONLY place
 * that knows the provider->class mapping, so DonationService stays agnostic.
 */
class PaymentGatewayFactory
{
    /** @var array<string, class-string<PaymentGatewayInterface>> */
    private const GATEWAYS = [
        'qmoney' => QMoneyGateway::class,
        'wave' => WaveGateway::class,
        'afromoney' => AfroMoneyGateway::class,
        'yoona' => YoonaGateway::class,
        'nafa_wallet' => NafaWalletGateway::class,
        'card' => CardGateway::class,
        'bank_transfer' => BankTransferGateway::class,
        'cash' => CashGateway::class,
    ];

    public function for(string $method): PaymentGatewayInterface
    {
        $class = self::GATEWAYS[$method] ?? throw new InvalidDonationException(
            "Unsupported payment method [{$method}]."
        );

        // With the jokoor driver, every method Jokoor Pay supports goes through
        // the one aggregator adapter instead of its per-provider stub.
        if (
            config('zakat.payment_driver') === 'jokoor'
            && in_array($method, (array) config('zakat.jokoor_methods', []), true)
        ) {
            $class = JokoorGateway::class;
        }

        return app($class);
    }
}
