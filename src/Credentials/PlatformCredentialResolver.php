<?php

namespace Maxiewright\LaravelWipay\Credentials;

use Illuminate\Database\Eloquent\Model;
use Maxiewright\LaravelWipay\Contracts\WipayCredentialResolver;
use Maxiewright\LaravelWipay\Data\WipayCheckout;
use Maxiewright\LaravelWipay\Data\WipayCredentials;
use Maxiewright\LaravelWipay\Enums\WipayCredentialMode;
use Maxiewright\LaravelWipay\Exceptions\WipayUnavailableException;
use Maxiewright\LaravelWipay\Support\WipayConfig;

class PlatformCredentialResolver implements WipayCredentialResolver
{
    public function __construct(private readonly WipayConfig $config) {}

    public function resolve(?WipayCheckout $checkout = null, ?Model $owner = null): WipayCredentials
    {
        $accountNumber = config('wipay.platform.account_number');
        $apiKey = config('wipay.platform.api_key');

        if (! is_string($accountNumber) || $accountNumber === '' || ! is_string($apiKey) || $apiKey === '') {
            throw new WipayUnavailableException('WiPay platform credentials are not configured.');
        }

        $countryCode = $this->config->countryCode($checkout?->countryCode);

        return new WipayCredentials(
            mode: WipayCredentialMode::Platform,
            environment: $this->config->environment(),
            countryCode: $countryCode,
            currency: $this->config->currency($countryCode, $checkout?->currency),
            requestUrl: $this->config->requestUrlFor($countryCode),
            accountNumber: $accountNumber,
            apiKey: $apiKey,
            webhookSecret: is_string(config('wipay.platform.webhook_secret')) ? config('wipay.platform.webhook_secret') : null,
            paymentLinkUrl: is_string(config('wipay.platform.payment_link_url')) ? config('wipay.platform.payment_link_url') : null,
            scanToPayUrl: is_string(config('wipay.platform.scan_to_pay_url')) ? config('wipay.platform.scan_to_pay_url') : null,
            feeStructure: $this->config->feeStructure($checkout?->feeStructure),
            origin: $this->config->origin($checkout?->origin),
        );
    }
}
