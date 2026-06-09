<?php

namespace Maxiewright\LaravelWipay\Contracts;

use Illuminate\Database\Eloquent\Model;
use Maxiewright\LaravelWipay\Data\WipayCheckout;
use Maxiewright\LaravelWipay\Data\WipayCredentials;

interface WipayCredentialResolver
{
    public function resolve(?WipayCheckout $checkout = null, ?Model $owner = null): WipayCredentials;
}
