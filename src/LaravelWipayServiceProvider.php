<?php

namespace Maxiewright\LaravelWipay;

use Maxiewright\LaravelWipay\Contracts\WipayWebhookOwnerResolver;
use Maxiewright\LaravelWipay\Credentials\MerchantCredentialResolver;
use Maxiewright\LaravelWipay\Credentials\PlatformCredentialResolver;
use Maxiewright\LaravelWipay\Repositories\WipayMerchantCredentialRepository;
use Maxiewright\LaravelWipay\Support\NullWipayWebhookOwnerResolver;
use Maxiewright\LaravelWipay\Support\WipayConfig;
use Maxiewright\LaravelWipay\Support\WipayWebhookVerifier;
use Spatie\LaravelPackageTools\Package;
use Spatie\LaravelPackageTools\PackageServiceProvider;

class LaravelWipayServiceProvider extends PackageServiceProvider
{
    public function configurePackage(Package $package): void
    {
        $package
            ->name('laravel-wipay')
            ->hasConfigFile()
            ->hasMigration('create_wipay_merchant_credentials_table')
            ->hasMigration('create_wipay_webhook_events_table')
            ->hasMigration('update_wipay_webhook_events_table')
            ->hasRoute('web');
    }

    public function packageRegistered(): void
    {
        $this->app->singleton(WipayConfig::class);
        $this->app->singleton(PlatformCredentialResolver::class);
        $this->app->singleton(MerchantCredentialResolver::class);
        $this->app->singleton(WipayMerchantCredentialRepository::class);
        $this->app->singleton(WipayWebhookOwnerResolver::class, NullWipayWebhookOwnerResolver::class);
        $this->app->singleton(WipayWebhookVerifier::class);
        $this->app->singleton(LaravelWipay::class);
    }
}
