<?php

namespace Maxiewright\LaravelWipay\Support;

class WipayRedactor
{
    private const SENSITIVE_KEYS = [
        'hash',
        'api_key',
        'apikey',
        'api_secret',
        'password',
        'token',
        'signature',
        'secret',
        'webhook_secret',
        'authorization',
        'payment_link_url',
        'scan_to_pay_url',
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
