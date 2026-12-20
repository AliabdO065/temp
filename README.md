# TCF Academy by Sara

Standalone multilingual academy: French default, Arabic RTL, English and Spanish. Public site, student accounts, private learning materials, single-instructor bookings, administrator CMS, PayPal order/capture/webhook verification and staged client reviews. No ERP dependency or shared database.

## Local installation

Requires PHP 8.4.1+, Composer and PDO SQLite. Dependencies are pinned in `composer.lock`. No Node build is required; CSS, JavaScript, fonts and images are local assets.

1. Run `composer install`.
2. Copy `.env.example` to `.env`. Set `DB_DATABASE` to the absolute path of `database/academy.sqlite`, then create the empty file.
3. Run `php artisan key:generate`, then `php artisan migrate --seed`.
4. Run `php artisan serve --host=127.0.0.1 --port=8150`, or `./start.ps1` on this workstation.
5. Open `http://127.0.0.1:8150/`. Select French, Arabic, English or Spanish from the language menu. The address stays unchanged; selection is stored in the session and an encrypted preference cookie.

Create your administrator interactively with `php artisan academy:admin`. Seeding never creates accounts or default passwords. Repeat seeding preserves existing accounts/content.

## Architecture

Laravel 13, server-rendered Blade, vanilla JavaScript and SQLite. Action/constructor injection resolves `Site`, `BookingService`, `AcademyMail` and `PayPal`. Controllers validate HTTP inputs; services coordinate transactions/provider calls. Localized content uses JSON and explicit publication/approval states. Database constraints protect occupied slots, provider IDs and enrollment uniqueness. Times are UTC with user-local display. Middleware enforces stages, role and account verification.

Private materials stay outside the web root. Payments use integer minor units; the server chooses the price and reconciles merchant, reference, currency and capture amount before granting access. Signed stage links expire and support revocation.

## Maintenance

- Routes: `routes/web.php`; schema: `database/migrations`; business services: `app/Services`.
- Translations: `lang/{fr,ar,en,es}/academy.php and learning.php`; UI: `resources/views`, `public/academy.css`, `public/portal.css`, `public/studio.css`, `public/academy.js`.
- Add fields through validation, translated views and schema together. Add business modules through separate services/controllers/routes and migrations. Do not edit an applied migration on a deployed database.
- The learning module provides six levels, weighted placement tests, private lessons, manual-transfer subscriptions, and auditable admin approvals. Official full exam simulation, AI and automatic recurring billing are outside this release.

## Validation and handover

`composer test` or `php vendor/bin/phpunit` uses an isolated in-memory database. `php vendor/bin/pint --test` checks PHP formatting. `node --check public/academy.js` checks JavaScript syntax. `php artisan academy:readiness` reports configuration presence, without printing secrets or claiming provider connectivity.

See [presentation stages](docs/CLIENT-STAGES.md), [deployment](docs/DEPLOYMENT.md), [owner approvals](docs/OWNER-APPROVALS.md), [testing](docs/TESTING.md) and [asset sources](docs/ASSETS.md).

See [complete Arabic feature inventory](docs/FEATURES-AR.md) and [client request mapping](docs/REQUEST-TRACEABILITY.md). Public domain: https://tcfcanadaacademy.com after SSL setup. Admin interface is Arabic/English independently of the public locale. New production installs start at presentation phase 1.

Release 1: the same public_stage setting restricts both website and administration. First installs start at phase 1 in every non-test environment. To progress before final handover, run `php artisan academy:stage 2` on the server. Admin phase controls are available only in phase 4. Local review can use `academy:stage 4`. No additional role system is needed.
