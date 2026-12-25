# Deployment checklist

## Server and release

PHP 8.4+, PDO SQLite, mbstring, OpenSSL, cURL, fileinfo and standard Laravel extensions. Install pinned dependencies with `composer install --no-dev --optimize-autoloader`. Serve **only `public/`**. Give the application write access to `storage`, `bootstrap/cache`, the SQLite file and its directory. HTTPS is required. Never expose repository root/private materials.

Copy `.env.example`, set `APP_ENV=production`, `APP_DEBUG=false`, persistent unique `APP_KEY`, actual HTTPS `APP_URL`, absolute database path, `SESSION_SECURE_COOKIE=true` and a unique cookie name. Keep database and storage on persistent volumes. SQLite is intended for one application host; test a server database and shared sessions/cache before scaling across hosts.

Run `php artisan migrate --force`, `php artisan db:seed --force`, then `php artisan academy:admin`. Production seeding does not create the default local administrator. If importing the local database, remove its local admin and create new credentials before exposure. Set final domain and approve legal policies in administration. Run `php artisan config:cache`, `php artisan route:cache`, `php artisan view:cache`; rebuild caches after settings/environment changes.

## SMTP

Set `MAIL_MAILER=smtp`, provider-supported `MAIL_SCHEME` (normally smtp/STARTTLS on 587), host/port/user/password/from, then `ACADEMY_EMAIL_ENABLED=true` and rebuild config. Test actual welcome, verification, reset, contact, booking and payment mailboxes, all four public languages and links. Provider acceptance is not proof of inbox delivery. Held messages are not automatically resent. Outbox contains personal data and temporary action links: restrict access and establish retention. Secrets stay in environment configuration.

## PayPal Sandbox acceptance — pending credentials

Create separate business and buyer Sandbox accounts. Set `PAYPAL_MODE=sandbox`, client/secret/merchant/webhook ID. Register `https://YOUR-DOMAIN/paypal/webhook` and subscribe to capture COMPLETED, PENDING, DENIED and REFUNDED events. Enable PayPal only after configuration, rebuild cache, approve a nonzero course price and use a verified student.

Test create → approve → server capture → verified enrollment → receipt. Test cancellation, invalid signature, incorrect merchant/currency/amount, repeated callbacks/webhooks, browser return before webhook, full/partial refunds and provider failures. Confirm no access before verified completion. Verified full refunds revoke access; partial refunds are tracked. Issue refunds inside PayPal; this application verifies their status and does not initiate/fabricate provider refunds. Dispute/chargeback automation is not implemented and requires operational review. Repeat acceptance with Live configuration before real sales.

