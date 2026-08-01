<?php

namespace Maxiewright\LaravelWipay\Contracts;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

interface WipayWebhookOwnerResolver
{
    /**
     * Return a persisted merchant candidate from untrusted request context.
     *
     * Resolving a candidate does not authorize the delivery. The webhook verifier
     * still authenticates it with that candidate's endpoint secret.
     */
    public function resolve(Request $request): ?Model;
}
