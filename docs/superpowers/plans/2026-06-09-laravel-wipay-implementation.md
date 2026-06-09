# Laravel WiPay Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Build the v1 `maxiewright/laravel-wipay` package with platform and merchant credential modes, hosted checkout creation, return/webhook verification, payment-link helpers, fakes, tests, and docs.

**Architecture:** Keep the package as a gateway plus credential-storage layer. Platform credentials resolve only from config; merchant credentials resolve only from encrypted owner-bound records. App-specific orders, payments, provisioning, and branded UI remain outside the package and interact through DTOs, results, events, and helper APIs.

**Tech Stack:** PHP 8.4, Laravel 11/12/13 components, Spatie Laravel Package Tools, Orchestra Testbench, Pest 4, Laravel HTTP client, Eloquent encrypted casts.

---

## Source Inputs

- Spec: `docs/superpowers/specs/2026-06-09-laravel-wipay-design.md`
- Solo todos: `167` core/storage, `169` checkout, `168` verification/docs/tests
- Existing apps inspected: `/Users/home/Herd/takestock`, `/Users/home/Herd/breezi`
- Source references: `https://apps.odoo.com/apps/modules/19.0/payment_mml_wipay`, `https://wipaycaribbean.com/developers/apis`

## File Map

- Modify `composer.json`: add Illuminate component dependencies used directly by the package.
- Modify `config/wipay.php`: publishable config for platform credentials, markets, webhooks, links, and hashing.
- Modify `src/LaravelWipayServiceProvider.php`: register config, migration, route, singleton services, and facade binding.
- Modify `src/LaravelWipay.php`: facade entrypoint for platform/merchant checkout, verification, credentials, links, and fakes.
- Create `routes/web.php`: optional webhook route registration.
- Create `database/migrations/create_wipay_merchant_credentials_table.php.stub`: merchant credential storage.
- Delete or ignore `database/migrations/create_wipay_table.php.stub` after replacing it.
- Create `src/Data/WipayCheckout.php`: checkout request DTO.
- Create `src/Data/WipayCredentials.php`: resolved credentials DTO.
- Create `src/Data/WipayCheckoutResponse.php`: hosted URL/form response DTO.
- Create `src/Data/WipayResult.php`: parsed verification result DTO.
- Create `src/Enums/WipayCredentialMode.php`: `platform` and `merchant`.
- Create `src/Enums/WipayResultStatus.php`: `success`, `failed`, `error`, `unknown`.
- Create `src/Models/WipayMerchantCredential.php`: encrypted credential model with owner morph.
- Create `src/Repositories/WipayMerchantCredentialRepository.php`: app-facing storage API.
- Create `src/Support/WipayConfig.php`: market/default config resolution.
- Create `src/Support/WipayPayloadBuilder.php`: shared WiPay field builder.
- Create `src/Support/WipayHashVerifier.php`: MD5 verifier and total candidates.
- Create `src/Support/WipayDataDecoder.php`: robust `data` decoder.
- Create `src/Support/WipayRedactor.php`: recursive secret redaction.
- Create `src/Support/WipayLinks.php`: platform and merchant link helper value object.
- Create `src/Support/FakeWipay.php`: test fake implementation.
- Create `src/Checkout/WipayCheckoutPending.php`: fluent checkout operation returned by `platformCheckout()` and `merchantCheckout()`.
- Create `src/Contracts/WipayCredentialResolver.php`: credential resolver contract.
- Create `src/Credentials/PlatformCredentialResolver.php`: config credential resolver.
- Create `src/Credentials/MerchantCredentialResolver.php`: database credential resolver.
- Create `src/Exceptions/WipayUnavailableException.php`: missing/disabled credential exception.
- Create `src/Exceptions/WipayRequestException.php`: failed hosted checkout exception.
- Create `src/Http/Controllers/WipayWebhookController.php`: optional always-200 webhook endpoint.
- Create `src/Events/WipayPaymentVerified.php`, `src/Events/WipayPaymentRejected.php`, `src/Events/WipayWebhookVerified.php`, `src/Events/WipayWebhookRejected.php`.
- Modify `tests/TestCase.php`: load package migrations and configure test database.
- Replace `tests/ExampleTest.php` with focused package tests or delete it.
- Create `tests/Feature/MerchantCredentialTest.php`.
- Create `tests/Feature/CheckoutTest.php`.
- Create `tests/Feature/VerificationTest.php`.
- Create `tests/Feature/WebhookRouteTest.php`.
- Create `tests/Feature/WipayFakeTest.php`.
- Modify `README.md`: install, config, platform vs merchant usage, links, events, testing, migration notes.

## Task 1: Package Dependencies, Config, Provider, and Test Harness

**Files:**
- Modify: `composer.json`
- Modify: `config/wipay.php`
- Modify: `src/LaravelWipayServiceProvider.php`
- Modify: `tests/TestCase.php`
- Test: `tests/Feature/ConfigTest.php`

- [ ] **Step 1: Write the failing config/provider test**

Create `tests/Feature/ConfigTest.php`:

```php
<?php

use Illuminate\Support\Facades\Route;
use Maxiewright\LaravelWipay\LaravelWipay;

it('publishes sane defaults and binds the package entrypoint', function (): void {
    expect(config('wipay.environment'))->toBe('sandbox')
        ->and(config('wipay.country_code'))->toBe('TT')
        ->and(config('wipay.currency'))->toBe('TTD')
        ->and(config('wipay.platform.account_number'))->toBeNull()
        ->and(config('wipay.platform.payment_link_url'))->toBeNull()
        ->and(config('wipay.markets.TT.request_url'))->toBe('https://tt.wipayfinancial.com/plugins/payments/request')
        ->and(app(LaravelWipay::class))->toBeInstanceOf(LaravelWipay::class);
});

it('does not register the webhook route when disabled', function (): void {
    config()->set('wipay.webhook.enabled', false);

    expect(Route::getRoutes()->getByName('wipay.webhook'))->toBeNull();
});
```

- [ ] **Step 2: Run the test to verify it fails**

Run:

```bash
composer test -- --filter=ConfigTest
```

Expected: FAIL because config keys and service bindings are incomplete.

- [ ] **Step 3: Update Composer dependencies**

