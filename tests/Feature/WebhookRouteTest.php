<?php

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Maxiewright\LaravelWipay\Contracts\WipayWebhookOwnerResolver;
use Maxiewright\LaravelWipay\Enums\WipayResultStatus;
use Maxiewright\LaravelWipay\Events\WipayWebhookDeliveryVerified;
use Maxiewright\LaravelWipay\Events\WipayWebhookDuplicate;
use Maxiewright\LaravelWipay\Events\WipayWebhookRejected;
use Maxiewright\LaravelWipay\Events\WipayWebhookVerified;
use Maxiewright\LaravelWipay\Models\WipayWebhookEvent;
use Maxiewright\LaravelWipay\Repositories\WipayMerchantCredentialRepository;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Carbon::setTestNow('2026-07-31T12:00:00Z');
    config()->set('cache.default', 'array');
    config()->set('wipay.platform.api_key', 'platform-api-key');
    config()->set('wipay.platform.webhook_secret', 'platform-webhook-secret');
    config()->set('wipay.webhook.signature_version', 'v1');
    config()->set('wipay.webhook.timestamp_tolerance', 300);
    config()->set('wipay.webhook.allow_api_key_fallback', false);

    Schema::create('webhook_route_shops', function (Blueprint $table): void {
        $table->id();
        $table->timestamps();
    });
});

afterEach(function (): void {
    Carbon::setTestNow();
});

function loadWipayDeliveryRoutes(): void
{
    require __DIR__.'/../../routes/web.php';

    Route::getRoutes()->refreshNameLookups();
}

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function wipayDeliveryRouteEnvelope(array $overrides = []): array
{
    return [
        'id' => '550e8400-e29b-41d4-a716-446655440000',
        'event' => 'payment.completed',
        'occurred_at' => '2026-07-31T12:00:00.000000Z',
        'data' => [
            'transaction_id' => 'TX-ROUTE-123',
            'order_id' => 'ORDER-ROUTE-123',
            'status' => 'success',
        ],
        'meta' => [],
        ...$overrides,
    ];
}

/**
 * @param  array<string, mixed>  $overrides
 * @param  array<string, string>  $headers
 * @return array{0: string, 1: array<string, string>}
 */
function signedWipayDeliveryRouteRequest(
    array $overrides = [],
    string $secret = 'platform-webhook-secret',
    ?string $body = null,
    array $headers = [],
): array {
    $envelope = wipayDeliveryRouteEnvelope($overrides);
    $body ??= json_encode($envelope, JSON_THROW_ON_ERROR);

    return [$body, [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_X_WIPAY_WEBHOOK_ID' => $headers['id'] ?? $envelope['id'],
        'HTTP_X_WIPAY_WEBHOOK_EVENT' => $headers['event'] ?? $envelope['event'],
        'HTTP_X_WIPAY_WEBHOOK_SIGNATURE' => $headers['signature'] ?? 'sha256='.hash_hmac('sha256', $body, $secret),
        'HTTP_X_WIPAY_WEBHOOK_TIMESTAMP' => $headers['timestamp'] ?? (string) Carbon::now()->getTimestamp(),
        'HTTP_X_WIPAY_WEBHOOK_VERSION' => $headers['version'] ?? 'v1',
    ]];
}

function webhookRouteOwner(): Model
{
    $owner = new class extends Model
    {
        protected $table = 'webhook_route_shops';

        protected $guarded = [];
    };

    $owner->save();

    return $owner;
}

it('does not register the webhook route when disabled', function (): void {
    config()->set('wipay.webhook.enabled', false);

    loadWipayDeliveryRoutes();

    expect(Route::getRoutes()->getByName('wipay.webhook'))->toBeNull();
});

it('registers the webhook route when enabled', function (): void {
    config()->set('wipay.webhook.enabled', true);

    loadWipayDeliveryRoutes();

    expect(Route::getRoutes()->getByName('wipay.webhook'))->not->toBeNull();
});

