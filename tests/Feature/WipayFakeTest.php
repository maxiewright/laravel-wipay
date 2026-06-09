<?php

use Maxiewright\LaravelWipay\Data\WipayCheckout;
use Maxiewright\LaravelWipay\Facades\LaravelWipay as Wipay;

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
