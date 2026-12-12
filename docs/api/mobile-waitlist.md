# Mobile waitlist contract (Flutter)

Everything the app needs to show and drive the session waitlist. All routes are under `/api/v1`, use the
standard envelope (`success`, `code`, `message`, `data`) and answer in the language of the `x-locale`
header (`en` or `ar`). Times are ISO 8601 UTC. Rules and lifecycle: [../features/waitlist.md](../features/waitlist.md).

## Endpoints

```csv
Method,Path,Auth,Body / query,Success
GET,/public/class-sessions,optional,existing filters,200: each session has `available_spots` `held_spots` `is_full` and a `waitlist` block
GET,/public/class-sessions/{id},optional,,200: same session shape
POST,/waitlists,Sanctum,"`class_session_id`, optional `replace_entry_id` (switch, see Time conflicts)",201: the entry (`status` = `waiting`)
GET,/waitlists,Sanctum,"`type` (active|history|both), `per_page` (1-50), filters below","200: `data.active` and/or `data.history`, each `{items, meta}`"
GET,/waitlists/{id},Sanctum,,200: the entry
POST,/waitlists/{id}/accept,Sanctum,,"201: `{entry, booking_session}`"
POST,/waitlists/{id}/decline,Sanctum,,200: the closed entry (`declined`)
DELETE,/waitlists/{id},Sanctum,,200: the closed entry (`left`)
GET,/profiles and /me,Sanctum,,"200: user with `waitlist: {active_count, pending_offers[]}`"
GET,/notifications,Sanctum,"`unread` (0|1), `type`, `per_page` (1-100)",200: paginated in-app notifications
GET,/notifications/{id},Sanctum,,200: one notification
PATCH,/notifications/{id}/read,Sanctum,,200: the notification (`is_read` = true)
PATCH,/notifications/bulk/read,Sanctum,`ids[]`,200
```

## `GET /waitlists` filters

```csv
Parameter,Example,Meaning
`status[]`,`status[]=offered`,one or more entry statuses
`search`,`search=Reformer` or `search=ريفورمر`,"class title, instructor name or category name, English or Arabic"
`date_from` / `date_to`,`2026-12-20`,session date range (inclusive)
`class_id`,`12`,one class
`category_id`,`3`,one class category
`has_offer`,`1` or `0`,entries with (or without) a pending offer
```

## Entry fields

```csv
Field,Type,Notes
`id`,int,
`status`,string,see statuses
`status_label`,string,ready-to-show text in the request language
`is_active`,bool,true for `waiting` and `offered`
`position`,int|null,"1-based place in the queue, null once closed"
`waiting_count`,int|null,"live entries of the session, null once closed"
`joined_at` / `resolved_at`,ISO|null,
`added_by_staff`,bool,
`booking_session_id`,int|null,set once booked
`offer`,object|null,"`{id, status, offered_at, expires_at, seconds_remaining}` while an offer is pending"
`class_session`,object,the session card (same shape as `/public/class-sessions/{id}`)
```

Statuses: live `waiting`, `offered`; final `booked`, `booked_by_admin`, `booked_directly`, `left`, `removed`,
`declined`, `offer_expired`, `skipped_ineligible`, `closed_no_vacancy`, `closed_seat_to_other`,
`closed_session_cancelled`, `closed_account`.

## Session card `waitlist` block

```csv
Field,Type,Notes
`available`,bool,the session takes new waitlist entries (state `open`)
`state`,string,"`open`, `free_spots`, `started`, `cancelled`, `class_inactive`, `no_capacity`, `join_window_closed`"
`count`,int,clients waiting (live entries: `waiting` + `offered`)
`max_entries`,int,waitlist cap = the session's capacity; `count` >= `max_entries` blocks joins
`conflict`,object|null,"set when `join_blocker` = `time_conflict`: the overlapping entry (see Time conflicts)"
`held_spots`,int,seats held for a pending offer (not bookable by others)
`bookable_spots`,int,seats the signed-in client can book now (= top-level `available_spots`)
`can_join`,bool,show the Join button
`join_blocker`,string|null,why not (table below)
`my_entry`,object|null,"`{id, status, status_label, position, offer}` when the client is in this queue"
```

```csv
`join_blocker`,Meaning,What the app shows
null,can join,Join waitlist
`already_waiting`,client is in this queue,Leave (and Accept/Decline when `my_entry.offer`)
`already_reserved`,client already booked this session,Booked
`free_spots`,seats are free,Book
`started` / `cancelled` / `class_inactive` / `no_capacity` / `join_window_closed`,session state,no button; show the state
`login_required`,guest,Sign in
`waitlist_full`,"the waitlist already holds as many clients as the class has spots (`count` = `max_entries`)",no button; show the full message
`time_conflict`,client waits for another class that overlaps in time,"Switch button: show `conflict`, then POST with `replace_entry_id`"
`frozen` / `deactivated`,account problem,no button; show the reason
`not_customer`,staff account,no button
`no_credits`,no active package with credits,Buy a package
`limit_reached`,on the most waitlists allowed,no button; show the limit message
```

## Time conflicts and switching