Automated HTTP fixtures do not replace a real Sandbox test. References: [Orders](https://developer.paypal.com/api/orders/v2), [webhooks](https://developer.paypal.com/api/webhooks/v1).

## Operations and launch

- Generate the next fourteen days of availability manually from admin. No queue worker/scheduler is required. Removing a rule stops future generation but leaves generated slots. Unblocking a day does not silently reopen disabled slots.
- Meeting URLs are manually supplied Zoom/Google Meet HTTPS links; there is no automatic meeting-creation integration.
- Protect database/material/upload backups and test restores. Store no backups under `public/`.
- Monitor errors, failed mail and provider events. Agree retention of contacts/outbox/audits and retained financial records after account anonymization.
- Only essential session/language cookies are used. Add consent controls before adding advertising/analytics.
- Validate final canonical/sitemap and session-language behavior and Search Console after DNS/HTTPS. Local/review/private pages are noindex.
- Run regression tests and deployed smoke tests. Responsive and accessibility practices are implemented, but WCAG AA/Core Web Vitals certification has not been claimed.

This release includes the internal auto-graded placement test, timed manual-transfer subscriptions and private lessons. Full official exam simulation, AI, voice uploads, recurring billing and mobile apps remain outside scope.


## TCF Canada Academy domain and staged release

Domain: `tcfcanadaacademy.com`; enable HTTPS before public registration or payment proofs. Set `APP_URL=https://tcfcanadaacademy.com` on the server. DNS, SSL and hosting access are not configured by this source change.

PHP CLI and web must both meet `composer.lock` requirements (PHP >=8.4.1). Verify `php -r 'echo PHP_VERSION, " ", class_exists("DOMDocument") ? "DOM OK" : "DOM MISSING";'` using the exact server binary. Enable required DOM/XML, mbstring, fileinfo, OpenSSL and the chosen PDO driver in the hosting PHP selector. Do not bypass Composer platform checks.

Use MySQL credentials created on the server or a new private SQLite database. Never upload the local demo database or `.env`. If you use MySQL, run tests against a separate MySQL test database before public launch; the automated default tests use isolated SQLite.

First install (after server environment and Composer dependencies are ready):

```bash
PHP_BIN=/opt/alt/php84/usr/bin/php
"$PHP_BIN" artisan migrate --force
"$PHP_BIN" artisan db:seed --force
"$PHP_BIN" artisan academy:admin
"$PHP_BIN" artisan academy:stage 1
"$PHP_BIN" artisan config:cache
"$PHP_BIN" artisan route:cache
"$PHP_BIN" artisan view:cache
```

Production seed inserts six editable levels, inactive sample questions, inactive/unapproved sample plans and empty inactive transfer methods; it creates no sample student access or actual transactions. Local seed adds original text/PDF examples for testing. Repeated seeding preserves owner edits. No resetting/fresh migration is required. Keep `storage/app/private` persistent across releases for learning PDFs and payment proofs. Only public images belong under `public`.

For later code updates: upload/retrieve the reviewed release while preserving `.env`, database, `storage`, user uploads and `APP_KEY`; take a private server backup; run `migrate --force`, clear/rebuild application caches, and smoke-test the current phase. Do not re-import a local database. There is no automatic deployment configured.

Update of 2026-12-24 (Canada theme, WhatsApp QR, practice simulation): it adds the Composer package `chillerlan/php-qrcode`, so run `composer install --no-dev --optimize-autoloader` with the PHP 8.4 CLI before Artisan, then `migrate --force` (adds only `practice_tests`, `practice_questions`, `practice_attempts`). No existing table is changed. Optional, for a handover before Sara sends her own material: `php artisan academy:demo-content --force` adds the labelled sample lessons and practice tests and activates the sample placement questions, only where none exist; it never edits or deletes existing rows, plans, prices, payment methods, accounts or uploads. Replace or deactivate the samples from administration once real content arrives. Practice audio and student recordings are stored under `storage/app/private` and must persist across releases.

Update of 2026-12-26 (exam-format practice): run `migrate --force`; it only adds nullable columns (`practice_questions.image_path/image_mime/audio_path/audio_mime`, `practice_tests.topic_month`, `practice_attempts.mode`). No Composer change. Question pictures and audio are private under `storage/app/private/practice-questions`. New public page `/topics/{writing|speaking}` from stage 3.

For a phase-only change, no file upload is needed: use `/admin/stages` or `academy:stage 2` (replace the number as agreed). Test in a private browser without the owner account. Changing stage does not activate mail or PayPal, approve prices, or configure wallet/bank details.

Before stage 4: enter real recipient details, approve plans/prices/currency, review the original placement content with Sara, approve legal policies, and test a real operational transfer workflow. The receipt screenshot never proves receipt by itself. Confirm wallet/bank credit separately. No bank or wallet API integration is claimed.

## Source release package

Run ./scripts/package-release.ps1 on Windows to generate a source ZIP in dist/. It includes public/.htaccess and empty storage/cache directories. It excludes .env, databases, vendor, user uploads, logs and screenshots. Install pinned Composer dependencies on the host before Artisan. For an existing installation, extract into a new release folder and retain shared storage, uploads, environment and database; do not overwrite existing user data.
