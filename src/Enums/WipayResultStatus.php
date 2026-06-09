<?php

namespace Maxiewright\LaravelWipay\Enums;

enum WipayResultStatus: string
{
    case Success = 'success';
    case Failed = 'failed';
    case Error = 'error';
    case Unknown = 'unknown';
}