A client cannot wait for two sessions that overlap (same date, `start < other end` and `end > other start`;
back-to-back classes do not overlap). The refusal is HTTP 409 `WAITLIST_TIME_CONFLICT`; the message names the
class and time in the request language (`x-locale`), and `errors.conflict` carries:

```csv
Field,Notes
`entry_id`,the overlapping waitlist entry (send it as `replace_entry_id`)
`status`,`waiting` or `offered` (warn the client: switching gives up a held offer)
`class_session_id` / `class_title` / `date` / `start_time` / `end_time`,the session they already wait for
`starts_at` / `ends_at`,ISO instants in the studio timezone
`time_label`,ready-made text for the dialog
```

Switch: `POST /waitlists {class_session_id, replace_entry_id}`. One transaction locks the client row, then both
sessions in ascending id, closes the old entry as `left` (a held offer goes to the next client) and creates the
new one. Any refusal (full, limit, closed session) rolls back both. A `replace_entry_id` that is not the
conflicting entry answers 409 again; when nothing conflicts any more it is a normal join. The cap is checked
first (before the conflict check); a client already waiting or booked hears that more specific refusal before either.

## Button matrix

```csv
Situation,Buttons
"Session has `available_spots` > 0",Book (normal reservation)
"Full, `can_join` = true",Join waitlist
"Full, `join_blocker` = `time_conflict`","Switch (confirm with `conflict`, then `replace_entry_id`)"
"Full, `join_blocker` = `waitlist_full`","No button; waitlist full message"
"`my_entry.status` = `waiting`","Position N of M, Leave"
"`my_entry.status` = `offered`","Countdown from `offer.seconds_remaining`, Accept, Decline"
History entry,"Status label only (`status_label`)"
```

An offer holder who books the session normally (reservation endpoint) counts as accepting the offer.

## Push and in-app notifications

Each push also appears in `GET /notifications` with the same `type` and `data`. FCM `data` values are strings.

```csv
`type`,When,`data`
`waitlist_offer`,a seat is offered to the client,"`entry_id`, `class_session_id`, `offer_id`, `expires_at`"
`waitlist_offer_expired`,the client did not answer in time (entry closed),same
`waitlist_offer_withdrawn`,staff gave the held seat to someone else; the client keeps their place,same
`waitlist_booked`,offer accepted or staff booked the seat for the client,"`entry_id`, `class_session_id`"
`waitlist_removed`,staff removed the client,"`entry_id`, `class_session_id`"
`waitlist_closed`,session cancelled or the class started without a seat for the client,"`entry_id`, `class_session_id`"
```

Deep link: open `/waitlists/{entry_id}` (or the session `class_session_id`). Push language follows the user's
preferred language setting; in-app items follow `x-locale`.

## Errors

```csv
`code`,HTTP,When
`WAITLIST_NOT_AVAILABLE`,422,session not in state `open` (message names the state)
`ALREADY_ON_WAITLIST`,422,already in this queue
`ALREADY_RESERVED`,422,already booked this session
`NO_ACTIVE_BOOKING`,422,no active package with credits (join or accept)
`WAITLIST_LIMIT_REACHED`,422,on the most waitlists allowed
`WAITLIST_FULL`,422,"live entries >= session capacity (8 spots: 9th refused; 20 spots: 21st)"
`WAITLIST_TIME_CONFLICT`,409,"overlaps another live entry of the client; `errors.conflict` describes it"
`WAITLIST_ENTRY_CLOSED`,422,the entry is no longer live
`WAITLIST_ENTRY_NOT_FOUND`,404,unknown entry or someone else's
`WAITLIST_NO_PENDING_OFFER`,422,accept/decline without a pending offer
`WAITLIST_OFFER_EXPIRED`,422,accept after the deadline (the entry is now `offer_expired`)
`FROZEN_USER` / `DEACTIVATED_USER`,403,account problem
`OPERATION_NOT_ALLOWED`,400,staff account
`VALIDATION_FAILED`,422,bad `class_session_id` or filter values
```

## Scenarios

```csv
Scenario,What the client sees
Joins a full session,"201, `waiting`, position N"
A seat frees and they are first in line with credits,"push `waitlist_offer`; entry `offered` with countdown"
First in line has no credits,"skipped this round, stays `waiting`; the next client gets the offer"
Accepts in time,"201, entry `booked`, one credit used, push `waitlist_booked`"
Accepts too late,"422 `WAITLIST_OFFER_EXPIRED`, entry `offer_expired`; next client is offered"
Declines,"entry `declined`; next client is offered"
Ignores the offer,"push `waitlist_offer_expired` at the deadline, entry `offer_expired`"
Leaves while offered,"entry `left`; next client is offered"
Another client tries to book the held seat,"reservation refused (session full); can join the queue behind"
Staff book the held seat for someone else,"push `waitlist_offer_withdrawn`, back to `waiting` in the same place"
Staff assign the seat to the client,"push `waitlist_booked`, entry `booked_by_admin`"
Staff remove the client,"push `waitlist_removed`, entry `removed`"
Session cancelled,"push `waitlist_closed`, entry `closed_session_cancelled`"
Class starts without a seat,"push `waitlist_closed`, entry `closed_no_vacancy` or `closed_seat_to_other`"
Seat frees too close to class time,"no offer; staff are alerted and may assign it"
```
