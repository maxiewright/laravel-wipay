<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Maxiewright\LaravelWipay\LaravelWipay;
use Maxiewright\LaravelWipay\LaravelWipayServiceProvider;

uses(RefreshDatabase::class);

it('publishes sane defaults and binds the package entrypoint', function (): void {
    expect(config('wipay.environment'))->toBe('sandbox')
        ->and(config('wipay.country_code'))->toBe('TT')
        ->and(config('wipay.currency'))->toBe('TTD')
        ->and(config('wipay.platform.account_number'))->toBeNull()
        ->and(config('wipay.platform.payment_link_url'))->toBeNull()
        ->and(config('wipay.markets.TT.request_url'))->toBe('https://tt.wipayfinancial.com/plugins/payments/request')
        ->and(app(LaravelWipay::class))->toBeInstanceOf(LaravelWipay::class);
});

it('exposes safe webhook and checkout defaults', function (): void {
    expect(config('wipay.connect_timeout'))->toBe(5)
        ->and(config('wipay.timeout'))->toBe(15)
        ->and(config('wipay.webhook.timestamp_tolerance'))->toBe(300)
        ->and(config('wipay.webhook.signature_version'))->toBe('v1')
        ->and(config('wipay.webhook.allow_api_key_fallback'))->toBeFalse();
});

it('creates delivery-id idempotency storage', function (): void {
    expect(Schema::hasColumns('wipay_webhook_events', [
        'delivery_id', 'event_name', 'occurred_at', 'redacted_payload', 'processed_at',
    ]))->toBeTrue();

    expect(Schema::hasColumn('wipay_webhook_events', 'payload'))->toBeFalse()
        ->and(Schema::hasIndex('wipay_webhook_events', 'wipay_webhook_delivery_id_unique', 'unique'))->toBeTrue();
});

it('uses delivery ID rather than transaction or order references for event storage', function (): void {
    $firstDeliveryId = (string) Str::uuid();
    $secondDeliveryId = (string) Str::uuid();

    foreach ([$firstDeliveryId, $secondDeliveryId] as $deliveryId) {
        DB::table('wipay_webhook_events')->insert([
            'delivery_id' => $deliveryId,
            'event_name' => 'payment.success',
            'occurred_at' => now(),
            'transaction_id' => 'shared-transaction',
            'order_id' => null,
            'credential_mode' => 'platform',
        ]);
    }

    DB::table('wipay_webhook_events')->insert([
        'delivery_id' => (string) Str::uuid(),
        'event_name' => 'webhook.test',
        'occurred_at' => now(),
        'transaction_id' => null,
        'order_id' => null,
        'credential_mode' => 'platform',
    ]);

    expect(DB::table('wipay_webhook_events')->where('transaction_id', 'shared-transaction')->count())->toBe(2)
        ->and(DB::table('wipay_webhook_events')->whereNull('transaction_id')->whereNull('order_id')->exists())->toBeTrue()
        ->and(fn (): bool => DB::table('wipay_webhook_events')->insert([
            'delivery_id' => $firstDeliveryId,
            'event_name' => 'payment.refund',
            'occurred_at' => now(),
            'credential_mode' => 'platform',
        ]))->toThrow(QueryException::class);
});

it('uses Laravel migration classes for webhook storage', function (): void {
    expect(include __DIR__.'/../../database/migrations/create_wipay_webhook_events_table.php.stub')
        ->toBeInstanceOf(Migration::class)
        ->and(include __DIR__.'/../../database/migrations/update_wipay_webhook_events_table.php.stub')
        ->toBeInstanceOf(Migration::class);
});

it('upgrades legacy webhook storage without transaction-based idempotency', function (): void {
    Schema::dropIfExists('wipay_webhook_events');

    Schema::create('wipay_webhook_events', function (Blueprint $table): void {
        $table->id();
        $table->string('transaction_id');
        $table->string('order_id')->nullable();
        $table->string('credential_mode');
        $table->string('owner_type')->nullable();
        $table->unsignedBigInteger('owner_id')->nullable();
        $table->text('payload')->nullable();
        $table->text('redacted_payload')->nullable();
        $table->timestamp('processed_at')->nullable();
        $table->timestamps();
        $table->unique(['transaction_id', 'credential_mode', 'owner_type', 'owner_id'], 'wipay_webhook_unique_index');
    });

    DB::table('wipay_webhook_events')->insert([
        [
            'transaction_id' => 'legacy-created-at',
            'credential_mode' => 'platform',
            'payload' => '{"unredacted":true}',
            'created_at' => '2026-01-02 03:04:05',
        ],
        [
            'transaction_id' => 'legacy-without-created-at',
            'credential_mode' => 'platform',
            'payload' => '{"unredacted":true}',
            'created_at' => null,
        ],
    ]);

    $migrationPath = __DIR__.'/../../database/migrations/update_wipay_webhook_events_table.php.stub';

    expect($migrationPath)->toBeFile();

    (include $migrationPath)->up();

    expect(Schema::hasColumns('wipay_webhook_events', [
        'delivery_id', 'event_name', 'occurred_at', 'redacted_payload', 'processed_at',
    ]))->toBeTrue()
        ->and(Schema::hasIndex('wipay_webhook_events', 'wipay_webhook_unique_index'))->toBeFalse()
        ->and(Schema::hasIndex('wipay_webhook_events', 'wipay_webhook_delivery_id_unique', 'unique'))->toBeTrue()
        ->and(Schema::hasColumn('wipay_webhook_events', 'payload'))->toBeFalse();

    $createdAtEvent = DB::table('wipay_webhook_events')->where('transaction_id', 'legacy-created-at')->first();
    $missingCreatedAtEvent = DB::table('wipay_webhook_events')->where('transaction_id', 'legacy-without-created-at')->first();

    expect($createdAtEvent->delivery_id)->not->toBeNull()
        ->and($createdAtEvent->event_name)->toBe('legacy.unknown')
        ->and($createdAtEvent->occurred_at)->toBe('2026-01-02 03:04:05')
        ->and($missingCreatedAtEvent->delivery_id)->not->toBeNull()
        ->and($missingCreatedAtEvent->event_name)->toBe('legacy.unknown')
        ->and($missingCreatedAtEvent->occurred_at)->not->toBeNull();

    DB::table('wipay_webhook_events')->insert([
        'delivery_id' => (string) Str::uuid(),
        'event_name' => 'webhook.test',
        'occurred_at' => now(),
        'transaction_id' => null,
        'order_id' => null,
        'credential_mode' => 'platform',
    ]);
});

it('does nothing when legacy webhook storage is absent', function (): void {
    Schema::dropIfExists('wipay_webhook_events');

    (include __DIR__.'/../../database/migrations/update_wipay_webhook_events_table.php.stub')->up();

    expect(Schema::hasTable('wipay_webhook_events'))->toBeFalse();
});

it('does not register the webhook route when disabled', function (): void {
    config()->set('wipay.webhook.enabled', false);

    expect(Route::getRoutes()->getByName('wipay.webhook'))->toBeNull();
});

it('publishes both webhook migration stubs', function (): void {
    $paths = ServiceProvider::pathsToPublish(LaravelWipayServiceProvider::class, 'wipay-migrations');

    expect($paths)->not->toBeEmpty()
        ->and($paths)->toHaveCount(3)
        ->and(array_keys($paths))->each->toBeFile()
        ->and(array_values($paths))->each->toContain('migrations');
});
