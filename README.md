# Laravel WiPay

Laravel integration for WiPay Caribbean hosted checkout, browser-return verification, signed webhooks, and encrypted merchant credentials.

The package supports two credential modes:

- Platform mode uses credentials in `config/wipay.php`.
- Merchant mode uses an encrypted credential record scoped to a persisted owner model that your application controls.

## Installation

```bash
composer require maxiewright/laravel-wipay
php artisan vendor:publish --tag=wipay-config
php artisan vendor:publish --tag=wipay-migrations
php artisan migrate
```

Publish and run both the merchant-credential and webhook-event migrations. Merchant API keys and endpoint secrets use Laravel encrypted casts, so keep `APP_KEY` stable.

## Configuration

Platform checkout settings:

```dotenv
WIPAY_ENVIRONMENT=sandbox
WIPAY_COUNTRY_CODE=TT
WIPAY_CURRENCY=TTD
WIPAY_FEE_STRUCTURE=merchant_absorb
WIPAY_ORIGIN="My Laravel App"
WIPAY_CONNECT_TIMEOUT=5
WIPAY_TIMEOUT=15

WIPAY_ACCOUNT_NUMBER=1234567890
WIPAY_API_KEY=your-api-key
WIPAY_WEBHOOK_SECRET=your-endpoint-secret
WIPAY_PAYMENT_LINK_URL=https://tt.wipayfinancial.com/to_me/your-account
WIPAY_SCAN_TO_PAY_URL=https://tt.wipayfinancial.com/scan2pay/your-account
```

`WIPAY_CONNECT_TIMEOUT` is the connection timeout (default `5` seconds); `WIPAY_TIMEOUT` is the overall request timeout (default `15` seconds). Checkout creation intentionally does **not** automatically retry POST requests: retrying can create duplicate payment attempts. Handle `WipayCheckoutFailedException` according to your order workflow.

The built-in market request URLs cover `TT`, `BB`, `GY`, and `JM`; override `WIPAY_REQUEST_URL` or the relevant `WIPAY_{TT,BB,GY,JM}_REQUEST_URL` when WiPay supplies a different endpoint.

Webhook settings:

```dotenv
WIPAY_WEBHOOK_ENABLED=true
WIPAY_WEBHOOK_PATH=wipay/webhook
WIPAY_WEBHOOK_THROTTLE=60,1
WIPAY_WEBHOOK_SIGNATURE_VERSION=v1
WIPAY_WEBHOOK_TIMESTAMP_TOLERANCE=300
WIPAY_WEBHOOK_ALLOW_API_KEY_FALLBACK=false
```