Modify `composer.json` `require` to include components the package uses directly:

```json
"require": {
    "php": "^8.4",
    "illuminate/contracts": "^11.0||^12.0||^13.0",
    "illuminate/database": "^11.0||^12.0||^13.0",
    "illuminate/http": "^11.0||^12.0||^13.0",
    "illuminate/routing": "^11.0||^12.0||^13.0",
    "illuminate/support": "^11.0||^12.0||^13.0",
    "spatie/laravel-package-tools": "^1.16"
}
```

Run:

```bash
composer update illuminate/contracts illuminate/database illuminate/http illuminate/routing illuminate/support --with-all-dependencies
```

Expected: Composer resolves successfully and `composer.lock` updates if needed.

- [ ] **Step 4: Replace `config/wipay.php`**

Use this complete config:

```php
<?php

$environment = env('WIPAY_ENVIRONMENT', 'sandbox');

return [
    'environment' => $environment,
    'country_code' => env('WIPAY_COUNTRY_CODE', 'TT'),
    'currency' => env('WIPAY_CURRENCY', 'TTD'),
    'fee_structure' => env('WIPAY_FEE_STRUCTURE', 'merchant_absorb'),
    'origin' => env('WIPAY_ORIGIN', config('app.name', 'Laravel')),
    'timeout' => (int) env('WIPAY_TIMEOUT', 15),

    'platform' => [
        'account_number' => env('WIPAY_ACCOUNT_NUMBER', $environment === 'sandbox' ? '1234567890' : null),
        'api_key' => env('WIPAY_API_KEY', $environment === 'sandbox' ? '123' : null),
        'webhook_secret' => env('WIPAY_WEBHOOK_SECRET'),
        'payment_link_url' => env('WIPAY_PAYMENT_LINK_URL'),
        'scan_to_pay_url' => env('WIPAY_SCAN_TO_PAY_URL'),
    ],

    'markets' => [
        'BB' => [
            'request_url' => env('WIPAY_BB_REQUEST_URL', 'https://bb.wipayfinancial.com/plugins/payments/request'),
            'currency' => env('WIPAY_BB_CURRENCY', 'BBD'),
        ],
        'GY' => [
            'request_url' => env('WIPAY_GY_REQUEST_URL', 'https://gy.wipayfinancial.com/plugins/payments/request'),
            'currency' => env('WIPAY_GY_CURRENCY', 'GYD'),
        ],
        'JM' => [
            'request_url' => env('WIPAY_JM_REQUEST_URL', 'https://jm.wipayfinancial.com/plugins/payments/request'),
            'currency' => env('WIPAY_JM_CURRENCY', 'JMD'),
        ],
        'TT' => [
            'request_url' => env('WIPAY_TT_REQUEST_URL', 'https://tt.wipayfinancial.com/plugins/payments/request'),
            'currency' => env('WIPAY_TT_CURRENCY', 'TTD'),
        ],
    ],

    'request_url' => env('WIPAY_REQUEST_URL'),

    'webhook' => [
        'enabled' => (bool) env('WIPAY_WEBHOOK_ENABLED', false),
        'path' => env('WIPAY_WEBHOOK_PATH', 'wipay/webhook'),
        'throttle' => env('WIPAY_WEBHOOK_THROTTLE', '60,1'),
    ],

    'hash' => [
        'total_candidates' => true,
        'allow_webhook_api_key_fallback' => false,
    ],
];
```

- [ ] **Step 5: Update the service provider**

Replace `src/LaravelWipayServiceProvider.php` with:

```php
<?php

namespace Maxiewright\LaravelWipay;

use Maxiewright\LaravelWipay\Credentials\MerchantCredentialResolver;
use Maxiewright\LaravelWipay\Credentials\PlatformCredentialResolver;
use Maxiewright\LaravelWipay\Repositories\WipayMerchantCredentialRepository;
use Maxiewright\LaravelWipay\Support\WipayConfig;
use Spatie\LaravelPackageTools\Package;
use Spatie\LaravelPackageTools\PackageServiceProvider;

class LaravelWipayServiceProvider extends PackageServiceProvider
{
    public function configurePackage(Package $package): void
    {
        $package
            ->name('laravel-wipay')
            ->hasConfigFile()
            ->hasMigration('create_wipay_merchant_credentials')
            ->hasRoute('web');
    }

    public function packageRegistered(): void
    {
        $this->app->singleton(WipayConfig::class);
        $this->app->singleton(PlatformCredentialResolver::class);
        $this->app->singleton(MerchantCredentialResolver::class);
        $this->app->singleton(WipayMerchantCredentialRepository::class);
        $this->app->singleton(LaravelWipay::class);
    }
}
```

- [ ] **Step 6: Update the test harness**

Modify `tests/TestCase.php` `getEnvironmentSetUp()`:

```php
public function getEnvironmentSetUp($app)
{
    config()->set('database.default', 'testing');
    config()->set('database.connections.testing', [
        'driver' => 'sqlite',
        'database' => ':memory:',
        'prefix' => '',
    ]);
}
```

- [ ] **Step 7: Run the config test**

Run:

```bash
composer test -- --filter=ConfigTest
```

Expected: PASS.

- [ ] **Step 8: Commit**

```bash
git add composer.json composer.lock config/wipay.php src/LaravelWipayServiceProvider.php tests/TestCase.php tests/Feature/ConfigTest.php
git commit -m "Add WiPay package config and bindings"
```

## Task 2: DTOs, Merchant Credential Storage, and Credential Repository

**Files:**
- Create: `src/Data/WipayCheckout.php`
- Create: `src/Data/WipayCredentials.php`
- Create: `src/Data/WipayCheckoutResponse.php`
- Create: `src/Data/WipayResult.php`
- Create: `src/Enums/WipayCredentialMode.php`
- Create: `src/Enums/WipayResultStatus.php`
- Create: `src/Models/WipayMerchantCredential.php`
- Create: `src/Repositories/WipayMerchantCredentialRepository.php`
- Create: `database/migrations/create_wipay_merchant_credentials_table.php.stub`
- Delete: `database/migrations/create_wipay_table.php.stub`
- Test: `tests/Feature/MerchantCredentialTest.php`

