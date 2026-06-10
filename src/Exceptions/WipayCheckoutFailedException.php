<?php

namespace Maxiewright\LaravelWipay\Exceptions;

use Exception;

class WipayCheckoutFailedException extends Exception
{
    public int $status;

    public array $body;

    public function __construct(string $message = 'Wipay checkout failed', int $status = 0, array $body = [], ?Exception $previous = null)
    {
        $this->status = $status;
        $this->body = $body;

        parent::__construct($message, 0, $previous);
    }

    public function getStatus(): int
    {
        return $this->status;
    }

    public function getBody(): array
    {
        return $this->body;
    }
}
