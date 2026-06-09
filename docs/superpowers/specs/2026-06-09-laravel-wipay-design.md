# Laravel WiPay Package Design

Date: 2026-06-09

## Goal

Build `maxiewright/laravel-wipay` as an opinionated WiPay hosted-payment gateway package for Caribbean Laravel apps.

The first consumers are TakeStock and Breezi. Both apps currently duplicate the same WiPay concerns: checkout payload building, sandbox/live configuration, hash verification, response parsing, redaction, and payment result handling. The package should replace that duplicated gateway code while leaving each app's domain logic in the app.

The package must support two separate payment contexts:

1. Platform payments, where the app owner/developer collects money for app-related activities such as subscriptions, onboarding, renewals, and billing.
2. Merchant payments, where a customer or merchant brings their own WiPay account and collects money directly from their customers. The app only facilitates checkout.

Platform credentials must never be used for merchant/customer checkout. If merchant credentials are missing or disabled, WiPay should be unavailable for that merchant flow and the consuming app should hide WiPay features.

## Sources

This design is based on:

- `solo://proj/35/scratchpad/wipay-caribbean-inte--45`
- `solo://proj/27/scratchpad/maxiewright-laravel--46`
- `solo://proj/27/scratchpad/maxiewright-laravel--44`
- TakeStock WiPay integration in `/Users/home/Herd/takestock`
- Breezi WiPay integration in `/Users/home/Herd/breezi`
- WiPay Odoo provider page: `https://apps.odoo.com/apps/modules/19.0/payment_mml_wipay`
- WiPay developer API page and linked API PDF: `https://wipaycaribbean.com/developers/apis`

## Package Boundary

The package owns gateway behavior:

- Hosted-payment checkout payload building.
- Server-side hosted checkout creation via WiPay's JSON `url` response.
- Direct form-post field generation for apps that render their own auto-submit form.
- Return and webhook hash verification.
- Config-based platform credentials for app-owner billing.
- Database-backed merchant credentials for customer-owned WiPay collection.
- Credential availability helpers.
- Result DTOs, events, redaction helpers, and fakes for tests.

The package does not own app domain behavior:

- Orders, invoices, subscriptions, provisioning, renewals, product catalogs, or ledgers.
- Branded merchant settings screens.
- Filament resources.
- Customer-facing checkout UX.
- Idempotency persistence against app-specific payment/order tables.

Consuming apps subscribe to package events or call package result APIs, then decide how to mark records paid, provision accounts, renew subscriptions, create audits, and prevent replay.

## Credential Modes

The package has two explicit credential modes.

### Platform Mode

Platform mode uses credentials from `config/wipay.php`.

It is used only for app-owner billing, such as:

- App subscriptions.
- Onboarding fees.
- Renewal invoices.
- Other payments owed to the app owner.

Platform checkout must be explicit:

```php
Wipay::platformCheckout($checkout)->create();
```

### Merchant Mode

Merchant mode uses encrypted credentials stored in the package table and attached to an app-owned model through a polymorphic owner relation.

It is used only when a merchant receives money directly in their own WiPay account.

Merchant checkout must be explicit:

```php
Wipay::merchantCheckout($shop, $checkout)->create();
```

Merchant mode never falls back to platform credentials. If the merchant has no enabled credentials for the requested environment and country, the package returns an unavailable result or throws a clear exception depending on which API method is used.

## Merchant Credential Storage

The package ships a migration and model for merchant-owned credentials.

Table: `wipay_merchant_credentials`

Fields:

- `id`
- `owner_type`
- `owner_id`
- `environment`, `sandbox` or `live`
- `country_code`, such as `TT`, `JM`, `BB`, `GY`, `GD`, `LC`, `AG`, `DM`, `VC`, or `KN`
- `currency`, such as `TTD`, `JMD`, `BBD`, `GYD`, `USD`, or `XCD`
- `account_number`
- `api_key`, encrypted
- `webhook_secret`, encrypted and nullable
- `fee_structure`, such as `merchant_absorb`, `customer_pay`, or `split`
- `origin`, nullable
- `payment_link_url`, nullable
- `scan_to_pay_url`, nullable
- `enabled`, boolean
- `last_verified_at`, nullable timestamp
- `created_at`
- `updated_at`

Uniqueness:

- One credential per `owner_type`, `owner_id`, `environment`, and `country_code`.

Merchant credential rows require an owner. Platform credentials live only in config, so a blank owner row must not be used as an implicit platform credential.

