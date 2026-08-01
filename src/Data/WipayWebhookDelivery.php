<?php

namespace Maxiewright\LaravelWipay\Data;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Maxiewright\LaravelWipay\Enums\WipayCredentialMode;

final readonly class WipayWebhookDelivery
{
    /**
     * @param  array<string, mixed>  $envelope
     */
    public function __construct(
        public string $id,
        public string $event,
        public CarbonImmutable $occurredAt,
        public ?Model $owner,
        public WipayCredentialMode $credentialMode,
        public ?string $transactionId,
        public ?string $orderId,
        public array $envelope,
    ) {}
}
