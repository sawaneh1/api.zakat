<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'jokoor' => [
        'base_url' => env('JOKOOR_BASE_URL', 'https://api.jokoor.com/v1'),
        // Secret key: sk_test_... in development, sk_live_... in production.
        'secret_key' => env('JOKOOR_SECRET_KEY'),
        // whsec_... shown ONCE when the webhook endpoint is created.
        'webhook_secret' => env('JOKOOR_WEBHOOK_SECRET'),
        // Seconds a signed webhook timestamp may drift before it is rejected.
        'webhook_tolerance' => (int) env('JOKOOR_WEBHOOK_TOLERANCE', 300),
        // Where Jokoor sends the donor after paying. "{donation}" is replaced
        // with the donation id so the client can poll its status.
        'success_url' => env('JOKOOR_SUCCESS_URL'),
        'failure_url' => env('JOKOOR_FAILURE_URL'),
        // Checkout session lifetime in seconds (Jokoor allows 60–86400).
        'expires_in' => (int) env('JOKOOR_CHECKOUT_EXPIRES_IN', 3600),
        'timeout' => (int) env('JOKOOR_TIMEOUT', 30),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

];
