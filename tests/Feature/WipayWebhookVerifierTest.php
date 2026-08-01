<?php

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;
use Maxiewright\LaravelWipay\Contracts\WipayWebhookOwnerResolver;
use Maxiewright\LaravelWipay\Enums\WipayCredentialMode;
use Maxiewright\LaravelWipay\Facades\LaravelWipay as Wipay;
use Maxiewright\LaravelWipay\Repositories\WipayMerchantCredentialRepository;
use Maxiewright\LaravelWipay\Support\WipayWebhookVerifier;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Carbon::setTestNow('2026-07-31T12:00:00Z');
    config()->set('wipay.platform.api_key', 'platform-api-key');
    config()->set('wipay.platform.webhook_secret', 'platform-webhook-secret');
    config()->set('wipay.webhook.signature_version', 'v1');
    config()->set('wipay.webhook.timestamp_tolerance', 300);
    config()->set('wipay.webhook.allow_api_key_fallback', false);

    Schema::create('webhook_shops', function (Blueprint $table): void {
        $table->id();
        $table->timestamps();
    });
});

afterEach(function (): void {
    Carbon::setTestNow();
});

function webhookEnvelope(array $overrides = []): array
{
    return [
        'id' => '550e8400-e29b-41d4-a716-446655440000',
        'event' => 'payment.completed',
        'occurred_at' => '2026-07-31T12:00:00.000000Z',
        'data' => [
            'transaction_id' => 'TX-123',
            'order_id' => 'ORDER-123',
            'status' => 'success',
        ],
        'meta' => [],
        ...$overrides,
    ];
}

function signedWebhookRequest(
    array $envelope = [],
    string $secret = 'platform-webhook-secret',
    ?string $body = null,
    array $headers = [],
): Request {
    $envelope = webhookEnvelope($envelope);
    $body ??= json_encode($envelope, JSON_THROW_ON_ERROR);
    $timestamp = (string) Carbon::now()->getTimestamp();

    return Request::create('/wipay/webhook', 'POST', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_X_WIPAY_WEBHOOK_ID' => $headers['id'] ?? $envelope['id'],
        'HTTP_X_WIPAY_WEBHOOK_EVENT' => $headers['event'] ?? $envelope['event'],
        'HTTP_X_WIPAY_WEBHOOK_SIGNATURE' => $headers['signature'] ?? 'sha256='.hash_hmac('sha256', $body, $secret),
        'HTTP_X_WIPAY_WEBHOOK_TIMESTAMP' => $headers['timestamp'] ?? $timestamp,
        'HTTP_X_WIPAY_WEBHOOK_VERSION' => $headers['version'] ?? 'v1',
    ], $body);
}

function webhookShop(): Model
{
    $owner = new class extends Model
    {
        protected $table = 'webhook_shops';

        protected $guarded = [];
    };

    $owner->save();

    return $owner;
}

it('accepts a platform delivery signed over its exact raw bytes', function (): void {
    $envelope = webhookEnvelope();
    $raw = json_encode($envelope, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR);
    $request = signedWebhookRequest($envelope, body: $raw);

    $verification = app(WipayWebhookVerifier::class)->verify($request);

    expect($verification->accepted)->toBeTrue()
        ->and($verification->rejected)->toBeFalse()
        ->and($verification->delivery?->id)->toBe('550e8400-e29b-41d4-a716-446655440000')
        ->and($verification->delivery?->event)->toBe('payment.completed')
        ->and($verification->delivery?->occurredAt)->toBeInstanceOf(CarbonImmutable::class)
        ->and($verification->delivery?->owner)->toBeNull()
        ->and($verification->delivery?->credentialMode)->toBe(WipayCredentialMode::Platform)
        ->and($verification->delivery?->transactionId)->toBe('TX-123')
        ->and($verification->delivery?->orderId)->toBe('ORDER-123')
        ->and($verification->result->ok())->toBeTrue();
});

