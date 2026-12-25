# Session waitlist

Clients queue for a full class session; freed seats become vacancies. **Always on**: there is no on/off
setting (an earlier draft's `waitlist_enabled` row is deleted by migration `000200`). Whether one session takes
new clients is its *state* (below).

## Session states

`WaitlistService::sessionState()` (`WaitlistSessionStateEnum`), checked in this order; the first that applies
wins. Only `open` accepts a join or an admin add. The same text (`waitlist.states.*`, en/ar) is the notice of the class's
waitlist in Schedule and the API refusal message.

```csv
State,When,Message (en)
`cancelled`,session cancelled or soft-deleted,This class session was cancelled. Its waitlist is closed.
`class_inactive`,class deleted or deactivated,This class is deactivated or deleted. Its waitlist is closed.
`started`,"started, finished or `completed`",This class has already started or finished. Its waitlist is closed.
`no_capacity`,`total_spots` = 0,"This class session has no spots, so it has no waitlist."
`free_spots`,reserved < capacity,"This class still has N free spot(s), so it can be booked directly. … (staff tab, clients still waiting: offer the spot(s) to them in order first)"
`join_window_closed`,inside 24h and `waitlist_allow_inside_cancellation_window` = false (Q7),The waitlist closes 24 hours before the class.
`open`,full and none of the above,This class is full. Clients can join its waitlist.
```

## Admin: the waitlist of a class in Schedule

`/admin/operations#schedule` → open a class → **Waitlist** tab. It shows the state notice, the
urgent notice, the queue with eligibility and credits, and "Add client" **only when the state is
`open`**. Assigning and removing ask first. A refused assign or remove reads the queue again and shows the reason in the staff voice
(`waitlist.admin.errors.*`): client already booked, already waiting, no credits (Q3), frozen, deactivated,
staff account, waitlist limit (Q6), entry already closed. Unknown session → 404 `NOT_FOUND`.

## Tables

```csv
Table,Row means,Key rules
`waitlist_entries`,one client waiting for one session,"FIFO by `joined_at`, `id`; one live entry per user per session (generated `active_user_id` + unique); points at the user, not a booking"
`waitlist_vacancies`,one seat freed while clients waited,"`mode` auto | urgent; `status` open | filled | unfilled | withdrawn"
`waitlist_offers`,one vacancy offered to one entry,"one pending offer per entry (generated `pending_entry_id` + unique); not written yet"
```

Entry statuses: `waiting`, `offered` (live) and `booked`, `booked_by_admin`, `booked_directly`, `left`,
`removed`, `declined`, `offer_expired`, `skipped_ineligible`, `closed_no_vacancy`, `closed_seat_to_other`,
`closed_session_cancelled`, `closed_account` (final; labels in `resources/lang/{en,ar}/waitlist.php`).

## Rules in code

- Time rule (`WaitlistTimingService`): `required = eligible waiting × waitlist_response_minutes + waitlist_travel_buffer_minutes`.
  More time left than `required` → `auto`, otherwise `urgent` (admins get one bell alert per vacancy, in the Operation Panel header).
- Eligible = `User::activeCreditBooking` (ACTIVE, credits, not expired). Never `can_reserve_class`.
- Seats freed by: cancel (`cancelLocked`, covers swap and batch), `deleteReservation`, capacity raise
  (`UpdateSessionCapacityHandler`, `ApplyCapacityToFutureSessionsHandler`). Capacity lowered → newest open
  vacancies withdrawn (urgent first).
- Seat taken outside the waitlist (`reserve()`, walk-in `oneTimeAttend`) →
  `WaitlistService::onSeatTaken`: the booker's own live entry ends as `booked_directly`, and open vacancies above
  the seats still free are marked `filled` (oldest first) with `filled_via` = `public_booking` (client) or
  `admin_assign` (panel reserve, batch add, walk-in).
- Session cancelled or deleted → `ClassSessionObserver` closes the waitlist at once. Bulk deletes and class
  deactivation are closed by `waitlist:process`.
- The daily list of Schedule and the marked days exclude sessions whose class is inactive or deleted, matching the
  public API. Both walk-in paths (new and existing member) refuse those sessions plus cancelled sessions, with
  the same readable reason instead of a misleading "0 spots left".
- Lock order: `class_sessions` row → waitlist rows → `bookings` (same as `BookingSessionService::reserve`).
- Admin tab: urgent banner for urgent vacancies; a plain "open spots" line for automatic ones.
- QA-dependent rules are settings: `waitlist_join_requires_credits` (Q3), `waitlist_max_active_per_user` (Q6),
  `waitlist_allow_inside_cancellation_window` (Q7).
- `waitlist_max_active_per_user` is strict: `join()` takes the client's `users` row lock first, so two concurrent
  joins cannot both pass the count.
- Every freed seat is recorded while clients wait (no switch to skip it); `onSeatsFreed` only skips sessions
  that are not scheduled, deleted or already started.
- Client refusals (API) are in the client voice (`waitlist.errors.*`) and follow `x-locale`.
- Admin alerts are written in the studio's default language (default `languages` row, then
  `app.fallback_locale`), not the locale of the request that freed the seat.
