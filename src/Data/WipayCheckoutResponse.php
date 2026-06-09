<?php

namespace Maxiewright\LaravelWipay\Data;

final readonly class WipayCheckoutResponse
{
    /**
     * @param  array<string, string>  $fields
     * @param  array<string, mixed>  $raw
     */
    public function __construct(
        public string $action,
        public array $fields,
        public ?string $url = null,
        public array $raw = [],
    ) {}

    public function url(): ?string
    {
        return $this->url;
    }

    public function action(): string
    {
        return $this->action;
    }

    /**
     * @return array<string, string>
     */
    public function fields(): array
    {
        return $this->fields;
    }
}
