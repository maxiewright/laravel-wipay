<?php

namespace Maxiewright\LaravelWipay\Checkout;

use Illuminate\Support\Facades\Http;
use JsonException;
use Maxiewright\LaravelWipay\Data\WipayCheckout;
use Maxiewright\LaravelWipay\Data\WipayCheckoutResponse;
use Maxiewright\LaravelWipay\Data\WipayCredentials;
use Maxiewright\LaravelWipay\LaravelWipay;
use Maxiewright\LaravelWipay\Support\FakeWipay;
use Maxiewright\LaravelWipay\Support\WipayPayloadBuilder;
use Maxiewright\LaravelWipay\Support\WipayRedactor;
use Maxiewright\LaravelWipay\Exceptions\WipayCheckoutFailedException;
use Illuminate\Support\Facades\Log;
use Maxiewright\LaravelWipay\Support\WipayRedactor;
use Maxiewright\LaravelWipay\Exceptions\WipayCheckoutFailedException;
use Illuminate\Support\Facades\Log;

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
        $wipay = app(LaravelWipay::class);

        if ($wipay instanceof FakeWipay) {
            $wipay->recordCheckout($fields);

            return new WipayCheckoutResponse(
                action: $this->credentials->requestUrl,
                fields: $fields,
                url: $wipay->scriptedCheckoutUrl(),
                raw: [],
            );
        }

        $response = Http::asForm()
            ->acceptJson()
            ->withoutRedirecting()
            ->timeout((int) config('wipay.timeout', 15))
            ->post($this->credentials->requestUrl, $fields);

        $json = $response->json();
        $url = $response->json('url');
        $raw = is_array($json) ? $json : [];

        if ($response->failed()) {
            // log a redacted warning and return a null URL response so callers can handle failures without exception.
            $redacted = WipayRedactor::redact($fields);
            Log::warning('Wipay checkout HTTP request failed', [
                'status' => $response->status(),
                'request' => $redacted,
                'response' => is_array($raw) ? array_slice($raw, 0, 10) : [],
            ]);

            return new WipayCheckoutResponse(
                action: $this->credentials->requestUrl,
                fields: $fields,
                raw: $raw,
            );
        }

        if (! is_string($url) || $url === '') {
            return new WipayCheckoutResponse(
                action: $this->credentials->requestUrl,
                fields: $fields,
                raw: $raw,
            );
        }

        return new WipayCheckoutResponse(
            action: $this->credentials->requestUrl,
            fields: $fields,
            url: $url,
            raw: $raw,
        );
    }
}
