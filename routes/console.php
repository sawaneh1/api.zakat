<?php

use App\Models\Country;
use App\Jobs\FetchGoldSilverPricesJob;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Propose a fresh (pending_review) Nisab rate from live prices once a day.
// Admin approval is still required before it goes active.
Schedule::call(fn () => Country::query()->whereNot('status', Country::STATUS_PAUSED)->get()
    ->each(fn (Country $country) => FetchGoldSilverPricesJob::dispatch($country->currency, $country->code)))
    ->name('fetch-gold-silver-prices')
    ->daily()
    ->withoutOverlapping();

// Run after an update that changes what the app says (resources/voice/phrases.json).
Artisan::command('voice:sync', function (App\Services\VoiceService $voice) {
    $this->info($voice->sync().' sentences are ready to record.');
})->purpose('Bring the sentences to record up to date with the app');
