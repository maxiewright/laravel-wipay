<?php

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Maxiewright\LaravelWipay\Models\WipayMerchantCredential;
use Maxiewright\LaravelWipay\Models\WipayWebhookEvent;
use Maxiewright\LaravelWipay\Repositories\WipayMerchantCredentialRepository;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Schema::create('shops', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
        $table->timestamps();
    });
});

it('stores merchant api keys encrypted and resolves availability', function (): void {
    $owner = new class extends Model
    {
        protected $table = 'shops';

        protected $guarded = [];
    };
    $owner->forceFill(['name' => 'Debe Doubles Stop'])->save();

    $repository = app(WipayMerchantCredentialRepository::class);

    $credential = $repository->for($owner)->upsert([
        'environment' => 'sandbox',
        'country_code' => 'TT',
        'currency' => 'TTD',
        'account_number' => '1234567890',
        'api_key' => 'merchant-secret',
        'webhook_secret' => 'merchant-webhook',
        'fee_structure' => 'merchant_absorb',
        'origin' => 'TakeStock',
        'payment_link_url' => 'https://tt.wipayfinancial.com/to_me/debe',
        'scan_to_pay_url' => 'https://tt.wipayfinancial.com/scan2pay/debe',
        'enabled' => true,
    ]);

    $raw = DB::table('wipay_merchant_credentials')->where('id', $credential->id)->first();

    expect($raw->api_key)->not->toBe('merchant-secret')
        ->and($credential->fresh()->api_key)->toBe('merchant-secret')
        ->and($repository->availableFor($owner))->toBeTrue();
});

it('keeps one credential per owner environment and country', function (): void {
    $owner = new class extends Model
    {
        protected $table = 'shops';

        protected $guarded = [];
    };
    $owner->forceFill(['name' => 'Breezi Customer'])->save();

    $repository = app(WipayMerchantCredentialRepository::class);

    $first = $repository->for($owner)->upsert([
        'environment' => 'sandbox',
        'country_code' => 'TT',
        'currency' => 'TTD',
        'account_number' => '1234567890',
        'api_key' => 'one',
        'enabled' => false,
    ]);

    $second = $repository->for($owner)->upsert([
        'environment' => 'sandbox',
        'country_code' => 'TT',
        'currency' => 'TTD',
        'account_number' => '9999999999',
        'api_key' => 'two',
        'enabled' => true,
    ]);

    expect($second->id)->toBe($first->id)
        ->and(WipayMerchantCredential::query()->count())->toBe(1)
        ->and($second->fresh()->account_number)->toBe('9999999999');
});

it('checks availability for the configured country by default', function (): void {
    config()->set('wipay.country_code', 'TT');

    $owner = new class extends Model
    {
        protected $table = 'shops';

        protected $guarded = [];
    };
    $owner->forceFill(['name' => 'Georgetown Vendor'])->save();

    $repository = app(WipayMerchantCredentialRepository::class);

    $repository->for($owner)->upsert([
        'environment' => 'sandbox',
        'country_code' => 'GY',
        'currency' => 'GYD',
        'account_number' => '8888888888',
        'api_key' => 'merchant-secret',
        'enabled' => true,
    ]);

    expect($repository->availableFor($owner))->toBeFalse()
        ->and($repository->availableFor($owner, 'sandbox', 'GY'))->toBeTrue();
});

it('discards forged owner attributes when upserting a credential', function (): void {
    $owner = new class extends Model
    {
        protected $table = 'shops';

        protected $guarded = [];
    };
    $owner->forceFill(['name' => 'Trusted Merchant'])->save();

    $forgedOwner = new class extends Model
    {
        protected $table = 'shops';

        protected $guarded = [];
    };
    $forgedOwner->forceFill(['name' => 'Forged Merchant'])->save();

    $credential = app(WipayMerchantCredentialRepository::class)->for($owner)->upsert([
        'owner_type' => $forgedOwner->getMorphClass(),
        'owner_id' => $forgedOwner->getKey(),
        'environment' => 'sandbox',
        'country_code' => 'TT',
        'currency' => 'TTD',
        'account_number' => '1234567890',
        'api_key' => 'merchant-secret',
        'enabled' => true,
    ]);

    expect($credential->owner_type)->toBe($owner->getMorphClass())
        ->and($credential->owner_id)->toBe($owner->getKey())
        ->and(WipayMerchantCredential::query()
            ->where('owner_type', $forgedOwner->getMorphClass())
            ->where('owner_id', $forgedOwner->getKey())
            ->exists())->toBeFalse();
});

