<?php

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Maxiewright\LaravelWipay\Events\WipayWebhookDuplicate;
use Maxiewright\LaravelWipay\Events\WipayWebhookRejected;
use Maxiewright\LaravelWipay\Events\WipayWebhookVerified;
use Maxiewright\LaravelWipay\Facades\LaravelWipay as Wipay;
use Maxiewright\LaravelWipay\Tests\Fixtures\WebhookUnsafeOwner;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    config()->set('cache.default', 'array');

    Schema::create('shops', function (Blueprint $table): void {
        $table->id();
        $table->timestamps();
    });

});

function loadWipayWebRoutes(): void
{
    require __DIR__.'/../../routes/web.php';

    Route::getRoutes()->refreshNameLookups();
}

function webhookOwner(): Model
{
    $owner = new class extends Model
    {
        protected $table = 'shops';

        protected $guarded = [];
    };

    $owner->save();

    return $owner;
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
        'hash' => md5($transactionId.'49.00'.'platform-webhook'),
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

it('verifies merchant webhook events from owner metadata in data', function (): void {
    Event::fake();
    $this->withoutExceptionHandling();
    config()->set('wipay.webhook.enabled', true);
    config()->set('wipay.platform.api_key', 'platform-key');
    loadWipayWebRoutes();

    $owner = webhookOwner();
    Wipay::merchantCredentials()->for($owner)->upsert([
        'environment' => 'sandbox',
        'country_code' => 'TT',
        'currency' => 'TTD',
        'account_number' => 'merchant-account',
        'api_key' => 'merchant-key',
        'webhook_secret' => 'merchant-webhook',
        'enabled' => true,
    ]);

    $transactionId = 'SB-12-1-MERCHANT-WEB-OK-20260609120000';

    $this->post('/wipay/webhook', [
        'status' => 'success',
        'transaction_id' => $transactionId,
        'order_id' => 'MERCHANT-WEB-OK',
        'total' => '75.00',
        'currency' => 'TTD',
        'data' => json_encode([
            'wipay_owner_type' => $owner->getMorphClass(),
            'wipay_owner_id' => $owner->getKey(),
        ], JSON_THROW_ON_ERROR),
        'hash' => md5($transactionId.'75.00'.'merchant-webhook'),
    ])->assertOk();

    Event::assertDispatched(WipayWebhookVerified::class, fn (WipayWebhookVerified $event): bool => $event->result->ok()
        && $event->result->credentialMode->value === 'merchant');
    Event::assertNotDispatched(WipayWebhookRejected::class);
});

it('does not query arbitrary owner classes from webhook data', function (): void {
    Event::fake();
    $this->withoutExceptionHandling();
    config()->set('wipay.webhook.enabled', true);
    config()->set('wipay.platform.api_key', 'platform-key');
    loadWipayWebRoutes();

    $this->post('/wipay/webhook', [
        'status' => 'success',
        'transaction_id' => 'SB-12-1-UNSAFE-20260609120000',
        'order_id' => 'UNSAFE-WEBHOOK',
        'total' => '75.00',
        'currency' => 'TTD',
        'data' => json_encode([
            'wipay_owner_type' => WebhookUnsafeOwner::class,
            'wipay_owner_id' => 1,
        ], JSON_THROW_ON_ERROR),
        'hash' => md5('wrong'),
    ])->assertOk();

    Event::assertDispatched(WipayWebhookRejected::class);
});

it('is idempotent and suppresses duplicate verified events', function (): void {
    Event::fake();
    $this->withoutExceptionHandling();
    config()->set('wipay.webhook.enabled', true);
    config()->set('wipay.platform.api_key', 'platform-key');
    config()->set('wipay.platform.webhook_secret', 'platform-webhook');
    loadWipayWebRoutes();

    // Create the webhook events table so deduplication can run during the test
    Schema::create('wipay_webhook_events', function (Blueprint $table): void {
        $table->id();
        $table->string('transaction_id');
        $table->string('order_id')->nullable();
        $table->string('credential_mode');
        $table->string('owner_type')->nullable();
        $table->unsignedBigInteger('owner_id')->nullable();
        $table->text('payload')->nullable();
        $table->text('redacted_payload')->nullable();
        $table->timestamp('processed_at')->nullable();
        $table->timestamps();
        $table->unique(['transaction_id', 'credential_mode', 'owner_type', 'owner_id'], 'wipay_webhook_unique_index');
    });

    $transactionId = 'SB-12-1-WEB-DUPE-20260609120000';

    // Expect two debug logs (one per request) and one info log for the duplicate
    Log::shouldReceive('debug')->twice();
    Log::shouldReceive('info')->once();

    $payload = [
        'status' => 'success',
        'transaction_id' => $transactionId,
        'order_id' => 'WEB-DUPE',
        'total' => '49.00',
        'currency' => 'TTD',
        'hash' => md5($transactionId.'49.00'.'platform-webhook'),
    ];

    $this->post('/wipay/webhook', $payload)->assertOk();

    // Repeat the same webhook payload (replay)
    $this->post('/wipay/webhook', $payload)->assertOk();

    // Only one verified event should be dispatched; the second request should emit a duplicate event
    Event::assertDispatched(WipayWebhookVerified::class, 1);
    Event::assertDispatched(WipayWebhookDuplicate::class, 1);
});
