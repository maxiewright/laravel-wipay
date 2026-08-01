<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Maxiewright\LaravelWipay\Events\WipayWebhookRejected;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Carbon::setTestNow('2026-07-31T12:00:00Z');
    config()->set('cache.default', 'array');
    config()->set('wipay.platform.webhook_secret', 'platform-webhook-secret');
    config()->set('wipay.webhook.signature_version', 'v1');
    config()->set('wipay.webhook.timestamp_tolerance', 300);
});

afterEach(function (): void {
    Carbon::setTestNow();
});

it('logs only a safe rejection reason and never the incoming raw payload', function (): void {
    Event::fake();
    Log::spy();
    config()->set('wipay.webhook.enabled', true);
    require __DIR__.'/../../routes/web.php';
    Route::getRoutes()->refreshNameLookups();

    $raw = json_encode([
        'id' => '550e8400-e29b-41d4-a716-446655440000',
        'event' => 'payment.completed',
        'occurred_at' => '2026-07-31T12:00:00.000000Z',
        'data' => [
            'card_number' => '4111111111111111',
            'customer' => ['email' => 'customer@example.test'],
            'pass_through' => ['secret' => 'pass-through-secret'],
        ],
        'meta' => ['webhook_secret' => 'endpoint-secret'],
    ], JSON_THROW_ON_ERROR);
    $headers = [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_X_WIPAY_WEBHOOK_ID' => '550e8400-e29b-41d4-a716-446655440000',
        'HTTP_X_WIPAY_WEBHOOK_EVENT' => 'payment.completed',
        'HTTP_X_WIPAY_WEBHOOK_SIGNATURE' => 'sha256='.hash_hmac('sha256', $raw, 'wrong-secret'),
        'HTTP_X_WIPAY_WEBHOOK_TIMESTAMP' => (string) Carbon::now()->getTimestamp(),
        'HTTP_X_WIPAY_WEBHOOK_VERSION' => 'v1',
    ];

    $this->call('POST', '/wipay/webhook', [], [], [], $headers, $raw)->assertStatus(400);

    Event::assertDispatched(WipayWebhookRejected::class, fn (WipayWebhookRejected $event): bool => $event->result->rejectionReason === 'signature_mismatch'
        && $event->result->raw === []);
    Log::shouldHaveReceived('warning')
        ->once()
        ->with('Wipay webhook verification failed', Mockery::on(function (array $context): bool {
            return $context === ['reason' => 'signature_mismatch'];
        }));
    Log::shouldNotHaveReceived('debug');
});
