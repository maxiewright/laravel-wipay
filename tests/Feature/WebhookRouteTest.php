<?php

use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Maxiewright\LaravelWipay\Events\WipayWebhookRejected;
use Maxiewright\LaravelWipay\Events\WipayWebhookVerified;

beforeEach(function (): void {
    config()->set('cache.default', 'array');
});

function loadWipayWebRoutes(): void
{
    require __DIR__.'/../../routes/web.php';

    Route::getRoutes()->refreshNameLookups();
}

it('does not register the webhook route when disabled', function (): void {
    config()->set('wipay.webhook.enabled', false);

    loadWipayWebRoutes();

    expect(Route::getRoutes()->getByName('wipay.webhook'))->toBeNull();
});

it('registers the webhook route when enabled', function (): void {
    config()->set('wipay.webhook.enabled', true);

    loadWipayWebRoutes();

    expect(Route::getRoutes()->getByName('wipay.webhook'))->not->toBeNull();
});

it('always returns ok and dispatches verified webhook events', function (): void {
    Event::fake();
    $this->withoutExceptionHandling();
    config()->set('wipay.webhook.enabled', true);
    config()->set('wipay.platform.api_key', 'platform-key');
    config()->set('wipay.platform.webhook_secret', 'platform-webhook');
    loadWipayWebRoutes();

    $transactionId = 'SB-12-1-WEB-OK-20260609120000';

    $this->post('/wipay/webhook', [
        'status' => 'success',
        'transaction_id' => $transactionId,
        'order_id' => 'WEB-OK',
        'total' => '49.00',
        'currency' => 'TTD',
        'hash' => md5($transactionId.'49.00'.'platform-key'),
    ])->assertOk();

    Event::assertDispatched(WipayWebhookVerified::class, fn (WipayWebhookVerified $event): bool => $event->result->ok());
    Event::assertNotDispatched(WipayWebhookRejected::class);
});

it('always returns ok and dispatches rejected webhook events', function (): void {
    Event::fake();
    $this->withoutExceptionHandling();
    config()->set('wipay.webhook.enabled', true);
    config()->set('wipay.platform.api_key', 'platform-key');
    config()->set('wipay.platform.webhook_secret', 'platform-webhook');
    loadWipayWebRoutes();

    $this->post('/wipay/webhook', [
        'status' => 'success',
        'transaction_id' => 'SB-12-1-WEB-BAD-20260609120000',
        'order_id' => 'WEB-BAD',
        'total' => '49.00',
        'currency' => 'TTD',
        'hash' => md5('wrong'),
    ])->assertOk();

    Event::assertDispatched(WipayWebhookRejected::class, fn (WipayWebhookRejected $event): bool => $event->result->rejectionReason === 'hash_mismatch');
    Event::assertNotDispatched(WipayWebhookVerified::class);
});