This gives the local apps one consistent storage shape while staying flexible enough for each app to attach WiPay credentials to a shop, user, team, tenant, vendor, business, or other owner model.

The package provides a model such as `WipayMerchantCredential` with encrypted casts for `api_key` and `webhook_secret`.

The package should also expose a repository/service API for app UI layers:

```php
Wipay::merchantCredentials()->availableFor($owner);
Wipay::merchantCredentials()->for($owner)->enable();
Wipay::merchantCredentials()->for($owner)->disable();
Wipay::merchantCredentials()->for($owner)->upsert($data);
```

The package does not render credential-management UI. Each app builds its own branded wrapper.

The optional `payment_link_url` and `scan_to_pay_url` fields let an app store dashboard-created WiPay links for merchants who want to share WiPay payment links or QR/scan-to-pay links instead of starting a strict hosted credit-card checkout. These links are not verified payment events by themselves; consuming apps should treat them as shareable payment instructions and keep related orders pending until the app receives a verified card return/webhook or a manual finance confirmation.

## Configuration

The publishable config file should include:

- Default `environment`.
- Default `country_code`.
- Default `currency`.
- Default `fee_structure`.
- Default `origin`.
- Platform `account_number`.
- Platform `api_key`.
- Platform `webhook_secret`.
- Platform `payment_link_url`.
- Platform `scan_to_pay_url`.
- Per-country endpoint map.
- Explicit `request_url` override.
- Webhook route settings.
- Hash total behavior or total candidate behavior.

The config should default to sandbox-friendly values where safe, while avoiding live-mode sandbox credentials.

Example shape:

```php
return [
    'environment' => env('WIPAY_ENVIRONMENT', 'sandbox'),
    'country_code' => env('WIPAY_COUNTRY_CODE', 'TT'),
    'currency' => env('WIPAY_CURRENCY', 'TTD'),
    'fee_structure' => env('WIPAY_FEE_STRUCTURE', 'merchant_absorb'),
    'origin' => env('WIPAY_ORIGIN', config('app.name')),

    'platform' => [
        'account_number' => env('WIPAY_ACCOUNT_NUMBER'),
        'api_key' => env('WIPAY_API_KEY'),
        'webhook_secret' => env('WIPAY_WEBHOOK_SECRET'),
        'payment_link_url' => env('WIPAY_PAYMENT_LINK_URL'),
        'scan_to_pay_url' => env('WIPAY_SCAN_TO_PAY_URL'),
    ],

    'markets' => [
        'TT' => [
            'request_url' => 'https://tt.wipayfinancial.com/plugins/payments/request',
            'currency' => 'TTD',
        ],
        'JM' => [
            'request_url' => 'https://jm.wipayfinancial.com/plugins/payments/request',
            'currency' => 'JMD',
        ],
        'BB' => [
            'request_url' => 'https://bb.wipayfinancial.com/plugins/payments/request',
            'currency' => 'BBD',
        ],
        'GY' => [
            'request_url' => 'https://gy.wipayfinancial.com/plugins/payments/request',
            'currency' => 'GYD',
        ],
    ],

    'webhook' => [
        'enabled' => false,
        'path' => 'wipay/webhook',
        'throttle' => '60,1',
    ],
];
```

The country map is a convenience, not a hard-coded limit. Apps must be able to override request URLs and currencies as WiPay's Caribbean coverage changes.

WiPay's public API PDF confirms payment request endpoints for BB, GY, JM, and TT and describes the new API as supporting BB, GY, JM, and TT with JMD, TTD, and USD. The Odoo provider page confirms a current third-party implementation for JM, TT, and BB with TTD, JMD, BBD, and USD. The package should ship verified defaults for BB/GY/JM/TT and remain configurable for any additional WiPay territory a merchant dashboard supports.

## DTOs

The package should use simple DTOs or value objects for the gateway surface.

### Checkout DTO

`WipayCheckout` should include:

- `orderId`
- `total`
- `responseUrl`
- `customerName`
- `customerPhone`
- `customerEmail`
- `data`
- `countryCode`
- `currency`
- `feeStructure`
- `origin`
- `avs`
- `cardType`

Phone should be treated as effectively required because existing WiPay plugin behavior indicates transactions can fail without it.

### Credentials DTO

`WipayCredentials` should include:

- `environment`
- `countryCode`
- `currency`
- `requestUrl`
- `accountNumber`
- `apiKey`
- `webhookSecret`
- `paymentLinkUrl`
- `scanToPayUrl`
- `feeStructure`
- `origin`

### Result DTO

`WipayResult` should include:

