<?php

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Schema;
use Maxiewright\LaravelWipay\Enums\WipayCredentialMode;
use Maxiewright\LaravelWipay\Facades\LaravelWipay as Wipay;
use Maxiewright\LaravelWipay\Repositories\WipayMerchantCredentialRepository;
use Maxiewright\LaravelWipay\Support\WipayRedactor;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    config()->set('wipay.platform.api_key', 'platform-key');
    config()->set('wipay.platform.webhook_secret', 'platform-webhook');

    Schema::create('shops', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
        $table->timestamps();
    });
});

function verificationOwner(): Model
{
    $owner = new class extends Model
    {
        protected $table = 'shops';

        protected $guarded = [];
    };

    $owner->forceFill(['name' => 'Merchant'])->save();

    return $owner;
}

function successfulPayload(array $overrides = [], string $secret = 'platform-key'): array
{
    $payload = [
        'status' => 'success',
        'transaction_id' => 'SB-12-1-TS-001-20260609120000',
        'order_id' => 'TS-001',
        'total' => '99.00',
        'currency' => 'TTD',
    ];

    $payload = [...$payload, ...$overrides];
    $payload['hash'] = $overrides['hash']
        ?? md5($payload['transaction_id'].$payload['total'].$secret);

    return $payload;
}

it('verifies a successful platform return hash', function (): void {
    $result = Wipay::verifyReturn(
        successfulPayload(),
        expected: ['order_id' => 'TS-001', 'total' => '99.00', 'currency' => 'TTD'],
    );

    expect($result->ok())->toBeTrue()
        ->and($result->hashVerified)->toBeTrue()
        ->and($result->transactionId)->toBe('SB-12-1-TS-001-20260609120000')
        ->and($result->credentialMode)->toBe(WipayCredentialMode::Platform);
});

it('verifies integer total when hash used decimal candidate', function (): void {
    $transactionId = 'SB-12-1-BRZ-001-20260609120000';

    $result = Wipay::verifyReturn([
        'status' => 'success',
        'transaction_id' => $transactionId,
        'order_id' => 'BRZ-001',
        'total' => '3000',
        'currency' => 'TTD',
        'hash' => md5($transactionId.'3000.00'.'platform-key'),
    ], expected: ['order_id' => 'BRZ-001', 'total' => '3000.00', 'currency' => 'TTD']);

    expect($result->ok())->toBeTrue()
        ->and($result->hashVerified)->toBeTrue();
});

it('verifies hash-valid payloads without optional order and currency fields', function (): void {
    $transactionId = 'SB-12-1-MIN-001-20260609120000';

    $result = Wipay::verifyReturn([
        'status' => 'success',
        'transaction_id' => $transactionId,
        'total' => '10.00',
        'hash' => md5($transactionId.'10.00'.'platform-key'),
    ]);

    expect($result->ok())->toBeTrue()
        ->and($result->orderId)->toBeNull()
        ->and($result->currency)->toBeNull();
});

it('rejects missing order or currency only when an expected value requires it', function (): void {
    $transactionId = 'SB-12-1-MIN-002-20260609120000';
    $payload = [
        'status' => 'success',
        'transaction_id' => $transactionId,
        'total' => '10.00',
        'hash' => md5($transactionId.'10.00'.'platform-key'),
    ];

    expect(Wipay::verifyReturn($payload, expected: ['order_id' => 'MIN-002'])->rejectionReason)
        ->toBe('order_mismatch')
        ->and(Wipay::verifyReturn($payload, expected: ['currency' => 'TTD'])->rejectionReason)
        ->toBe('currency_mismatch');
});