- [ ] **Step 1: Write failing merchant credential tests**

Create `tests/Feature/MerchantCredentialTest.php`:

```php
<?php

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Maxiewright\LaravelWipay\Models\WipayMerchantCredential;
use Maxiewright\LaravelWipay\Repositories\WipayMerchantCredentialRepository;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Schema::create('shops', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
        $table->timestamps();
    });
});

it('stores merchant api keys encrypted and resolves availability', function (): void {
    $owner = new class extends \Illuminate\Database\Eloquent\Model {
        protected $table = 'shops';
        protected $guarded = [];
    };
    $owner->forceFill(['name' => 'Debe Doubles Stop'])->save();

    $repository = app(WipayMerchantCredentialRepository::class);

    $credential = $repository->for($owner)->upsert([
        'environment' => 'sandbox',
        'country_code' => 'TT',
        'currency' => 'TTD',
        'account_number' => '1234567890',
        'api_key' => 'merchant-secret',
        'webhook_secret' => 'merchant-webhook',
        'fee_structure' => 'merchant_absorb',
        'origin' => 'TakeStock',
        'payment_link_url' => 'https://tt.wipayfinancial.com/to_me/debe',
        'scan_to_pay_url' => 'https://tt.wipayfinancial.com/scan2pay/debe',
        'enabled' => true,
    ]);

    $raw = DB::table('wipay_merchant_credentials')->whereKey($credential->id)->first();

    expect($raw->api_key)->not->toBe('merchant-secret')
        ->and($credential->fresh()->api_key)->toBe('merchant-secret')
        ->and($repository->availableFor($owner))->toBeTrue();
});

it('keeps one credential per owner environment and country', function (): void {
    $owner = new class extends \Illuminate\Database\Eloquent\Model {
        protected $table = 'shops';
        protected $guarded = [];
    };
    $owner->forceFill(['name' => 'Breezi Customer'])->save();

    $repository = app(WipayMerchantCredentialRepository::class);

    $first = $repository->for($owner)->upsert([
        'environment' => 'sandbox',
        'country_code' => 'TT',
        'currency' => 'TTD',
        'account_number' => '1234567890',
        'api_key' => 'one',
        'enabled' => false,
    ]);

    $second = $repository->for($owner)->upsert([
        'environment' => 'sandbox',
        'country_code' => 'TT',
        'currency' => 'TTD',
        'account_number' => '9999999999',
        'api_key' => 'two',
        'enabled' => true,
    ]);

    expect($second->id)->toBe($first->id)
        ->and(WipayMerchantCredential::query()->count())->toBe(1)
        ->and($second->fresh()->account_number)->toBe('9999999999');
});
```

- [ ] **Step 2: Run the test to verify it fails**

Run:

```bash
composer test -- --filter=MerchantCredentialTest
```

Expected: FAIL because the model, repository, and migration do not exist.

- [ ] **Step 3: Create DTO and enum classes**

Create the DTOs as readonly classes with constructor-promoted properties:

```php
<?php

namespace Maxiewright\LaravelWipay\Data;

final readonly class WipayCheckout
{
    public function __construct(
        public string $orderId,
        public string|float|int $total,
        public string $responseUrl,
        public ?string $customerName = null,
        public ?string $customerPhone = null,
        public ?string $customerEmail = null,
        public array|string|null $data = null,
        public ?string $countryCode = null,
        public ?string $currency = null,
        public ?string $feeStructure = null,
        public ?string $origin = null,
        public bool $avs = false,
        public ?string $cardType = null,
    ) {}
}
```

Create `src/Data/WipayCredentials.php`:

```php
<?php

namespace Maxiewright\LaravelWipay\Data;

use Maxiewright\LaravelWipay\Enums\WipayCredentialMode;

final readonly class WipayCredentials
{
    public function __construct(
        public WipayCredentialMode $mode,
        public string $environment,
        public string $countryCode,
        public string $currency,
        public string $requestUrl,
        public string $accountNumber,
        public string $apiKey,
        public ?string $webhookSecret = null,
        public ?string $paymentLinkUrl = null,
        public ?string $scanToPayUrl = null,
        public string $feeStructure = 'merchant_absorb',
        public string $origin = 'Laravel',
    ) {}
}
```

Create `src/Data/WipayCheckoutResponse.php`:

```php
<?php

namespace Maxiewright\LaravelWipay\Data;

final readonly class WipayCheckoutResponse
{
    /**
     * @param  array<string, string>  $fields
     * @param  array<string, mixed>  $raw
     */
    public function __construct(
        public string $action,
        public array $fields,
        public ?string $url = null,
        public array $raw = [],
    ) {}

    public function url(): ?string
    {
        return $this->url;
    }

    public function action(): string
    {
        return $this->action;
    }

    /**
     * @return array<string, string>
     */
    public function fields(): array
    {
        return $this->fields;
    }
}
```

Create `src/Enums/WipayCredentialMode.php`:

```php
<?php

namespace Maxiewright\LaravelWipay\Enums;

enum WipayCredentialMode: string
{
    case Platform = 'platform';
    case Merchant = 'merchant';
}
```

Create `src/Enums/WipayResultStatus.php`:

```php
<?php

namespace Maxiewright\LaravelWipay\Enums;

enum WipayResultStatus: string
{
    case Success = 'success';
    case Failed = 'failed';
    case Error = 'error';
    case Unknown = 'unknown';
}
```

Create `src/Data/WipayResult.php`:

```php
<?php

namespace Maxiewright\LaravelWipay\Data;

use Maxiewright\LaravelWipay\Enums\WipayCredentialMode;
use Maxiewright\LaravelWipay\Enums\WipayResultStatus;

final readonly class WipayResult
{
    /**
     * @param  array<string, mixed>|string|null  $data
     * @param  array<string, mixed>  $raw
     */
    public function __construct(
        public bool $verified,
        public WipayResultStatus $status,
        public ?string $message = null,
        public ?string $transactionId = null,
        public ?string $orderId = null,
        public ?string $total = null,
        public ?string $currency = null,
        public ?string $card = null,
        public ?string $date = null,
        public array|string|null $data = null,
        public ?string $hash = null,
        public bool $hashVerified = false,
        public array $raw = [],
        public ?string $rejectionReason = null,
        public WipayCredentialMode $credentialMode = WipayCredentialMode::Platform,
    ) {}

    public function ok(): bool
    {
        return $this->verified && $this->status === WipayResultStatus::Success;
    }

    public function verified(): bool
    {
        return $this->verified;
    }

    public function rejected(): bool
    {
        return ! $this->verified;
    }

    public function failed(): bool
    {
        return $this->status !== WipayResultStatus::Success;
    }
}
```

