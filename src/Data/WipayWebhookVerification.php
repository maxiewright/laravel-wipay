<?php

namespace Maxiewright\LaravelWipay\Data;

final readonly class WipayWebhookVerification
{
    public bool $rejected;

    public function __construct(
        public bool $accepted,
        public ?string $reason,
        public ?WipayWebhookDelivery $delivery,
        public WipayResult $result,
    ) {
        $this->rejected = ! $accepted;
    }

    public function isAccepted(): bool
    {
        return $this->accepted;
    }

    public function isRejected(): bool
    {
        return $this->rejected;
    }
}
