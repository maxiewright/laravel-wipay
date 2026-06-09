<?php

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Maxiewright\LaravelWipay\Data\WipayCheckout;
use Maxiewright\LaravelWipay\Exceptions\WipayUnavailableException;
use Maxiewright\LaravelWipay\Facades\LaravelWipay as Wipay;
use Maxiewright\LaravelWipay\Repositories\WipayMerchantCredentialRepository;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Schema::create('shops', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
        $table->timestamps();
    });
});

function resolverOwner(): \Illuminate\Database\Eloquent\Model
{
    $owner = new class extends \Illuminate\Database\Eloquent\Model
    {
        protected $table = 'shops';

        protected $guarded = [];
    };

    $owner->forceFill(['name' => 'Merchant'])->save();

    return $owner;
}

it('resolves platform credentials and links from config', function (): void {
    config()->set('wipay.platform.account_number', '1234567890');
    config()->set('wipay.platform.api_key', '123');
    config()->set('wipay.platform.payment_link_url', 'https://tt.wipayfinancial.com/to_me/platform');
    config()->set('wipay.platform.scan_to_pay_url', 'https://tt.wipayfinancial.com/scan2pay/platform');

    $checkout = new WipayCheckout('TS-001', '99.00', 'https://app.test/return');
    $fields = Wipay::platformCheckout($checkout)->fields();

    expect($fields['account_number'])->toBe('1234567890')
        ->and(Wipay::platformLinks()->paymentLink())->toBe('https://tt.wipayfinancial.com/to_me/platform')
        ->and(Wipay::platformLinks()->scanToPay())->toBe('https://tt.wipayfinancial.com/scan2pay/platform');
});

it('resolves merchant credentials and links from enabled owner records', function (): void {
    $owner = resolverOwner();

    app(WipayMerchantCredentialRepository::class)->for($owner)->upsert([
        'environment' => 'sandbox',
        'country_code' => 'TT',
        'currency' => 'TTD',
        'account_number' => '9999999999',
        'api_key' => 'merchant-key',
        'payment_link_url' => 'https://tt.wipayfinancial.com/to_me/merchant',
        'scan_to_pay_url' => 'https://tt.wipayfinancial.com/scan2pay/merchant',
        'enabled' => true,
    ]);

    $checkout = new WipayCheckout('MER-001', '25.00', 'https://merchant.test/return');
    $fields = Wipay::merchantCheckout($owner, $checkout)->fields();

    expect($fields['account_number'])->toBe('9999999999')
        ->and(Wipay::merchantLinks($owner)->paymentLink())->toBe('https://tt.wipayfinancial.com/to_me/merchant')
        ->and(Wipay::merchantLinks($owner)->scanToPay())->toBe('https://tt.wipayfinancial.com/scan2pay/merchant');
});

it('does not fall back to platform credentials or links for missing merchant credentials', function (): void {
    config()->set('wipay.platform.account_number', '1234567890');
    config()->set('wipay.platform.payment_link_url', 'https://tt.wipayfinancial.com/to_me/platform');
    $owner = resolverOwner();
    $checkout = new WipayCheckout('MER-002', '25.00', 'https://merchant.test/return');

    expect(fn () => Wipay::merchantCheckout($owner, $checkout)->fields())
        ->toThrow(WipayUnavailableException::class);

    expect(Wipay::merchantLinks($owner)->paymentLink())->toBeNull();
});

it('does not use another merchant country when checkout country is omitted', function (): void {
    config()->set('wipay.country_code', 'TT');
    $owner = resolverOwner();

    app(WipayMerchantCredentialRepository::class)->for($owner)->upsert([
        'environment' => 'sandbox',
        'country_code' => 'GY',
        'currency' => 'GYD',
        'account_number' => '8888888888',
        'api_key' => 'merchant-key',
        'enabled' => true,
    ]);

    $checkout = new WipayCheckout('MER-003', '25.00', 'https://merchant.test/return');

    expect(fn () => Wipay::merchantCheckout($owner, $checkout)->fields())
        ->toThrow(WipayUnavailableException::class);
});