it('returns explicit rejection reasons without throwing for bad return payloads', function (array $payload, array $expected, string $reason): void {
    $result = Wipay::verifyReturn($payload, expected: $expected);

    expect($result->rejected())->toBeTrue()
        ->and($result->rejectionReason)->toBe($reason)
        ->and($result->ok())->toBeFalse();
})->with([
    'missing field' => [
        fn () => Arr::except(successfulPayload(), 'transaction_id'),
        ['order_id' => 'TS-001', 'total' => '99.00', 'currency' => 'TTD'],
        'missing_required_field',
    ],
    'status not success' => [
        fn () => successfulPayload(['status' => 'failed']),
        ['order_id' => 'TS-001', 'total' => '99.00', 'currency' => 'TTD'],
        'status_not_success',
    ],
    'order mismatch' => [
        fn () => successfulPayload(),
        ['order_id' => 'OTHER-001', 'total' => '99.00', 'currency' => 'TTD'],
        'order_mismatch',
    ],
    'amount mismatch' => [
        fn () => successfulPayload(),
        ['order_id' => 'TS-001', 'total' => '199.00', 'currency' => 'TTD'],
        'amount_mismatch',
    ],
    'currency mismatch' => [
        fn () => successfulPayload(),
        ['order_id' => 'TS-001', 'total' => '99.00', 'currency' => 'USD'],
        'currency_mismatch',
    ],
    'hash mismatch' => [
        fn () => successfulPayload(['hash' => md5('wrong')]),
        ['order_id' => 'TS-001', 'total' => '99.00', 'currency' => 'TTD'],
        'hash_mismatch',
    ],
]);

it('rejects when the required verification secret is missing', function (): void {
    config()->set('wipay.platform.api_key', null);

    $result = Wipay::verifyReturn(successfulPayload());

    expect($result->rejected())->toBeTrue()
        ->and($result->rejectionReason)->toBe('missing_secret');
});

it('uses merchant credentials only when verifying merchant returns', function (): void {
    $owner = verificationOwner();

    app(WipayMerchantCredentialRepository::class)->for($owner)->upsert([
        'environment' => 'sandbox',
        'country_code' => 'TT',
        'currency' => 'TTD',
        'account_number' => '9999999999',
        'api_key' => 'merchant-key',
        'enabled' => true,
    ]);

    $transactionId = 'SB-12-1-MER-001-20260609120000';
    $payload = [
        'status' => 'success',
        'transaction_id' => $transactionId,
        'order_id' => 'MER-001',
        'total' => '25.00',
        'currency' => 'TTD',
        'hash' => md5($transactionId.'25.00'.'merchant-key'),
    ];

    $result = Wipay::verifyReturn($payload, mode: 'merchant', owner: $owner);
    $fallbackAttempt = Wipay::verifyReturn([
        ...$payload,
        'hash' => md5($transactionId.'25.00'.'platform-key'),
    ], mode: 'merchant', owner: $owner);

    expect($result->ok())->toBeTrue()
        ->and($result->credentialMode)->toBe(WipayCredentialMode::Merchant)
        ->and($fallbackAttempt->rejected())->toBeTrue()
        ->and($fallbackAttempt->rejectionReason)->toBe('hash_mismatch');
});

it('platform webhook uses platform webhook_secret when set', function (): void {
    $transactionId = 'SB-12-1-WEB-001-20260609120000';

    // platform webhook_secret is set in beforeEach to 'platform-webhook'
    $result = Wipay::verifyWebhook([
        'status' => 'success',
        'transaction_id' => $transactionId,
        'order_id' => 'WEB-001',
        'total' => '49.00',
        'currency' => 'TTD',
        'hash' => md5($transactionId.'49.00'.'platform-webhook'),
    ]);

    expect($result->ok())->toBeTrue()
        ->and($result->hashVerified)->toBeTrue();
});

it('platform webhook falls back to api_key only if allow_webhook_api_key_fallback=true', function (): void {
    $transactionId = 'SB-12-1-WEB-002-20260609120000';

    // remove webhook_secret
    config()->set('wipay.platform.webhook_secret', null);

    // fallback allowed
    config()->set('wipay.hash.allow_webhook_api_key_fallback', true);
    $result = Wipay::verifyWebhook([
        'status' => 'success',
        'transaction_id' => $transactionId,
        'order_id' => 'WEB-002',
        'total' => '49.00',
        'currency' => 'TTD',
        'hash' => md5($transactionId.'49.00'.'platform-key'),
    ]);
    expect($result->ok())->toBeTrue()->and($result->hashVerified)->toBeTrue();

    // fallback disabled
    config()->set('wipay.hash.allow_webhook_api_key_fallback', false);
    $result2 = Wipay::verifyWebhook([
        'status' => 'success',
        'transaction_id' => $transactionId,
        'order_id' => 'WEB-002',
        'total' => '49.00',
        'currency' => 'TTD',
        'hash' => md5($transactionId.'49.00'.'platform-key'),
    ]);
    expect($result2->rejected())->toBeTrue()->and($result2->rejectionReason)->toBe('missing_secret');
});

