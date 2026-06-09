<?php

namespace Maxiewright\LaravelWipay\Support;

use Illuminate\Database\Eloquent\Model;
use Maxiewright\LaravelWipay\Checkout\WipayCheckoutPending;
use Maxiewright\LaravelWipay\Data\WipayCheckout;
use Maxiewright\LaravelWipay\Data\WipayCredentials;
use Maxiewright\LaravelWipay\Enums\WipayCredentialMode;
use Maxiewright\LaravelWipay\LaravelWipay;
use PHPUnit\Framework\Assert;

class FakeWipay extends LaravelWipay
{
    /** @var list<array<string, string>> */
    public array $checkouts = [];

    private ?string $checkoutUrl = null;

    public function checkoutUrl(string $url): self
    {
        $this->checkoutUrl = $url;

        return $this;
    }

    public function platformCheckout(WipayCheckout $checkout): WipayCheckoutPending
    {
        return new WipayCheckoutPending($checkout, $this->credentials(WipayCredentialMode::Platform), app(WipayPayloadBuilder::class));
    }

    public function merchantCheckout(Model $owner, WipayCheckout $checkout): WipayCheckoutPending
    {
        $checkout = $this->withMerchantOwnerMetadata($owner, $checkout);

        return new WipayCheckoutPending($checkout, $this->credentials(WipayCredentialMode::Merchant), app(WipayPayloadBuilder::class));
    }

    /**
     * @param  array<string, string>  $fields
     */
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
        Assert::assertTrue(
            collect($this->checkouts)->contains(fn (array $fields): bool => $callback($fields)),
            'Expected WiPay checkout was not created.'
        );
    }

    private function credentials(WipayCredentialMode $mode): WipayCredentials
    {
        $countryCode = is_string(config('wipay.country_code')) ? config('wipay.country_code') : 'TT';
        $currency = is_string(config('wipay.currency')) ? config('wipay.currency') : 'TTD';
        $environment = is_string(config('wipay.environment')) ? config('wipay.environment') : 'sandbox';
        $feeStructure = is_string(config('wipay.fee_structure')) ? config('wipay.fee_structure') : 'merchant_absorb';
        $origin = is_string(config('wipay.origin')) ? config('wipay.origin') : 'Laravel';
        $requestUrl = config("wipay.markets.{$countryCode}.request_url");

        return new WipayCredentials(
            mode: $mode,
            environment: $environment,
            countryCode: $countryCode,
            currency: $currency,
            requestUrl: is_string($requestUrl) ? $requestUrl : 'https://tt.wipayfinancial.com/plugins/payments/request',
            accountNumber: 'fake-account-number',
            apiKey: 'fake-api-key',
            feeStructure: $feeStructure,
            origin: $origin,
        );
    }
}