it('durably accepts a platform delivery signed over its exact raw JSON bytes', function (): void {
    Event::fake();
    config()->set('wipay.webhook.enabled', true);
    loadWipayDeliveryRoutes();

    $envelope = wipayDeliveryRouteEnvelope([
        'data' => [
            'transaction_id' => 'TX-ROUTE-SECRET',
            'order_id' => 'ORDER-ROUTE-SECRET',
            'card_number' => '4111111111111111',
            'customer' => ['email' => 'customer@example.test'],
            'pass_through' => ['secret' => 'must-not-persist'],
        ],
        'meta' => [
            'api_key' => 'must-not-persist',
            'webhook_secret' => 'must-not-persist',
            'safe' => 'kept',
        ],
    ]);
    $raw = json_encode($envelope, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR);
    [$body, $headers] = signedWipayDeliveryRouteRequest($envelope, body: $raw);

    $this->call('POST', '/wipay/webhook', [], [], [], $headers, $body)->assertNoContent();

    $stored = WipayWebhookEvent::query()->sole();

    expect($stored->delivery_id)->toBe($envelope['id'])
        ->and($stored->event_name)->toBe('payment.completed')
        ->and($stored->transaction_id)->toBe('TX-ROUTE-SECRET')
        ->and($stored->order_id)->toBe('ORDER-ROUTE-SECRET')
        ->and($stored->credential_mode)->toBe('platform')
        ->and($stored->processed_at)->not->toBeNull()
        ->and($stored->redacted_payload)->toBe([
            'id' => $envelope['id'],
            'event' => 'payment.completed',
            'occurred_at' => '2026-07-31T12:00:00.000000Z',
            'meta' => ['safe' => 'kept'],
        ])
        ->and($stored->getRawOriginal('redacted_payload'))->not->toContain('4111111111111111')
        ->and($stored->getRawOriginal('redacted_payload'))->not->toContain('customer@example.test')
        ->and($stored->getRawOriginal('redacted_payload'))->not->toContain('must-not-persist');

    Event::assertDispatched(WipayWebhookDeliveryVerified::class, fn (WipayWebhookDeliveryVerified $event): bool => $event->delivery->id === $envelope['id']
        && $event->delivery->envelope === $stored->redacted_payload);
    Event::assertDispatched(WipayWebhookVerified::class, fn (WipayWebhookVerified $event): bool => $event->result->verified()
        && $event->result->transactionId === 'TX-ROUTE-SECRET');
    Event::assertNotDispatched(WipayWebhookDuplicate::class);
    Event::assertNotDispatched(WipayWebhookRejected::class);
});

it('accepts a signed failed payment delivery while marking the compatibility result as failed', function (): void {
    Event::fake();
    config()->set('wipay.webhook.enabled', true);
    loadWipayDeliveryRoutes();

    [$body, $headers] = signedWipayDeliveryRouteRequest([
        'event' => 'payment.failed',
        'data' => [
            'transaction_id' => 'TX-ROUTE-FAILED',
            'order_id' => 'ORDER-ROUTE-FAILED',
            'status' => 'failed',
        ],
    ]);

    $this->call('POST', '/wipay/webhook', [], [], [], $headers, $body)->assertNoContent();

    expect(WipayWebhookEvent::query()->sole()->event_name)->toBe('payment.failed');
    Event::assertDispatched(WipayWebhookDeliveryVerified::class, fn (WipayWebhookDeliveryVerified $event): bool => $event->delivery->event === 'payment.failed');
    Event::assertDispatched(WipayWebhookVerified::class, fn (WipayWebhookVerified $event): bool => $event->result->verified()
        && $event->result->status === WipayResultStatus::Failed
        && ! $event->result->ok());
});

