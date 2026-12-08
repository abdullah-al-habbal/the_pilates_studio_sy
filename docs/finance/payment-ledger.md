# Payment ledger (multi-currency)

One append-only table, `payment_entries`, records every money movement
(`direction` in|out) for `booking`, `merchandise_order`, `refund`, `club_expense`.
One line per currency per payable (UNIQUE). Rows are never updated or deleted
(model guard + DB CHECK constraints). Reports read the ledger.

## Rules
- Rate = units of currency per 1 base unit; a line's value = amount / rate (exact `BigRational`, no float, no SQL division). Base rate is fixed at 1.
- Purchase: lines must equal `price_base_amount` exactly (no rounding/tolerance/wallet). Mismatch -> `PAYMENT_TOTAL_MISMATCH` with the exact difference. Free purchases need no lines.
- Refund: multi-currency, partial allowed, main_admin only. Suggestion (value paid x remaining / total credits) is informational. Default payout rate = original entry rate, else current; audited override. Any `rate_incomplete` entry -> `legacy_same_currency` mode (per-currency caps).
- Expenses: lines are the expense; status controls totals.
- Rates: `DECIMAL(20,8)` stored, input <= 4 decimals (`config/payments.php`). Changes audited in `exchange_rate_audits` (admin + main_admin). Overrides in `rate_override_audits`.
- Stale rates rejected via `rates_token` (`PAYMENT_RATE_STALE`); retries via `Idempotency-Key`.

## Flag
`PAYMENTS_SPLIT_ENABLED` (default false). Off: legacy single-currency flows still work and write one ledger line; explicit `payments` input is rejected.

## Migrations (run in order)
`2026_12_09_000100` widen rate precision, `000200` ledger tables + columns, `000300` legacy backfill (idempotent; missing rates -> `rate_incomplete`, never guessed).

## Verify
`php artisan finance:verify-payments [--legacy]` (read-only integrity report).

## Code
`app/Services/Finance/Payments/*`, `app/Models/PaymentEntry.php`, tests in `tests/Feature/Payments/`.

## Typed input
`App\DTOs\Finance\PaymentLineDTO` (readonly: `currencyId`, `amount`, `?rate`, `?rateReason`) is the only shape passed
from Actions to Commands, Handlers, `PaymentLineResolver`, `PurchasePaymentService`, `ExpensePaymentService`,
`RefundPaymentService`. `PaymentLineDTO::listFrom()` validates raw input (whole units; integral floats like `150.0` accepted;
else `AMOUNT_INVALID`).

## HTTP endpoints (session auth, prefix `admin/operations`)
| Method + path | Who | Purpose |
|---|---|---|
| GET `finance/rates` | admin, main_admin | active currencies, rates, `rates_token`, `can_override_rates` |
| POST `finance/payments/preview` | admin, main_admin (refund purposes: main_admin) | server-side exact total, difference, closing options, per-line base values; writes nothing |
| GET `finance/rate-audits` | admin, main_admin | last 50 rate changes and overrides |
| POST `packages/{id}/assign`, `store/orders`, `store/walk-in-order`, `finance/expenses` | admin, main_admin | accept `payments[]`, `rates_token`, header `Idempotency-Key` |
| GET `bookings/{id}/refund-preview`, POST `bookings/{id}/refund` | main_admin | package refund |
| GET `store/orders/{id}/refund-preview`, POST `store/orders/{id}/refund` | main_admin | merchandise refund (money only, no restock) |

Customer API (`Api/V1/BookingResource`) exposes only the customer's own payment lines; override audit data is never exposed
to customers. Errors carry `code` (`PAYMENT_TOTAL_MISMATCH`, `PAYMENT_RATE_STALE`, `AMOUNT_INVALID`, ...).

## Frontend
Plain ES modules in `public/js/operations` (not built by Vite): `modules/split-payment.js` (editor used by package assign,
quick sale, quick order, expenses), `modules/refund-modal.js` (booking + merchandise refunds), `api.js`. Strings:
`operations_ui.split_payment` / `operations_ui.refund` in `resources/lang/{en,ar}/dashboard.php`. The browser only
displays server-computed results.

## Reports
`LedgerBaseValueService` converts each ledger line with its own rate, exact, one half-up rounding at the end. A currency with
any rate-less line is reported as not convertible instead of silently dropping money. `DailyBalanceService` uses it.

## Exact env config
```
# .env (local, Dev or Production — each set by hand on that machine)
PAYMENTS_SPLIT_ENABLED=false   # default; legacy single-currency flows, explicit payments[] refused
PAYMENTS_SPLIT_ENABLED=true    # split payments, multi-currency refunds, expense lines
```
After any change: `php artisan config:clear` (and `config:cache` on servers; a stale `bootstrap/cache/config.php`
ignores `.env`). Rate input limit and decimals live in `config/payments.php`. The flag is NOT enabled on Dev or Production.

## Local manual-test procedure (never reset existing data without a decision)
1. Back up first if the DB matters: `mysqldump <db> > backup.sql`. Do not run `migrate:fresh` on a DB you want to keep.
2. `php artisan migrate` (non-destructive; adds ledger tables and the idempotent backfill). Then
   `php artisan finance:verify-payments --legacy` -> expect "Ledger verified: no violations."
3. Set `PAYMENTS_SPLIT_ENABLED=true` in `.env`, `php artisan config:clear`.
4. `composer run dev` (server on `http://127.0.0.1:8000`, vite on 5173) or `php artisan serve --port=8000` + `npm run dev`.
5. Log in at `/admin/login` as `main_admin` (refunds) or `admin`. Ensure at least two active currencies with rates
   (Filament -> Currencies; each rate edit needs a reason and is audited).
6. Try: assign a package paying in 2 currencies (underpay/overpay are blocked, use the "closing" buttons), a quick order,
   a multi-currency expense, a partial then full refund in a different currency. Set the flag false to confirm legacy flow.
Automated tests use the separate DB `pilates_studio_test_db` (`php artisan test`), never the dev DB.

## Deploy notes (do not do unprompted)
Migrations run on deploy of `dev`/`production`; take a DB backup first, run `finance:verify-payments --legacy` after, leave the
flag off until verified, then enable by hand in the server `.env`.
