# WiPay Webhook Hardening Design

## Goal

Make `maxiewright/laravel-wipay` safe for Laravel 11--13 multi-tenant applications by replacing its legacy MD5 webhook path with WiPay's current raw-body HMAC delivery protocol. Browser `response_url` verification remains MD5-based and application-owned.

## Scope and Compatibility

The package remains framework-agnostic within Laravel and contains no KaisoDesk models or business rules. Hosted checkout, merchant-owned checkout, `verifyReturn()`, and the existing `WipayResult` payment events remain supported. `verifyWebhook()` and the existing webhook result events remain compatibility APIs; the package route will use the new delivery flow.

## Webhook Delivery Flow

1. The route reads `Request::getContent()` as the exact raw body and captures all five WiPay headers.
2. A verifier rejects missing or malformed headers, unsupported signature versions, timestamps outside the configured 300-second tolerance, malformed `sha256=<64 lowercase hexadecimal>` signatures, missing secrets, and HMAC mismatches. It uses `hash_hmac('sha256', $rawBody, $secret)` and `hash_equals()`.
3. A safe owner resolver may nominate a *candidate* persisted merchant owner from request context before verification. The candidate never authorizes a tenant; the package accepts it only when that owner's endpoint secret verifies the raw body. The default resolver handles platform credentials only. Applications needing merchant webhooks bind the documented resolver contract and must use their own authenticated route or other request context to choose the candidate.
4. The package parses JSON only after signature verification. It requires a Payments API envelope with an ID equal to `X-WiPay-Webhook-Id`, event equal to `X-WiPay-Webhook-Event`, an ISO-8601 `occurred_at`, and object `data`/`meta` values. It accepts `payment.*` lifecycle events and `webhook.test` without interpreting a non-success payment outcome as invalid.
5. In one database transaction, the package creates a delivery record keyed uniquely by `delivery_id`, writes only a redacted diagnostic envelope, and sets `processed_at`. A unique-key conflict is a duplicate: no redispatch occurs and the route returns 2xx.
6. After commit, valid new deliveries emit a generic verified-delivery event and the existing verified webhook event. Rejections emit a rejected-delivery event and use non-2xx responses. Duplicate deliveries emit the duplicate event and return 2xx.

The design follows WiPay's raw-body signature, replay, idempotency, acknowledgement, and payment-lifecycle documentation: <https://docs.wipayfinancial.com/webhooks> and <https://docs.wipayfinancial.com/webhooks/payments-api>.

## Public API

New focused types separate delivery handling from return verification:

- `WipayWebhookVerifier`: validates headers and raw HMAC and returns either a verified envelope or a machine-readable rejection reason.
- `WipayWebhookOwnerResolver`: application extension contract for resolving an untrusted candidate merchant owner. It receives the request but documentation forbids treating the candidate as authenticated before HMAC verification.
- `WipayWebhookDelivery`: readonly value object containing delivery ID, event name, occurrence time, owner, transaction reference, credential mode, and redacted envelope.
- `WipayWebhookDeliveryVerified`: generic post-commit event containing `WipayWebhookDelivery`.

`WipayWebhookVerified`, `WipayWebhookDuplicate`, and `WipayWebhookRejected` remain emitted for compatible listeners, using a correctly populated redacted `WipayResult` where that legacy shape can represent the delivery. New consumers should use the delivery events, which distinguish a browser return, an accepted delivery, a duplicate delivery, and a rejected delivery.

## Persistence and Privacy

The webhook-event schema gains `delivery_id` (unique), `event_name`, `occurred_at`, and nullable transaction/order references. The historical transaction/owner uniqueness index is removed so `payment.success`, refunds, chargebacks, and fraud events for one transaction are independently persisted. New installs receive the correct schema; an additive upgrade migration migrates existing installations safely.

The package will not persist an unredacted webhook body. The redactor removes endpoint secrets, API credentials, signatures, authorization data, card data, customer name, email, phone, address, and integrator pass-through data recursively. Logs include only reason codes and redacted diagnostic context.

Merchant credential `api_key` and `webhook_secret` stay encrypted and become hidden model attributes. The credential model uses an explicit allowlist, while repository writes discard caller-provided `owner_type` and `owner_id`; only the persisted repository owner supplies those values.

## Configuration and Checkout

`wipay.webhook` gains signature version and timestamp tolerance settings plus an explicit, disabled-by-default API-key fallback setting for legacy endpoint-secret deployments. API keys are never used as a webhook secret unless that setting is enabled.

Checkout creation receives separate `connect_timeout` and total `timeout` configuration. It does not retry POST checkout creation automatically because WiPay has not documented a safe checkout-creation idempotency key.

## Verification and Documentation

Pest coverage will test platform and merchant raw HMACs, invalid/malformed signatures, stale timestamps, malformed JSON after successful signing, duplicate delivery IDs, multiple lifecycle events per transaction, owner isolation, non-leakage, timeouts, and existing browser-return and checkout behavior. README, config comments, changelog, and upgrade notes will clearly state that MD5 applies only to the browser return flow and explain the merchant owner resolver and credential-form authorization responsibilities.