it('accepts only the resolved merchant candidate endpoint secret', function (): void {
    Event::fake();
    config()->set('wipay.webhook.enabled', true);
    loadWipayDeliveryRoutes();

    $owner = webhookRouteOwner();
    $otherOwner = webhookRouteOwner();
    app(WipayMerchantCredentialRepository::class)->for($owner)->upsert([
        'environment' => 'sandbox',
        'country_code' => 'TT',
        'currency' => 'TTD',
        'account_number' => 'merchant-account-a',
        'api_key' => 'merchant-api-key-a',
        'webhook_secret' => 'merchant-webhook-secret-a',
        'enabled' => true,
    ]);
    app(WipayMerchantCredentialRepository::class)->for($otherOwner)->upsert([
        'environment' => 'sandbox',
        'country_code' => 'TT',
        'currency' => 'TTD',
        'account_number' => 'merchant-account-b',
        'api_key' => 'merchant-api-key-b',
        'webhook_secret' => 'merchant-webhook-secret-b',
        'enabled' => true,
    ]);
    app()->instance(WipayWebhookOwnerResolver::class, new class($owner) implements WipayWebhookOwnerResolver
    {
        public function __construct(private readonly Model $owner) {}

        public function resolve(Request $request): ?Model
        {
            return $this->owner;
        }
    });

    [$wrongBody, $wrongHeaders] = signedWipayDeliveryRouteRequest(secret: 'merchant-webhook-secret-b');
    $this->call('POST', '/wipay/webhook', [], [], [], $wrongHeaders, $wrongBody)->assertStatus(400);

    [$body, $headers] = signedWipayDeliveryRouteRequest(secret: 'merchant-webhook-secret-a');
    $this->call('POST', '/wipay/webhook', [], [], [], $headers, $body)->assertNoContent();

    $stored = WipayWebhookEvent::query()->sole();

    expect($stored->credential_mode)->toBe('merchant')
        ->and($stored->owner_type)->toBe($owner->getMorphClass())
        ->and((string) $stored->owner_id)->toBe((string) $owner->getKey());
    Event::assertDispatched(WipayWebhookRejected::class, fn (WipayWebhookRejected $event): bool => $event->result->rejectionReason === 'signature_mismatch');
    Event::assertDispatched(WipayWebhookDeliveryVerified::class, 1);
});

it('rejects an invalid signature without persisting a delivery', function (): void {
    Event::fake();
    config()->set('wipay.webhook.enabled', true);
    loadWipayDeliveryRoutes();

    [$body, $headers] = signedWipayDeliveryRouteRequest(secret: 'not-the-platform-secret');

    $this->call('POST', '/wipay/webhook', [], [], [], $headers, $body)->assertStatus(400);

    expect(WipayWebhookEvent::query()->count())->toBe(0);
    Event::assertDispatched(WipayWebhookRejected::class, fn (WipayWebhookRejected $event): bool => $event->result->rejectionReason === 'signature_mismatch'
        && $event->result->raw === []);
    Event::assertNotDispatched(WipayWebhookDeliveryVerified::class);
    Event::assertNotDispatched(WipayWebhookVerified::class);
});

it('rejects stale signed delivery timestamps without persisting a delivery', function (): void {
    Event::fake();
    config()->set('wipay.webhook.enabled', true);
    loadWipayDeliveryRoutes();

    $occurredAt = Carbon::now()->subSeconds(301)->toIso8601String();
    [$body, $headers] = signedWipayDeliveryRouteRequest(['occurred_at' => $occurredAt], headers: [
        'timestamp' => (string) Carbon::now()->subSeconds(301)->getTimestamp(),
    ]);

    $this->call('POST', '/wipay/webhook', [], [], [], $headers, $body)->assertStatus(400);

    expect(WipayWebhookEvent::query()->count())->toBe(0);
    Event::assertDispatched(WipayWebhookRejected::class, fn (WipayWebhookRejected $event): bool => $event->result->rejectionReason === 'stale_timestamp');
});

it('rejects malformed JSON even when the exact raw body has a valid signature', function (): void {
    Event::fake();
    config()->set('wipay.webhook.enabled', true);
    loadWipayDeliveryRoutes();

    [$body, $headers] = signedWipayDeliveryRouteRequest(body: '{"id":');

    $this->call('POST', '/wipay/webhook', [], [], [], $headers, $body)->assertStatus(400);

    expect(WipayWebhookEvent::query()->count())->toBe(0);
    Event::assertDispatched(WipayWebhookRejected::class, fn (WipayWebhookRejected $event): bool => $event->result->rejectionReason === 'malformed_json');
});

