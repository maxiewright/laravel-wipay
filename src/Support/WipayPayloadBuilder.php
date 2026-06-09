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
            'country_code' => $credentials->countryCode,
            'currency' => $credentials->currency,
            'data' => $this->encodeData($checkout->data),
            'environment' => $credentials->environment,
            'fee_structure' => $checkout->feeStructure ?: $credentials->feeStructure,
            'method' => 'credit_card',
            'order_id' => $checkout->orderId,
            'origin' => $checkout->origin ?: $credentials->origin,
            'response_url' => $checkout->responseUrl,
            'total' => number_format((float) $checkout->total, 2, '.', ''),
            'name' => $checkout->customerName,
            'phone' => $checkout->customerPhone,
            'email' => $checkout->customerEmail,
            'card_type' => $checkout->cardType,
        ], fn (?string $value): bool => $value !== null && $value !== '');
    }

    /**
     * @param  array<string, mixed>|string|null  $data
     *
     * @throws JsonException
     */
    private function encodeData(array|string|null $data): ?string
    {
        if ($data === null) {
            return null;
        }

        return is_array($data) ? json_encode($data, JSON_THROW_ON_ERROR) : $data;
    }
}
