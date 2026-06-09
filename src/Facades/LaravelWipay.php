<?php

namespace Maxiewright\LaravelWipay\Facades;

use Illuminate\Support\Facades\Facade;

/**
 * @see \Maxiewright\LaravelWipay\LaravelWipay
 */
class LaravelWipay extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return \Maxiewright\LaravelWipay\LaravelWipay::class;
    }
}