it('treats a repeated delivery id as a duplicate without redispatching accepted events', function (): void {
    Event::fake();
    config()->set('wipay.webhook.enabled', true);
    loadWipayDeliveryRoutes();

    [$body, $headers] = signedWipayDeliveryRouteRequest();

    $this->call('POST', '/wipay/webhook', [], [], [], $headers, $body)->assertNoContent();
    $this->call('POST', '/wipay/webhook', [], [], [], $headers, $body)->assertNoContent();

    expect(WipayWebhookEvent::query()->count())->toBe(1);
    Event::assertDispatched(WipayWebhookDeliveryVerified::class, 1);
    Event::assertDispatched(WipayWebhookVerified::class, 1);
    Event::assertDispatched(WipayWebhookDuplicate::class, 1);
});

it('accepts distinct lifecycle delivery ids for the same transaction', function (): void {
    Event::fake();
    config()->set('wipay.webhook.enabled', true);
    loadWipayDeliveryRoutes();

    [$completedBody, $completedHeaders] = signedWipayDeliveryRouteRequest([
        'id' => '550e8400-e29b-41d4-a716-446655440000',
        'event' => 'payment.completed',
        'data' => ['transaction_id' => 'TX-LIFECYCLE', 'order_id' => 'ORDER-LIFECYCLE'],
    ]);
    [$refundedBody, $refundedHeaders] = signedWipayDeliveryRouteRequest([
        'id' => '550e8400-e29b-41d4-a716-446655440001',
        'event' => 'payment.refunded',
        'data' => ['transaction_id' => 'TX-LIFECYCLE', 'order_id' => 'ORDER-LIFECYCLE'],
    ]);

    $this->call('POST', '/wipay/webhook', [], [], [], $completedHeaders, $completedBody)->assertNoContent();
    $this->call('POST', '/wipay/webhook', [], [], [], $refundedHeaders, $refundedBody)->assertNoContent();

    expect(WipayWebhookEvent::query()->where('transaction_id', 'TX-LIFECYCLE')->count())->toBe(2);
    Event::assertDispatched(WipayWebhookDeliveryVerified::class, 2);
    Event::assertDispatched(WipayWebhookVerified::class, 2);
    Event::assertNotDispatched(WipayWebhookDuplicate::class);
});

it('does not dispatch accepted events or fall back to cache when durable storage fails', function (): void {
    Event::fake();
    config()->set('wipay.webhook.enabled', true);
    loadWipayDeliveryRoutes();
    Schema::drop('wipay_webhook_events');

    [$body, $headers] = signedWipayDeliveryRouteRequest();

    $this->call('POST', '/wipay/webhook', [], [], [], $headers, $body)->assertStatus(500);

    Event::assertNotDispatched(WipayWebhookDeliveryVerified::class);
    Event::assertNotDispatched(WipayWebhookVerified::class);
    Event::assertNotDispatched(WipayWebhookDuplicate::class);
});

it('does not dispatch accepted events when an outer transaction rolls back', function (): void {
    Event::fake();
    config()->set('wipay.webhook.enabled', true);
    loadWipayDeliveryRoutes();

    DB::beginTransaction();

    try {
        [$body, $headers] = signedWipayDeliveryRouteRequest();

        $this->call('POST', '/wipay/webhook', [], [], [], $headers, $body)->assertNoContent();

        Event::assertNotDispatched(WipayWebhookDeliveryVerified::class);
        Event::assertNotDispatched(WipayWebhookVerified::class);
    } finally {
        DB::rollBack();
    }

    expect(WipayWebhookEvent::query()->count())->toBe(0);
    Event::assertNotDispatched(WipayWebhookDuplicate::class);
});

it('accepts signed webhook test deliveries', function (): void {
    Event::fake();
    config()->set('wipay.webhook.enabled', true);
    loadWipayDeliveryRoutes();

    [$body, $headers] = signedWipayDeliveryRouteRequest(['event' => 'webhook.test']);

    $this->call('POST', '/wipay/webhook', [], [], [], $headers, $body)->assertNoContent();

    expect(WipayWebhookEvent::query()->sole()->event_name)->toBe('webhook.test');
    Event::assertDispatched(WipayWebhookDeliveryVerified::class, 1);
});
