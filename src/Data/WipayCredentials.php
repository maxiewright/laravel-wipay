<?php

namespace Maxiewright\LaravelWipay\Data;

use Maxiewright\LaravelWipay\Enums\WipayCredentialMode;

final readonly class WipayCredentials
{
    public function __construct(
        public WipayCredentialMode $mode,
        public string $environment,
        public string $countryCode,
        public string $currency,
        public string $requestUrl,
        public string $accountNumber,
        public string $apiKey,
        public ?string $webhookSecret = null,
        public ?string $paymentLinkUrl = null,
        public ?string $scanToPayUrl = null,
        public string $feeStructure = 'merchant_absorb',
        public string $origin = 'Laravel',
    ) {}
}