- [ ] **Step 4: Create the merchant credential migration**

Create `database/migrations/create_wipay_merchant_credentials_table.php.stub`:

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('wipay_merchant_credentials', function (Blueprint $table): void {
            $table->id();
            $table->morphs('owner');
            $table->string('environment', 16)->default('sandbox');
            $table->string('country_code', 8)->default('TT');
            $table->string('currency', 8)->default('TTD');
            $table->string('account_number');
            $table->encryptedText('api_key');
            $table->encryptedText('webhook_secret')->nullable();
            $table->string('fee_structure')->default('merchant_absorb');
            $table->string('origin')->nullable();
            $table->string('payment_link_url', 500)->nullable();
            $table->string('scan_to_pay_url', 500)->nullable();
            $table->boolean('enabled')->default(false);
            $table->timestamp('last_verified_at')->nullable();
            $table->timestamps();

            $table->unique(['owner_type', 'owner_id', 'environment', 'country_code'], 'wipay_owner_environment_country_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('wipay_merchant_credentials');
    }
};
```

Delete `database/migrations/create_wipay_table.php.stub`.

- [ ] **Step 5: Create the model and repository**

Create `src/Models/WipayMerchantCredential.php`:

```php
<?php

namespace Maxiewright\LaravelWipay\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class WipayMerchantCredential extends Model
{
    protected $guarded = [];

    protected $casts = [
        'api_key' => 'encrypted',
        'webhook_secret' => 'encrypted',
        'enabled' => 'boolean',
        'last_verified_at' => 'datetime',
    ];

    public function owner(): MorphTo
    {
        return $this->morphTo();
    }
}
```

Create `src/Repositories/WipayMerchantCredentialRepository.php`:

```php
<?php

namespace Maxiewright\LaravelWipay\Repositories;

use Illuminate\Database\Eloquent\Model;
use Maxiewright\LaravelWipay\Models\WipayMerchantCredential;

class WipayMerchantCredentialRepository
{
    public function __construct(private ?Model $owner = null) {}

    public function for(Model $owner): self
    {
        return new self($owner);
    }

    public function availableFor(Model $owner, ?string $environment = null, ?string $countryCode = null): bool
    {
        return $this->queryFor($owner, $environment, $countryCode)
            ->where('enabled', true)
            ->exists();
    }

    public function enabledCredential(?string $environment = null, ?string $countryCode = null): ?WipayMerchantCredential
    {
        $this->assertOwner();

        return $this->queryFor($this->owner, $environment, $countryCode)
            ->where('enabled', true)
            ->latest('updated_at')
            ->first();
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function upsert(array $attributes): WipayMerchantCredential
    {
        $this->assertOwner();

        $environment = (string) ($attributes['environment'] ?? config('wipay.environment', 'sandbox'));
        $countryCode = strtoupper((string) ($attributes['country_code'] ?? config('wipay.country_code', 'TT')));

        return WipayMerchantCredential::query()->updateOrCreate([
            'owner_type' => $this->owner->getMorphClass(),
            'owner_id' => $this->owner->getKey(),
            'environment' => $environment,
            'country_code' => $countryCode,
        ], [
            ...$attributes,
            'currency' => strtoupper((string) ($attributes['currency'] ?? config('wipay.currency', 'TTD'))),
        ]);
    }

    public function enable(): WipayMerchantCredential
    {
        $credential = $this->enabledCredential() ?? $this->latestCredential();
        $credential->forceFill(['enabled' => true])->save();

        return $credential->refresh();
    }

    public function disable(): WipayMerchantCredential
    {
        $credential = $this->latestCredential();
        $credential->forceFill(['enabled' => false])->save();

        return $credential->refresh();
    }

    private function latestCredential(): WipayMerchantCredential
    {
        $this->assertOwner();

        return $this->queryFor($this->owner)->latest('updated_at')->firstOrFail();
    }

    private function queryFor(Model $owner, ?string $environment = null, ?string $countryCode = null)
    {
        return WipayMerchantCredential::query()
            ->where('owner_type', $owner->getMorphClass())
            ->where('owner_id', $owner->getKey())
            ->when($environment, fn ($query) => $query->where('environment', $environment))
            ->when($countryCode, fn ($query) => $query->where('country_code', strtoupper($countryCode)));
    }

    private function assertOwner(): void
    {
        if (! $this->owner instanceof Model || ! $this->owner->exists) {
            throw new \LogicException('A persisted merchant owner is required.');
        }
    }
}
```

- [ ] **Step 6: Run the merchant credential test**

Run:

```bash
composer test -- --filter=MerchantCredentialTest
```

Expected: PASS.

- [ ] **Step 7: Commit**

```bash
git add src/Data src/Enums src/Models src/Repositories database/migrations tests/Feature/MerchantCredentialTest.php
git commit -m "Add merchant WiPay credential storage"
```

## Task 3: Credential Resolution and Payment Link Helpers

**Files:**
- Create: `src/Support/WipayConfig.php`
- Create: `src/Contracts/WipayCredentialResolver.php`
- Create: `src/Credentials/PlatformCredentialResolver.php`
- Create: `src/Credentials/MerchantCredentialResolver.php`
- Create: `src/Support/WipayLinks.php`
- Create: `src/Exceptions/WipayUnavailableException.php`
- Modify: `src/LaravelWipay.php`
- Test: `tests/Feature/CredentialResolverTest.php`

- [ ] **Step 1: Write failing resolver and link tests**

Create `tests/Feature/CredentialResolverTest.php`:

```php
<?php

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Maxiewright\LaravelWipay\Data\WipayCheckout;
use Maxiewright\LaravelWipay\Exceptions\WipayUnavailableException;
use Maxiewright\LaravelWipay\Repositories\WipayMerchantCredentialRepository;
use Maxiewright\LaravelWipay\Facades\LaravelWipay as Wipay;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Schema::create('shops', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
        $table->timestamps();
    });
});

