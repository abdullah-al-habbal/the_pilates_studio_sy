# Payment ledger (multi-currency)

One append-only table, `payment_entries`, records every money movement
(`direction` in|out) for `booking`, `merchandise_order`, `refund`, `club_expense`.
One line per currency per payable (UNIQUE). Rows are never updated or deleted
(model guard + DB CHECK constraints). Reports read the ledger.

## Rules
- Rate = units of currency per 1 base unit; a line's value = amount / rate (exact `BigRational`, no float, no SQL division). Base rate is fixed at 1.
- Purchase: lines must equal `price_base_amount` exactly (no rounding/tolerance/wallet). Mismatch -> `PAYMENT_TOTAL_MISMATCH` with the exact difference. Free purchases need no lines.
- Refund: multi-currency, partial allowed (repeatable up to the remaining refundable value), main_admin only. A booking refund closes the booking (status `cancelled`, unused credits moved to `released_credits`) when the admin leaves "close booking" on (default) or when nothing refundable is left; with it off it is a money-only partial refund and the booking keeps status and credits. `refunds.closed_booking` records which. Suggestion (value paid x remaining / total credits) is informational. Payout rate = original entry rate, else current (no per-line rate). Any `rate_incomplete` entry -> `legacy_same_currency` mode (per-currency caps).
- Expenses: lines are the expense; status controls totals.
- Rates: `DECIMAL(20,8)` stored, input <= 4 decimals (`config/payments.php`). One app-wide rate per currency (`currencies.exchange_rate`); there is no per-line rate override and no reason field. Changes go through `ExchangeRateService::updateRate()` (admin + main_admin, gate `finance.override-rates`) and are audited in `exchange_rate_audits` (who, when, old, new, ip). An optional expected rate makes a concurrent change fail with `RATE_CONFLICT` (HTTP 409). A payment line that sends `rate` is refused (`RATE_CHANGE_FORBIDDEN`). `rate_override_audits` is only written by the back-dated (historical backfill) purchase when the admin enters the rate of that time.
- Quick rate update: Operations sidebar "Currency Rates" and the "Update rate" button of every payment-lines editor open the same native `<dialog>` (`public/js/operations/modules/rate-modal.js`). After a save the page broadcasts `operations:rates-updated`; every open editor takes the new rates and `rates_token` and keeps its lines. Recorded payments keep their rate.
- Stale rates rejected via `rates_token` (`PAYMENT_RATE_STALE`). `Idempotency-Key` is honoured by purchases, merchandise orders, expenses and refunds (replay returns the first row; a concurrent duplicate hitting the unique index is resolved by `App\Support\Finance\IdempotentWrite`).
- Credits: `used_credits = total - remaining - released_credits`. `released_credits` = credits removed without being used (refund close, freeze-resume carry-over, admin cancel). Reserved-but-future sessions count as used (their credit is already deducted).
- Authorization lives in five gates (`ApplicationServiceProvider::configureFinancialAbilities`): `finance.refund`, `finance.approve-expenses`, `finance.view-reports` (main_admin); `finance.override-rates`, `finance.view-rate-audits` (admin + main_admin). Endpoints enforce them; the refund buttons are hidden for non-main admins (`window.OperationsCanRefund`, a UI hint only). Pinned by `FinancialAuthorizationTest`.
- Credits: `restoreCreditAfterCancellation` does nothing for a `cancelled` (closed) booking, so a late session cancellation can never resurrect refunded credit. Deleting a booking session from Filament goes through `BookingSessionService::deleteReservation` and gives the credit back. `php artisan bookings:reconcile-credits [--booking=ID]` is READ-ONLY: it lists live bookings where `remaining_credits != total - released - reserved sessions` (seeded, back-filled and expired bookings legitimately differ, so it never rewrites anything).
- Reports: with "convert to base" on, a currency that has any rate-less ledger line is excluded from the base totals and a warning section names it (`CurrencySummaryData::baseConversionExcluded`).
- Money is immutable after recording: Filament edit forms lock `paid_amount`; corrections are refunds or new purchases. The historical backfill always writes its ledger line.
- `down()` of `2026_12_09_000200` refuses to run once non-legacy ledger rows exist (forward-only).

## Migrations (run in order)
`2026_12_09_000100` widen rate precision, `000200` ledger tables + columns, `000300` legacy backfill (idempotent; missing rates -> `rate_incomplete`, never guessed). `2026_12_11_000100` drops `reason` from `exchange_rate_audits` and `rate_override_audits` (existing reason text is lost; `down()` re-adds empty nullable columns).

## Verify
`php artisan finance:verify-payments [--legacy]` (read-only integrity report).

## Code
`app/Services/Finance/Payments/*`, `app/Models/PaymentEntry.php`, tests in `tests/Feature/Payments/`.

## Typed input
`App\DTOs\Finance\PaymentLineDTO` (readonly: `currencyId`, `amount`) is the only shape passed
from Actions to Commands, Handlers, `PaymentLineResolver`, `PurchasePaymentService`, `ExpensePaymentService`,
`RefundPaymentService`. `PaymentLineDTO::listFrom()` validates raw input (whole units; integral floats like `150.0` accepted;
else `AMOUNT_INVALID`).

