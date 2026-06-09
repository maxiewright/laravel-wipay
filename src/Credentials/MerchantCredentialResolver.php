<?php

namespace Maxiewright\LaravelWipay\Credentials;

use Illuminate\Database\Eloquent\Model;
use Maxiewright\LaravelWipay\Contracts\WipayCredentialResolver;
use Maxiewright\LaravelWipay\Data\WipayCheckout;
use Maxiewright\LaravelWipay\Data\WipayCredentials;
use Maxiewright\LaravelWipay\Enums\WipayCredentialMode;
use Maxiewright\LaravelWipay\Exceptions\WipayUnavailableException;
use Maxiewright\LaravelWipay\Repositories\WipayMerchantCredentialRepository;
use Maxiewright\LaravelWipay\Support\WipayConfig;

class MerchantCredentialResolver implements WipayCredentialResolver
{
    public function __construct(
        private readonly WipayMerchantCredentialRepository $repository,
        private readonly WipayConfig $config,
    ) {}

    public function resolve(?WipayCheckout $checkout = null, ?Model $owner = null): WipayCredentials
    {
        if (! $owner instanceof Model || ! $owner->exists) {
            throw new WipayUnavailableException('WiPay merchant credentials are not configured or enabled.');
        }

        $credential = $this->repository
            ->for($owner)
            ->enabledCredential($this->config->environment(), $checkout?->countryCode);

        if ($credential === null) {
            throw new WipayUnavailableException('WiPay merchant credentials are not configured or enabled.');
        }

        return new WipayCredentials(
            mode: WipayCredentialMode::Merchant,
            environment: $credential->environment,
            countryCode: $credential->country_code,
            currency: $this->config->currency($credential->country_code, $checkout?->currency ?: $credential->currency),
            requestUrl: $this->config->requestUrlFor($credential->country_code),
            accountNumber: $credential->account_number,
            apiKey: $credential->api_key,
            webhookSecret: $credential->webhook_secret,
            paymentLinkUrl: $credential->payment_link_url,
            scanToPayUrl: $credential->scan_to_pay_url,
            feeStructure: $this->config->feeStructure($checkout?->feeStructure ?: $credential->fee_structure),
            origin: $this->config->origin($checkout?->origin ?: $credential->origin),
        );
    }
}
