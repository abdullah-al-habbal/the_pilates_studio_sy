# Current project state

Snapshot: **2026-12-25**, branch `dev`, pushed and deployed to the dev server at `d91fdfb`; not on `main` or `production`. Update this file when state changes.

## Stack (installed)
PHP 8.5.4 locally (`composer.json` requires `^8.4`), Laravel 13.29, MySQL, Sanctum, Spatie Translatable (en/ar),
Blade + vanilla ES modules (operations UI, not built by Vite), Tailwind v4 + Vite (operations CSS, landing).

## Active work: Plan v5 multi-currency payment ledger
Implemented locally: append-only `payment_entries` ledger; split multi-currency purchases (packages, merchandise), expenses
and refunds; exact-total validation; `rates_token` stale-rate rejection; `Idempotency-Key`; rate audit; quick app-wide rate update (Operations sidebar + payment-lines "Update rate", native `<dialog>`, no reason, 409 on concurrent change; per-line rate override removed);
typed `PaymentLineDTO`; preview/refund endpoints; split-payment editor and refund modal; payment lines in API resources;
admin forms + rate management; per-line exact base conversion in reports; legacy dead handlers removed.
Details: [finance/payment-ledger.md](finance/payment-ledger.md).

## Operation Panel interface audit

2026-12-25, on `dev`: every list is searched, filtered, sorted and paged by the server; folding menu, folded
filters, one native dialog, shared pickers and pagers. Coverage, tests and open items:
[operations-panel/12-ui-audit.md](operations-panel/12-ui-audit.md).

## Operation Panel design system (2026-12-25)
On `dev`: one set of colours, buttons, fields, dialog, list, form, formats and
words for every screen; the separate class edit page and the package endpoints are replaced by the shared dialogs. No
migration. How to build with it: [operations-panel/13-design-system.md](operations-panel/13-design-system.md).

Also on `dev`: details dialogs and Overview show what is needed at once;
histories are folded with their count and lead to the filtered list. No migration.

## Accurate statistics (2026-12-25)
Every figure of Overview, Reports and the client screens follows [features/statistics.md](features/statistics.md): paid
packages only, attendance only when somebody recorded it, dates on the studio clock. New Business Health figures. The
class reminder commands work again. No migration. Not covered: see the statistics entry in
[ops/known-gaps.md](ops/known-gaps.md).

## Waitlist

Complete and deployed to Dev for QA: offer engine (decisions in [features/waitlist.md](features/waitlist.md)), seat holds,
queued bilingual push + in-app notifications, mobile accept/decline, list filters and search, profile summary,
`can_join`/`join_blocker` on session cards, scheduler Assign seat, admin Waitlist screen. Arabic texts approved
by the product owner (2026-12-12). Mobile contract: [api/mobile-waitlist.md](api/mobile-waitlist.md).
Browser check 2026-12-12 (Playwright-core + system Chrome, throwaway DB, script not in repo): scheduler Waitlist tab
(queue, offer expiry, Assign seat refreshes the queue, no JS errors) and the admin Waitlist screen (search by name, phone,
Arabic class title), English and Arabic. It found Assign seat answering 500 under strict models (Dev runs
`APP_ENV=local`); fixed. `composer run test` 2026-12-12: 622 passed (daily balance now uses studio-day edges; the two payment tests that failed
between 00:00 and 03:00 studio time pass).

Audit 04 (2026-12-12, live code): the per-session cap (`WAITLIST_FULL`, live entries <= capacity), overlapping-time
refusal (`WAITLIST_TIME_CONFLICT` 409 with `conflict` metadata), atomic switch (`replace_entry_id`, client row then
sessions in ascending id) and `WaitlistQaSeeder` were missing and are now built and pushed to `origin/dev`. The per-client
limit race is closed by the client row lock. Docs: [features/waitlist.md](features/waitlist.md), [api/mobile-waitlist.md](api/mobile-waitlist.md).
No migration. `composer run test`: 644 passed (2519 assertions); pint passes.

Audit 05 (2026-12-12, operations + scheduler requests): numeric route-id patterns (malformed id is 404, not 500), capacity
bounds 1..500 on request, Blade input and JS with the save button disabled until valid, push recipients unique and capped,
expense/order payment currencies must exist. `composer run test`: 675 passed (2613 assertions).

Audit 06 (2026-12-12, class edit): the wizard review step sends `class_id`; the preview reports `unchanged | regenerate |
blocked | create`, ignores the class's own sessions, counts hand-customised sessions, and Save is disabled while save would
be refused. An instructor change on an active class is now conflict-checked on save (`assertInstructorChangeable`).
`CurrencyFactory` no longer produces real ISO codes (it collided with USD/SYP and flaked `QuickOrderTest`).

## App settings in the Operations panel (2026-12-18)
On `dev`: Operations → Settings is the only editor
([features/app-settings.md](features/app-settings.md)). Review findings A1–E3 are fixed there. Also changed for every JSON
route: HTTP errors keep their own status (405, 413, 419, 429, 503 instead of 500), and deactivated admins get 403 on all
admin routes. Migrations `2026_12_18_000100` and `000200` have run on no shared database; on Production
they must follow `2026_12_11_000200` and `000300`. Full suite: 836 passed. `tests/Browser/run.sh`: 74 passed.

