<?php

namespace Maxiewright\LaravelWipay\Support;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Maxiewright\LaravelWipay\Contracts\WipayWebhookOwnerResolver;

final class NullWipayWebhookOwnerResolver implements WipayWebhookOwnerResolver
{
    public function resolve(Request $request): ?Model
    {
        return null;
    }
}