it('keeps credentials isolated between owners with matching environment and country', function (): void {
    $firstOwner = new class extends Model
    {
        protected $table = 'shops';

        protected $guarded = [];
    };
    $firstOwner->forceFill(['name' => 'First Merchant'])->save();

    $secondOwner = new class extends Model
    {
        protected $table = 'shops';

        protected $guarded = [];
    };
    $secondOwner->forceFill(['name' => 'Second Merchant'])->save();

    $repository = app(WipayMerchantCredentialRepository::class);
    $first = $repository->for($firstOwner)->upsert([
        'environment' => 'sandbox',
        'country_code' => 'TT',
        'currency' => 'TTD',
        'account_number' => '1111111111',
        'api_key' => 'first-secret',
        'enabled' => true,
    ]);
    $second = $repository->for($secondOwner)->upsert([
        'environment' => 'sandbox',
        'country_code' => 'TT',
        'currency' => 'TTD',
        'account_number' => '2222222222',
        'api_key' => 'second-secret',
        'enabled' => true,
    ]);

    expect($first->id)->not->toBe($second->id)
        ->and($repository->for($firstOwner)->enabledCredential()?->api_key)->toBe('first-secret')
        ->and($repository->for($secondOwner)->enabledCredential()?->api_key)->toBe('second-secret')
        ->and(WipayMerchantCredential::query()->count())->toBe(2);
});

it('recovers when a concurrent credential insert wins the unique constraint race', function (): void {
    $owner = new class extends Model
    {
        protected $table = 'shops';

        protected $guarded = [];
    };
    $owner->forceFill(['name' => 'Concurrent Merchant'])->save();

    $concurrentInsertCreated = false;
    WipayMerchantCredential::creating(function (WipayMerchantCredential $candidate) use (&$concurrentInsertCreated): void {
        if ($concurrentInsertCreated) {
            return;
        }

        $concurrentInsertCreated = true;
        DB::table('wipay_merchant_credentials')->insert($candidate->getAttributes());
    });

    try {
        $credential = app(WipayMerchantCredentialRepository::class)->for($owner)->upsert([
            'environment' => 'sandbox',
            'country_code' => 'TT',
            'currency' => 'TTD',
            'account_number' => '1234567890',
            'api_key' => 'merchant-secret',
            'enabled' => true,
        ]);
    } finally {
        WipayMerchantCredential::flushEventListeners();
    }

    expect($concurrentInsertCreated)->toBeTrue()
        ->and(WipayMerchantCredential::query()->count())->toBe(1)
        ->and($credential->owner_type)->toBe($owner->getMorphClass())
        ->and($credential->owner_id)->toBe($owner->getKey())
        ->and($credential->fresh()->api_key)->toBe('merchant-secret');
});

it('only mass assigns business credential attributes and hides secrets', function (): void {
    $credential = new WipayMerchantCredential;
    $credential->fill([
        'environment' => 'sandbox',
        'country_code' => 'TT',
        'currency' => 'TTD',
        'account_number' => '1234567890',
        'api_key' => 'merchant-secret',
        'webhook_secret' => 'webhook-secret',
        'payment_link_url' => 'https://example.test/payment?signature=secret',
        'scan_to_pay_url' => 'https://example.test/scan?token=secret',
        'owner_type' => 'forged-owner',
        'owner_id' => 999,
        'unexpected' => 'unexpected-value',
    ]);

    expect($credential->getAttributes())->toHaveKeys([
        'environment',
        'country_code',
        'currency',
        'account_number',
        'api_key',
        'webhook_secret',
    ])->not->toHaveKeys(['owner_type', 'owner_id', 'unexpected'])
        ->and($credential->toArray())->not->toHaveKeys([
            'api_key',
            'webhook_secret',
            'payment_link_url',
            'scan_to_pay_url',
        ]);
});

it('only mass assigns known webhook event diagnostics fields', function (): void {
    $event = new WipayWebhookEvent;
    $event->fill([
        'delivery_id' => '5a54c54f-5036-4cdc-9e77-2f6f6ab1b643',
        'event_name' => 'payment.completed',
        'occurred_at' => '2026-07-31 12:00:00',
        'transaction_id' => 'TX-001',
        'order_id' => 'ORDER-001',
        'credential_mode' => 'merchant',
        'owner_type' => 'shop',
        'owner_id' => 1,
        'redacted_payload' => ['status' => 'success'],
        'processed_at' => '2026-07-31 12:01:00',
        'payload' => ['raw' => 'must-not-be-stored'],
        'raw_body' => 'must-not-be-stored',
        'unexpected' => 'must-not-be-stored',
    ]);

    expect($event->getAttributes())->toHaveKeys([
        'delivery_id',
        'event_name',
        'occurred_at',
        'transaction_id',
        'order_id',
        'credential_mode',
        'owner_type',
        'owner_id',
        'redacted_payload',
        'processed_at',
    ])->not->toHaveKeys(['payload', 'raw_body', 'unexpected']);
});
