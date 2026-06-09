<?php

namespace Maxiewright\LaravelWipay\Data;

final readonly class WipayCheckout
{
    /**
     * @param  array<string, mixed>|string|null  $data
     */
    public function __construct(
        public string $orderId,
        public string|float|int $total,
        public string $responseUrl,
        public ?string $customerName = null,
        public ?string $customerPhone = null,
        public ?string $customerEmail = null,
        public array|string|null $data = null,
        public ?string $countryCode = null,
        public ?string $currency = null,
        public ?string $feeStructure = null,
        public ?string $origin = null,
        public bool $avs = false,
        public ?string $cardType = null,
    ) {}
}
