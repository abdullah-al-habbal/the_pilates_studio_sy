# Mobile API: package purchase

`POST /api/v1/bookings` (Sanctum, customer token; the app-version headers apply). It is the only
purchase path in the mobile API.

## Request

| Field | Required | Notes |
|---|---|---|
| `package_id` | yes | existing package |
| `currency_id` | no | only used to check `paid_amount` |
| `paid_amount` | no | whole units. Kept for old app versions: a value that differs from the server price in that currency is rejected (422); a correct value is ignored and never stored |
| `Idempotency-Key` (header) | no | see below |

The price is always computed on the server. The client never sets an amount.

`paid_amount` in a non-base currency is checked against the currency's **current** rate. Staff can change
rates at any time (Operations quick rate update), so an app that cached a converted price gets 422 after a
rate change: show the server message and refresh the price. A `rate` field sent by the app is ignored here.

## Behaviour: a purchase is a request

There is no payment gateway, so nothing is paid when this endpoint returns. It creates a booking in
status `pending_payment`:

- no credits (`remaining_credits` is not spendable), no sessions can be reserved;
- no `payment_entries` ledger line, so it is **not revenue** in reports or the daily balance;
- one open request per customer: asking again for the same package returns the same row; asking for a
  different package is refused (422) until staff confirm or cancel the open one. A staff purchase of a
  different package supersedes (cancels) the request, since nothing financial exists on it;
- it is refused (422) while the customer already holds an active or frozen package;
- a package whose base price is 0 has nothing to collect: it activates at once, recorded as free, with no
  ledger line.

It becomes real only when studio staff record the money in the Operations UI (Assign Package for the
same package confirms the pending row instead of creating a second booking, stamps
`payment_confirmed_at`, writes the ledger line and activates the credits), or it is cancelled:

- staff "Cancel request" in the client workspace;
- `bookings:cancel-stale-pending` (hourly) cancels requests older than `PENDING_PURCHASE_TTL_HOURS`
  (default 72).

The app should show `pending_payment` as "waiting for the studio to confirm payment".

## Response

`201` with a `BookingResource` (`status: "pending_payment"`).

## Idempotency-Key

The key is scoped to the calling customer (stored as `sha256(user_id|key)`), so another customer
sending the same string gets their own, unrelated request and can never read yours.

| Case | Result |
|---|---|
| same customer, same key, same package | `201`, the original booking (no duplicate) |
| same customer, same key, different package | `422` (`idempotency_key`), nothing created |
| different customer, same key | independent request |

Operations (staff) endpoints apply the same rule to refunds, expenses, package assignment, store and
walk-in orders: a key may replay only the same request (same admin, client, item or refund target),
anything else is `422`.

Tests: `tests/Feature/Api/MobileSelfPurchaseTest.php`, `tests/Feature/Payments/IdempotencyScopeTest.php`.
