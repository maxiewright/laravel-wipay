# Laravel WiPay — v1.0.0 (Initial Release)

We’re excited to announce the first official release of Laravel WiPay — a secure, tested, and Laravel-first integration for WiPay Caribbean hosted checkout, return verification, and webhook handling.

Overview
--------
Laravel WiPay provides a simple, secure API for integrating WiPay hosted payments into your Laravel applications and packages. This initial release focuses on correctness, security, and production-readiness for merchants and platforms across the Caribbean.

Key features
------------
- Secure verification: webhook verification now prefers webhook_secret (platform & merchant) with a configurable fallback.
- Webhook idempotency: persistent recording of webhook events (wipay_webhook_events migration) and detection of duplicate/replayed webhooks.
- Robust checkout handling: hosted checkout errors surface as WipayCheckoutFailedException and are logged (redacted) for auditing.
- Observability hooks: pluggable MetricCollector increments basic metrics (wipay.webhook.verified, wipay.webhook.rejected).
- Encrypted merchant credentials: merchant API keys and webhook secrets use Laravels encrypted cast.
- Full test coverage: comprehensive unit and feature tests included and passing.

Why use this package
--------------------
- Designed for Laravel 11/12/13 compatibility with modern PHP.
- Focused on real-world requirements: multi-merchant support, secure credential storage, and webhook safety.
- Lightweight and composable — suitable for apps and other packages.

Installing
----------
Install via Composer:

composer require maxiewright/laravel-wipay

Publish config and migrations:

php artisan vendor:publish --tag="wipay-config"
php artisan vendor:publish --tag="wipay-migrations"
php artisan migrate

Configuration
-------------
Review config/wipay.php. Important new keys:
- wipay.platform.webhook_secret — (optional) platform webhook secret
- wipay.hash.allow_webhook_api_key_fallback — (bool) allow falling back to api_key for webhook verification (default: false)

Upgrade & Migration notes
-------------------------
- Publishing and running the included migration enables persistent webhook deduplication. If you cannot run migrations immediately, the package falls back to a short-lived cache-based dedupe window.

Security & operational notes
---------------------------
- Keep your APP_KEY stable; encrypted merchant credentials rely on it.
- WiPay’s verification uses MD5 as per their protocol. The package verifies MD5 hashes for compatibility but recommends treating endpoints as untrusted and validating amounts, orders, and currency locally.
- Logs and database records redact sensitive fields (api_key, webhook_secret, payment_link_url, scan_to_pay_url, hash, token, secret).

Developer & maintainer notes
----------------------------
- Event: WipayWebhookDuplicate is emitted for replayed webhooks.
- Exception: WipayCheckoutFailedException is thrown for failed hosted checkout HTTP requests — catch where appropriate.
- MetricCollector is pluggable — bind your own implementation for Prometheus/StatsD integration.

Changelog (high level)
----------------------
- feat: prefer webhook_secret for webhook verification
- feat: webhook idempotency + WipayWebhookDuplicate event
- feat: add MetricCollector hooks and redacted logging
- fix: surface hosted checkout failures via exception

Acknowledgements
----------------
Thanks to contributors and early testers. Co-authored-by: Copilot <223556219+Copilot@users.noreply.github.com>

Support
-------
Report issues: https://github.com/maxiewright/laravel-wipay/issues

Notes
-----
This file is checked into the repository at .dev/release-notes.md as the official release note for v1.0.0. Edit as needed before publishing the GitHub release.

Prepared by: Release orchestration agent
Timestamp: 2026-06-11T12:15:54-04:00
