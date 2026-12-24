# Domain notes

- `Booking`: a client's package subscription. Fields `status`, `paid_amount`,
  `expires_at`, `exchange_rate_snapshot`, `remaining_credits`. Only one active
  booking per client (`app/Support/Booking/ActiveBookingConstraint.php`).
- `Refund`: polymorphic; stores amount, currency snapshot, `refunded_by`.
- `User`: the client; linked to bookings and store orders.
- Multi-currency: base price plus exchange rate. Every money movement is a line in the
  append-only `payment_entries` ledger (see [payment-ledger](../finance/payment-ledger.md));
  reports are per currency with exact per-line base conversion. Legacy snapshot columns remain
  for history.
- Roles: `main_admin`, `admin`, `customer`. Rate updates (app-wide, no per-line override): admin + main_admin. Refunds: main_admin.
- Modules: Operations POS (clients, packages, store, daily balance, approvals,
  notifications), Scheduler (daily sessions, attendance, walk-ins), Operations
  reports, Mobile API v1 (Sanctum), public landing site.
- Auth: Sanctum for mobile, session for admin web (guests go to `/admin/login`).
- Waitlist: per-session queue of clients for a full class; rules and states in [waitlist](../features/waitlist.md).
- App settings: `value` holds its own `{en, ar}` JSON for text rows; `description` is Spatie-translatable and the
  API returns it in the `x-locale` language.
