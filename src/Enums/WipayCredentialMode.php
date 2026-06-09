<?php

namespace Maxiewright\LaravelWipay\Enums;

enum WipayCredentialMode: string
{
    case Platform = 'platform';
    case Merchant = 'merchant';
}
