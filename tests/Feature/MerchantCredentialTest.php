<?php

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Maxiewright\LaravelWipay\Models\WipayMerchantCredential;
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
    $owner = new class extends \Illuminate\Database\Eloquent\Model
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
    $owner = new class extends \Illuminate\Database\Eloquent\Model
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

    $owner = new class extends \Illuminate\Database\Eloquent\Model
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