it('merchant webhook uses merchant webhook_secret when set', function (): void {
    $owner = verificationOwner();

    app(WipayMerchantCredentialRepository::class)->for($owner)->upsert([
        'environment' => 'sandbox',
        'country_code' => 'TT',
        'currency' => 'TTD',
        'account_number' => '9999999999',
        'api_key' => 'merchant-key',
        'webhook_secret' => 'merchant-webhook',
        'enabled' => true,
    ]);

    $transactionId = 'SB-12-1-MER-WEB-20260609120000';

    $result = Wipay::verifyWebhook([
        'status' => 'success',
        'transaction_id' => $transactionId,
        'order_id' => 'MER-WEB',
        'total' => '25.00',
        'currency' => 'TTD',
        'hash' => md5($transactionId.'25.00'.'merchant-webhook'),
    ], mode: 'merchant', owner: $owner);

    expect($result->ok())->toBeTrue()
        ->and($result->credentialMode)->toBe(WipayCredentialMode::Merchant);
});

it('merchant webhook falls back to api_key based on config flag', function (): void {
    $owner = verificationOwner();

    app(WipayMerchantCredentialRepository::class)->for($owner)->upsert([
        'environment' => 'sandbox',
        'country_code' => 'TT',
        'currency' => 'TTD',
        'account_number' => '9999999999',
        'api_key' => 'merchant-key',
        'webhook_secret' => null,
        'enabled' => true,
    ]);

    $transactionId = 'SB-12-1-MER-WEB-002-20260609120000';

    config()->set('wipay.hash.allow_webhook_api_key_fallback', true);
    $result = Wipay::verifyWebhook([
        'status' => 'success',
        'transaction_id' => $transactionId,
        'order_id' => 'MER-WEB-002',
        'total' => '25.00',
        'currency' => 'TTD',
        'hash' => md5($transactionId.'25.00'.'merchant-key'),
    ], mode: 'merchant', owner: $owner);

    expect($result->ok())->toBeTrue();

    config()->set('wipay.hash.allow_webhook_api_key_fallback', false);
    $result2 = Wipay::verifyWebhook([
        'status' => 'success',
        'transaction_id' => $transactionId,
        'order_id' => 'MER-WEB-002',
        'total' => '25.00',
        'currency' => 'TTD',
        'hash' => md5($transactionId.'25.00'.'merchant-key'),
    ], mode: 'merchant', owner: $owner);

    expect($result2->rejected())->toBeTrue()->and($result2->rejectionReason)->toBe('missing_secret');
});

it('decodes wrapped custom data and redacts secrets recursively', function (): void {
    $data = json_encode(
        json_encode(['order_id' => 10, 'order_number' => 'DATA-001'], JSON_THROW_ON_ERROR),
        JSON_THROW_ON_ERROR,
    );

    $result = Wipay::verifyReturn(successfulPayload([
        'order_id' => 'DATA-001',
        'data' => $data,
    ]));

    expect($result->data)->toBe(['order_id' => 10, 'order_number' => 'DATA-001'])
        ->and(WipayRedactor::redact([
            'hash' => 'x',
            'data' => ['untrusted' => 'must-not-be-stored'],
            'nested' => [
                'api_key' => 'y',
                'token' => 'token-value',
                'data' => ['untrusted' => 'must-not-be-stored'],
                'kept' => 'z',
            ],
            'payment_link_url' => 'https://example.test/pay',
        ]))->toBe(['nested' => ['kept' => 'z']]);
});

