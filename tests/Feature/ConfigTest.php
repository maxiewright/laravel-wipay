<?php

use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Maxiewright\LaravelWipay\LaravelWipay;
use Maxiewright\LaravelWipay\LaravelWipayServiceProvider;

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

it('registers an existing publishable migration stub', function (): void {
    $paths = ServiceProvider::pathsToPublish(LaravelWipayServiceProvider::class, 'wipay-migrations');

    expect($paths)->not->toBeEmpty()
        ->and(array_key_first($paths))->toBeFile();
});