it('exposes an immutable occurred-at timestamp on verified deliveries', function (): void {
    $delivery = app(WipayWebhookVerifier::class)->verify(signedWebhookRequest())->delivery;

    expect($delivery?->occurredAt)->toBeInstanceOf(CarbonImmutable::class);

    $occurredAt = $delivery?->occurredAt;
    $changed = $occurredAt?->addDay();

    expect($changed)->not->toBe($occurredAt)
        ->and($delivery?->occurredAt->toDateString())->toBe('2026-07-31')
        ->and($changed?->toDateString())->toBe('2026-08-01');
});

it('rejects a signature calculated over re-encoded JSON', function (): void {
    $envelope = webhookEnvelope();
    $raw = json_encode($envelope, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR);
    $reencoded = json_encode($envelope, JSON_THROW_ON_ERROR);
    $request = signedWebhookRequest($envelope, body: $raw, headers: [
        'signature' => 'sha256='.hash_hmac('sha256', $reencoded, 'platform-webhook-secret'),
    ]);

    $verification = app(WipayWebhookVerifier::class)->verify($request);

    expect($verification->rejected)->toBeTrue()
        ->and($verification->reason)->toBe('signature_mismatch');
});

it('rejects a captured delivery when an attacker refreshes only its unsigned header timestamp', function (): void {
    $capturedOccurredAt = Carbon::now('UTC')->subSeconds(301)->toIso8601String();
    $envelope = webhookEnvelope(['occurred_at' => $capturedOccurredAt]);
    $raw = json_encode($envelope, JSON_THROW_ON_ERROR);
    $request = signedWebhookRequest($envelope, body: $raw, headers: [
        'timestamp' => (string) Carbon::now()->getTimestamp(),
    ]);

    $verification = app(WipayWebhookVerifier::class)->verify($request);

    expect($verification->rejected)->toBeTrue()
        ->and($verification->reason)->toBe('stale_occurred_at');
});

it('accepts a fresh event whose signed occurred-at timestamp differs from its signing timestamp', function (): void {
    $request = signedWebhookRequest([
        'occurred_at' => Carbon::now()->subSecond()->toIso8601String(),
    ]);

    $verification = app(WipayWebhookVerifier::class)->verify($request);

    expect($verification->accepted)->toBeTrue()
        ->and($verification->delivery?->occurredAt->getTimestamp())->toBe(Carbon::now()->subSecond()->getTimestamp());
});

it('exposes a verified Request through the compatibility result API', function (): void {
    $result = Wipay::verifyWebhook(signedWebhookRequest());

    expect($result->ok())->toBeTrue()
        ->and($result->verified())->toBeTrue()
        ->and($result->transactionId)->toBe('TX-123')
        ->and($result->orderId)->toBe('ORDER-123')
        ->and($result->credentialMode)->toBe(WipayCredentialMode::Platform);
});

