<?php

namespace Maxiewright\LaravelWipay;

use Illuminate\Database\Eloquent\Model;
use Maxiewright\LaravelWipay\Checkout\WipayCheckoutPending;
use Maxiewright\LaravelWipay\Credentials\MerchantCredentialResolver;
use Maxiewright\LaravelWipay\Credentials\PlatformCredentialResolver;
use Maxiewright\LaravelWipay\Data\WipayCheckout;
use Maxiewright\LaravelWipay\Exceptions\WipayUnavailableException;
use Maxiewright\LaravelWipay\Repositories\WipayMerchantCredentialRepository;
use Maxiewright\LaravelWipay\Support\WipayLinks;
use Maxiewright\LaravelWipay\Support\WipayPayloadBuilder;

class LaravelWipay
{
    public function __construct(
        private readonly WipayMerchantCredentialRepository $merchantCredentials,
        private readonly PlatformCredentialResolver $platformResolver,
        private readonly MerchantCredentialResolver $merchantResolver,
        private readonly WipayPayloadBuilder $payloadBuilder,
    ) {}

    public function merchantCredentials(): WipayMerchantCredentialRepository
    {
        return $this->merchantCredentials;
    }

    public function platformCheckout(WipayCheckout $checkout): WipayCheckoutPending
    {
        $credentials = $this->platformResolver->resolve($checkout);

        return new WipayCheckoutPending($checkout, $credentials, $this->payloadBuilder);
    }

    public function merchantCheckout(Model $owner, WipayCheckout $checkout): WipayCheckoutPending
    {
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

}
