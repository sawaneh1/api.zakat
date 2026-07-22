<?php

use App\Jobs\FetchGoldSilverPricesJob;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Propose a fresh (pending_review) Nisab rate from live prices once a day.
// Admin approval is still required before it goes active.
Schedule::job(new FetchGoldSilverPricesJob(config('zakat.default_currency', 'GMD')))
    ->daily()
    ->name('fetch-gold-silver-prices')
    ->withoutOverlapping();