- `class_session_id` on entries and vacancies cascades on delete: a class force delete or schedule regeneration
  (allowed once no `booking_sessions` remain) removes the sessions' waitlist history with them.

## Capacity cap and time conflicts

- **Cap:** live entries (`waiting` + `offered`) of a session never exceed its `total_spots` (8 spots: at most 8
  waiting). `WaitlistService::join()` refuses the next one with `WAITLIST_FULL` (client and staff voice, en/ar);
  session cards say `join_blocker = waitlist_full` with `count` / `max_entries`; Schedule hides "Add client"
  and shows the full notice. Lowering capacity below the live count removes nobody, it only stops new joins. A
  client who already waits or has booked hears that first.
- **Overlap:** one client cannot have two live entries on sessions that overlap (same date, half-open times).
  Refusal: 409 `WAITLIST_TIME_CONFLICT` with `conflict` metadata (`WaitlistService::conflictPayload`); cards:
  `join_blocker = time_conflict` + `conflict`.
- **Switch:** `replace_entry_id` on the API join and the admin add. Lock order inside `join()`: `users` row of the
  client (serialises that client's joins, which also closes the per-client limit race), then the involved
  `class_sessions` rows in ascending id, then waitlist rows (and bookings elsewhere). The old entry is closed as
  `left` through `closeOne`, so a held offer goes to the next client. Admin tab: first Add shows the conflict, the
  button becomes "Replace and add", the second click sends `replace_entry_id`.
- Session cards cost one extra `waitlist_entries` query (the client's live entries) for the overlap check.

## QA data

`php artisan db:seed --class=WaitlistQaSeeder` (never in production, not part of `DatabaseSeeder`, safe to run twice).
Accounts `qa.waitlist.*@example.test`, password `password`; classes titled `[QA-WL] ...`. It prints a scenario table:

```csv
Scenario,Account to use
Normal queue (6/6 seats),qa.waitlist.queue.1 .. 3
Waitlist full 3/3,"qa.waitlist.newcomer (blocker `waitlist_full`)"
Pending offer holding the free seat,"qa.waitlist.offer.holder, offer.next"
Closed entries (expired, declined, left, booked, booked by admin, removed, closed, skipped, withdrawn offer),qa.waitlist.history
Time-conflict pair A / B,qa.waitlist.switch (waits on A; join B then switch)
Urgent vacancy,qa.waitlist.urgent
Inside 24 h,"qa.waitlist.newcomer (`join_window_closed` while Q7 forbids it)"
Blockers,"nocredits, frozen, staff (`not_customer`), limit (`limit_reached`)"
Notifications en/ar,qa.waitlist.history (six waitlist types)
```

To reseed, delete the `[QA-WL]` classes and the `qa.waitlist.*` users first.

## Endpoints

```csv
Method,Path,Who
GET,`/api/v1/waitlists?type=active|history|both`,client (profile section)
POST,`/api/v1/waitlists` {class_session_id, replace_entry_id?},client
GET,`/api/v1/waitlists/{id}`,client
DELETE,`/api/v1/waitlists/{id}`,client (leave)
GET,`/admin/operations/schedule/{id}/waitlist`,admin
POST,`/admin/operations/schedule/{id}/waitlist` {user_id, replace_entry_id?},admin
POST,`/admin/operations/schedule/{id}/waitlist/assign` {entry_id?},admin
DELETE,`/admin/operations/schedule/{id}/waitlist/{entryId}`,admin
```

`ClassSessionResource` also carries `waitlist: {available, count, my_entry}`. The session list preloads it for
the whole page (`ClassSessionResource::preloadWaitlist`, `WaitlistService::sessionCards`): two queries, plus one
position query per session the client waits on.

## Offer engine and notifications

`WaitlistOfferService` (offers) and `WaitlistService` (queue, seat events). Every write runs in one
transaction holding the session row lock (order: session, waitlist rows, bookings).

Decisions (set by the product owner on 2026-12-12, no open QA questions left):

```csv
Item,Decision
Q1 decline / expiry,"The entry ends (`declined` / `offer_expired`); the next client is offered at once. The client may rejoin at the end."
Q2 seat hold,"A pending offer holds its seat against client bookings (`available_spots` = total − reserved − held). Staff (Operation Panel, walk-in, Assign seat) can still take it: the offer is withdrawn and the client goes back to `waiting` in the same place."
No credits at offer time,"Skipped this round; stays `waiting` and keeps their place."
Offer holder books normally,"Counts as accepting (`booked`)."
Q4 urgent,"No client offer. Admins get the bell alert once and use Assign seat (next eligible or a chosen client) in Schedule or Operations → Waiting list."
Auto → urgent,"The minute sweep switches an open automatic vacancy without a pending offer to urgent once time left ≤ required, and alerts once. A pending offer runs to its deadline (already capped by the travel buffer)."
Q5 email,None: bell + push only.
Q8 push,"FCM + in-app list (`app_notifications`, en/ar) for offer, expired, withdrawn, booked, removed, closed. Queued."
```

Lifecycle of one freed seat:

1. A reservation is cancelled or capacity rises → `onSeatsFreed` opens a vacancy (`auto` or `urgent`) and
   fires `WaitlistSeatFreed` after commit.
2. `OfferFreedSeats` (sync) → `dispatchOffers`: for each open auto vacancy without a pending offer, and only
   while a seat is really free, the first `waiting` client with credits gets an offer
   (`expires_at` = min(now + response minutes, start − travel buffer)); entry → `offered`; `WaitlistOfferSent`.
3. Accept (`POST /waitlists/{id}/accept` or a normal booking by the holder) → `BookingSessionService::reserve`
   → `onSeatTaken`: offer `accepted`, vacancy `filled` (`waitlist_claim`), entry `booked`; `WaitlistEntryBooked`.
4. Decline, expiry (sweep) or leaving → offer `declined`/`expired`, entry closed; `WaitlistOfferEnded` → step 2
   for the next client. Staff removing an offer holder fires `WaitlistSeatFreed` → step 2.
5. Staff take the seat for someone else, or capacity drops → offer `withdrawn`, entry back to `waiting`;
   `WaitlistOfferEnded`.
6. Session cancelled or started → every live entry closed; `WaitlistEntryClosed` per entry.

Events (`app/Events/Waitlist`, `ShouldDispatchAfterCommit`) and listeners (`app/Listeners/Waitlist`,
auto-discovered; do not also register them by hand or every push is sent twice):

```csv
Event,Listeners
`WaitlistSeatFreed`,`OfferFreedSeats` (sync)
`WaitlistOfferSent`,`NotifyWaitlistClient` (queued): `waitlist_offer`
`WaitlistOfferEnded`,"`OfferFreedSeats`; `NotifyWaitlistClient`: `waitlist_offer_expired` / `waitlist_offer_withdrawn` (nothing for a decline)"
`WaitlistEntryBooked`,`NotifyWaitlistClient`: `waitlist_booked`
`WaitlistEntryClosed`,`NotifyWaitlistClient`: `waitlist_removed` / `waitlist_closed`
```

`waitlist:process` (every minute): closes entries of started/cancelled sessions and closed accounts, expires
due offers, promotes late auto vacancies to urgent and re-runs `dispatchOffers` for every session with an open
vacancy, so a missed dispatch heals within a minute.

Operation Panel: **Waiting list** (`/admin/operations#waitlist`; sidebar badge = live entries) with search (client name,
phone, class title en/ar) and filters (status, live/history, category, session date range, added by staff, pending
offer, urgent vacancy); actions Remove and Assign seat; the same entries appear on the client's page under Users.
Mobile contract: [../api/mobile-waitlist.md](../api/mobile-waitlist.md).

## Setting descriptions

`app_settings.description` is translatable (`{en, ar}`, migration `2026_12_11_000300`), edited per language in
Operations → Settings ([app-settings.md](app-settings.md)). `config/app_settings.php` holds both languages for new databases.