- `verified`
- `status`
- `message`
- `transactionId`
- `orderId`
- `total`
- `currency`
- `card`
- `date`
- `data`
- `hash`
- `hashVerified`
- `raw`
- `rejectionReason`
- `credentialMode`

The result should expose convenience methods such as `ok()`, `failed()`, `verified()`, and `rejected()`.

## Checkout Flow

The package supports two checkout output styles because TakeStock and Breezi currently use different WiPay handoffs.

### Hosted URL Creation

Breezi posts to WiPay from the server and redirects the browser to the returned hosted URL.

The package should support:

```php
$response = Wipay::merchantCheckout($owner, $checkout)->create();

return redirect()->away($response->url());
```

Internally this uses Laravel's HTTP client:

- `Http::asForm()`
- `acceptJson()`
- `withoutRedirecting()`
- configurable timeout
- POST to the resolved WiPay request URL

The response is valid only if WiPay returns a successful HTTP status and a non-empty JSON `url` string.

### Form Field Generation

TakeStock renders a form that posts directly to WiPay.

The package should support:

```php
$form = Wipay::platformCheckout($checkout)->form();

$form->action(); // WiPay request URL
$form->fields(); // hidden input fields
```

The same payload builder is used for hosted URL creation and direct form generation.

### WiPay Fields

The package builds these fields:

- `account_number`
- `avs`
- `country_code`
- `currency`
- `data`
- `environment`
- `fee_structure`
- `method`, always `credit_card` for v1
- `order_id`
- `origin`
- `response_url`
- `total`
- `name`
- `phone`
- `email`

Optional WiPay fields such as address/AVS details can be added later without changing the main API.

## Verification Flow

Return routes remain app-owned because each app has different UX after WiPay returns. The package provides verification helpers.

Example:

```php
$result = Wipay::verifyReturn($request, expected: [
    'order_id' => $order->number,
    'total' => $order->total,
    'currency' => $order->currency_code,
], mode: 'merchant', owner: $shop);
```

Verification checks:

- `status` is `success`.
- `transaction_id`, `total`, and `hash` exist.
- `order_id` matches an expected value when provided.
- `total` matches an expected value when provided.
- `currency` matches an expected value when provided.
- MD5 hash matches `transaction_id . total . secret`.
- Total hash candidates handle WiPay returning `3000` while the app expects or hashes `3000.00`.
- `data` is decoded robustly, including cases where WiPay wraps JSON as a string.

The response hash formula is confirmed for successful return verification: WiPay-compatible implementations verify `hash = md5(transaction_id . total . api_key)`, and WiPay's API documentation describes the API key as the private component used to recalculate the transaction MD5 signature. The package should still keep total normalization configurable/testable because fee structure and final-total formatting affect the `total` value used in the hash.

The package should support per-channel secrets:

- Return verification uses `api_key`.
- Webhook verification uses `webhook_secret` when configured.
- If `webhook_secret` is missing, webhook verification can fall back only if explicitly configured. It should not silently choose an unintended secret.

## Events

The package dispatches events carrying `WipayResult` and context:

- `WipayPaymentVerified`
- `WipayPaymentRejected`
- `WipayWebhookVerified`
- `WipayWebhookRejected`

Events are notification points, not domain actions. Consuming apps decide how to:

- Mark orders paid.
- Confirm commerce payments.
- Provision shops or accounts.
- Renew subscriptions.
- Persist audit rows.
- Prevent transaction replay.

## Webhook Route

The package should provide an optional webhook route.

Defaults:

- Disabled or configurable by default.
- Configurable path, default `wipay/webhook`.
- CSRF-exempt.
- Throttled.
- Always returns `200` for rejected or forged payloads.

The always-200 behavior mirrors TakeStock's hardened webhook: invalid payloads should be logged or emitted as rejected events, but they should not trigger retry storms from WiPay.

The webhook controller verifies the payload and dispatches verified/rejected events. It does not provision, mark orders paid, or write app-specific ledgers.

## Payment Links and Scan-to-Pay Links

WiPay dashboard-created payment links and scan-to-pay links should be supported as stored, shareable URLs for both credential modes:

- Platform links live in `config/wipay.php` for app-owner billing workflows.
- Merchant links live on `wipay_merchant_credentials` for merchant-owned payment workflows.

The package should expose helpers such as:

```php
Wipay::platformLinks()->paymentLink();
Wipay::platformLinks()->scanToPay();
Wipay::merchantLinks($owner)->paymentLink();
Wipay::merchantLinks($owner)->scanToPay();
```

