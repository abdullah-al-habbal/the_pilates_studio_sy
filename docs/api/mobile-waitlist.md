# Mobile waitlist contract

The authenticated API exposes `GET /api/v1/waitlists`, `POST /api/v1/waitlists`,
`GET /api/v1/waitlists/{id}`, `DELETE /api/v1/waitlists/{id}`, and the offer actions
`POST /api/v1/waitlists/{id}/accept` and `/decline`.

An active entry has status `waiting` or `offered`. An offered entry contains `offer.id`,
`offer.expires_at`, and `offer.seconds_remaining`. Accept returns the entry and its
`booking_session`; decline returns the closed entry and immediately advances the queue.

Waitlist errors use the standard API error envelope and the codes `WAITLIST_NO_PENDING_OFFER`,
`WAITLIST_OFFER_EXPIRED`, and `WAITLIST_NO_FREE_SPOT`, alongside the existing join and account
eligibility codes. The `x-locale` header controls the response language.

`GET /api/v1/notifications` supports `unread`, `type`, and `per_page`; each item includes `type`,
`data`, `created_at`, and localized `title` and `message`.
