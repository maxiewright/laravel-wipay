# Changelog

All notable changes to `laravel-wipay` will be documented in this file.

## Unreleased (v1.1.0)

This release will be tagged as `v1.1.0` after [pull request #2](https://github.com/maxiewright/laravel-wipay/pull/2) is merged. Release details are maintained in [`.dev/release-notes.md`](.dev/release-notes.md).

### Security

- Replaced legacy MD5 webhook verification with v1 HMAC-SHA-256 verification of the raw request body, constant-time signature comparison, required WiPay webhook headers, timestamp checks, and UUID delivery IDs.
- MD5 remains only for browser `response_url` return verification through `Wipay::verifyReturn()`; `Wipay::verifyWebhook()` now requires an `Illuminate\Http\Request`.
- Redacts webhook envelopes and prevents raw payload, payment-card/customer data, and secrets from being persisted or logged.

### Webhooks and events

- Added durable, database-backed delivery idempotency with the `wipay_webhook_events` migration; removed the cache deduplication fallback.
- Added `WipayWebhookDeliveryVerified` with a generic `WipayWebhookDelivery` payload.
- Retained `WipayWebhookVerified`, `WipayWebhookDuplicate`, and `WipayWebhookRejected` compatibility events.
- Added `WipayWebhookOwnerResolver` for application-defined, candidate-only merchant owner routing.

### Configuration and API

- Added v1 raw-HMAC webhook signature-version and timestamp-tolerance configuration.
- Added `WIPAY_CONNECT_TIMEOUT` (default 5 seconds) for hosted checkout requests.
- Checkout creation does not automatically retry POST requests to avoid duplicate payment attempts.

### Upgrade

- Publish and run the current migrations, update the configured WiPay endpoint secret and firewall rules, and follow [UPGRADE.md](UPGRADE.md) for breaking changes.

## v1.0.0 - 2026-06-11

### Initial release

- Platform and owner-scoped merchant hosted checkout.
- Browser return verification, payment links, encrypted merchant credentials, and WiPay configuration for supported Caribbean markets.
