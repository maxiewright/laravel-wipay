<?php

namespace Maxiewright\LaravelWipay\Exceptions;

use Illuminate\Http\Client\Response;
use RuntimeException;

class WipayRequestException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly ?Response $response = null,
    ) {
        parent::__construct($message);
    }
}
