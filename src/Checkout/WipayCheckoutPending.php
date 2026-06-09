<?php

namespace Maxiewright\LaravelWipay\Checkout;

use Illuminate\Support\Facades\Http;
use JsonException;
use Maxiewright\LaravelWipay\Data\WipayCheckout;
use Maxiewright\LaravelWipay\Data\WipayCheckoutResponse;
use Maxiewright\LaravelWipay\Data\WipayCredentials;
use Maxiewright\LaravelWipay\Exceptions\WipayRequestException;
use Maxiewright\LaravelWipay\Support\WipayPayloadBuilder;

class WipayCheckoutPending
{
    public function __construct(
        private readonly WipayCheckout $checkout,
        private readonly WipayCredentials $credentials,
        private readonly WipayPayloadBuilder $payloadBuilder,
    ) {}

    /**
     * @return array<string, string>
     *
     * @throws JsonException
     */
    public function fields(): array
    {
        return $this->payloadBuilder->build($this->checkout, $this->credentials);
    }

    /**
     * @throws JsonException
     */
    public function form(): WipayCheckoutResponse
    {
        return new WipayCheckoutResponse(
            action: $this->credentials->requestUrl,
            fields: $this->fields(),
        );
    }

    /**
     * @throws JsonException
     */
    public function create(): WipayCheckoutResponse
    {
        $fields = $this->fields();

        $response = Http::asForm()
            ->acceptJson()
            ->withoutRedirecting()
            ->timeout((int) config('wipay.timeout', 15))
            ->post($this->credentials->requestUrl, $fields);

        if ($response->failed()) {
            throw new WipayRequestException('WiPay checkout request failed.', $response);
        }

        $json = $response->json();
        $url = $response->json('url');

        if (! is_string($url) || $url === '') {
            throw new WipayRequestException('WiPay checkout response did not include a hosted URL.', $response);
        }

        return new WipayCheckoutResponse(
            action: $this->credentials->requestUrl,
            fields: $fields,
            url: $url,
            raw: is_array($json) ? $json : [],
        );
    }
}
