<?php

namespace App\Jobs;

use App\Models\NisabRate;
use App\Services\NisabService;
use App\Services\PriceFeeds\PriceFetcherInterface;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Scheduled (daily) job that fetches live gold/silver prices and creates a
 * nisab_rates row with status = pending_review, source = auto_fetched.
 *
 * It NEVER auto-activates. Only an admin approving the row in the admin panel
 * makes it active. Grams and zakat rate are inherited from the current active
 * row so admin edits to those persist across auto-fetches.
 */
class FetchGoldSilverPricesJob implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly string $currency = 'GMD',
        public readonly string $countryCode = 'GM',
    )
    {
    }

    public function handle(PriceFetcherInterface $fetcher, NisabService $nisab): void
    {
        $prices = $fetcher->fetch($this->currency);
        $active = $nisab->activeRate($this->currency, $this->countryCode);

        $nisab->proposeAutoFetched([
            'currency' => $this->currency,
            'country_code' => $this->countryCode,
            'gold_price_per_gram' => $prices['gold_price_per_gram'],
            'silver_price_per_gram' => $prices['silver_price_per_gram'],
            'nisab_gold_grams' => $active?->nisab_gold_grams ?? NisabService::DEFAULT_GOLD_GRAMS,
            'nisab_silver_grams' => $active?->nisab_silver_grams ?? NisabService::DEFAULT_SILVER_GRAMS,
            'zakat_rate_percent' => $active?->zakat_rate_percent ?? NisabService::DEFAULT_ZAKAT_RATE,
        ]);
    }
}
