<?php

namespace Maxiewright\LaravelWipay\Http\Controllers;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Maxiewright\LaravelWipay\Events\WipayWebhookDuplicate;
use Maxiewright\LaravelWipay\Events\WipayWebhookRejected;
use Maxiewright\LaravelWipay\Events\WipayWebhookVerified;
use Maxiewright\LaravelWipay\LaravelWipay;
use Maxiewright\LaravelWipay\Models\WipayMerchantCredential;
use Maxiewright\LaravelWipay\Models\WipayWebhookEvent;
use Maxiewright\LaravelWipay\Support\MetricCollector;
use Maxiewright\LaravelWipay\Support\WipayDataDecoder;
use Maxiewright\LaravelWipay\Support\WipayRedactor;
use Maxiewright\LaravelWipay\Support\MetricCollector;
use Illuminate\Support\Facades\Log;

class WipayWebhookController
{
    public function __invoke(Request $request, LaravelWipay $wipay, WipayDataDecoder $dataDecoder)
    {
        // log incoming webhook at debug level with redacted payload
        try {
            $payload = $request->all();
            $redacted = WipayRedactor::redact(is_array($payload) ? $payload : []);
            Log::debug('Received Wipay webhook', ['payload' => $redacted]);
        } catch (\Throwable $e) {
            // swallow logging errors
            Log::debug('Failed to redact webhook payload');
        }

        $owner = $this->merchantOwner($request, $dataDecoder);
        $result = $owner instanceof Model
            ? $wipay->verifyWebhook($request, mode: 'merchant', owner: $owner)
            : $wipay->verifyWebhook($request);

        if ($result->ok()) {
            MetricCollector::increment('wipay.webhook.verified');

            // If migrations not published / table missing, fall back to original behaviour.
            if (! \Illuminate\Support\Facades\Schema::hasTable('wipay_webhook_events')) {
                // fallback idempotency using cache when migrations not published
                $cacheKey = 'wipay.webhook.processed:'.($result->credentialMode->value ?? 'unknown').':'.($owner instanceof Model ? $owner->getMorphClass() : 'none').':'.($owner instanceof Model ? $owner->getKey() : 'none').':'.($result->transactionId ?? 'none');

                $store = config('wipay.metrics.cache_store', 'array');

                if (\Illuminate\Support\Facades\Cache::store($store)->has($cacheKey)) {
                    event(new \Maxiewright\LaravelWipay\Events\WipayWebhookDuplicate($result));
                    Log::info('Duplicate wipay webhook (cache)', ['transaction_id' => $result->transactionId]);

                    return response('', 200);
                }

                // mark as processed for a short window
                \Illuminate\Support\Facades\Cache::store($store)->put($cacheKey, true, now()->addMinutes(10));

                event(new WipayWebhookVerified($result));

                return response('', 200);
            }

            // Idempotency / replay protection: check for existing processed event for this owner + transaction
            $query = \Maxiewright\LaravelWipay\Models\WipayWebhookEvent::query()
                ->where('transaction_id', $result->transactionId)
                ->where('credential_mode', $result->credentialMode->value);

            if ($owner instanceof Model) {
                $query->where('owner_type', $owner->getMorphClass())->where('owner_id', $owner->getKey());
            } else {
                $query->whereNull('owner_type')->whereNull('owner_id');
            }

            $existing = $query->first();

            if ($existing && $existing->processed_at !== null) {
                // Duplicate/replay detected
                event(new \Maxiewright\LaravelWipay\Events\WipayWebhookDuplicate($result));
                Log::info('Duplicate wipay webhook', ['transaction_id' => $result->transactionId]);

                return response('', 200);
            }

            // Persist record and mark processed
            \Maxiewright\LaravelWipay\Models\WipayWebhookEvent::create([
                'transaction_id' => $result->transactionId,
                'order_id' => $result->orderId,
                'credential_mode' => $result->credentialMode->value,
                'owner_type' => $owner instanceof Model ? $owner->getMorphClass() : null,
                'owner_id' => $owner instanceof Model ? $owner->getKey() : null,
                'payload' => $request->all(),
                'redacted_payload' => WipayRedactor::redact($request->all()),
                'processed_at' => now(),
            ]);

            event(new WipayWebhookVerified($result));

            return response('', 200);
        } else {
            MetricCollector::increment('wipay.webhook.rejected');
            Log::warning('Wipay webhook verification failed', ['reason' => $result->rejectionReason ?? null]);
            event(new WipayWebhookRejected($result));
        }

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

        $credential = WipayMerchantCredential::query()
            ->where('owner_type', $ownerType)
            ->where('owner_id', $ownerId)
            ->where('environment', config('wipay.environment', 'sandbox'))
            ->where('enabled', true)
            ->latest('updated_at')
            ->first();

        if (! $credential instanceof WipayMerchantCredential) {
            return null;
        }

        return $credential->owner;
    }
}