function resolverOwner(): \Illuminate\Database\Eloquent\Model
{
    $owner = new class extends \Illuminate\Database\Eloquent\Model {
        protected $table = 'shops';
        protected $guarded = [];
    };

    $owner->forceFill(['name' => 'Merchant'])->save();

    return $owner;
}

it('resolves platform credentials and links from config', function (): void {
    config()->set('wipay.platform.account_number', '1234567890');
    config()->set('wipay.platform.api_key', '123');
    config()->set('wipay.platform.payment_link_url', 'https://tt.wipayfinancial.com/to_me/platform');
    config()->set('wipay.platform.scan_to_pay_url', 'https://tt.wipayfinancial.com/scan2pay/platform');

    $checkout = new WipayCheckout('TS-001', '99.00', 'https://app.test/return');
    $fields = Wipay::platformCheckout($checkout)->fields();

    expect($fields['account_number'])->toBe('1234567890')
        ->and(Wipay::platformLinks()->paymentLink())->toBe('https://tt.wipayfinancial.com/to_me/platform')
        ->and(Wipay::platformLinks()->scanToPay())->toBe('https://tt.wipayfinancial.com/scan2pay/platform');
});

it('resolves merchant credentials and links from enabled owner records', function (): void {
    $owner = resolverOwner();

    app(WipayMerchantCredentialRepository::class)->for($owner)->upsert([
        'environment' => 'sandbox',
        'country_code' => 'TT',
        'currency' => 'TTD',
        'account_number' => '9999999999',
        'api_key' => 'merchant-key',
        'payment_link_url' => 'https://tt.wipayfinancial.com/to_me/merchant',
        'scan_to_pay_url' => 'https://tt.wipayfinancial.com/scan2pay/merchant',
        'enabled' => true,
    ]);

    $checkout = new WipayCheckout('MER-001', '25.00', 'https://merchant.test/return');
    $fields = Wipay::merchantCheckout($owner, $checkout)->fields();

    expect($fields['account_number'])->toBe('9999999999')
        ->and(Wipay::merchantLinks($owner)->paymentLink())->toBe('https://tt.wipayfinancial.com/to_me/merchant')
        ->and(Wipay::merchantLinks($owner)->scanToPay())->toBe('https://tt.wipayfinancial.com/scan2pay/merchant');
});

it('does not fall back to platform credentials or links for missing merchant credentials', function (): void {
    config()->set('wipay.platform.account_number', '1234567890');
    config()->set('wipay.platform.payment_link_url', 'https://tt.wipayfinancial.com/to_me/platform');
    $owner = resolverOwner();
    $checkout = new WipayCheckout('MER-002', '25.00', 'https://merchant.test/return');

    expect(fn () => Wipay::merchantCheckout($owner, $checkout)->fields())
        ->toThrow(WipayUnavailableException::class);

    expect(Wipay::merchantLinks($owner)->paymentLink())->toBeNull();
});
```

- [ ] **Step 2: Run the test to verify it fails**

Run:

```bash
composer test -- --filter=CredentialResolverTest
```

Expected: FAIL because resolvers and link helpers do not exist.

- [ ] **Step 3: Implement resolvers**

Create the resolver contract:

```php
<?php

namespace Maxiewright\LaravelWipay\Contracts;

use Illuminate\Database\Eloquent\Model;
use Maxiewright\LaravelWipay\Data\WipayCheckout;
use Maxiewright\LaravelWipay\Data\WipayCredentials;

interface WipayCredentialResolver
{
    public function resolve(?WipayCheckout $checkout = null, ?Model $owner = null): WipayCredentials;
}
```

Create `src/Exceptions/WipayUnavailableException.php`:

```php
<?php

namespace Maxiewright\LaravelWipay\Exceptions;

use RuntimeException;

class WipayUnavailableException extends RuntimeException {}
```

Create `PlatformCredentialResolver` from `config('wipay.platform')` and `WipayConfig::requestUrlFor($countryCode)`. Create `MerchantCredentialResolver` from `WipayMerchantCredentialRepository::for($owner)->enabledCredential()`. Merchant resolver must throw `WipayUnavailableException('WiPay merchant credentials are not configured or enabled.')` when no enabled record exists.

- [ ] **Step 4: Implement link helpers**

Create `src/Support/WipayLinks.php`:

```php
<?php

namespace Maxiewright\LaravelWipay\Support;

final readonly class WipayLinks
{
    public function __construct(
        private ?string $paymentLinkUrl,
        private ?string $scanToPayUrl,
    ) {}

    public function paymentLink(): ?string
    {
        return $this->paymentLinkUrl;
    }

    public function scanToPay(): ?string
    {
        return $this->scanToPayUrl;
    }

    public function hasPaymentLink(): bool
    {
        return filled($this->paymentLinkUrl);
    }

    public function hasScanToPay(): bool
    {
        return filled($this->scanToPayUrl);
    }
}
```

- [ ] **Step 5: Update `LaravelWipay` entrypoint**

Add:

```php
public function merchantCredentials(): WipayMerchantCredentialRepository;
public function platformLinks(): WipayLinks;
public function merchantLinks(Model $owner): WipayLinks;
```

`merchantLinks()` must use the merchant resolver and never inspect platform config.

- [ ] **Step 6: Run resolver tests**

Run:

```bash
composer test -- --filter=CredentialResolverTest
```

Expected: PASS.

- [ ] **Step 7: Commit**

```bash
git add src/Contracts src/Credentials src/Exceptions src/Support/WipayConfig.php src/Support/WipayLinks.php src/LaravelWipay.php tests/Feature/CredentialResolverTest.php
git commit -m "Add WiPay credential resolution"
```

## Task 4: Checkout Payloads, Direct Forms, and Hosted URL Creation

**Files:**
- Create: `src/Checkout/WipayCheckoutPending.php`
- Create: `src/Support/WipayPayloadBuilder.php`
- Create: `src/Exceptions/WipayRequestException.php`
- Modify: `src/LaravelWipay.php`
- Test: `tests/Feature/CheckoutTest.php`

- [ ] **Step 1: Write failing checkout tests**

Create `tests/Feature/CheckoutTest.php`:

```php
<?php

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Maxiewright\LaravelWipay\Data\WipayCheckout;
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

