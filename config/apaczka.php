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

    /*
    |--------------------------------------------------------------------------
    | Retries and logging
    |--------------------------------------------------------------------------
    |
    | Connection errors, HTTP 429 and 5xx responses of read-only methods
    | (service structure, valuation, orders, waybills, dispatch codes, pickup
    | hours, points and tracking) are retried with an exponential delay
    | (attempts is the total number of tries, 1 disables retrying). Methods
    | that create or change something are never retried.
    |
    | Set a log channel to record the method, URL, status and duration of
    | every request. Bodies, headers and credentials are never logged.
    |
    */

    'retry' => [
        'attempts' => (int) env('APACZKA_RETRY_ATTEMPTS', 3),
        'sleep' => (int) env('APACZKA_RETRY_SLEEP', 200),
    ],

    'log' => [
        'channel' => env('APACZKA_LOG_CHANNEL'),
    ],

];
