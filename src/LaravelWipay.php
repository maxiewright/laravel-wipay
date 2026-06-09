<?php

namespace Maxiewright\LaravelWipay;

use Illuminate\Database\Eloquent\Model;
use JsonException;
use Maxiewright\LaravelWipay\Credentials\MerchantCredentialResolver;
use Maxiewright\LaravelWipay\Credentials\PlatformCredentialResolver;
use Maxiewright\LaravelWipay\Data\WipayCheckout;
use Maxiewright\LaravelWipay\Data\WipayCheckoutResponse;
use Maxiewright\LaravelWipay\Data\WipayCredentials;
use Maxiewright\LaravelWipay\Exceptions\WipayUnavailableException;
use Maxiewright\LaravelWipay\Repositories\WipayMerchantCredentialRepository;
use Maxiewright\LaravelWipay\Support\WipayLinks;

class LaravelWipay
{
    public function __construct(
        private readonly WipayMerchantCredentialRepository $merchantCredentials,
        private readonly PlatformCredentialResolver $platformResolver,
        private readonly MerchantCredentialResolver $merchantResolver,
    ) {}

    public function merchantCredentials(): WipayMerchantCredentialRepository
    {
        return $this->merchantCredentials;
    }

    /**
     * @throws JsonException
     */
    public function platformCheckout(WipayCheckout $checkout): WipayCheckoutResponse
    {
        $credentials = $this->platformResolver->resolve($checkout);

        return new WipayCheckoutResponse(
            action: $credentials->requestUrl,
            fields: $this->fields($checkout, $credentials),
        );
    }

    /**
     * @throws JsonException
     */
    public function merchantCheckout(Model $owner, WipayCheckout $checkout): WipayCheckoutResponse
    {
        $credentials = $this->merchantResolver->resolve($checkout, $owner);

        return new WipayCheckoutResponse(
            action: $credentials->requestUrl,
            fields: $this->fields($checkout, $credentials),
        );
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
     * @return array<string, string>
     *
     * @throws JsonException
     */
    private function fields(WipayCheckout $checkout, WipayCredentials $credentials): array
    {
        $fields = [
            'account_number' => $credentials->accountNumber,
            'avs' => $checkout->avs ? '1' : '0',
            'country_code' => $credentials->countryCode,
            'currency' => $credentials->currency,
            'environment' => $credentials->environment,
            'fee_structure' => $checkout->feeStructure ?: $credentials->feeStructure,
            'method' => 'credit_card',
            'order_id' => $checkout->orderId,
            'origin' => $checkout->origin ?: $credentials->origin,
            'response_url' => $checkout->responseUrl,
            'total' => number_format((float) $checkout->total, 2, '.', ''),
        ];

        if ($checkout->customerName !== null) {
            $fields['name'] = $checkout->customerName;
        }

        if ($checkout->customerPhone !== null) {
            $fields['phone'] = $checkout->customerPhone;
        }

        if ($checkout->customerEmail !== null) {
            $fields['email'] = $checkout->customerEmail;
        }

        if ($checkout->cardType !== null) {
            $fields['card_type'] = $checkout->cardType;
        }

        if (is_array($checkout->data)) {
            $fields['data'] = json_encode($checkout->data, JSON_THROW_ON_ERROR);
        } elseif (is_string($checkout->data)) {
            $fields['data'] = $checkout->data;
        }

        return $fields;
    }
}