## Testimonials in the Operations panel (2026-12-24)
On `dev`: Operations → Testimonials is the only editor
([features/testimonials.md](features/testimonials.md)). No migration. Also fixes the website section breaking when a
testimonial had no role or photo.

## All admin screens in the Operations panel (2026-12-24)
Pushed to `origin/dev` and deployed to the dev server on 2026-12-24; not on `main` or `production`. Every kind of record,
the reports and the key figures live in the Operations panel ([screens](operations-panel/08-screens.md)). No migration.
Decisions to review:
[operations-panel/10-design-decisions.md](operations-panel/10-design-decisions.md).

## Panel audit (2026-12-25)
On `dev`: class sessions and photos are manageable again, the report item counts follow the
period, stored script in toasts is closed. Findings and open items:
[operations-panel/11-panel-audit.md](operations-panel/11-panel-audit.md).

## Sign-in, account and alerts in the Operations panel (2026-12-25)
On `dev`. `/admin` leads to the Operations panel, which has its own sign-in page, account page, bell ([features/sign-in.md](features/sign-in.md)). Migration `2026_12_25_000100` rewrites stored alerts for the new
bell and cannot be undone; the deploy runs it, not run on Production. `symfony/html-sanitizer` is now a direct
dependency. Full suite: 882 passed; `tests/Browser/run.sh`: all passed.

## The address says where someone is (2026-12-25)
On `dev` and the dev server: refresh, Back, Forward and a copied link keep the place in the Operations panel, down to the dialog and
its step; what is typed stays in the tab until signing out
([design system](operations-panel/13-design-system.md#every-place-has-an-address)). The font and the calendar are in the
project: waiting for other servers was why three browser scripts timed out. No migration. All 21 browser scripts pass on
the same code; full suite: 961 passed.

## The scheduler is a screen of the Operations panel (2026-12-25)
On `dev` and the dev server: `/admin/operations#schedule` does everything the scheduler panel did; the old panel is deleted and its
addresses lead to the same place. What moved, the 18 bugs fixed on the way and what proves each row:
[operations-panel/scheduler-parity.md](operations-panel/scheduler-parity.md). No migration. The same 24 actions leave the
same 2514 database rows in the old and the new code. Open: which time rule for attendance is right (known-gaps).
Full suite: 984 passed (5734 assertions); all 25 scripts of `tests/Browser/run.sh` pass on the same code.

## Results (this snapshot)
```csv
Check,Result
`php artisan test` (full),"476 passed, 1760 assertions (2026-12-11)"
`tests/Feature/Payments`,"132 passed, 696 assertions; `tests/Feature/Api` 20 passed, 105 assertions (2026-12-11)"
"Browser E2E (Playwright-core + system Chrome, local dev DB)","POS multi-currency assign, partial then full refund, refund in an unpaid currency, multi-currency expense (admin pending / main_admin approved), admin 403s, 4 parallel duplicate-key requests, admin booking create (under/exact): all as expected. Scripts are not in the repo."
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
- Waitlist: QA on Dev (checklist in the release report). Migrations `2026_12_11_000200` and `000300` run on Dev by
  the deploy; not on Production. Push risk: if Dev shares Firebase credentials with Production, Dev pushes reach real
  devices; QA uses test accounts.
- Mobile purchases are `pending_payment` until staff record the money (no gateway); stale ones are cancelled hourly (`bookings:cancel-stale-pending`, TTL `PENDING_PURCHASE_TTL_HOURS`, default 72). Browser-verified locally (card, cancel, dark, mobile 390px).
- Migration `2026_12_10_000200` (payment_confirmed_at, pending status) applied to the local dev DB only; not run on Dev or Production.
- Browser E2E still to do: the quick rate modal UI itself (sidebar + inside Assign New Package, admin and main_admin) and the `PAYMENT_RATE_STALE` refresh when another admin changes a rate (the 2026-12-11 run changed the rate through the same API + `operations:rates-updated` event the modal uses).
- Migration `2026_12_11_000100` (drops audit `reason` columns) is **applied on the local dev DB and on Dev (deploy of `2cc4318`, 2026-12-11, CI run 48814284005 green, health check 200) and pending on Production**. On Production it deletes any stored reason texts. Until it runs, `rate_override_audits.reason` is NOT NULL, so a back-dated purchase with a manual rate fails on that DB. The deploy workflow runs `migrate --force` a few seconds after the code sync, so Production gets it with the code.
- Review limitations in [ops/known-gaps.md](ops/known-gaps.md) (Plan v5 section) and pending ops tasks in [ops/hostinger.md](ops/hostinger.md).
- New migrations `2026_12_09_000100/200/300` and `2026_12_10_000100` (released_credits, refunds.closed_booking) have not been run on Dev or Production.
- Audit pass added: partial/repeat refunds with optional booking close, `released_credits`, end-to-end refund/purchase/expense idempotency, locked merchandise `paid_amount`, always-written backfill ledger line, guarded ledger `down()`.
