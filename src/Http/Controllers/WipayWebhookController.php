<?php

namespace Maxiewright\LaravelWipay\Http\Controllers;

use Illuminate\Http\Request;
use Maxiewright\LaravelWipay\Events\WipayWebhookRejected;
use Maxiewright\LaravelWipay\Events\WipayWebhookVerified;
use Maxiewright\LaravelWipay\LaravelWipay;

class WipayWebhookController
{
    public function __invoke(Request $request, LaravelWipay $wipay)
    {
        $result = $wipay->verifyWebhook($request);

        event($result->ok()
            ? new WipayWebhookVerified($result)
            : new WipayWebhookRejected($result));

        return response('', 200);
    }
}
