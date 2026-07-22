<?php

/*
|--------------------------------------------------------------------------
| Cross-Origin Resource Sharing (CORS)
|--------------------------------------------------------------------------
| Origins for the Next.js web app, web admin, and Expo/React Native client.
| Set CORS_ALLOWED_ORIGINS in .env as a comma-separated list (no trailing
| slashes). Defaults to "*" for local development only — lock this down in
| production.
*/

$origins = array_values(array_filter(array_map(
    'trim',
    explode(',', (string) env('CORS_ALLOWED_ORIGINS', '*'))
)));

return [

    'paths' => ['api/*', 'sanctum/csrf-cookie'],

    'allowed_methods' => ['*'],

    'allowed_origins' => $origins ?: ['*'],

    'allowed_origins_patterns' => [],

    'allowed_headers' => ['*'],

    'exposed_headers' => [],

    'max_age' => 0,

    // Token auth (Sanctum PATs) is stateless, so cookies are not required.
    'supports_credentials' => false,

];
