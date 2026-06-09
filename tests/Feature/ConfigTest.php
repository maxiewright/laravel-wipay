<?php

use Illuminate\Support\Facades\Route;
use Maxiewright\LaravelWipay\LaravelWipay;

it('publishes sane defaults and binds the package entrypoint', function (): void {
    expect(config('wipay.environment'))->toBe('sandbox')
        ->and(config('wipay.country_code'))->toBe('TT')
        ->and(config('wipay.currency'))->toBe('TTD')
        ->and(config('wipay.platform.account_number'))->toBeNull()
        ->and(config('wipay.platform.payment_link_url'))->toBeNull()
        ->and(config('wipay.markets.TT.request_url'))->toBe('https://tt.wipayfinancial.com/plugins/payments/request')
        ->and(app(LaravelWipay::class))->toBeInstanceOf(LaravelWipay::class);
});

it('does not register the webhook route when disabled', function (): void {
    config()->set('wipay.webhook.enabled', false);

    expect(Route::getRoutes()->getByName('wipay.webhook'))->toBeNull();
});