These helpers only return configured links and availability state. They do not verify payment completion, because dashboard-created links are outside the hosted credit-card request/return flow. Apps using links should keep payments pending and rely on manual confirmation, future webhook support if WiPay provides it for links, or app-specific reconciliation.

Merchant link helpers follow the same hard separation as merchant checkout: if a merchant has no enabled credential row or no stored link, the link is unavailable and the package must not fall back to platform links.

## Redaction

The package provides a redaction helper for safe logging and audit payloads.

It strips secret-like keys recursively and case-insensitively, including:

- `hash`
- `api_key`
- `apikey`
- `api_secret`
- `password`
- `token`
- `signature`
- `secret`
- `webhook_secret`
- `authorization`
- `payment_link_url` when an app chooses to avoid storing public payment links in audit payloads
- `scan_to_pay_url` when an app chooses to avoid storing public scan-to-pay links in audit payloads

Apps can use this helper when storing raw WiPay return/webhook payloads in their own audit tables.

## Fake Driver and Testing API

The package should expose `Wipay::fake()` so consuming apps can test payment flows without network calls.

The fake should support:

- Returning a scripted hosted checkout URL.
- Simulating checkout creation failure.
- Asserting built request fields.
- Scripted verification success/failure.
- Avoiding calls to WiPay during app tests.

Possible API:

```php
Wipay::fake()
    ->checkoutUrl('https://tt.wipayfinancial.com/hosted-page/test')
    ->assertCheckoutCreated(fn (array $fields) => $fields['order_id'] === 'BRZ-001');
```

## Package Test Coverage

Package tests should cover:

- Config publishing and service provider registration.
- Merchant credential migration and model casts.
- `api_key` and `webhook_secret` encrypted at rest.
- Platform credential resolution.
- Merchant credential resolution.
- Missing or disabled merchant credentials never falling back to platform credentials.
- Platform payment link and scan-to-pay URL helpers.
- Merchant payment link and scan-to-pay URL helpers.
- Missing merchant links never falling back to platform links.
- One credential per owner/environment/country.
- Checkout payload building.
- Direct form field generation.
- Hosted checkout URL creation with `Http::fake()`.
- Hosted checkout failure behavior.
- Return hash verification pass/fail.
- Webhook hash verification pass/fail.
- Integer-vs-decimal total hash candidates.
- Expected order, amount, and currency mismatch rejection.
- Robust `data` decoding.
- Webhook route always returning `200` for rejected payloads.
- Event dispatching.
- Redaction helper.
- `Wipay::fake()` behavior.

## Migration Notes for TakeStock

TakeStock should move these package-owned concerns out of the app:

- `wipayRequest` payload building.
- Return hash verification.
- Webhook hash verification.
- Secret redaction helper.
- WiPay config block from `config/services.php` into published `config/wipay.php`.

TakeStock should keep these app-owned concerns:

- `SelfServiceRegistration`.
- `PaymentAudit`.
- Shop provisioning.
- Renewal logic.
- Idempotency checks against `wipay_transaction_id`.
- Signed review/return UX.

TakeStock's webhook route can either use the package route plus events or keep an app-owned controller that calls the package verifier.

## Migration Notes for Breezi

Breezi should move these package-owned concerns out of the app:

- Server-side hosted checkout creation in `requestWipayHostedCheckout`.
- WiPay config block from `config/services.php` into published `config/wipay.php`.
- Return hash verification.
- Integer-vs-decimal total hash candidates.
- Robust `data` decoding.

Breezi should keep these app-owned concerns:

- Commerce orders.
- Commerce payments.
- Subscription activation.
- Public checkout UX.
- Inertia responses.
- Transaction replay checks against `CommercePayment`.
- Branded admin/customer payment settings.

## Implementation Phases

1. Core config, service provider, DTOs, merchant credential migration/model, and credential resolvers.
2. Checkout builder, form generation, and hosted URL creation.
3. Return/webhook verification, events, redaction helper, and optional webhook route.
4. Fake driver and package test suite.
5. README documentation and migration notes for TakeStock and Breezi.

## Open Questions

- Confirm WiPay's production webhook hash shape. Current app code mirrors return hashing with a separate webhook secret, but this remains a WiPay-side detail to verify.
- Confirm whether WiPay exposes newer private APIs for payment links, QR, refunds, or status lookup. The v1 package assumes hosted payment request plus return/webhook verification only.
- Confirm exact country/currency support beyond the publicly documented BB/GY/JM/TT markets in active merchant dashboards.

These questions do not block v1 because the package will keep request URLs, markets, currencies, and hash behavior configurable.
