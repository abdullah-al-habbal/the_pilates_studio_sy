# Known gaps

- Two console route files exist: only `routes/console/console.php` is loaded
  (`bootstrap/app.php`). `routes/console.php` is a stale copy that still holds
  the `logs:cleanup` daily 03:00 schedule, so that job is not scheduled.
- `phpunit.xml` hard-codes MySQL root credentials for the test database.
- Overlapping DTO folders: `app/DTOs`, `app/Dtos`, `app/Data`.
- Production API 404 incident (2026-09-12): root cause still unknown; see
  commit `243f738` for the report.
- Committed `public/build` is only a fallback; CI output can hash differently
  (Node/Tailwind versions). Rebuild and commit it occasionally. No Node version is
  pinned in the repo; the deploy workflow uses Node 22.
- Hostinger: no Cron Jobs exist, so `schedule:run` and the queue worker are not running
  (`QUEUE_CONNECTION=database`). Plan and open tasks: [hostinger.md](hostinger.md).
- `MAIL_MAILER=log` on both servers: OTP email is logged, not sent. Production SMTP plan: [hostinger.md](hostinger.md#email-production-only).
- **Security:** with `APP_DEBUG=true` or `APP_ENV=local`, the OTP is logged and returned in the unverified-login
  JSON response (`AuthController`, `AuthService::sendOtp`). **Production fixed 2026-12-07** (debug off, level
  `warning`, `.env` 600, config recached). **Dev still exposed** (`APP_ENV=local`, `.env` 644). Consider removing
  the debug/local OTP shortcut from code instead of relying on config.
- A `.env` edit does nothing while `bootstrap/cache/config.php` exists: run `config:clear && config:cache`.
- Production logs written before 2026-12-07 were at `debug` level and may hold request details; not reviewed.
- Pending design (not started): make `Package.features` translatable (en/ar list), replace the Filament
  `KeyValue` input with a simple `Repeater`, expose `features` in the Api/V1 `PackageResource`, drop "valid for N
  days"/credits bullets. Needs a data migration of existing rows.
- Pending decision: multi-currency pricing (fixed per-currency prices with conversion fallback vs conversion only).
- **Payment ledger (Plan v5) limitations:** no ESLint/TypeScript/PHPStan/JS unit-test tooling exists in the repo (JS is
  checked with `node --check` and a manual headless-Chrome E2E only); Arabic strings for the new UI not reviewed by a
  native speaker; the historical (back-dated) package path records a single ledger line; merchandise refund is money
  only (no restock); `ClubExpenseCategoryFactory` gap; `used_credits` semantics. `PAYMENTS_SPLIT_ENABLED` is off by
  default and not enabled on Dev/Production. Details: [payment-ledger](../finance/payment-ledger.md).
- Installed framework is Laravel 13 (`composer.json` `^13.0`); older docs said 12.
