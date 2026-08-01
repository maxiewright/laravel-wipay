<?php

namespace Maxiewright\LaravelWipay\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Maxiewright\LaravelWipay\Events\WipayWebhookDeliveryVerified;
use Maxiewright\LaravelWipay\Events\WipayWebhookDuplicate;
use Maxiewright\LaravelWipay\Events\WipayWebhookRejected;
use Maxiewright\LaravelWipay\Events\WipayWebhookVerified;
use Maxiewright\LaravelWipay\Models\WipayWebhookEvent;
use Maxiewright\LaravelWipay\Support\WipayWebhookVerifier;

class WipayWebhookController
{
    public function __invoke(Request $request, WipayWebhookVerifier $verifier)
    {
        $verification = $verifier->verify($request);

        if ($verification->isRejected()) {
            Log::warning('Wipay webhook verification failed', ['reason' => $verification->reason]);
            event(new WipayWebhookRejected($verification->result));

            return response('', 400);
        }

        $delivery = $verification->delivery;

        if ($delivery === null) {
            Log::warning('Wipay webhook verification failed', ['reason' => 'missing_verified_delivery']);
            event(new WipayWebhookRejected($verification->result));

            return response('', 400);
        }

        DB::transaction(function () use ($delivery, $verification): void {
            $webhookEvent = WipayWebhookEvent::query()->createOrFirst(
                ['delivery_id' => $delivery->id],
                [
                    'event_name' => $delivery->event,
                    'occurred_at' => $delivery->occurredAt,
                    'transaction_id' => $delivery->transactionId,
                    'order_id' => $delivery->orderId,
                    'credential_mode' => $delivery->credentialMode->value,
                    'owner_type' => $delivery->owner?->getMorphClass(),
                    'owner_id' => $delivery->owner?->getKey(),
                    'redacted_payload' => $delivery->envelope,
                    'processed_at' => now(),
                ],
            );

            if ($webhookEvent->wasRecentlyCreated) {
                DB::afterCommit(function () use ($delivery, $verification): void {
                    event(new WipayWebhookDeliveryVerified($delivery));
                    event(new WipayWebhookVerified($verification->result));
                });

                return;
            }

            DB::afterCommit(fn () => event(new WipayWebhookDuplicate($verification->result)));
        });

        return response()->noContent();
    }
}
