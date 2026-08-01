# Upgrade Guide

## Upgrade to v1.1 / current

This release changes webhook verification and storage. Schedule the upgrade during a period when you can update WiPay's configured endpoint and observe delivery failures.

1. Back up the application database, deploy the package update, and publish the current package migrations:

   ```bash
   composer update maxiewright/laravel-wipay
   php artisan vendor:publish --tag=wipay-migrations
   php artisan migrate
   ```

   The fresh install migrations create `wipay_merchant_credentials` and `wipay_webhook_events`. The upgrade migration updates an existing `wipay_webhook_events` table, replaces legacy transaction-based uniqueness with a UUID `delivery_id` unique constraint, and removes the old raw `payload` column. Do not edit an already-run migration; publish the newly supplied migration and run it normally.

2. Configure a dedicated WiPay endpoint secret, enable the webhook route, and retain the default v1 settings:

   ```dotenv
   WIPAY_WEBHOOK_ENABLED=true
   WIPAY_WEBHOOK_PATH=wipay/webhook
   WIPAY_WEBHOOK_SECRET=replace-with-a-new-endpoint-secret
   WIPAY_WEBHOOK_SIGNATURE_VERSION=v1
   WIPAY_WEBHOOK_TIMESTAMP_TOLERANCE=300
   WIPAY_WEBHOOK_ALLOW_API_KEY_FALLBACK=false
   ```

   Merchant installations must set each enabled merchant credential's `webhook_secret`. Endpoint secrets are not API keys.

3. In WiPay, register the new HTTPS endpoint URL and endpoint secret. Update firewall, load-balancer, or reverse-proxy rules to permit WiPay to `POST` to exactly `WIPAY_WEBHOOK_PATH`, including any deliberate per-merchant opaque route identifier. Rotate any former webhook secret according to your WiPay account process; do not reuse an API key as the endpoint secret.

4. Update webhook consumers. Listen to `WipayWebhookDeliveryVerified` for a new verified delivery; use the delivery UUID for application-level idempotency. Treat `WipayWebhookDuplicate` as an already accepted delivery and `WipayWebhookRejected` as invalid. A `204` means the package durably accepted the delivery; `400` causes WiPay to retry according to its delivery policy.

5. Confirm your retention/cleanup policy. Existing raw webhook payloads in other application tables, logs, queues, or backups may contain card, customer, or secret data; remove or expire them according to your security and compliance requirements. The new package storage keeps a redacted envelope only.

## Breaking behavioral changes

- Legacy MD5 webhooks are removed. `Wipay::verifyWebhook()` now accepts an `Illuminate\Http\Request`, verifies the raw body with v1 HMAC-SHA-256, and rejects the former array/MD5 webhook API. MD5 remains only for browser return verification via `Wipay::verifyReturn()`.
- The package no longer has a cache-based webhook deduplication fallback. The webhook-event migration is required for durable acceptance and idempotency.
- A webhook must supply the five `X-WiPay-Webhook-*` headers, a UUID delivery ID, a current timestamp, version `v1`, and a signature produced with the endpoint secret. Invalid requests receive a non-2xx response.
- API-key fallback is no longer implicit. Leave `WIPAY_WEBHOOK_ALLOW_API_KEY_FALLBACK=false`; enabling it is a temporary, discouraged compatibility measure only.
- Checkout creation is not retried automatically because POST retries can produce duplicate payment attempts. Handle failed checkout creation in the application order flow.
