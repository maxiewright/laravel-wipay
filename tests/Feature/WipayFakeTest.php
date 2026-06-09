<?php

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Maxiewright\LaravelWipay\Data\WipayCheckout;
use Maxiewright\LaravelWipay\Facades\LaravelWipay as Wipay;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Schema::create('shops', function (Blueprint $table): void {
        $table->id();
        $table->timestamps();
    });
});

it('fakes hosted checkout creation and asserts fields', function (): void {
    Wipay::fake()->checkoutUrl('https://tt.wipayfinancial.com/hosted-page/test');

    $response = Wipay::platformCheckout(new WipayCheckout(
        orderId: 'TS-001',
        total: '99.00',
        responseUrl: 'https://app.test/wipay/return',
        customerName: 'Anita Mohammed',
        customerPhone: '+18687771111',
    ))->create();

    expect($response->url())->toBe('https://tt.wipayfinancial.com/hosted-page/test');

    Wipay::assertCheckoutCreated(fn (array $fields): bool => $fields['order_id'] === 'TS-001');
});

it('fakes merchant checkout with owner metadata', function (): void {
    $owner = new class extends Model
    {
        protected $table = 'shops';

        protected $guarded = [];
    };
    $owner->save();

    Wipay::fake()->checkoutUrl('https://tt.wipayfinancial.com/hosted-page/merchant-test');

    Wipay::merchantCheckout($owner, new WipayCheckout(
        orderId: 'MER-FAKE-001',
        total: '49.00',
        responseUrl: 'https://app.test/wipay/return',
        data: ['invoice_id' => 456],
    ))->create();

    Wipay::assertCheckoutCreated(function (array $fields) use ($owner): bool {
        $data = json_decode($fields['data'], true);

        return $fields['order_id'] === 'MER-FAKE-001'
            && $data['invoice_id'] === 456
            && $data['wipay_owner_type'] === $owner->getMorphClass()
            && $data['wipay_owner_id'] === $owner->getKey();
    });
});