## HTTP endpoints (session auth, prefix `admin/operations`)
| Method + path | Who | Purpose |
|---|---|---|
| GET `finance/rates` | admin, main_admin | active currencies, rates, `rates_token`, `can_override_rates` (= may update rates) |
| PUT `finance/rates/{currency}` | admin, main_admin | body `rate`, optional `expected_rate`; app-wide update; returns the fresh rates snapshot + page 1 of `recent_changes` / `recent_changes_meta`; 409 `RATE_CONFLICT`, 422 base currency / invalid rate |
| GET `finance/rates/history?page=N` | admin, main_admin | rate changes, newest first, 5 per page (currency, old, new, who, when) + `recent_changes_meta` {`current_page`, `last_page`, `per_page`, `total`}; a page past the end returns the last page, `page` < 1 or non-integer is 422 |
| POST `finance/payments/preview` | admin, main_admin (refund purposes: main_admin) | server-side exact total, difference, closing options, per-line base values; writes nothing |
| GET `finance/rate-audits` | admin, main_admin | last 50 rate changes and back-dated manual rates |
| POST `packages/{id}/assign`, `store/orders`, `store/walk-in-order`, `finance/expenses` | admin, main_admin | accept `payments[]`, `rates_token`, header `Idempotency-Key` |
| GET `bookings/{id}/refund-preview`, POST `bookings/{id}/refund` | main_admin | package refund |
| GET `store/orders/{id}/refund-preview`, POST `store/orders/{id}/refund` | main_admin | merchandise refund (money only, no restock) |

Customer API (`Api/V1/BookingResource`) exposes only the customer's own payment lines; rate audit data is never exposed
to customers. Errors carry `code` (`PAYMENT_TOTAL_MISMATCH`, `PAYMENT_RATE_STALE`, `AMOUNT_INVALID`, ...).

## Frontend
Plain ES modules in `public/js/operations` (not built by Vite): `modules/split-payment.js` (editor used by package assign,
quick sale, quick order, expenses), `modules/refund-modal.js` (booking + merchandise refunds), `modules/rate-modal.js` (quick rate update), `api.js`. Strings:
`operations_ui.split_payment` / `operations_ui.refund` / `operations_ui.rates` in `resources/lang/{en,ar}/dashboard.php`. The browser only
displays server-computed results.

Payment summary states (`SplitPayment.status`, `data-state` on the summary box): `loading` (values keep their place and shimmer,
`aria-busy`, closing chips `inert`, `isValid()` false so submit buttons stay disabled), `success`, `mismatch` (closing chips),
`empty` (neutral), `rejected` (server rule message), `error` (request failed; Retry calls `SplitPay.retry(id)`).
One persistent `role="status"` node per editor announces settled results only. Shimmer CSS: `.value-skeleton` in
`resources/css/operations.css` (Vite-built; flat placeholder under reduced motion, GrayText in forced colors).
Assign New Package: an error from a refused submit stays visible until the payment lines change.
The mobile API is not affected by these screens: it has no payment-lines input and does not use the preview endpoint.

## Reports
`LedgerBaseValueService` converts each ledger line with its own rate, exact, one half-up rounding at the end. A currency with
any rate-less line is reported as not convertible instead of silently dropping money. `DailyBalanceService` uses it.

## Config
After deploying, run `php artisan config:clear` (and `config:cache` on servers). Rate input limit and decimals live in `config/payments.php`.
Seeded default rate: 1 USD = 15500 SYP (`CurrencySeeder`); existing rows keep their stored rate until changed through the audited rate flow.

## Local manual-test procedure (never reset existing data without a decision)
1. Back up first if the DB matters: `mysqldump <db> > backup.sql`. Do not run `migrate:fresh` on a DB you want to keep.
2. `php artisan migrate` (non-destructive; adds ledger tables and the idempotent backfill). Then
   `php artisan finance:verify-payments --legacy` -> expect "Ledger verified: no violations."
3. Run `php artisan config:clear`.
4. `composer run dev` (server on `http://127.0.0.1:8000`, vite on 5173) or `php artisan serve --port=8000` + `npm run dev`.
5. Log in at `/admin/login` as `main_admin` (refunds) or `admin`. Ensure at least two active currencies with rates
   (Filament -> Currencies or Operations -> Currency Rates; each change is audited).
6. Try: assign a package paying in 2 currencies (underpay/overpay are blocked, use the "closing" buttons), a quick order,
   a multi-currency expense, a partial then full refund in a different currency.
Automated tests use the separate DB `pilates_studio_test_db` (`php artisan test`), never the dev DB.

## Deploy notes (do not do unprompted)
Migrations run on deploy of `dev`/`production`; take a DB backup first, then run `finance:verify-payments --legacy` after.

## Mobile self-purchase caveat

`POST /api/v1/bookings` creates a `pending_payment` booking: no credits, no ledger line, never revenue, and it does not block another purchase. The amount is always the server price. Staff confirm by recording the money (Assign Package for the same package confirms the pending row, stamping `payment_confirmed_at`) or cancel it; `bookings:cancel-stale-pending` (hourly, TTL `PENDING_PURCHASE_TTL_HOURS`, default 72) cancels old requests. Freeze/unfreeze: the ledger lives on the chain root (`Booking::paymentChainIds()`); a resumed booking copies the payment snapshots and carries no ledger lines of its own, so repeated cycles never duplicate money. Expenses are decided once (pending only). See `docs/ops/known-gaps.md`.
