<?php

use Illuminate\Support\Facades\Route;
use Maxiewright\LaravelWipay\Http\Controllers\WipayWebhookController;

if (config('wipay.webhook.enabled')) {
    Route::post(config('wipay.webhook.path', 'wipay/webhook'), WipayWebhookController::class)
        ->middleware('throttle:'.config('wipay.webhook.throttle', '60,1'))
        ->name('wipay.webhook');
}
