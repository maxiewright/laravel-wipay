<?php

namespace Maxiewright\LaravelWipay\Support;

class WipayRedactor
{
    private const SENSITIVE_KEYS = [
        'api_key',
        'apikey',
        'api_secret',
        'access_key',
        'account_number',
        'account_no',
        'address',
        'auth',
        'authentication',
        'auth_token',
        'authorization',
        'card',
        'card_number',
        'card_no',
        'cid',
        'city',
        'contact',
        'csc',
        'customer',
        'cvc',
        'cvd',
        'cvn',
        'cvv',
        'data',
        'dob',
        'district',
        'email',
        'email_address',
        'expiration',
        'expiration_date',
        'expiry',
        'expiry_date',
        'forename',
        'hash',
        'locality',
        'name',
        'password',
        'pan',
        'pin',
        'pin_code',
        'pass_through',
        'passthrough',
        'phone',
        'postal',
        'postal_code',
        'post_code',
        'postcode',
        'province',
        'region',
        'scan_to_pay_url',
        'signature',
        'state',
        'street',
        'ssn',
        'surname',
        'tax_id',
        'token',
        'secret',
        'webhook_secret',
        'payment_link_url',
        'valid_thru',
        'valid_until',
        'zip',
        'zip_code',
    ];

    private const SENSITIVE_KEY_FRAGMENTS = [
        'address',
        'auth',
        'authorization',
        'birth',
        'card',
        'contact',
        'customer',
        'cvc',
        'cvv',
        'email',
        'expiration',
        'expiry',
        'government',
        'hash',
        'identity',
        'license',
        'mobile',
        'national',
        'passport',
        'phone',
        'postal',
        'recipient',
        'secret',
        'signature',
        'street',
        'telephone',
        'token',
        'town',
    ];

    private const SENSITIVE_KEY_PREFIXES = [
        'birth',
        'card',
        'contact',
        'customer',
        'cvc',
        'cvv',
        'email',
        'expiration',
        'expiry',
        'identity',
        'license',
        'national',
        'passport',
        'postal',
    ];

    /**
     * @param  array<array-key, mixed>  $payload
     * @return array<array-key, mixed>
     */
    public static function redact(array $payload): array
    {
        $redacted = [];

        foreach ($payload as $key => $value) {
            if (is_string($key) && self::isSensitiveKey($key)) {
                continue;
            }

            $redacted[$key] = is_array($value) ? self::redact($value) : $value;
        }

        return $redacted;
    }

    private static function isSensitiveKey(string $key): bool
    {
        $normalized = self::normalizeKey($key);

        if (in_array($normalized, self::SENSITIVE_KEYS, true)) {
            return true;
        }

        if (str_starts_with($normalized, 'billing_') || str_starts_with($normalized, 'shipping_')) {
            return true;
        }

        if (str_ends_with($normalized, '_name') && $normalized !== 'event_name') {
            return true;
        }

        if (self::isPanKey($normalized) || self::isExpiryKey($normalized) || $normalized === 'key' || str_ends_with($normalized, '_key')) {
            return true;
        }

        foreach (self::SENSITIVE_KEY_PREFIXES as $prefix) {
            if (str_starts_with($normalized, $prefix)) {
                return true;
            }
        }

        foreach (self::SENSITIVE_KEY_FRAGMENTS as $fragment) {
            if (self::hasSegment($normalized, $fragment)) {
                return true;
            }
        }

        return false;
    }

    private static function isPanKey(string $key): bool
    {
        return $key === 'pan'
            || str_starts_with($key, 'pan_')
            || str_ends_with($key, '_pan')
            || str_contains($key, '_pan_')
            || str_ends_with($key, '_account_number');
    }

    private static function isExpiryKey(string $key): bool
    {
        return $key === 'exp'
            || str_starts_with($key, 'exp_')
            || str_ends_with($key, '_exp')
            || str_contains($key, '_exp_');
    }

    private static function hasSegment(string $key, string $segment): bool
    {
        return in_array($segment, explode('_', $key), true);
    }

    private static function normalizeKey(string $key): string
    {
        $withCamelCaseSeparators = preg_replace('/([a-z0-9])([A-Z])/', '$1_$2', $key) ?? $key;
        $withAcronymSeparators = preg_replace('/([A-Z]+)([A-Z][a-z])/', '$1_$2', $withCamelCaseSeparators) ?? $withCamelCaseSeparators;

        return trim(strtolower((string) preg_replace('/[^a-zA-Z0-9]+/', '_', $withAcronymSeparators)), '_');
    }
}