The package expects an **endpoint secret** in `WIPAY_WEBHOOK_SECRET` (or a merchant credential's `webhook_secret`), not an API key. `WIPAY_WEBHOOK_ALLOW_API_KEY_FALLBACK=true` is explicit legacy compatibility only and is discouraged; it allows an API key to act as a webhook secret when a dedicated endpoint secret is missing.

## Platform Checkout

Use platform checkout when the application owns the WiPay account.

```php
use Maxiewright\LaravelWipay\Data\WipayCheckout;
use Maxiewright\LaravelWipay\Facades\LaravelWipay as Wipay;

$response = Wipay::platformCheckout(new WipayCheckout(
    orderId: 'TS-001',
    total: '99.00',
    responseUrl: route('wipay.return'),
    customerName: 'Anita Mohammed',
    customerPhone: '+18687771111',
    customerEmail: 'anita@example.com',
    data: ['registration_uuid' => $registration->uuid],
))->create();

return redirect()->away($response->url());
```

For direct form integrations, call `form()` instead of `create()` and post the returned fields to `action()`.

## Merchant Credentials

Use merchant credentials when each shop, vendor, or tenant has its own WiPay account.

```php
use Maxiewright\LaravelWipay\Facades\LaravelWipay as Wipay;

Wipay::merchantCredentials()->for($shop)->upsert([
    'environment' => 'sandbox',
    'country_code' => 'TT',
    'currency' => 'TTD',
    'account_number' => $request->string('account_number'),
    'api_key' => $request->string('api_key'),
    'webhook_secret' => $request->string('webhook_secret'),
    'payment_link_url' => $request->string('payment_link_url'),
    'scan_to_pay_url' => $request->string('scan_to_pay_url'),
    'enabled' => true,
]);
```

The repository requires a persisted owner and derives `owner_type` and `owner_id` from `for($shop)`; caller-supplied attributes cannot select another owner. API keys and webhook secrets are encrypted with `APP_KEY`; sensitive credential attributes are hidden on the model. Your application must still authorize its own credential settings form, validate every submitted field, verify the merchant account lifecycle before enabling it, and never render, log, or otherwise leak credentials.

Create a checkout for that owner:

```php
use Maxiewright\LaravelWipay\Data\WipayCheckout;
use Maxiewright\LaravelWipay\Facades\LaravelWipay as Wipay;

$response = Wipay::merchantCheckout($shop, new WipayCheckout(
    orderId: 'SHOP-1001',
    total: '49.00',
    responseUrl: route('shops.wipay.return', $shop),
))->create();

return redirect()->away($response->url());
```

Merchant checkout never falls back to platform credentials. Missing or disabled merchant credentials throw `WipayUnavailableException`.

## Payment Links

Configured WiPay payment links are available without creating a checkout.

```php
use Maxiewright\LaravelWipay\Facades\LaravelWipay as Wipay;

$platformLink = Wipay::platformLinks()->paymentLink();
$merchantScanToPay = Wipay::merchantLinks($shop)->scanToPay();
```

`merchantLinks($owner)` returns empty links when that owner has no enabled merchant credentials.

## Browser Return Verification

`response_url` is a browser return, not a webhook. `Wipay::verifyReturn()` validates the WiPay **MD5 return hash only**. Retrieve the local order server-side (for example, from a route-bound order created before checkout); never derive the expected order, amount, or currency from the returned request.

```php
use App\Models\Order;
use Illuminate\Http\Request;
use Maxiewright\LaravelWipay\Facades\LaravelWipay as Wipay;

public function __invoke(Request $request, Order $order)
{
    $result = Wipay::verifyReturn($request, [
        'order_id' => $order->number,
        'total' => $order->total,
        'currency' => $order->currency,
    ]);

    if ($result->ok()) {
        // Reconcile this already-known order using $result->transactionId.
    }

    return view('payments.return', ['order' => $order, 'result' => $result]);
}
```

For a merchant-owned order, select the known owner and use merchant credentials:

```php
$result = Wipay::verifyReturn(
    $request,
    [
        'order_id' => $order->number,
        'total' => $order->total,
        'currency' => $order->currency,
    ],
    mode: 'merchant',
    owner: $order->shop,
);
```

Browser return verification emits `WipayPaymentVerified` or `WipayPaymentRejected`. Do not treat it as the authoritative server-to-server delivery path when webhooks are available.

## Webhooks

Enable the package route with `WIPAY_WEBHOOK_ENABLED=true`, register the resulting HTTPS URL with WiPay, and allow its exact path through your firewall or reverse proxy. The built-in endpoint accepts `POST` only.

### Verification and delivery guarantees

Webhooks use the v1 HMAC-SHA-256 protocol, not MD5. The verifier:

- reads the exact raw `Request` body and computes its HMAC-SHA-256 with the endpoint secret;
- compares signatures with a constant-time comparison—do not parse and re-encode the body before verification;
- requires `X-WiPay-Webhook-Id`, `X-WiPay-Webhook-Event`, `X-WiPay-Webhook-Signature`, `X-WiPay-Webhook-Timestamp`, and `X-WiPay-Webhook-Version`;
- requires version `v1` by default and rejects timestamps outside the default 300-second tolerance;
- requires a UUID delivery ID and stores it under a unique constraint for durable idempotency;
- accepts `payment.*` lifecycle events and `webhook.test`;
- returns `204 No Content` only after the verified delivery is durably recorded; invalid deliveries receive a non-2xx response (`400`).

WiPay retries a delivery when it receives a non-2xx response, so make webhook consumers idempotent. A repeat of a delivery already stored by its UUID is a successful duplicate: it gets `204` and is not processed a second time. The package does not persist or log the raw body, card/customer data, or endpoint/API secrets; it stores only a redacted envelope and diagnostic references.

`Wipay::verifyWebhook($request)` accepts an `Illuminate\Http\Request` and performs the same HMAC verification. It is useful for custom endpoints, but the package route also records idempotency and dispatches events. Passing the old array/MD5 webhook input is rejected.

### Events

Use `WipayWebhookDeliveryVerified` as the generic verified-delivery event:

```php
use Illuminate\Support\Facades\Event;
use Maxiewright\LaravelWipay\Events\WipayWebhookDeliveryVerified;

Event::listen(WipayWebhookDeliveryVerified::class, function (WipayWebhookDeliveryVerified $event): void {
    $delivery = $event->delivery;

    // $delivery->id, ->event, ->occurredAt, ->owner,
    // ->transactionId, ->orderId, and ->envelope (redacted).
});
```

For compatibility, the package also emits `WipayWebhookVerified` for a newly verified delivery, `WipayWebhookDuplicate` for an already-recorded delivery, and `WipayWebhookRejected` for a rejected delivery. These are distinct from `WipayPaymentVerified` and `WipayPaymentRejected`, which belong to browser return verification.

### Merchant webhook owner resolution

By default, `WipayWebhookOwnerResolver` resolves no owner, so webhooks use platform credentials. Applications that receive per-merchant endpoints should bind the contract to a resolver that selects a **candidate** owner from route context or another opaque public identifier:

```php
namespace App\Payments;

use App\Models\Shop;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Maxiewright\LaravelWipay\Contracts\WipayWebhookOwnerResolver;

final class RouteWebhookOwnerResolver implements WipayWebhookOwnerResolver
{
    public function resolve(Request $request): ?Model
    {
        $publicId = $request->route('shop');

        return is_string($publicId)
            ? Shop::query()->where('public_id', $publicId)->first()
            : null;
    }
}
```

```php
// In a service provider:
$this->app->singleton(
    \Maxiewright\LaravelWipay\Contracts\WipayWebhookOwnerResolver::class,
    \App\Payments\RouteWebhookOwnerResolver::class,
);
```

For example, configure a per-merchant route path such as `wipay/webhook/{shop:public_id}` and register that opaque public endpoint with WiPay. The resolver may select only a candidate; HMAC verification with that candidate's endpoint secret is what authorizes the delivery. Do not choose an arbitrary model class or ID from the payload, and do not regard payload JSON as trusted or parse it before signature verification.

## Testing

Use `Wipay::fake()` to avoid live HTTP calls and assert checkout fields.

```php
use Maxiewright\LaravelWipay\Data\WipayCheckout;
use Maxiewright\LaravelWipay\Facades\LaravelWipay as Wipay;

Wipay::fake()->checkoutUrl('https://tt.wipayfinancial.com/hosted-page/test');

$response = Wipay::platformCheckout(new WipayCheckout(
    orderId: 'TS-001',
    total: '99.00',
    responseUrl: 'https://app.test/wipay/return',
))->create();

expect($response->url())->toBe('https://tt.wipayfinancial.com/hosted-page/test');

Wipay::assertCheckoutCreated(
    fn (array $fields): bool => $fields['order_id'] === 'TS-001'
);
```

Run the package test suite with:

```bash
composer test
composer analyse
composer format
```

## License

The MIT License (MIT). Please see [License File](LICENSE.md) for more information.
