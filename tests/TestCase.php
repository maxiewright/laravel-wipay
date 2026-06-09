<?php

namespace Maxiewright\LaravelWipay\Tests;

use Illuminate\Database\Eloquent\Factories\Factory;
use Orchestra\Testbench\TestCase as Orchestra;
use Maxiewright\LaravelWipay\LaravelWipayServiceProvider;

class TestCase extends Orchestra
{
    protected function setUp(): void
    {
        parent::setUp();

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
        if (\Illuminate\Support\Facades\Schema::hasTable('wipay_merchant_credentials')) {
            return;
        }

        (include __DIR__.'/../database/migrations/create_wipay_merchant_credentials_table.php.stub')->up();
    }
}
