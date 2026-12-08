# Current project state

Snapshot: **2026-12-08 12:20 (+03:00)**, branch `dev`, base commit `2514ad7`. Update this file when state changes.

## Stack (installed)
PHP 8.5.4 locally (`composer.json` requires `^8.4`), Laravel 13.29, Filament v5, MySQL, Sanctum, Spatie Translatable (en/ar),
Blade + vanilla ES modules (operations UI, not built by Vite), Tailwind v4 + Vite (Filament/landing).

## Active work: Plan v5 multi-currency payment ledger
Implemented locally: append-only `payment_entries` ledger; split multi-currency purchases (packages, merchandise), expenses
and refunds; exact-total validation; `rates_token` stale-rate rejection; `Idempotency-Key`; rate audit + override audit;
typed `PaymentLineDTO`; preview/refund endpoints; split-payment editor and refund modal; payment lines in API resources;
Filament forms + rate management; per-line exact base conversion in reports; legacy dead handlers removed.
Details: [finance/payment-ledger.md](finance/payment-ledger.md).

## Results (this snapshot)
| Check | Result |
|---|---|
| `php artisan test` (full) | **399 passed, 1320 assertions** (42 s) |
| `tests/Feature/Payments` | 96 passed, 467 assertions |
| `./vendor/bin/pint --test` | passed (whole repo) |
| `node --check` on `public/js/operations/**/*.js` | all OK |
| `php artisan finance:verify-payments --legacy` (local dev DB) | no violations |
| Headless-Chrome E2E (manual script, not in repo) | last run 15/19 steps passed; 4 failures were script bugs; stale-rate and admin-override steps NOT yet verified in browser |
| ESLint / TypeScript / PHPStan | not configured in the repo, not run |

## Active configuration
| Item | Value |
|---|---|
| Local `.env` | `APP_ENV=local`, `APP_DEBUG=true`, `APP_URL=http://127.0.0.1:8000`, DB `pilates_studio_backend_dev_db` (MySQL) |
| `PAYMENTS_SPLIT_ENABLED` | unset locally -> **false** (default, `config/payments.php`); not enabled on Dev or Production |
| Test DB | `pilates_studio_test_db` (`phpunit.xml`) |
| Dev server (hosted) | https://dev.pilatesstudiosy.com (server `.env`: `APP_ENV=local`, `APP_URL` has stray `/dev`; see known-gaps) |
| Production (hosted) | https://pilatesstudiosy.com (debug off since 2026-12-07) |
| Deploy | push `dev` -> dev server, push `production` -> production (GitHub Actions); frontend assets built in CI |
| Health check | `/api/v1/public/app-version` |

## Local URLs
App/admin `http://127.0.0.1:8000` (login `/admin/login`, operations `/admin/operations`), vite `:5173`.

## Open items
- Re-run browser E2E for stale-rate refresh and admin (non-main) override visibility.
- Review limitations in [ops/known-gaps.md](ops/known-gaps.md) (Plan v5 section) and pending ops tasks in [ops/hostinger.md](ops/hostinger.md).
- New migrations `2026_12_09_000100/200/300` have not been run on Dev or Production.
