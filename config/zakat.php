<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Countries
    |--------------------------------------------------------------------------
    | Used when a guest does not say where they are, and what each country's
    | payment provider supports. A country that is not listed here can take cash
    | only, and its payouts are sent by hand. Jokoor works in The Gambia only.
    */
    'default_country' => env('ZAKAT_DEFAULT_COUNTRY', 'GM'),

    'countries' => [
        'GM' => [
            'payment_methods' => ['qmoney', 'wave', 'afromoney', 'yoona', 'nafa_wallet', 'card', 'bank_transfer'],
            'payout_provider' => 'jokoor',
        ],
    ],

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
    | Zakat al-Fitr
    |--------------------------------------------------------------------------
    | Weight of one sa' of staple food, per person. Scholars' figures range from
    | about 2.2 to 3 kg; set this to the amount the Council announces.
    */
    'fitr' => [
        'kg_per_person' => (string) env('ZAKAT_FITR_KG_PER_PERSON', '2.5'),
    ],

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
    | "fake"   — every gateway adapter completes immediately (local dev/tests).
    | "jokoor" — the methods in `jokoor_methods` are charged through Jokoor Pay
    |            (hosted checkout + signed webhook). Credentials live in
    |            config/services.php under "jokoor".
    | Swapping drivers never touches DonationService.
    */
    'payment_driver' => env('PAYMENT_DRIVER', 'fake'),

    /*
    | MyZakat payment_method values that Jokoor Pay processes when the driver is
    | "jokoor". Methods not listed here (bank_transfer, nafa_wallet, cash) keep
    | their own adapters.
    */
    'jokoor_methods' => ['wave', 'qmoney', 'afromoney', 'yoona', 'card'],


    /*
    |--------------------------------------------------------------------------
    | Provider fees (Jokoor Pay, Nov 2026)
    |--------------------------------------------------------------------------
    | Withheld from each payment and deducted from what beneficiaries receive,
    | so the ledger always matches the money actually in the Jokoor balance.
    | Rounded to the nearest Dalasi. Only applied to Jokoor-processed payments.
    */
    'fees' => [
        'mobile_money' => ['rate' => env('JOKOOR_FEE_MOBILE_RATE', '0.01'), 'minimum' => '0'],
        'card' => ['rate' => env('JOKOOR_FEE_CARD_RATE', '0.065'), 'minimum' => env('JOKOOR_FEE_CARD_MIN', '6')],
    ],

    /*
    |--------------------------------------------------------------------------
    | Payouts
    |--------------------------------------------------------------------------
    | Jokoor's Wave B2P minimum is D100. Every payout needs a second person to
    | approve it (the requester can never approve their own payout).
    */
    'payouts' => [
        'minimum_amount' => env('PAYOUT_MINIMUM_AMOUNT', '100.00'),
    ],

    /*
    |--------------------------------------------------------------------------
    | SMS
    |--------------------------------------------------------------------------
    | "log" writes messages to the log (dev). "jokoor" sends via Jokoor SMS,
    | which needs a LIVE secret key (sk_live_…).
    */
    'sms' => [
        'driver' => env('SMS_DRIVER', 'log'),
        'sender_id' => env('SMS_SENDER_ID'),
    ],

];
