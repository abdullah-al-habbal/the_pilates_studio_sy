# Known gaps

- Two console route files exist: only `routes/console/console.php` is loaded
  (`bootstrap/app.php`). `routes/console.php` is a stale copy that still holds
  the `logs:cleanup` daily 03:00 schedule, so that job is not scheduled. New schedules go in `routes/console/console.php`.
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
  only (no restock); `ClubExpenseCategoryFactory` gap.
- **Booking sessions and credits:** every Filament booking-session action (reserve, cancel, swap, attendance, delete, bulk delete) goes through `BookingSessionService` via `app/Filament/Admin/Support/BookingSessionActions.php`; raw Create/Edit/Associate/Dissociate are gone, never add them back. `BookingSessionPolicy` now grants admin and main admin view/create/cancel/markAttendance/swap/delete and denies customers; row edit stays denied. `php artisan bookings:reconcile-credits` (read only) lists drift for a human to fix. `Booking::used_credits` excludes released credits.
- **Freeze/unfreeze:** live path is Operations UI -> `BookingFreezeService`. Unfreeze keeps the remaining validity (the frozen days are not consumed: new expiry = studio-day end of today + days left at freeze), moves reserved sessions to the resumed booking, copies payment snapshots, and the ledger stays on the chain root (`Booking::paymentChainIds()`), so repeated cycles never duplicate money. `UnfreezeUserHandler` is removed; `FreezeUserHandler` and the user-level frozen state are unreachable (no callers).
- **Mobile purchase:** `POST /api/v1/bookings` creates a `pending_payment` booking: no credits, no ledger line, no revenue, does not block another purchase. Staff confirm it by recording the money (Assign Package for the same package confirms the pending row) or cancel it (`CancelPendingPurchaseAction`); `bookings:cancel-stale-pending` (hourly) cancels requests older than `PENDING_PURCHASE_TTL_HOURS` (default 72). No payment gateway exists, so confirmation is manual. `Idempotency-Key` is namespaced per user; reusing it for a different package is 422. API contract: [mobile-bookings](../api/mobile-bookings.md). Pinned by `tests/Feature/Api/MobileSelfPurchaseTest.php`. The client package list shows a localized status and no Edit link on pending rows.
- **Filament booking screens:** Create always writes a ledger line (payment lines must match the base price exactly). Edit changes `purchased_at`/`expires_at` only, through `BookingEditService::updateDates`; package, user, price, credits and status are read-only. Delete, force delete and bulk delete are removed (a deletion erases revenue): refund or cancel instead.
- **Expenses and reports:** an expense can be approved or rejected once (pending only, row locked, audit log line, opposite actor fields cleared). The reject request now reads the id from the URL. Non-main-admin daily balance scopes refunds to the admin who issued them (previously every admin's refunds were subtracted from a scoped admin's revenue). Reports currency filter uses `currencyChecks`; the yearly report renders.
- **Frontend:** the Operations layout uses the Vite build (`resources/css/operations.css`, Tailwind v4, `.dark` class variant); it still loads Outfit (Google Fonts), flatpickr and sweetalert2 from CDNs. `layouts/pilates.blade.php` and `layouts/landing.blade.php` still load `cdn.tailwindcss.com`.
- **Idempotency and expenses:** a reused `Idempotency-Key` replays only the same request (same admin/client/item/refund target); otherwise 422. Walk-in orders replay before creating a user. The expense breakdown lists approved expenses only, one amount per currency. Refund endpoints return generic errors (details in the log) and log before/after state. Expense date and daily balance default to the studio day.
- Daily balance and every Reports figure use studio-day edges (Asia/Damascus) since 2026-12-12.
- **Open audit items (not fixed):** the `Idempotency-Key` header is optional on refund/expense/order POSTs; revenue and refund dates can differ for back-dated purchases.
- Installed framework is Laravel 13 (`composer.json` `^13.0`); older docs said 12.
- **API language:** the mobile API follows the `x-locale` header only (`SetApiLocaleFromHeaderMiddleware`, api group,
  2026-12-11; before that the API ignored it). Without the header it keeps `APP_LOCALE`. `POST languages/set-locale`
  stores a session value that token requests never read.
- `lang/` is ignored: `resources/lang` exists, so Laravel loads only that (`Application.php` langPath). Files in
  `lang/{en,ar}` (`notifications.php`, `landing.php`) are dead until merged into `resources/lang`.
- Scheduler → walk-in → new member shows every refusal that belongs to no field (inactive class, unusable walk-in price) only
  as "check the form", and stays blocked until the window is reopened (`public/js/scheduler/walkin.js`, `submitNew`).
- What the mobile app does with `maintenance_mode`, and which app settings it reads at all, is not known from this repository
  ([features/app-settings.md](../features/app-settings.md)).
- `landing/static-page.blade.php` prints static page content unescaped. Operations → Website pages cleans it on save; content stored before that is still printed as it is until it is saved again.
