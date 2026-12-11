# Current project state

Snapshot: **2026-12-12 (waitlist offer engine, notifications, mobile API and dashboard)**, branch `feature/waitlist`, local release in progress. Update this file when state changes.

## Stack (installed)
PHP 8.5.4 locally (`composer.json` requires `^8.4`), Laravel 13.29, Filament v5, MySQL, Sanctum, Spatie Translatable (en/ar),
Blade + vanilla ES modules (operations UI, not built by Vite), Tailwind v4 + Vite (Filament/landing).

## Active work: Plan v5 multi-currency payment ledger
Implemented locally: append-only `payment_entries` ledger; split multi-currency purchases (packages, merchandise), expenses
and refunds; exact-total validation; `rates_token` stale-rate rejection; `Idempotency-Key`; rate audit; quick app-wide rate update (Operations sidebar + payment-lines "Update rate", native `<dialog>`, no reason, 409 on concurrent change; per-line rate override removed);
typed `PaymentLineDTO`; preview/refund endpoints; split-payment editor and refund modal; payment lines in API resources;
Filament forms + rate management; per-line exact base conversion in reports; legacy dead handlers removed.
Details: [finance/payment-ledger.md](finance/payment-ledger.md).

## Waitlist

The waitlist offer engine, transactional seat holds, queued bilingual notifications, mobile accept/decline and filter API, scheduler assignment, and Filament resource are implemented on `feature/waitlist`. Dev deployment and hosted QA remain pending this release.

## Results (this snapshot)
```csv
Check,Result
`php artisan test` (full),"476 passed, 1760 assertions (2026-12-11)"
`tests/Feature/Payments`,"132 passed, 696 assertions; `tests/Feature/Api` 20 passed, 105 assertions (2026-12-11)"
"Browser E2E (Playwright-core + system Chrome, local dev DB)","POS multi-currency assign, partial then full refund, refund in an unpaid currency, multi-currency expense (admin pending / main_admin approved), admin 403s, 4 parallel duplicate-key requests, Filament booking create (under/exact): all as expected. Scripts are not in the repo."
`./vendor/bin/pint --test`,passed (whole repo)
`node --check` on `public/js/operations/**/*.js`,all OK
`php artisan finance:verify-payments --legacy` (local dev DB),no violations
"Browser E2E 2026-12-11 (Playwright-core + system Chrome, throwaway seeded DB `pilates_e2e_tmp` on `:8003`, script not in repo)","Assign New Package payment states: empty (Assign disabled), loading (shimmer, `aria-busy`, chips `inert`, Assign disabled), mismatch, success, network error + Retry, reduced motion (flat placeholder, no animation), Arabic RTL + dark; $100 + 434000 SYP exact at 15500, rate changed to 14000 with the modal open, 392000 SYP exact and saved with rate 14000 in the ledger; a refused submit keeps its message visible; mobile purchase at the old rate refused (422), at the new rate `pending_payment`, confirmed by Assign, payment lines returned by `GET /api/v1/bookings/{id}`. 0 failures."
ESLint / TypeScript / PHPStan,"not configured in the repo, not run"
```

## Active configuration
```csv
Item,Value
Local `.env`,"`APP_ENV=local`, `APP_DEBUG=true`, `APP_URL=http://127.0.0.1:8000`, DB `pilates_studio_backend_dev_db` (MySQL)"
Test DB,`pilates_studio_test_db` (`phpunit.xml`)
Dev server (hosted),"https://dev.pilatesstudiosy.com (server `.env`: `APP_ENV=local`, `APP_URL` has stray `/dev`; see known-gaps)"
Production (hosted),https://pilatesstudiosy.com (debug off since 2026-12-07)
Deploy,"push `dev` -> dev server, push `production` -> production (GitHub Actions); frontend assets built in CI"
Health check,`/api/v1/public/app-version`
```

## Local URLs
App/admin `http://127.0.0.1:8000` (login `/admin/login`, operations `/admin/operations`), vite `:5173`.

## Open items
- Waitlist release: deploy to Dev and complete the browser and Arabic QA checklist. No new waitlist tables are planned.
- Branch `feature/waitlist` (uncommitted, 2026-12-11): waitlist core + direct-booking hooks, translatable setting
  descriptions, `showByKey` 404 + image URL fixes, API `x-locale` middleware. `composer run test`: 577 passed, 2165
  assertions; `pint --test` passed. Migrations `2026_12_11_000200` (waitlist; session FKs cascade) and `000300` (descriptions) applied to the
  local dev DB only (000300 rolled back and re-applied cleanly); not run on Dev or Production. Arabic setting texts need
  a native-speaker review. Offer engine still waits on QA ([features/waitlist.md](features/waitlist.md)).
  Waitlist is **always on** (no `waitlist_enabled` setting); the scheduler tab shows the session state
  (open / free spots / started / cancelled / class inactive / no capacity / 24h window) and hides "Add" unless open.
- Mobile purchases are `pending_payment` until staff record the money (no gateway); stale ones are cancelled hourly (`bookings:cancel-stale-pending`, TTL `PENDING_PURCHASE_TTL_HOURS`, default 72). Browser-verified locally (card, cancel, dark, mobile 390px).
- Migration `2026_12_10_000200` (payment_confirmed_at, pending status) applied to the local dev DB only; not run on Dev or Production.
- Report range boundaries (custom date/period) still use UTC day edges (defaults and `expense_date` now use the studio day); see known-gaps.
- Browser E2E still to do: the quick rate modal UI itself (sidebar + inside Assign New Package, admin and main_admin) and the `PAYMENT_RATE_STALE` refresh when another admin changes a rate (the 2026-12-11 run changed the rate through the same API + `operations:rates-updated` event the modal uses).
- Migration `2026_12_11_000100` (drops audit `reason` columns) is **applied on the local dev DB and on Dev (deploy of `2cc4318`, 2026-12-11, CI run 48814284005 green, health check 200) and pending on Production**. On Production it deletes any stored reason texts. Until it runs, `rate_override_audits.reason` is NOT NULL, so a back-dated purchase with a manual rate fails on that DB. The deploy workflow runs `migrate --force` a few seconds after the code sync, so Production gets it with the code.
- Review limitations in [ops/known-gaps.md](ops/known-gaps.md) (Plan v5 section) and pending ops tasks in [ops/hostinger.md](ops/hostinger.md).
- New migrations `2026_12_09_000100/200/300` and `2026_12_10_000100` (released_credits, refunds.closed_booking) have not been run on Dev or Production.
- Audit pass added: partial/repeat refunds with optional booking close, `released_credits`, end-to-end refund/purchase/expense idempotency, locked merchandise `paid_amount`, always-written backfill ledger line, guarded ledger `down()`.
