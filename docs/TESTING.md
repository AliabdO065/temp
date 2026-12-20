# Validation report — 20 December 2026

## Automated regression

PHP 8.4.26, Laravel 13, PHPUnit: **53 tests, 588 assertions, passing**. Tests use isolated in-memory SQLite, fake provider responses and private fake storage. Baseline before the learning module was 39 tests / 333 assertions.

Coverage adds all four public languages and Spanish seed content, independent Arabic/English admin language, every new admin editor, student learning screens, server-weighted placement grading, immutable attempts, own-result privacy, no content unlocked by a test score, price/duration/level snapshots, private receipt images, SVG rejection, approval idempotency, rejection, expiry, subscription extension/cancellation, plan deletion safety, production price approval, stage gates, repeatable seeds and independent action rate limits. Changing language repeatedly no longer consumes the registration allowance.

Existing booking conflict/ownership, verification/reset, role isolation, PayPal provider reconciliation, webhook duplication/refunds, content privacy, metadata, signed/revoked stage links and clean URLs still pass.

Laravel Pint passed for the complete project. JavaScript syntax (`node --check public/academy.js`), Blade caching and route caching passed; route cache was cleared for local development.

## Browser acceptance

Chromium / Playwright: **73 viewport/locale/page checks, zero document horizontal overflow and zero JavaScript page errors**. Public homepage/about/courses/subscriptions/contact/register were checked in French, Arabic, English and Spanish at 1440px and 390px. Admin overview, feature inventory, phases, plans, question editor and transfer requests were checked in Arabic/English at both widths. Student learning was checked at mobile width.

A real browser journey on a separate temporary SQLite database passed: register -> placement -> answer/auto-grade -> learning path -> plan -> image upload -> pending request -> administrator inspection/approval -> active level -> private text lesson. External mail and PayPal were disabled, and the sole active transfer method was explicitly a demonstration. No receiving account or real payment was used. Actual project data was not used for the browser transaction.

Screenshots in docs/preview/tcf-update/ are local QA artifacts excluded from the release package. Visual inspection covered the Arabic mobile homepage, Arabic admin feature inventory and mobile learning path.

## Boundaries and external acceptance

- Local project migrations and non-destructive seeds were applied. Existing accounts/content were preserved. The .env file was not modified.
- Source ZIP excludes environment, local databases, uploaded files, vendor, logs, runtime caches and screenshots. No GitHub/hosting automatic deployment is configured.
- Domain target is tcfcanadaacademy.com. No DNS, SSL or live deployment was performed.
- SMTP inbox delivery and PayPal Sandbox/Live acceptance remain untested because credentials are unavailable. Existing configuration gates remain in place.
- Transfer methods in the actual project are inactive with empty account details. Sample subscription prices require approval before production sales; sample questions/lessons require Sara’s review.
- Production/new-install seeding starts at presentation phase 1 and does not activate demo lessons, prices, questions or methods.
- Default automated database coverage is SQLite. If production uses MySQL, run the suite against a separate MySQL test database and perform deployed smoke tests before launch.
- This is local functional/responsive validation, not accessibility certification, performance certification or official TCF content validation.
## Release 1 dashboard gating

55 tests / 619 assertions pass after adding a shared stage policy for website and admin, direct read/write protection, phase transitions preserving data, and signed-preview isolation. New installs default to phase 1; no administrator or password is seeded. The prior 73 full-phase browser checks remain historical coverage; release-one pages are verified separately. Source Git tracking excludes temporary test storage.

Release-one browser validation passed: 16 Arabic/English admin page and desktop/mobile checks, future navigation absent, future public/admin URLs return 404, zero horizontal overflow. Staged source scan found zero runtime/private files or matches to configured secret values; Git preserves the PDF asset byte-for-byte.
