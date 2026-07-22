<?php

namespace App\Services\PriceFeeds;

/**
 * STUB price feed. Returns fixed mock prices so the auto-fetch -> pending_review
 * -> admin approval flow can be exercised without a real market data provider.
 * Replace with a real implementation once an API is chosen.
 */
class FakePriceFetcher implements PriceFetcherInterface
{
    /** Mock per-currency prices (per gram). */
    private const PRICES = [
        'GMD' => ['gold' => '4200.0000', 'silver' => '52.0000'],
        'USD' => ['gold' => '62.0000', 'silver' => '0.8000'],
    ];

    public function fetch(string $currency): array
    {
        $prices = self::PRICES[$currency] ?? self::PRICES['GMD'];

        return [
            'gold_price_per_gram' => $prices['gold'],
            'silver_price_per_gram' => $prices['silver'],
        ];
    }
}
