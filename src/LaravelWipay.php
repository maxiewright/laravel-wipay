<?php

namespace Maxiewright\LaravelWipay;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Facade;
use Maxiewright\LaravelWipay\Checkout\WipayCheckoutPending;
use Maxiewright\LaravelWipay\Credentials\MerchantCredentialResolver;
use Maxiewright\LaravelWipay\Credentials\PlatformCredentialResolver;
use Maxiewright\LaravelWipay\Data\WipayCheckout;
use Maxiewright\LaravelWipay\Data\WipayResult;
use Maxiewright\LaravelWipay\Enums\WipayCredentialMode;
use Maxiewright\LaravelWipay\Enums\WipayResultStatus;
use Maxiewright\LaravelWipay\Events\WipayPaymentRejected;
use Maxiewright\LaravelWipay\Events\WipayPaymentVerified;
use Maxiewright\LaravelWipay\Exceptions\WipayUnavailableException;
use Maxiewright\LaravelWipay\Repositories\WipayMerchantCredentialRepository;
use Maxiewright\LaravelWipay\Support\FakeWipay;
use Maxiewright\LaravelWipay\Support\WipayDataDecoder;
use Maxiewright\LaravelWipay\Support\WipayHashVerifier;
use Maxiewright\LaravelWipay\Support\WipayLinks;
use Maxiewright\LaravelWipay\Support\WipayPayloadBuilder;
use Maxiewright\LaravelWipay\Support\WipayRedactor;
use Maxiewright\LaravelWipay\Support\WipayWebhookVerifier;

class LaravelWipay
{
    public function __construct(
        private readonly WipayMerchantCredentialRepository $merchantCredentials,
        private readonly PlatformCredentialResolver $platformResolver,
        private readonly MerchantCredentialResolver $merchantResolver,
        private readonly WipayPayloadBuilder $payloadBuilder,
        private readonly WipayHashVerifier $hashVerifier,
        private readonly WipayDataDecoder $dataDecoder,
        private readonly WipayWebhookVerifier $webhookVerifier,
    ) {}

    public function merchantCredentials(): WipayMerchantCredentialRepository
    {
        return $this->merchantCredentials;
    }

    public function fake(): FakeWipay
    {
        $fake = app(FakeWipay::class);

        app()->instance(self::class, $fake);
        Facade::clearResolvedInstance(self::class);

        return $fake;
    }

    public function platformCheckout(WipayCheckout $checkout): WipayCheckoutPending
    {
        $credentials = $this->platformResolver->resolve($checkout);

        return new WipayCheckoutPending($checkout, $credentials, $this->payloadBuilder);
    }

    public function merchantCheckout(Model $owner, WipayCheckout $checkout): WipayCheckoutPending
    {
        $checkout = $this->withMerchantOwnerMetadata($owner, $checkout);
        $credentials = $this->merchantResolver->resolve($checkout, $owner);

        return new WipayCheckoutPending($checkout, $credentials, $this->payloadBuilder);
    }

    public function platformLinks(): WipayLinks
    {
        return new WipayLinks(
            is_string(config('wipay.platform.payment_link_url')) ? config('wipay.platform.payment_link_url') : null,
            is_string(config('wipay.platform.scan_to_pay_url')) ? config('wipay.platform.scan_to_pay_url') : null,
        );
    }

    public function merchantLinks(Model $owner): WipayLinks
    {
        try {
            $credentials = $this->merchantResolver->resolve(owner: $owner);
        } catch (WipayUnavailableException) {
            return new WipayLinks(null, null);
        }

        return new WipayLinks($credentials->paymentLinkUrl, $credentials->scanToPayUrl);
    }

    /**
     * @param  array<string, mixed>  $expected
     */
    public function verifyReturn(Request|array $request, array $expected = [], string $mode = 'platform', ?Model $owner = null): WipayResult
    {
        $result = $this->verify($request, $expected, $mode, $owner, false);

        event($result->ok()
            ? new WipayPaymentVerified($result)
            : new WipayPaymentRejected($result));

        return $result;
    }

    /**
     * @param  array<string, mixed>  $expected
     */
    public function verifyWebhook(Request|array $request, array $expected = [], string $mode = 'platform', ?Model $owner = null): WipayResult
    {
        if (! $request instanceof Request) {
            return $this->webhookRejectedResult('webhook_request_required');
        }

        return $this->webhookVerifier->verify($request)->result;
    }

    /**
     * @param  array<string, mixed>  $expected
     */
    private function verify(Request|array $request, array $expected, string $mode, ?Model $owner, bool $webhook): WipayResult
    {
        $payload = $request instanceof Request ? $request->all() : $request;
        $credentialMode = $this->credentialMode($mode);
        $secret = $this->verificationSecret($credentialMode, $owner, $webhook);

        if ($secret === null || $secret === '') {
            return $this->result($payload, $credentialMode, false, 'missing_secret');
        }

        foreach (['status', 'transaction_id', 'total', 'hash'] as $field) {
            if (! isset($payload[$field]) || trim((string) $payload[$field]) === '') {
                return $this->result($payload, $credentialMode, false, 'missing_required_field');
            }
        }

        if (strtolower((string) $payload['status']) !== WipayResultStatus::Success->value) {
            return $this->result($payload, $credentialMode, false, 'status_not_success');
        }

        if (isset($expected['order_id']) && (string) ($payload['order_id'] ?? '') !== (string) $expected['order_id']) {
            return $this->result($payload, $credentialMode, false, 'order_mismatch');
        }

        if (isset($expected['total']) && ! $this->sameAmount((string) $payload['total'], (string) $expected['total'])) {
            return $this->result($payload, $credentialMode, false, 'amount_mismatch');
        }

        if (isset($expected['currency']) && strtoupper((string) ($payload['currency'] ?? '')) !== strtoupper((string) $expected['currency'])) {
            return $this->result($payload, $credentialMode, false, 'currency_mismatch');
        }

        $hashVerified = $this->hashVerifier->verify(
            (string) $payload['transaction_id'],
            (string) $payload['total'],
            $secret,
            (string) $payload['hash'],
        );

        if (! $hashVerified) {
            return $this->result($payload, $credentialMode, false, 'hash_mismatch');
        }

        return $this->result($payload, $credentialMode, true, hashVerified: true);
    }

