<?php

namespace Maxiewright\LaravelWipay\Events;

use Maxiewright\LaravelWipay\Data\WipayResult;

final readonly class WipayPaymentVerified
{
    public function __construct(public WipayResult $result) {}
}
