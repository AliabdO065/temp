# Release 1 — TCF Canada Academy

Target repository: https://github.com/AliabdO065/temp . Source publication only; no hosting deployment is configured.

The source contains the complete application. A new database starts with public_stage=1. Website and admin both follow this one setting; no new roles. Later module URLs, including writes and phase management, return 404 until their phase. Signed public preview links cannot unlock admin modules beyond the release stage.

Phase 1 administration: homepage overview, brand/site settings, translations and instructor/logo upload, contact messages, legal policy editing. Phase 2 adds course/content editors and plan editing; phase 3 adds students/placement/levels/lessons/bookings; phase 4 adds transfers/payment methods/payments/subscription actions and final feature/phase control screens.

Deployment prerequisites and exact installation are in DEPLOYMENT.md. Never copy .env, local database, uploaded files, logs, sessions or APP_KEY into Git. Run Composer on PHP >=8.4.1, set server environment/database, migrate and seed, create an administrator with academy:admin, then run academy:stage 1. Seeding creates no accounts/default passwords. On later releases preserve the existing server data and change only code/migrations and stage as agreed. To open phase 2, run academy:stage 2; no data import or role changes.
