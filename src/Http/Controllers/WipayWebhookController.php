<?php

namespace Maxiewright\LaravelWipay\Http\Controllers;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Request;
use Maxiewright\LaravelWipay\Events\WipayWebhookRejected;
use Maxiewright\LaravelWipay\Events\WipayWebhookVerified;
use Maxiewright\LaravelWipay\LaravelWipay;
use Maxiewright\LaravelWipay\Support\WipayDataDecoder;

class WipayWebhookController
{
    public function __invoke(Request $request, LaravelWipay $wipay, WipayDataDecoder $dataDecoder)
    {
        $owner = $this->merchantOwner($request, $dataDecoder);
        $result = $owner instanceof Model
            ? $wipay->verifyWebhook($request, mode: 'merchant', owner: $owner)
            : $wipay->verifyWebhook($request);

        event($result->ok()
            ? new WipayWebhookVerified($result)
            : new WipayWebhookRejected($result));

        return response('', 200);
    }

    private function merchantOwner(Request $request, WipayDataDecoder $dataDecoder): ?Model
    {
        $data = $dataDecoder->decode($request->input('data'));
        $ownerType = $data['wipay_owner_type'] ?? null;
        $ownerId = $data['wipay_owner_id'] ?? null;

        if (! is_string($ownerType) || $ownerType === '' || $ownerId === null || $ownerId === '') {
            return null;
        }

        $ownerClass = Relation::getMorphedModel($ownerType) ?? $ownerType;

        if (! class_exists($ownerClass) || ! is_subclass_of($ownerClass, Model::class)) {
            return null;
        }

        return $ownerClass::query()->find($ownerId);
    }
}
