<?php

namespace App\Services\PriceFeeds;

/**
 * Contract for a gold/silver price feed. Swapping in a real provider is a matter
 * of adding an implementation and binding it — the job never changes.
 */
interface PriceFetcherInterface
{
    /**
     * @return array{gold_price_per_gram: string, silver_price_per_gram: string}
     */
    public function fetch(string $currency): array;
}
