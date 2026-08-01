<?php

namespace Maxiewright\LaravelWipay\Support;

use Carbon\CarbonImmutable;
use DateTimeImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use JsonException;
use Maxiewright\LaravelWipay\Contracts\WipayWebhookOwnerResolver;
use Maxiewright\LaravelWipay\Credentials\MerchantCredentialResolver;
use Maxiewright\LaravelWipay\Data\WipayResult;
use Maxiewright\LaravelWipay\Data\WipayWebhookDelivery;
use Maxiewright\LaravelWipay\Data\WipayWebhookVerification;
use Maxiewright\LaravelWipay\Enums\WipayCredentialMode;
use Maxiewright\LaravelWipay\Enums\WipayResultStatus;
use Maxiewright\LaravelWipay\Exceptions\WipayUnavailableException;
use Throwable;

final class WipayWebhookVerifier
{
    public function __construct(
        private readonly MerchantCredentialResolver $merchantResolver,
        private readonly WipayWebhookOwnerResolver $ownerResolver,
    ) {}

    public function verify(Request $request): WipayWebhookVerification
    {
        $rawBody = $request->getContent();

        $deliveryId = $this->header($request, 'X-WiPay-Webhook-Id');
        if ($deliveryId === null || trim($deliveryId) === '') {
            return $this->rejected('missing_delivery_id');
        }

        if (! $this->isCanonicalDeliveryId($deliveryId)) {
            return $this->rejected('invalid_delivery_id');
        }

        $event = $this->header($request, 'X-WiPay-Webhook-Event');
        if ($event === null || $event === '') {
            return $this->rejected('missing_event');
        }

        if (! $this->isSupportedEvent($event)) {
            return $this->rejected('unsupported_event');
        }

        $signature = $this->header($request, 'X-WiPay-Webhook-Signature');
        if ($signature === null || $signature === '') {
            return $this->rejected('missing_signature');
        }

        if (preg_match('/\Asha256=[a-f0-9]{64}\z/', $signature) !== 1) {
            return $this->rejected('malformed_signature');
        }

        $timestampHeader = $this->header($request, 'X-WiPay-Webhook-Timestamp');
        if ($timestampHeader === null || $timestampHeader === '') {
            return $this->rejected('missing_timestamp');
        }

        $timestamp = $this->timestamp($timestampHeader);
        if ($timestamp === null) {
            return $this->rejected('malformed_timestamp');
        }

        if (abs(Carbon::now()->getTimestamp() - $timestamp) > $this->timestampTolerance()) {
            return $this->rejected('stale_timestamp');
        }

        $version = $this->header($request, 'X-WiPay-Webhook-Version');
        if ($version === null || $version === '') {
            return $this->rejected('missing_version');
        }

        if ($version !== $this->signatureVersion()) {
            return $this->rejected('unsupported_version');
        }

        try {
            $owner = $this->ownerResolver->resolve($request);
        } catch (Throwable) {
            return $this->rejected('invalid_candidate_owner', WipayCredentialMode::Merchant);
        }

        if ($owner !== null && (! $owner->exists || $owner->getKey() === null)) {
            return $this->rejected('invalid_candidate_owner', WipayCredentialMode::Merchant);
        }

        $credentialMode = $owner instanceof Model
            ? WipayCredentialMode::Merchant
            : WipayCredentialMode::Platform;
        $secret = $this->endpointSecret($credentialMode, $owner);

        if ($secret === null) {
            return $this->rejected('missing_secret', $credentialMode);
        }

        $expectedSignature = hash_hmac('sha256', $rawBody, $secret);
        $providedSignature = substr($signature, strlen('sha256='));

        if (! hash_equals($expectedSignature, $providedSignature)) {
            return $this->rejected('signature_mismatch', $credentialMode);
        }

        try {
            $envelope = json_decode($rawBody, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return $this->rejected('malformed_json', $credentialMode);
        }

        if (! is_array($envelope) || array_is_list($envelope)) {
            return $this->rejected('invalid_envelope', $credentialMode);
        }

        $envelopeDeliveryId = $envelope['id'] ?? null;
        if (! $this->isCanonicalDeliveryId($envelopeDeliveryId)) {
            return $this->rejected('invalid_envelope_delivery_id', $credentialMode);
        }

        if ($envelopeDeliveryId !== $deliveryId) {
            return $this->rejected('envelope_id_mismatch', $credentialMode);
        }

        if (($envelope['event'] ?? null) !== $event) {
            return $this->rejected('envelope_event_mismatch', $credentialMode);
        }

        $occurredAt = $this->occurredAt($envelope['occurred_at'] ?? null);
        if ($occurredAt === null) {
            return $this->rejected('invalid_occurred_at', $credentialMode);
        }

        if (abs(Carbon::now()->getTimestamp() - $occurredAt->getTimestamp()) > $this->timestampTolerance()) {
            return $this->rejected('stale_occurred_at', $credentialMode);
        }

        $data = $envelope['data'] ?? null;
        $meta = $envelope['meta'] ?? null;
        if (! is_array($data) || ! is_array($meta)) {
            return $this->rejected('invalid_envelope', $credentialMode);
        }

        $transactionId = $this->reference($data, $meta, 'transaction_id');
        $orderId = $this->reference($data, $meta, 'order_id');
        $redactedEnvelope = WipayRedactor::redact($envelope);
        $delivery = new WipayWebhookDelivery(
            id: $deliveryId,
            event: $event,
            occurredAt: $occurredAt,
            owner: $owner,
            credentialMode: $credentialMode,
            transactionId: $transactionId,
            orderId: $orderId,
            envelope: $redactedEnvelope,
        );

        return new WipayWebhookVerification(
            accepted: true,
            reason: null,
            delivery: $delivery,
            result: new WipayResult(
                verified: true,
                status: $this->status($data['status'] ?? null),
                message: $event,
                transactionId: $transactionId,
                orderId: $orderId,
                date: $occurredAt->toIso8601String(),
                raw: $redactedEnvelope,
                hashVerified: true,
                credentialMode: $credentialMode,
            ),
        );
    }

    private function endpointSecret(WipayCredentialMode $mode, ?Model $owner): ?string
    {
        if ($mode === WipayCredentialMode::Platform) {
            return $this->platformEndpointSecret();
        }

        try {
            $credentials = $this->merchantResolver->resolve(owner: $owner);
        } catch (WipayUnavailableException) {
            return null;
        }

        if (is_string($credentials->webhookSecret) && $credentials->webhookSecret !== '') {
            return $credentials->webhookSecret;
        }

        if (! config('wipay.webhook.allow_api_key_fallback', false)) {
            return null;
        }

        return $credentials->apiKey !== '' ? $credentials->apiKey : null;
    }

    private function platformEndpointSecret(): ?string
    {
        $webhookSecret = config('wipay.platform.webhook_secret');
        if (is_string($webhookSecret) && $webhookSecret !== '') {
            return $webhookSecret;
        }

        if (! config('wipay.webhook.allow_api_key_fallback', false)) {
            return null;
        }

        $apiKey = config('wipay.platform.api_key');

        return is_string($apiKey) && $apiKey !== '' ? $apiKey : null;
    }

    private function header(Request $request, string $header): ?string
    {
        $value = $request->headers->get($header);

        return is_string($value) ? $value : null;
    }

    private function isCanonicalDeliveryId(mixed $value): bool
    {
        return is_string($value)
            && preg_match('/\A[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}\z/i', $value) === 1;
    }

    private function isSupportedEvent(string $event): bool
    {
        return $event === 'webhook.test'
            || preg_match('/\Apayment\.[A-Za-z0-9][A-Za-z0-9._-]*\z/', $event) === 1;
    }

    private function timestamp(?string $value): ?int
    {
        if ($value === null || preg_match('/\A-?[0-9]+\z/', $value) !== 1) {
            return null;
        }

        $timestamp = filter_var($value, FILTER_VALIDATE_INT);

        return is_int($timestamp) ? $timestamp : null;
    }

    private function timestampTolerance(): int
    {
        return max(0, (int) config('wipay.webhook.timestamp_tolerance', 300));
    }

    private function signatureVersion(): string
    {
        $version = config('wipay.webhook.signature_version', 'v1');

        return is_string($version) && $version !== '' ? $version : 'v1';
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $meta
     */
    private function reference(array $data, array $meta, string $key): ?string
    {
        if (is_string($data[$key] ?? null)) {
            return $data[$key];
        }

        return is_string($meta[$key] ?? null) ? $meta[$key] : null;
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

    private function occurredAt(mixed $value): ?CarbonImmutable
    {
        if (! is_string($value)
            || preg_match('/\A\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:\.\d{1,6})?(?:Z|[+-]\d{2}:\d{2})\z/', $value) !== 1) {
            return null;
        }

        $normalized = str_ends_with($value, 'Z')
            ? substr($value, 0, -1).'+00:00'
            : $value;
        $format = str_contains($normalized, '.') ? 'Y-m-d\TH:i:s.uP' : 'Y-m-d\TH:i:sP';
        $occurredAt = DateTimeImmutable::createFromFormat($format, $normalized);
        $errors = DateTimeImmutable::getLastErrors();

        if ($occurredAt === false
            || ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0))) {
            return null;
        }

        return CarbonImmutable::instance($occurredAt);
    }

    private function rejected(
        string $reason,
        WipayCredentialMode $credentialMode = WipayCredentialMode::Platform,
    ): WipayWebhookVerification {
        return new WipayWebhookVerification(
            accepted: false,
            reason: $reason,
            delivery: null,
            result: new WipayResult(
                verified: false,
                status: WipayResultStatus::Unknown,
                rejectionReason: $reason,
                credentialMode: $credentialMode,
            ),
        );
    }
}
