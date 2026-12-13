# Mobile API changes for Flutter (2026-11-28 to 2026-12-13)

What changed in `/api/v1` since the last app release, and what the Flutter app must do about it. Everything
is additive except two behaviour changes marked **Breaking behaviour** (package purchase and `is_full`).
Full contracts: [mobile-waitlist.md](mobile-waitlist.md) and [mobile-bookings.md](mobile-bookings.md).

Envelope, headers and errors are unchanged: `success`, `code`, `message`, `data`; `X-App-Platform` and
`X-App-Version` are still mandatory.

## Summary

```csv
Area,Change,App action
Waitlist,"New `/waitlists` routes, `waitlist` block on every session card, `waitlist` summary on the profile","Build join / leave / accept / decline flow (new feature)"
Class sessions,"`available_spots` now excludes seats held for a waitlist offer; new `held_spots`; `is_full` follows `available_spots`","Keep using `available_spots` and `is_full`; stop computing from `total_spots`"
Notifications,"`/notifications` items now carry `type`, `data`, `created_at`; new filters `type`, `per_page`","Route taps by `type` and `data`"
Push (FCM),Six new waitlist push types,Handle deep links
Package purchase,`POST /bookings` now creates a `pending_payment` request (**Breaking behaviour**),Show a waiting-for-studio state
Bookings,"New fields `released_credits` and `payments[]`; new status `pending_payment`","Add fields and the new status to the model"
Language,Header `x-locale` (`en` or `ar`) now picks the response language,Send it on every request
```

## 1. Language: `x-locale`

Every API response (messages, status labels, class and category names, app-setting descriptions, time labels)
follows the `x-locale` header when it names an active language (`en`, `ar`). A missing or unknown value keeps
the server default, as before. Send it on every request, including public routes. Push notifications use the
user's saved language setting instead, not the header.

## 2. Waitlist (new)

Clients join the waitlist of a full session. When a seat frees, the first eligible client in line gets a
time-limited offer, then accepts or declines it. Rules and lifecycle: [../features/waitlist.md](../features/waitlist.md).

### Routes (Sanctum, customer token)

```csv
Method,Path,Purpose,Success
GET,/waitlists,"List entries. `type` = active, history or both; `per_page` 1-50; filters `status[]`, `search`, `date_from`, `date_to`, `class_id`, `category_id`, `has_offer`","200: `data.active` and/or `data.history`, each `{items, meta}`"
POST,/waitlists,"Join. Body `class_session_id`, optional `replace_entry_id` to switch a time-conflicting entry",201 entry (`waiting`)
GET,/waitlists/{id},One entry,200 entry
POST,/waitlists/{id}/accept,Accept the pending offer,"201 `{entry, booking_session}`"
POST,/waitlists/{id}/decline,Decline the pending offer,200 entry (`declined`)
DELETE,/waitlists/{id},Leave the queue,200 entry (`left`)
```

Only customer accounts can use them; staff tokens get `OPERATION_NOT_ALLOWED` (400).

### Entry object

```csv
Field,Type,Notes
`id`,int,
`status`,string,"live: `waiting`, `offered`. Final: `booked`, `booked_by_admin`, `booked_directly`, `left`, `removed`, `declined`, `offer_expired`, `skipped_ineligible`, `closed_no_vacancy`, `closed_seat_to_other`, `closed_session_cancelled`, `closed_account`"
`status_label`,string,Ready to show; already in the request language
`is_active`,bool,`waiting` or `offered`
`position`,int|null,1-based place; null once closed
`waiting_count`,int|null,Live entries of the session; null once closed
`joined_at` / `resolved_at`,ISO|null,UTC
`added_by_staff`,bool,
`booking_session_id`,int|null,Set once booked
`offer`,object|null,"`{id, status, offered_at, expires_at, seconds_remaining}` while an offer is pending"
`class_session`,object,Same shape as a session card
```

Drive the countdown from `offer.seconds_remaining` (server clock), not from the device clock.

### Session card: what changed

`GET /public/class-sessions` and `/public/class-sessions/{id}` (guest or signed in) now return:

```csv
Field,Notes
`available_spots`,"Seats the signed-in client can book now. Excludes seats held for a waitlist offer (**Breaking behaviour**: can be lower than before)"
`held_spots`,Seats held for a pending offer; not bookable by others
`is_full`,"True when `available_spots` <= 0, so a session with only held seats shows Full and offers the waitlist"
`is_bookable_for_current_user`,Also requires `available_spots` > 0
`waitlist`,"New block: `available`, `state`, `count`, `max_entries`, `held_spots`, `bookable_spots`, `can_join`, `join_blocker`, `my_entry`, `conflict`"
```

Use `waitlist.can_join` and `waitlist.join_blocker` to pick the button; do not recompute eligibility in the
app. The full `join_blocker` table and the button matrix are in [mobile-waitlist.md](mobile-waitlist.md).

Key blockers:

```csv
`join_blocker`,App shows
null,Join waitlist
`already_waiting`,"Leave; Accept / Decline when `my_entry.offer` exists"
`free_spots`,Book
`time_conflict`,"Switch button using `conflict`, then POST with `replace_entry_id`"
`waitlist_full`,No button; full message (cap = session capacity)
`no_credits`,Buy a package
`limit_reached`,No button; limit message
`login_required`,Sign in
```

### Time conflicts and switching

Joining a session that overlaps a live entry returns `409 WAITLIST_TIME_CONFLICT`. `errors.conflict` holds
`entry_id`, `status`, `class_session_id`, `class_title`, `date`, `start_time`, `end_time`, `starts_at`,
`ends_at`, `time_label`. Ask the client to confirm (warn if `status` = `offered`: switching gives up the held
seat), then `POST /waitlists {class_session_id, replace_entry_id: conflict.entry_id}`. It is atomic: any
refusal leaves the old entry untouched.