it('uses only the nominated persisted merchant endpoint secret after the HMAC succeeds', function (): void {
    $owner = webhookShop();
    app(WipayMerchantCredentialRepository::class)->for($owner)->upsert([
        'environment' => 'sandbox',
        'country_code' => 'TT',
        'currency' => 'TTD',
        'account_number' => 'merchant-account',
        'api_key' => 'merchant-api-key',
        'webhook_secret' => 'merchant-webhook-secret',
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

    $verification = app(WipayWebhookVerifier::class)->verify(
        signedWebhookRequest(secret: 'merchant-webhook-secret'),
    );
    $otherSecretVerification = app(WipayWebhookVerifier::class)->verify(
        signedWebhookRequest(secret: 'platform-webhook-secret'),
    );

    expect($verification->accepted)->toBeTrue()
        ->and($verification->delivery?->owner?->is($owner))->toBeTrue()
        ->and($verification->delivery?->credentialMode)->toBe(WipayCredentialMode::Merchant)
        ->and($otherSecretVerification->rejected)->toBeTrue()
        ->and($otherSecretVerification->reason)->toBe('signature_mismatch');
});

it('uses the merchant API key only when webhook fallback is explicitly enabled', function (): void {
    $owner = webhookShop();
    app(WipayMerchantCredentialRepository::class)->for($owner)->upsert([
        'environment' => 'sandbox',
        'country_code' => 'TT',
        'currency' => 'TTD',
        'account_number' => 'merchant-account',
        'api_key' => 'merchant-api-key',
        'webhook_secret' => null,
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

    $request = signedWebhookRequest(secret: 'merchant-api-key');
    $withoutFallback = app(WipayWebhookVerifier::class)->verify($request);
    config()->set('wipay.webhook.allow_api_key_fallback', true);
    $withFallback = app(WipayWebhookVerifier::class)->verify($request);

    expect($withoutFallback->rejected)->toBeTrue()
        ->and($withoutFallback->reason)->toBe('missing_secret')
        ->and($withoutFallback->result->credentialMode)->toBe(WipayCredentialMode::Merchant)
        ->and($withFallback->accepted)->toBeTrue()
        ->and($withFallback->delivery?->owner?->is($owner))->toBeTrue();
});

it('rejects unsafe webhook headers and envelope mismatches with explicit reasons', function (string $reason, array $envelope, array $headers): void {
    $verification = app(WipayWebhookVerifier::class)->verify(
        signedWebhookRequest($envelope, headers: $headers),
    );

    expect($verification->rejected)->toBeTrue()
        ->and($verification->reason)->toBe($reason);
})->with([
    'missing delivery id' => ['missing_delivery_id', [], ['id' => '']],
    'invalid delivery id header' => ['invalid_delivery_id', [], ['id' => 'delivery_123']],
    'invalid delivery id envelope' => ['invalid_envelope_delivery_id', ['id' => 'delivery_123'], ['id' => '550e8400-e29b-41d4-a716-446655440000']],
    'missing event' => ['missing_event', [], ['event' => '']],
    'missing signature' => ['missing_signature', [], ['signature' => '']],
    'malformed signature' => ['malformed_signature', [], ['signature' => 'not-a-signature']],
    'uppercase signature digest' => ['malformed_signature', [], ['signature' => 'sha256='.str_repeat('A', 64)]],
    'malformed timestamp' => ['malformed_timestamp', [], ['timestamp' => 'not-a-timestamp']],
    'stale timestamp' => ['stale_timestamp', [], ['timestamp' => (string) Carbon::now()->subSeconds(301)->getTimestamp()]],
    'unsupported version' => ['unsupported_version', [], ['version' => 'v2']],
    'unsupported event' => ['unsupported_event', [], ['event' => 'invoice.created']],
    'header envelope id mismatch' => ['envelope_id_mismatch', [], ['id' => '550e8400-e29b-41d4-a716-446655440001']],
    'header envelope event mismatch' => ['envelope_event_mismatch', [], ['event' => 'payment.refunded']],
]);

it('rejects missing timestamp and version headers with explicit reasons', function (string $header, string $reason): void {
    $request = signedWebhookRequest();
    $request->headers->remove($header);

    $verification = app(WipayWebhookVerifier::class)->verify($request);

    expect($verification->rejected)->toBeTrue()
        ->and($verification->reason)->toBe($reason);
})->with([
    'timestamp' => ['X-WiPay-Webhook-Timestamp', 'missing_timestamp'],
    'version' => ['X-WiPay-Webhook-Version', 'missing_version'],
]);

it('rejects an unpersisted candidate owner without treating it as authorized', function (): void {
    $candidate = new class extends Model
    {
        protected $table = 'webhook_shops';
    };

    app()->instance(WipayWebhookOwnerResolver::class, new class($candidate) implements WipayWebhookOwnerResolver
    {
        public function __construct(private readonly Model $candidate) {}

        public function resolve(Request $request): ?Model
        {
            return $this->candidate;
        }
    });

    $verification = app(WipayWebhookVerifier::class)->verify(signedWebhookRequest());

    expect($verification->rejected)->toBeTrue()
        ->and($verification->reason)->toBe('invalid_candidate_owner');
});

it('rejects malformed JSON only after its exact raw bytes pass HMAC validation', function (): void {
    $raw = '{"id":';
    $request = signedWebhookRequest(body: $raw);

    $verification = app(WipayWebhookVerifier::class)->verify($request);

    expect($verification->rejected)->toBeTrue()
        ->and($verification->reason)->toBe('malformed_json');
});

it('validates signed occurred_at, data, and meta envelope fields', function (array $envelope, string $reason): void {
    $verification = app(WipayWebhookVerifier::class)->verify(signedWebhookRequest($envelope, headers: [
        'timestamp' => (string) Carbon::now()->getTimestamp(),
    ]));

    expect($verification->rejected)->toBeTrue()
        ->and($verification->reason)->toBe($reason);
})->with([
    'invalid timestamp format' => [['occurred_at' => '31-07-2026'], 'invalid_occurred_at'],
    'impossible calendar timestamp' => [['occurred_at' => '2026-02-30T12:00:00Z'], 'invalid_occurred_at'],
    'scalar data' => [['data' => 'not-an-object'], 'invalid_envelope'],
    'scalar meta' => [['meta' => 'not-an-object'], 'invalid_envelope'],
]);

it('accepts supported payment lifecycle and test events without requiring a success status', function (string $event): void {
    $verification = app(WipayWebhookVerifier::class)->verify(
        signedWebhookRequest([
            'event' => $event,
            'data' => ['status' => 'not-success'],
        ]),
    );

    expect($verification->accepted)->toBeTrue()
        ->and($verification->delivery?->event)->toBe($event);
})->with([
    'refund' => 'payment.refunded',
    'chargeback' => 'payment.chargeback_processed',
    'fraud' => 'payment.fraud_confirmed',
    'test' => 'webhook.test',
]);

it('does not use an API key as a webhook secret unless explicitly allowed', function (): void {
    config()->set('wipay.platform.webhook_secret', null);
    $request = signedWebhookRequest(secret: 'platform-api-key');

    $withoutFallback = app(WipayWebhookVerifier::class)->verify($request);
    config()->set('wipay.webhook.allow_api_key_fallback', true);
    $withFallback = app(WipayWebhookVerifier::class)->verify($request);

    expect($withoutFallback->rejected)->toBeTrue()
        ->and($withoutFallback->reason)->toBe('missing_secret')
        ->and($withFallback->accepted)->toBeTrue();
});

it('does not expose secrets, cardholder, customer, or pass-through fields in a verified delivery', function (): void {
    $verification = app(WipayWebhookVerifier::class)->verify(signedWebhookRequest([
        'data' => [
            'transaction_id' => 'TX-SECRET',
            'order_id' => 'ORDER-SECRET',
            'card_number' => '4111111111111111',
            'customer' => ['email' => 'customer@example.test'],
            'pass_through' => ['secret' => 'do-not-store'],
        ],
        'meta' => [
            'webhook_secret' => 'do-not-store',
            'customer_email' => 'customer@example.test',
            'kept' => 'safe',
        ],
    ]));

    expect($verification->accepted)->toBeTrue()
        ->and($verification->delivery?->envelope)->toBe([
            'id' => '550e8400-e29b-41d4-a716-446655440000',
            'event' => 'payment.completed',
            'occurred_at' => '2026-07-31T12:00:00.000000Z',
            'meta' => ['kept' => 'safe'],
        ]);
});

it('rejects the legacy array webhook API instead of treating it as MD5 data', function (): void {
    $result = Wipay::verifyWebhook(['status' => 'success', 'hash' => md5('legacy')]);

    expect($result->rejected())->toBeTrue()
        ->and($result->rejectionReason)->toBe('webhook_request_required');
});