function checkoutOwner(): \Illuminate\Database\Eloquent\Model
{
    $owner = new class extends \Illuminate\Database\Eloquent\Model {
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
    ))->fields();

    expect($fields)->toMatchArray([
        'account_number' => '1234567890',
        'avs' => '0',
        'country_code' => 'TT',
        'currency' => 'TTD',
        'environment' => 'sandbox',
        'fee_structure' => 'merchant_absorb',
        'method' => 'credit_card',
        'order_id' => 'TS-001',
        'response_url' => 'https://app.test/wipay/return',
        'total' => '99.00',
        'name' => 'Anita Mohammed',
        'phone' => '+18687771111',
        'email' => 'anita@example.com',
    ])->and($fields['data'])->toBe(json_encode(['registration_uuid' => 'abc'], JSON_THROW_ON_ERROR));
});

it('creates a hosted checkout URL with Laravel HTTP client', function (): void {
    Http::fake([
        'https://tt.wipayfinancial.com/plugins/payments/request' => Http::response([
            'url' => 'https://tt.wipayfinancial.com/hosted-page/test',
        ]),
    ]);

    $response = Wipay::platformCheckout(new WipayCheckout('BRZ-001', '299.00', 'https://app.test/return'))->create();

    expect($response->url())->toBe('https://tt.wipayfinancial.com/hosted-page/test');
    Http::assertSent(fn ($request): bool => $request->url() === 'https://tt.wipayfinancial.com/plugins/payments/request'
        && $request['order_id'] === 'BRZ-001');
});

it('throws unavailable when merchant checkout has no enabled credentials', function (): void {
    expect(fn () => Wipay::merchantCheckout(checkoutOwner(), new WipayCheckout('MER-001', '25.00', 'https://app.test/return'))->fields())
        ->toThrow(WipayUnavailableException::class);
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

    $fields = Wipay::merchantCheckout($owner, new WipayCheckout('MER-002', '25.00', 'https://merchant.test/return'))->fields();

    expect($fields['account_number'])->toBe('9999999999')
        ->and($fields['order_id'])->toBe('MER-002');
});
```

- [ ] **Step 2: Run checkout tests to verify failure**

Run:

```bash
composer test -- --filter=CheckoutTest
```

Expected: FAIL because checkout builder classes do not exist.

- [ ] **Step 3: Implement payload builder**

Create `src/Support/WipayPayloadBuilder.php`:

```php
<?php

namespace Maxiewright\LaravelWipay\Support;

use JsonException;
use Maxiewright\LaravelWipay\Data\WipayCheckout;
use Maxiewright\LaravelWipay\Data\WipayCredentials;

class WipayPayloadBuilder
{
    /**
     * @return array<string, string>
     *
     * @throws JsonException
     */
    public function build(WipayCheckout $checkout, WipayCredentials $credentials): array
    {
        return array_filter([
            'account_number' => $credentials->accountNumber,
            'avs' => $checkout->avs ? '1' : '0',
            'country_code' => $checkout->countryCode ?? $credentials->countryCode,
            'currency' => $checkout->currency ?? $credentials->currency,
            'data' => $this->encodeData($checkout->data),
            'environment' => $credentials->environment,
            'fee_structure' => $checkout->feeStructure ?? $credentials->feeStructure,
            'method' => 'credit_card',
            'order_id' => $checkout->orderId,
            'origin' => $checkout->origin ?? $credentials->origin,
            'response_url' => $checkout->responseUrl,
            'total' => number_format((float) $checkout->total, 2, '.', ''),
            'name' => $checkout->customerName,
            'phone' => $checkout->customerPhone,
            'email' => $checkout->customerEmail,
            'card_type' => $checkout->cardType,
        ], fn (?string $value): bool => $value !== null && $value !== '');
    }

    private function encodeData(array|string|null $data): ?string
    {
        if ($data === null) {
            return null;
        }

        return is_array($data) ? json_encode($data, JSON_THROW_ON_ERROR) : $data;
    }
}
```

- [ ] **Step 4: Implement checkout pending operation**

Create `WipayCheckoutPending` with:

```php
public function fields(): array;
public function form(): WipayCheckoutResponse;
public function create(): WipayCheckoutResponse;
```

`create()` must use:

```php
$response = Http::asForm()
    ->acceptJson()
    ->withoutRedirecting()
    ->timeout((int) config('wipay.timeout', 15))
    ->post($credentials->requestUrl, $fields);
```

Return `WipayCheckoutResponse` with `url: null` when response is unsuccessful or JSON `url` is missing.

- [ ] **Step 5: Update `LaravelWipay`**

Add:

```php
public function platformCheckout(WipayCheckout $checkout): WipayCheckoutPending;
public function merchantCheckout(Model $owner, WipayCheckout $checkout): WipayCheckoutPending;
```

- [ ] **Step 6: Run checkout tests**

Run:

```bash
composer test -- --filter=CheckoutTest
```

Expected: PASS.

- [ ] **Step 7: Commit**

```bash
git add src/Checkout src/Support/WipayPayloadBuilder.php src/Exceptions/WipayRequestException.php src/LaravelWipay.php tests/Feature/CheckoutTest.php
git commit -m "Add WiPay checkout creation"
```

## Task 5: Return/Webhook Verification, Events, Redaction, and Route

**Files:**
- Create: `src/Support/WipayHashVerifier.php`
- Create: `src/Support/WipayDataDecoder.php`
- Create: `src/Support/WipayRedactor.php`
- Create: `src/Events/WipayPaymentVerified.php`
- Create: `src/Events/WipayPaymentRejected.php`
- Create: `src/Events/WipayWebhookVerified.php`
- Create: `src/Events/WipayWebhookRejected.php`
- Create: `src/Http/Controllers/WipayWebhookController.php`
- Create: `routes/web.php`
- Modify: `src/LaravelWipay.php`
- Test: `tests/Feature/VerificationTest.php`
- Test: `tests/Feature/WebhookRouteTest.php`

- [ ] **Step 1: Write failing verification tests**

Create `tests/Feature/VerificationTest.php` with these concrete cases:

```php
<?php

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Maxiewright\LaravelWipay\Facades\LaravelWipay as Wipay;
use Maxiewright\LaravelWipay\Repositories\WipayMerchantCredentialRepository;
use Maxiewright\LaravelWipay\Support\WipayRedactor;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    config()->set('wipay.platform.api_key', '123');

    Schema::create('shops', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
        $table->timestamps();
    });
});

