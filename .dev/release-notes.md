# Laravel WiPay v1.1.0 — Secure webhook deliveries

## Release status

- **Target branch:** `main`
- **Pull request:** [#2 — Harden WiPay webhook deliveries for production](https://github.com/maxiewright/laravel-wipay/pull/2) (draft, targeting `main`).
- **Tag:** `v1.1.0` will be created after the PR is merged.

## Highlights

This release hardens the package's WiPay webhook integration for production use with Laravel 11–13 and PHP 8.4.

- Verifies WiPay v1 webhooks using HMAC-SHA-256 over the exact raw JSON request body, required webhook headers, constant-time comparison, timestamp tolerance, and UUID delivery identifiers.
- Keeps legacy MD5 verification exclusively for browser `response_url` returns through `Wipay::verifyReturn()`; it is no longer accepted for webhook authentication.
- Persists minimal, redacted webhook-delivery metadata for database-backed idempotency. Duplicate deliveries return successfully without redispatching application events.
- Dispatches generic verified-delivery events only after the surrounding database transaction commits, while retaining compatibility lifecycle events.
- Adds safe merchant-owner candidate routing, encrypted credential handling, and defensive configuration for secret encryption.
- Adds separate checkout connect and total timeouts and removes automatic POST retries to avoid duplicate payment attempts.

## Upgrade notes

Publish and run the current package migrations, configure the WiPay webhook endpoint secret, and allow the documented webhook headers through any proxy or firewall. Review [UPGRADE.md](../UPGRADE.md) before deploying.

## Validation

- `composer test` — 103 passing tests, 372 assertions
- `composer format -- --dirty`
- `composer analyse`

## Support

Report issues at https://github.com/maxiewright/laravel-wipay/issues.
