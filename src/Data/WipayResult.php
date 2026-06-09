<?php

namespace Maxiewright\LaravelWipay\Data;

use Maxiewright\LaravelWipay\Enums\WipayCredentialMode;
use Maxiewright\LaravelWipay\Enums\WipayResultStatus;

final readonly class WipayResult
{
    /**
     * @param  array<string, mixed>|string|null  $data
     * @param  array<string, mixed>  $raw
     */
    public function __construct(
        public bool $verified,
        public WipayResultStatus $status,
        public ?string $message = null,
        public ?string $transactionId = null,
        public ?string $orderId = null,
        public ?string $total = null,
        public ?string $currency = null,
        public ?string $card = null,
        public ?string $date = null,
        public array|string|null $data = null,
        public ?string $hash = null,
        public bool $hashVerified = false,
        public array $raw = [],
        public ?string $rejectionReason = null,
        public WipayCredentialMode $credentialMode = WipayCredentialMode::Platform,
    ) {}

    public function ok(): bool
    {
        return $this->verified && $this->status === WipayResultStatus::Success;
    }

    public function verified(): bool
    {
        return $this->verified;
    }

    public function rejected(): bool
    {
        return ! $this->verified;
    }

    public function failed(): bool
    {
        return $this->status !== WipayResultStatus::Success;
    }
}
