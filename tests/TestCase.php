<?php

namespace Maxiewright\LaravelWipay\Tests;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Schema;
use Maxiewright\LaravelWipay\LaravelWipayServiceProvider;
use Orchestra\Testbench\TestCase as Orchestra;

class TestCase extends Orchestra
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->app['config']->set('wipay', require __DIR__.'/../config/wipay.php');

        Factory::guessFactoryNamesUsing(
            fn (string $modelName) => 'Maxiewright\\LaravelWipay\\Database\\Factories\\'.class_basename($modelName).'Factory'
        );
    }

    protected function getPackageProviders($app)
    {
        return [
            LaravelWipayServiceProvider::class,
        ];
    }

    public function getEnvironmentSetUp($app)
    {
        config()->set('app.key', 'base64:'.base64_encode(str_repeat('a', 32)));
        config()->set('database.default', 'testing');
        config()->set('database.connections.testing', [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
        ]);
    }

    protected function defineDatabaseMigrationsAfterDatabaseRefreshed()
    {
        if (! Schema::hasTable('wipay_merchant_credentials')) {
            (include __DIR__.'/../database/migrations/create_wipay_merchant_credentials_table.php.stub')->up();
        }

        if (! Schema::hasTable('wipay_webhook_events')) {
            (include __DIR__.'/../database/migrations/create_wipay_webhook_events_table.php.stub')->up();
        }
    }
}
