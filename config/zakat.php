<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Default currency
    |--------------------------------------------------------------------------
    | Used when a request does not specify a currency for calculations or
    | donations. The Gambia's Dalasi (GMD) is the platform default.
    */
    'default_currency' => env('ZAKAT_DEFAULT_CURRENCY', 'GMD'),

    /*
    |--------------------------------------------------------------------------
    | Gold / silver price feed
    |--------------------------------------------------------------------------
    | Which PriceFetcher implementation the daily job uses. "fake" returns mock
    | prices so the pending_review flow can be exercised without a real API.
    | Swap to a real driver only once credentials are supplied.
    */
    'price_feed' => [
        'driver' => env('PRICE_FETCH_DRIVER', 'fake'),
        'endpoint' => env('PRICE_FETCH_ENDPOINT'),
        'api_key' => env('PRICE_FETCH_API_KEY'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Payment driver
    |--------------------------------------------------------------------------
    | "fake" makes every gateway adapter complete immediately. Real per-provider
    | credentials replace this later without touching DonationService.
    */
    'payment_driver' => env('PAYMENT_DRIVER', 'fake'),

];
