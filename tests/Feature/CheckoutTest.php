<?php

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Maxiewright\LaravelWipay\Data\WipayCheckout;
use Maxiewright\LaravelWipay\Exceptions\WipayCheckoutFailedException;
use Maxiewright\LaravelWipay\Exceptions\WipayUnavailableException;
use Maxiewright\LaravelWipay\Facades\LaravelWipay as Wipay;
use Maxiewright\LaravelWipay\Repositories\WipayMerchantCredentialRepository;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    config()->set('wipay.platform.account_number', '1234567890');
    config()->set('wipay.platform.api_key', '123');

    Schema::create('shops', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
        $table->timestamps();
    });
});

function checkoutOwner(): Model
{
    $owner = new class extends Model
    {
        protected $table = 'shops';

        protected $guarded = [];
    };

    $owner->forceFill(['name' => 'Merchant'])->save();

    return $owner;
}

it('builds platform direct form fields', function (): void {
    $fields = Wipay::platformCheckout(new WipayCheckout(
        orderId: 'TS-001',
        total: '99',
        responseUrl: 'https://app.test/wipay/return',
        customerName: 'Anita Mohammed',
        customerPhone: '+18687771111',
        customerEmail: 'anita@example.com',
        data: ['registration_uuid' => 'abc'],
        avs: true,
        cardType: 'visa',
    ))->fields();

    expect($fields)->toMatchArray([
        'account_number' => '1234567890',
        'avs' => '1',
        'country_code' => 'TT',
        'currency' => 'TTD',
        'environment' => 'sandbox',
        'fee_structure' => 'merchant_absorb',
        'method' => 'credit_card',
        'order_id' => 'TS-001',
        'origin' => 'Laravel',
        'response_url' => 'https://app.test/wipay/return',
        'total' => '99.00',
        'name' => 'Anita Mohammed',
        'phone' => '+18687771111',
        'email' => 'anita@example.com',
        'card_type' => 'visa',
    ])->and($fields['data'])->toBe(json_encode(['registration_uuid' => 'abc'], JSON_THROW_ON_ERROR));
});

it('returns a direct form response without creating a hosted checkout', function (): void {
    Http::fake();

    $form = Wipay::platformCheckout(
        new WipayCheckout('FORM-001', '19.5', 'https://app.test/return')
    )->form();

    expect($form->action())->toBe('https://tt.wipayfinancial.com/plugins/payments/request')
        ->and($form->url())->toBeNull()
        ->and($form->fields()['order_id'])->toBe('FORM-001')
        ->and($form->fields()['total'])->toBe('19.50');

    Http::assertNothingSent();
});

it('creates a hosted checkout URL with the Laravel HTTP client', function (): void {
    Http::fake([
        'https://tt.wipayfinancial.com/plugins/payments/request' => Http::response([
            'url' => 'https://tt.wipayfinancial.com/hosted-page/test',
        ]),
    ]);

    config()->set('wipay.timeout', 27);

    $response = Wipay::platformCheckout(
        new WipayCheckout('BRZ-001', '299.00', 'https://app.test/return')
    )->create();

    expect($response->url())->toBe('https://tt.wipayfinancial.com/hosted-page/test')
        ->and($response->action())->toBe('https://tt.wipayfinancial.com/plugins/payments/request')
        ->and($response->fields()['order_id'])->toBe('BRZ-001');

    Http::assertSent(fn ($request): bool => $request->url() === 'https://tt.wipayfinancial.com/plugins/payments/request'
        && $request->method() === 'POST'
        && $request->hasHeader('Accept', 'application/json')
        && $request->isForm()
        && $request->data()['order_id'] === 'BRZ-001'
        && $request->data()['total'] === '299.00');
});

it('applies configured connect and total timeouts to the hosted checkout request', function (): void {
    $options = [];

    Http::fake(function ($request, array $requestOptions) use (&$options) {
        $options = $requestOptions;

        return Http::response([
            'url' => 'https://tt.wipayfinancial.com/hosted-page/timeouts',
        ]);
    });

    config()->set('wipay.connect_timeout', 3);
    config()->set('wipay.timeout', 27);

    Wipay::platformCheckout(
        new WipayCheckout('TIMEOUT-001', '299.00', 'https://app.test/return')
    )->create();

    expect($options)->toMatchArray([
        'connect_timeout' => 3,
        'timeout' => 27,
    ]);
});

it('does not retry a failed hosted checkout connection', function (): void {
    Http::fake([
        'https://tt.wipayfinancial.com/plugins/payments/request' => Http::failedConnection(),
    ]);

    expect(fn () => Wipay::platformCheckout(
        new WipayCheckout('CONNECTION-001', '299.00', 'https://app.test/return')
    )->create())->toThrow(ConnectionException::class);

    Http::assertSentCount(1);
});

it('throws and logs when hosted checkout HTTP request fails', function (): void {
    Http::fake([
        'https://tt.wipayfinancial.com/plugins/payments/request' => Http::response(['message' => 'Invalid total'], 422),
    ]);

    Log::shouldReceive('warning')->once();

    expect(fn () => Wipay::platformCheckout(
        new WipayCheckout('BAD-001', '0.00', 'https://app.test/return')
    )->create())->toThrow(WipayCheckoutFailedException::class);
});

it('returns a null URL response when hosted checkout response has no URL', function (): void {
    Http::fake([
        'https://tt.wipayfinancial.com/plugins/payments/request' => Http::response(['ok' => true]),
    ]);

    $response = Wipay::platformCheckout(
        new WipayCheckout('MISS-001', '10.00', 'https://app.test/return')
    )->create();

    expect($response->url())->toBeNull()
        ->and($response->raw)->toBe(['ok' => true]);
});

it('throws unavailable when merchant checkout has no enabled credentials', function (): void {
    expect(fn () => Wipay::merchantCheckout(
        checkoutOwner(),
        new WipayCheckout('MER-001', '25.00', 'https://app.test/return')
    )->fields())->toThrow(WipayUnavailableException::class);
});

it('builds merchant fields from merchant credentials', function (): void {
    $owner = checkoutOwner();

    app(WipayMerchantCredentialRepository::class)->for($owner)->upsert([
        'environment' => 'sandbox',
        'country_code' => 'TT',
        'currency' => 'TTD',
        'account_number' => '9999999999',
        'api_key' => 'merchant-key',
        'enabled' => true,
    ]);

    $fields = Wipay::merchantCheckout(
        $owner,
        new WipayCheckout('MER-002', '25.00', 'https://merchant.test/return')
    )->fields();

    expect($fields['account_number'])->toBe('9999999999')
        ->and($fields['order_id'])->toBe('MER-002');
});

it('adds merchant owner metadata to checkout data for webhook routing', function (): void {
    $owner = checkoutOwner();

    app(WipayMerchantCredentialRepository::class)->for($owner)->upsert([
        'environment' => 'sandbox',
        'country_code' => 'TT',
        'currency' => 'TTD',
        'account_number' => '9999999999',
        'api_key' => 'merchant-key',
        'enabled' => true,
    ]);

    $fields = Wipay::merchantCheckout(
        $owner,
        new WipayCheckout(
            orderId: 'MER-WEB-001',
            total: '25.00',
            responseUrl: 'https://merchant.test/return',
            data: ['invoice_id' => 123],
        )
    )->fields();

    expect(json_decode($fields['data'], true))->toMatchArray([
        'invoice_id' => 123,
        'wipay_owner_type' => $owner->getMorphClass(),
        'wipay_owner_id' => $owner->getKey(),
    ]);
});
