<?php

namespace Maxiewright\LaravelWipay\Events;

use Maxiewright\LaravelWipay\Data\WipayResult;

final readonly class WipayPaymentRejected
{
    public function __construct(public WipayResult $result) {}
}
