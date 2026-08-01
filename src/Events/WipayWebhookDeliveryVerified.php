<?php

namespace Maxiewright\LaravelWipay\Events;

use Maxiewright\LaravelWipay\Data\WipayWebhookDelivery;

final readonly class WipayWebhookDeliveryVerified
{
    public function __construct(public WipayWebhookDelivery $delivery) {}
}
