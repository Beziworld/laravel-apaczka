<?php

declare(strict_types=1);

use Beziworld\Apaczka\Http\Controllers\WebhookController;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Route;

$middleware = Config::get('apaczka.webhook.middleware', []);

Route::post((string) Config::get('apaczka.webhook.path', 'apaczka/webhook'), WebhookController::class)
    ->middleware(is_array($middleware) ? $middleware : [])
    ->name((string) Config::get('apaczka.webhook.name', 'apaczka.webhook'));