### Profile summary

`GET /me` and `GET /profiles` (own profile only) add:

```json
"waitlist": {
  "active_count": 2,
  "pending_offers": [
    { "entry_id": 41, "class_session_id": 120, "expires_at": "2026-12-14T08:30:00.000000Z" }
  ]
}
```

Use it for a badge or a banner that sends the client to `/waitlists/{entry_id}`.

### Errors

```csv
`code`,HTTP,When
`WAITLIST_NOT_AVAILABLE`,422,Session waitlist is not `open` (has free seats, started, cancelled, ...)
`ALREADY_ON_WAITLIST`,422,Already in this queue
`ALREADY_RESERVED`,422,Already booked this session
`NO_ACTIVE_BOOKING`,422,No active package with credits
`WAITLIST_LIMIT_REACHED`,422,On the most waitlists allowed
`WAITLIST_FULL`,422,Queue already holds as many clients as the class has spots
`WAITLIST_TIME_CONFLICT`,409,Overlaps another live entry; see `errors.conflict`
`WAITLIST_ENTRY_CLOSED`,422,Entry no longer live
`WAITLIST_ENTRY_NOT_FOUND`,404,Unknown entry or not the caller's
`WAITLIST_NO_PENDING_OFFER`,422,Accept or decline without an offer
`WAITLIST_OFFER_EXPIRED`,422,Accepted after the deadline; entry is now `offer_expired`
`FROZEN_USER` / `DEACTIVATED_USER`,403,Account problem
`VALIDATION_FAILED`,422,Bad `class_session_id` or filter values
```

An offer holder who books the same session through the normal reservation endpoint counts as accepting.

## 3. Notifications and push

### `GET /notifications` item (changed)

```csv
Field,Notes
`id`,int
`type`,"string, new. Waitlist types below; other types keep their old values"
`title`,string
`message`,string
`data`,"object, new. Same payload as the push; `{}` when none"
`created_at`,"ISO, new"
`is_read` / `read_at`,unchanged
```

New query parameters: `type` (string, max 80), `per_page` (1-100). `unread` is unchanged.

### Waitlist push types

Each push also appears in `GET /notifications` with the same `type` and `data`. FCM `data` values are strings.

```csv
`type`,When,`data`
`waitlist_offer`,Seat offered to the client,"`entry_id`, `class_session_id`, `offer_id`, `expires_at`"
`waitlist_offer_expired`,Client did not answer in time,same
`waitlist_offer_withdrawn`,"Staff gave the held seat to someone else; client keeps their place",same
`waitlist_booked`,Offer accepted or staff booked the seat,"`entry_id`, `class_session_id`"
`waitlist_removed`,Staff removed the client,"`entry_id`, `class_session_id`"
`waitlist_closed`,"Session cancelled, or class started without a seat","`entry_id`, `class_session_id`"
```

Deep link: open `/waitlists/{entry_id}` (or the session `class_session_id`). Refresh the entry on open; the
push may be stale.

## 4. Package purchase: now a request (**Breaking behaviour**)

`POST /bookings` no longer activates a package. There is no payment gateway, so it creates a booking with
`status: "pending_payment"` and returns `201` with the booking. Message:
"Purchase requested. It becomes active once the studio confirms your payment."

```csv
Topic,Behaviour
Credits,"None until studio staff record the payment; the client cannot reserve sessions yet"
Open request,"One per customer. Same package again returns the same booking; a different package gives 422 until staff confirm or cancel"
Active or frozen package,Refused with 422
Free package (base price 0),Activates at once
Cancellation,"Staff cancel it, or it is cancelled automatically after `PENDING_PURCHASE_TTL_HOURS` (default 72 h)"
Body,"`package_id` required. `currency_id` and `paid_amount` are optional legacy fields; a `paid_amount` that differs from the server price (current rate) is a 422 and is never stored. Refresh the price and retry"
```

Send an `Idempotency-Key` header (a UUID per tap) so a retry does not create a second request. The key is
scoped to the customer: same key and package replays the original booking (201); same key with another
package is 422 (`idempotency_key`).

Show `pending_payment` as "Waiting for the studio to confirm payment". Do not treat it as an active package.

## 5. Booking object

```csv
Field,Type,Notes
`status`,string,"New value `pending_payment`"
`released_credits`,int,"New. Credits removed without being used (refund, or carried by freeze/resume). `used_credits` already excludes them"
`payments`,array,"New, read-only. One line per incoming payment: `currency_id`, `currency_code`, `decimal_places`, `amount` (integer minor-unit rule: show with `decimal_places`), `rate`, `rate_source`, `rate_incomplete`, `direction`. Empty while `pending_payment`"
```

Money is an integer: format with `decimal_places` and `currency_code`.

## Flutter checklist

- Send `x-locale` on every request.
- Add `held_spots`, `waitlist` (session card), `waitlist` (profile), `released_credits`, `payments`, notification `type` / `data` / `created_at` to the models; make all of them tolerant of missing keys.
- Add `pending_payment` to the booking status enum and handle unknown statuses without crashing.
- Replace any "full" calculation with `is_full` / `available_spots`, and the Book / Join / Switch buttons with `waitlist.can_join` and `join_blocker`.
- Build the `/waitlists` screens: list (active / history), entry detail with offer countdown, accept, decline, leave, switch dialog on `WAITLIST_TIME_CONFLICT`.
- Handle the six waitlist push types and open `/waitlists/{entry_id}`.
- Send `Idempotency-Key` on `POST /bookings` and show the pending state.
- Reference tests: `tests/Feature/Waitlist/`, `tests/Feature/Api/MobileSelfPurchaseTest.php`.