it('removes credentials cardholder data and customer data from nested diagnostics', function (): void {
    $redacted = WipayRedactor::redact([
        'delivery_id' => '5a54c54f-5036-4cdc-9e77-2f6f6ab1b643',
        'event' => 'payment.completed',
        'occurred_at' => '2026-07-31T12:00:00Z',
        'transaction_id' => 'TX-001',
        'order_id' => 'ORDER-001',
        'status' => 'success',
        'total' => '42.00',
        'currency' => 'TTD',
        'apiKey' => 'merchant-key',
        'webhookSecret' => 'webhook-secret',
        'hash' => 'verification-hash',
        'signature' => 'signature',
        'authorization' => 'Bearer credential',
        'card' => '4111111111111111',
        'pan' => '4111111111111111',
        'card_number' => '4111111111111111',
        'primary_account_number' => '4111111111111111',
        'cvc' => '123',
        'cvv' => '123',
        'expiration_date' => '12/30',
        'customer' => [
            'name' => 'Jane Customer',
            'email' => 'jane@example.test',
            'phone' => '+1-868-555-0100',
            'address' => '1 Secret Street',
        ],
        'customer_name' => 'Jane Customer',
        'customer_email' => 'jane@example.test',
        'customer_phone' => '+1-868-555-0100',
        'customer_address' => '1 Secret Street',
        'data' => ['pass_through' => 'must-not-be-stored'],
        'nested' => [
            'api_secret' => 'nested-secret',
            'cardNumber' => '4111111111111111',
            'email' => 'nested@example.test',
            'data' => ['pass_through' => 'must-not-be-stored'],
            'kept' => 'safe-diagnostic',
        ],
    ]);

    expect($redacted)->toBe([
        'delivery_id' => '5a54c54f-5036-4cdc-9e77-2f6f6ab1b643',
        'event' => 'payment.completed',
        'occurred_at' => '2026-07-31T12:00:00Z',
        'transaction_id' => 'TX-001',
        'order_id' => 'ORDER-001',
        'status' => 'success',
        'total' => '42.00',
        'currency' => 'TTD',
        'nested' => ['kept' => 'safe-diagnostic'],
    ]);
});

it('removes auth variants from nested diagnostics', function (): void {
    $redacted = WipayRedactor::redact([
        'status' => 'success',
        'nested' => [
            'auth' => 'basic credential',
            'authentication' => 'session credential',
            'auth_token' => 'token credential',
            'kept' => 'safe-diagnostic',
        ],
    ]);

    expect($redacted)->toBe([
        'status' => 'success',
        'nested' => ['kept' => 'safe-diagnostic'],
    ]);
});

it('retains author fields while redacting auth variants', function (): void {
    $redacted = WipayRedactor::redact([
        'author' => 'WiPay integration',
        'nested' => [
            'author' => 'WiPay integration',
            'auth' => 'basic credential',
            'authentication' => 'session credential',
            'auth_header' => 'Bearer credential',
            'authToken' => 'token credential',
        ],
    ]);

    expect($redacted)->toBe([
        'author' => 'WiPay integration',
        'nested' => ['author' => 'WiPay integration'],
    ]);
});

it('removes direct contact and billing or shipping address components', function (): void {
    $redacted = WipayRedactor::redact([
        'transaction_id' => 'TX-001',
        'status' => 'success',
        'contact' => 'Jane Customer',
        'street' => '1 Secret Street',
        'billing_city' => 'Port of Spain',
        'billing_country' => 'TT',
        'postal_code' => '100101',
        'post_code' => '100101',
        'shipping_postcode' => '100102',
        'shipping_address_line_1' => '2 Secret Street',
        'shipping_phone' => '+1-868-555-0100',
        'town' => 'Port of Spain',
        'kept' => 'safe-diagnostic',
    ]);

    expect($redacted)->toBe([
        'transaction_id' => 'TX-001',
        'status' => 'success',
        'kept' => 'safe-diagnostic',
    ]);
});

it('removes normalized PCI and customer identity aliases from nested diagnostics', function (): void {
    $redacted = WipayRedactor::redact([
        'status' => 'success',
        'nested' => [
            'cvc_code' => '123',
            'CVV2' => '123',
            'cid' => '1234',
            'csc' => '123',
            'cvd' => '123',
            'cvn' => '123',
            'pin_code' => '1234',
            'expiry_month' => '12',
            'expirationYear' => '2030',
            'expDate' => '12/30',
            'valid_thru' => '12/30',
            'valid_until' => '12/30',
            'date_of_birth' => '1990-01-01',
            'DOB' => '1990-01-01',
            'birthdate' => '1990-01-01',
            'surname' => 'Customer',
            'forename' => 'Jane',
            'identity_number' => 'ID-123',
            'national_id' => 'NAT-123',
            'passport_number' => 'P-123',
            'driver_license_number' => 'DL-123',
            'government_id' => 'GOV-123',
            'ssn' => '123-45-6789',
            'tax_id' => 'TAX-123',
            'recipient' => 'Jane Customer',
            'kept' => 'safe-diagnostic',
        ],
    ]);

    expect($redacted)->toBe([
        'status' => 'success',
        'nested' => ['kept' => 'safe-diagnostic'],
    ]);
});