it('verifies a successful platform return hash', function (): void {
    $transactionId = 'SB-12-1-TS-001-20260609120000';
    $result = Wipay::verifyReturn([
        'status' => 'success',
        'transaction_id' => $transactionId,
        'order_id' => 'TS-001',
        'total' => '99.00',
        'currency' => 'TTD',
        'hash' => md5($transactionId.'99.00'.'123'),
    ], expected: ['order_id' => 'TS-001', 'total' => '99.00', 'currency' => 'TTD']);

    expect($result->ok())->toBeTrue()
        ->and($result->hashVerified)->toBeTrue();
});

it('verifies integer total when hash used decimal candidate', function (): void {
    $transactionId = 'SB-12-1-BRZ-001-20260609120000';
    $result = Wipay::verifyReturn([
        'status' => 'success',
        'transaction_id' => $transactionId,
        'order_id' => 'BRZ-001',
        'total' => '3000',
        'currency' => 'TTD',
        'hash' => md5($transactionId.'3000.00'.'123'),
    ], expected: ['order_id' => 'BRZ-001', 'total' => '3000.00', 'currency' => 'TTD']);

    expect($result->ok())->toBeTrue();
});

it('rejects amount and currency mismatches', function (): void {
    $transactionId = 'SB-12-1-BAD-001-20260609120000';

    $amount = Wipay::verifyReturn([
        'status' => 'success',
        'transaction_id' => $transactionId,
        'order_id' => 'BAD-001',
        'total' => '9.00',
        'currency' => 'TTD',
        'hash' => md5($transactionId.'9.00'.'123'),
    ], expected: ['order_id' => 'BAD-001', 'total' => '99.00', 'currency' => 'TTD']);

    $currency = Wipay::verifyReturn([
        'status' => 'success',
        'transaction_id' => $transactionId,
        'order_id' => 'BAD-001',
        'total' => '99.00',
        'currency' => 'USD',
        'hash' => md5($transactionId.'99.00'.'123'),
    ], expected: ['order_id' => 'BAD-001', 'total' => '99.00', 'currency' => 'TTD']);

    expect($amount->rejected())->toBeTrue()
        ->and($currency->rejected())->toBeTrue();
});

it('decodes wrapped custom data and redacts secrets recursively', function (): void {
    $transactionId = 'SB-12-1-DATA-001-20260609120000';
    $data = json_encode(json_encode(['order_id' => 10, 'order_number' => 'DATA-001'], JSON_THROW_ON_ERROR), JSON_THROW_ON_ERROR);

    $result = Wipay::verifyReturn([
        'status' => 'success',
        'transaction_id' => $transactionId,
        'order_id' => 'DATA-001',
        'total' => '99.00',
        'currency' => 'TTD',
        'hash' => md5($transactionId.'99.00'.'123'),
        'data' => $data,
    ]);

    expect($result->data)->toBe(['order_id' => 10, 'order_number' => 'DATA-001'])
        ->and(WipayRedactor::redact(['hash' => 'x', 'nested' => ['api_key' => 'y', 'kept' => 'z']]))
        ->toBe(['nested' => ['kept' => 'z']]);
});
```

- [ ] **Step 2: Write failing webhook route tests**

Create `tests/Feature/WebhookRouteTest.php` with route registration, always-200 rejection, and event dispatch assertions using `Event::fake()` and `post('/wipay/webhook', $payload)->assertOk()`.

- [ ] **Step 3: Run verification tests to verify failure**

Run:

```bash
composer test -- --filter='VerificationTest|WebhookRouteTest'
```

Expected: FAIL because verification classes and route do not exist.

- [ ] **Step 4: Implement hash verifier**

Create `src/Support/WipayHashVerifier.php`:

```php
<?php

namespace Maxiewright\LaravelWipay\Support;

