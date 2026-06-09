<?php

namespace Maxiewright\LaravelWipay\Support;

final readonly class WipayLinks
{
    public function __construct(
        private ?string $paymentLinkUrl,
        private ?string $scanToPayUrl,
    ) {}

    public function paymentLink(): ?string
    {
        return $this->paymentLinkUrl;
    }

    public function scanToPay(): ?string
    {
        return $this->scanToPayUrl;
    }

    public function hasPaymentLink(): bool
    {
        return $this->paymentLinkUrl !== null && $this->paymentLinkUrl !== '';
    }

    public function hasScanToPay(): bool
    {
        return $this->scanToPayUrl !== null && $this->scanToPayUrl !== '';
    }
}
