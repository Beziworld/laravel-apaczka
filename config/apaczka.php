<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Credentials
    |--------------------------------------------------------------------------
    |
    | App ID and App Secret of a WebAPI application created in the Apaczka
    | panel (Settings > API). The sandbox (panel-sandbox.apaczka.pl) has its
    | own applications and its own service identifiers.
    |
    */

    'app_id' => env('APACZKA_APP_ID'),

    'app_secret' => env('APACZKA_APP_SECRET'),

    'sandbox' => (bool) env('APACZKA_SANDBOX', false),

    'timeout' => (int) env('APACZKA_TIMEOUT', 30),

    /*
    |--------------------------------------------------------------------------
    | Push tracking webhook
    |--------------------------------------------------------------------------
    |
    | Route receiving signed status notifications. Set its URL as the default
    | tracking webhook of the WebAPI application, or send it with an order as
    | push_tracking_url. Every notification is verified with HMAC-SHA256.
    |
    */

    'webhook' => [
        'enabled' => (bool) env('APACZKA_WEBHOOK_ENABLED', true),
        'path' => env('APACZKA_WEBHOOK_PATH', 'apaczka/webhook'),
        'name' => 'apaczka.webhook',
        'middleware' => ['api'],
    ],

];
