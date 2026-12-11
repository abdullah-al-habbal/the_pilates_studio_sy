# Session waitlist

Clients queue for a full class session; freed seats become vacancies. **Always on**: there is no on/off
setting (an earlier draft's `waitlist_enabled` row is deleted by migration `000200`). Whether one session takes
new clients is its *state* (below).

## Session states

`WaitlistService::sessionState()` (`WaitlistSessionStateEnum`), checked in this order; the first that applies
wins. Only `open` accepts a join or an admin add. The same text (`waitlist.states.*`, en/ar) is the scheduler
tab's notice and the API refusal message.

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

## Admin: scheduler waitlist tab

`/admin/scheduler` → open a session → **Waitlist** tab. It shows the state notice (polite live region), the
urgent banner, the queue with eligibility and credits, and the "Add client" form **only when the state is
`open`**. A refused add or remove reloads the tab and shows the reason in the staff voice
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
  More time left than `required` → `auto`, otherwise `urgent` (admins get a Filament bell alert once per vacancy).
- Eligible = `User::activeCreditBooking` (ACTIVE, credits, not expired). Never `can_reserve_class`.
- Seats freed by: cancel (`cancelLocked`, covers swap and batch), `deleteReservation`, capacity raise
  (`UpdateSessionCapacityHandler`, `ApplyCapacityToFutureSessionsHandler`). Capacity lowered → newest open
  vacancies withdrawn (urgent first).
- Seat taken outside the waitlist (`reserve()`, scheduler batch add, walk-in `oneTimeAttend`) →
  `WaitlistService::onSeatTaken`: the booker's own live entry ends as `booked_directly`, and open vacancies above
  the seats still free are marked `filled` (oldest first) with `filled_via` = `public_booking` (client) or
  `admin_assign` (Filament reserve, batch add, walk-in).
- Session cancelled or deleted → `ClassSessionObserver` closes the waitlist at once. Bulk deletes and class
  deactivation are closed by `waitlist:process`.
- Lock order: `class_sessions` row → waitlist rows → `bookings` (same as `BookingSessionService::reserve`).
- Admin tab: urgent banner for urgent vacancies; a plain "open spots" line for automatic ones.
- QA-dependent rules are settings: `waitlist_join_requires_credits` (Q3), `waitlist_max_active_per_user` (Q6),
  `waitlist_allow_inside_cancellation_window` (Q7).
- `waitlist_max_active_per_user` is a soft limit: a join holds only its own session's row lock, so two joins to
  *different* sessions at the same moment can both pass the count and leave the client one entry over. Accepted
  (no harm beyond one extra entry); a strict limit would need a per-user lock.
- Every freed seat is recorded while clients wait (no switch to skip it); `onSeatsFreed` only skips sessions
  that are not scheduled, deleted or already started.
- Client refusals (API) are in the client voice (`waitlist.errors.*`) and follow `x-locale`.
- Admin alerts are written in the studio's default language (default `languages` row, then
  `app.fallback_locale`), not the locale of the request that freed the seat.
- `class_session_id` on entries and vacancies cascades on delete: a class force delete or schedule regeneration
  (allowed once no `booking_sessions` remain) removes the sessions' waitlist history with them.

## Endpoints

```csv
Method,Path,Who
GET,`/api/v1/waitlists?type=active|history|both`,client (profile section)
POST,`/api/v1/waitlists` {class_session_id},client
GET,`/api/v1/waitlists/{id}`,client
DELETE,`/api/v1/waitlists/{id}`,client (leave)
GET,`/admin/scheduler/sessions/{id}/waitlist`,admin (modal tab)
POST,`/admin/scheduler/sessions/{id}/waitlist` {user_id},admin
DELETE,`/admin/scheduler/sessions/{id}/waitlist/{entryId}`,admin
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
Q2 seat hold,"A pending offer holds its seat against client bookings (`available_spots` = total − reserved − held). Staff (Filament, scheduler batch, walk-in, Assign seat) can still take it: the offer is withdrawn and the client goes back to `waiting` in the same place."
No credits at offer time,"Skipped this round; stays `waiting` and keeps their place."
Offer holder books normally,"Counts as accepting (`booked`)."
Q4 urgent,"No client offer. Admins get the bell alert once and use Assign seat (next eligible or a chosen client) in the scheduler tab or Filament."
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

Dashboard: Filament **Waitlist** (bookings group; badge = live entries) with search (client name, phone, class
title en/ar) and filters (status, live/history, session, category, session date range, added by staff,
pending offer, urgent vacancy); row actions Remove and Assign seat; same table on the client page.
Mobile contract: [../api/mobile-waitlist.md](../api/mobile-waitlist.md).

## Setting descriptions

`app_settings.description` is translatable (`{en, ar}`, migration `2026_12_11_000300`), edited per language in
Filament → App Settings (language switcher). `config/app_settings.php` holds both languages for new databases.