class WipayHashVerifier
{
    public function verify(string $transactionId, string $total, string $secret, string $hash): bool
    {
        foreach ($this->totalCandidates($total) as $candidate) {
            if (hash_equals(md5($transactionId.$candidate.$secret), strtolower($hash))) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return list<string>
     */
    public function totalCandidates(string $total): array
    {
        $candidates = [$total];

        if (is_numeric($total)) {
            $candidates[] = number_format((float) $total, 2, '.', '');
        }

        return array_values(array_unique($candidates));
    }
}
```

- [ ] **Step 5: Implement data decoder and redactor**

Create `src/Support/WipayDataDecoder.php`:

```php
<?php

namespace Maxiewright\LaravelWipay\Support;

class WipayDataDecoder
{
    public function decode(?string $data): array|string|null
    {
        if ($data === null || trim($data) === '') {
            return null;
        }

        $decoded = $data;

        for ($attempt = 0; $attempt < 3; $attempt++) {
            $candidate = json_decode($decoded, true);

            if (json_last_error() !== JSON_ERROR_NONE) {
                return $decoded;
            }

            if (is_array($candidate)) {
                return $candidate;
            }

            if ($candidate === null) {
                return null;
            }

            if (! is_string($candidate)) {
                return (string) $candidate;
            }

            $decoded = $candidate;
        }

        return $decoded;
    }
}
```

Create `src/Support/WipayRedactor.php`:

```php
<?php

namespace Maxiewright\LaravelWipay\Support;

class WipayRedactor
{
    private const SENSITIVE_KEYS = [
        'hash', 'api_key', 'apikey', 'api_secret', 'password', 'token',
        'signature', 'secret', 'webhook_secret', 'authorization',
        'payment_link_url', 'scan_to_pay_url',
    ];

    /**
     * @param  array<array-key, mixed>  $payload
     * @return array<array-key, mixed>
     */
    public static function redact(array $payload): array
    {
        $redacted = [];

        foreach ($payload as $key => $value) {
            if (is_string($key) && in_array(strtolower($key), self::SENSITIVE_KEYS, true)) {
                continue;
            }

            $redacted[$key] = is_array($value) ? self::redact($value) : $value;
        }

        return $redacted;
    }
}
```

- [ ] **Step 6: Implement `verifyReturn()` and `verifyWebhook()`**

Add methods to `LaravelWipay` with these signatures:

```php
public function verifyReturn(Request|array $request, array $expected = [], string $mode = 'platform', ?Model $owner = null): WipayResult;
public function verifyWebhook(Request|array $request, array $expected = [], string $mode = 'platform', ?Model $owner = null): WipayResult;
```

Verification must produce rejected `WipayResult` objects rather than throwing for bad payloads. Set `rejectionReason` to one of: `missing_secret`, `missing_required_field`, `status_not_success`, `order_mismatch`, `amount_mismatch`, `currency_mismatch`, or `hash_mismatch`.

- [ ] **Step 7: Implement events and webhook route**

`routes/web.php`:

```php
<?php

use Illuminate\Support\Facades\Route;
use Maxiewright\LaravelWipay\Http\Controllers\WipayWebhookController;

if (config('wipay.webhook.enabled')) {
    Route::post(config('wipay.webhook.path', 'wipay/webhook'), WipayWebhookController::class)
        ->middleware('throttle:'.config('wipay.webhook.throttle', '60,1'))
        ->name('wipay.webhook');
}
```

The controller always returns `response('', 200)` after dispatching verified or rejected events.

- [ ] **Step 8: Run verification tests**

Run:

```bash
composer test -- --filter='VerificationTest|WebhookRouteTest'
```

Expected: PASS.

- [ ] **Step 9: Commit**

```bash
git add src/Support/WipayHashVerifier.php src/Support/WipayDataDecoder.php src/Support/WipayRedactor.php src/Events src/Http routes/web.php src/LaravelWipay.php tests/Feature/VerificationTest.php tests/Feature/WebhookRouteTest.php
git commit -m "Add WiPay verification and webhook handling"
```

## Task 6: Fake Driver, README, Cleanup, and Full Verification

**Files:**
- Create: `src/Support/FakeWipay.php`
- Modify: `src/LaravelWipay.php`
- Modify: `README.md`
- Modify or delete: `tests/ExampleTest.php`
- Test: `tests/Feature/WipayFakeTest.php`

- [ ] **Step 1: Write failing fake tests**

Create `tests/Feature/WipayFakeTest.php`:

```php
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
```

- [ ] **Step 2: Run fake test to verify failure**

Run:

```bash
composer test -- --filter=WipayFakeTest
```

Expected: FAIL because fake support does not exist.

- [ ] **Step 3: Implement `FakeWipay`**

Create `src/Support/FakeWipay.php` with:

```php
<?php

namespace Maxiewright\LaravelWipay\Support;

class FakeWipay extends \Maxiewright\LaravelWipay\LaravelWipay
{
    /** @var list<array<string, string>> */
    public array $checkouts = [];

    private ?string $checkoutUrl = null;

    public function checkoutUrl(string $url): self
    {
        $this->checkoutUrl = $url;

        return $this;
    }

    public function recordCheckout(array $fields): void
    {
        $this->checkouts[] = $fields;
    }

    public function scriptedCheckoutUrl(): ?string
    {
        return $this->checkoutUrl;
    }

    public function assertCheckoutCreated(callable $callback): void
    {
        \PHPUnit\Framework\Assert::assertTrue(
            collect($this->checkouts)->contains(fn (array $fields): bool => $callback($fields)),
            'Expected WiPay checkout was not created.'
        );
    }
}
```

`LaravelWipay::fake()` should create `FakeWipay`, bind it into the container for `LaravelWipay::class`, clear the facade resolved instance, and return the fake. `WipayCheckoutPending::create()` should detect the fake instance and use `recordCheckout()` plus `scriptedCheckoutUrl()` instead of making HTTP calls.

- [ ] **Step 4: Update README**

Document:

- Installation and config publishing.
- Platform checkout example.
- Merchant credential storage example.
- Merchant checkout example.
- Payment-link helper example.
- Return verification example.
- Webhook event listener example.
- `Wipay::fake()` test example.
- TakeStock and Breezi migration notes.

- [ ] **Step 5: Remove placeholder tests**

Delete `tests/ExampleTest.php` or replace it with a package smoke test that asserts the facade resolves.

- [ ] **Step 6: Run package verification**

Run:

```bash
composer test
composer analyse
```

Expected: both commands exit `0`.

- [ ] **Step 7: Format**

Run:

```bash
composer format
```

Expected: Pint exits `0`, possibly with formatting changes.

- [ ] **Step 8: Run final verification again**

Run:

```bash
composer test
composer analyse
git status --short
```

Expected: tests and analysis exit `0`; status shows only intentional changes.

- [ ] **Step 9: Commit**

```bash
git add src/Support/FakeWipay.php src/LaravelWipay.php README.md tests/Feature/WipayFakeTest.php tests/ExampleTest.php
git commit -m "Document and fake WiPay package usage"
```

## Sub-Agent Execution Split

Use Solo sub-agents after this plan is committed:

- Agent A, Todo `167`: execute Tasks 1-3. Write scope: config, provider, DTOs, migration/model/repository, resolvers, link helpers, and related tests.
- Agent B, Todo `169`: execute Task 4 after Agent A lands. Write scope: checkout pending operation, payload builder, checkout exceptions, and checkout tests.
- Agent C, Todo `168`: execute Tasks 5-6 after Agent A lands. Write scope: verification, webhook, events, redaction, fake, README, and related tests.

Agents B and C can run in parallel after Agent A because checkout and verification should have mostly disjoint files. The orchestrator must review each returned diff, resolve overlaps in `src/LaravelWipay.php`, run the full test suite, and make integration commits if needed.

## Final Acceptance

The work is accepted when:

- `composer test` passes.
- `composer analyse` passes.
- `composer format` has been run.
- Merchant checkout never falls back to platform credentials.
- Merchant links never fall back to platform links.
- Platform and merchant credential modes are both documented.
- The README explains the TakeStock and Breezi migration path.
