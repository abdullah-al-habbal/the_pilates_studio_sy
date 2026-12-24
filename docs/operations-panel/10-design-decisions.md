# Design decisions

Choices made while building the screens (December 2026) without asking the owner, listed for review. Business rules stay in
the services; a screen calls them, it does not copy them.

- Instructors: delete is refused while they teach; permanent delete only when no class (deleted ones included) names them.
- Records screens use one engine instead of one hand-written screen per resource.
- Currencies: delete refused for the base currency and any currency that prices or money records use (deleting one would
  silently remove prices and blank bookings). Class, store categories and repeat patterns in use are refused too.
- Website page text is now cleaned of scripts when saved (known gap for newly saved pages).
- Classes: added to the existing Class management tab (sorting, upcoming filter, several at once, formatted
  description, quick instructor) instead of a second screen.
- Bookings are never deleted. A booking's dates are the only editable fields. A new client made from the booking form
  still gets the password `12345678`, as before. "New package" inside the booking form is gone: add it under Packages.
- Packages with bookings cannot be deleted; turn them off instead.
- Store orders: a refunded order cannot be deleted; the currency of an order cannot be edited. Editing a store item
  never lowers its stock.
- Users: as before, nobody can be made main admin. Stricter than before: only a main admin edits a main admin account,
  the main admin cannot be deleted, you cannot delete yourself or change your own role or status, and an account with
  bookings or money records cannot be erased for good.
- Reports are for the main admin only, as before. The category pie chart became labelled bars; its numbers were never
  filled in before. The overview refreshes every 30 seconds.
- On phones the menu folds behind a button.
- After review: a paid store order can be deleted only by the main admin (never once refunded) and not several at once;
  upcoming-session capacity can be changed from the class page; the verification code is no longer shown under Users.
