<?php

use Maxiewright\LaravelWipay\LaravelWipay;

it('resolves the package entrypoint', function (): void {
    expect(app(LaravelWipay::class))->toBeInstanceOf(LaravelWipay::class);
});