    private function verificationSecret(WipayCredentialMode $mode, ?Model $owner, bool $webhook): ?string
    {
        try {
            if ($mode === WipayCredentialMode::Platform) {
                // For webhooks prefer a dedicated webhook secret when configured.
                if ($webhook) {
                    $webhookSecret = is_string(config('wipay.platform.webhook_secret')) ? config('wipay.platform.webhook_secret') : null;

                    if (is_string($webhookSecret) && $webhookSecret !== '') {
                        return $webhookSecret;
                    }

                    // If no webhook secret is configured, optionally fall back to the api key.
                    if (config('wipay.hash.allow_webhook_api_key_fallback', false)) {
                        $apiKey = config('wipay.platform.api_key');

                        return is_string($apiKey) && $apiKey !== '' ? $apiKey : null;
                    }

                    return null;
                }

                $secret = config('wipay.platform.api_key');

                return is_string($secret) && $secret !== '' ? $secret : null;
            }

            $credentials = $this->merchantResolver->resolve(owner: $owner);
        } catch (WipayUnavailableException) {
            return null;
        }

        // For merchant credentials prefer the merchant webhook_secret when verifying webhooks.
        if ($webhook) {
            if (is_string($credentials->webhookSecret) && $credentials->webhookSecret !== '') {
                return $credentials->webhookSecret;
            }

            if (config('wipay.hash.allow_webhook_api_key_fallback', false)) {
                return $credentials->apiKey;
            }

            return null;
        }

        return $credentials->apiKey;
    }

    private function credentialMode(string $mode): WipayCredentialMode
    {
        return strtolower($mode) === WipayCredentialMode::Merchant->value
            ? WipayCredentialMode::Merchant
            : WipayCredentialMode::Platform;
    }

    private function sameAmount(string $actual, string $expected): bool
    {
        if (is_numeric($actual) && is_numeric($expected)) {
            return number_format((float) $actual, 2, '.', '') === number_format((float) $expected, 2, '.', '');
        }

        return $actual === $expected;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function result(
        array $payload,
        WipayCredentialMode $mode,
        bool $verified,
        ?string $rejectionReason = null,
        bool $hashVerified = false,
    ): WipayResult {
        return new WipayResult(
            verified: $verified,
            status: $this->status($payload['status'] ?? null),
            message: isset($payload['message']) ? (string) $payload['message'] : null,
            transactionId: isset($payload['transaction_id']) ? (string) $payload['transaction_id'] : null,
            orderId: isset($payload['order_id']) ? (string) $payload['order_id'] : null,
            total: isset($payload['total']) ? (string) $payload['total'] : null,
            currency: isset($payload['currency']) ? (string) $payload['currency'] : null,
            card: isset($payload['card']) ? (string) $payload['card'] : null,
            date: isset($payload['date']) ? (string) $payload['date'] : null,
            data: $this->dataDecoder->decode($payload['data'] ?? null),
            hash: isset($payload['hash']) ? (string) $payload['hash'] : null,
            hashVerified: $hashVerified,
            raw: WipayRedactor::redact($payload),
            rejectionReason: $rejectionReason,
            credentialMode: $mode,
        );
    }

    private function status(mixed $status): WipayResultStatus
    {
        return match (strtolower((string) $status)) {
            WipayResultStatus::Success->value => WipayResultStatus::Success,
            WipayResultStatus::Failed->value => WipayResultStatus::Failed,
            WipayResultStatus::Error->value => WipayResultStatus::Error,
            default => WipayResultStatus::Unknown,
        };
    }

    private function webhookRejectedResult(string $reason): WipayResult
    {
        return new WipayResult(
            verified: false,
            status: WipayResultStatus::Unknown,
            rejectionReason: $reason,
        );
    }

    protected function withMerchantOwnerMetadata(Model $owner, WipayCheckout $checkout): WipayCheckout
    {
        $data = $checkout->data;

        if (is_string($data)) {
            $decoded = json_decode($data, true);
            $data = is_array($decoded) ? $decoded : ['value' => $data];
        }

        $data = is_array($data) ? $data : [];
        $data['wipay_owner_type'] = $owner->getMorphClass();
        $data['wipay_owner_id'] = $owner->getKey();

        return new WipayCheckout(
            orderId: $checkout->orderId,
            total: $checkout->total,
            responseUrl: $checkout->responseUrl,
            customerName: $checkout->customerName,
            customerPhone: $checkout->customerPhone,
            customerEmail: $checkout->customerEmail,
            data: $data,
            countryCode: $checkout->countryCode,
            currency: $checkout->currency,
            feeStructure: $checkout->feeStructure,
            origin: $checkout->origin,
            avs: $checkout->avs,
            cardType: $checkout->cardType,
        );
    }
}
