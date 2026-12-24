# Migration progress (working state)

Goal: every Filament resource, the Reports page and the dashboard widgets work in the Operation Panel, then their
Filament code, translations, tests and doc mentions are deleted. Started 2026-12-24.

## Rules for this run
- Do not touch the scheduler (`/admin/scheduler`, its routes, actions, JS, views) or the task scheduler.
- One resource (or small group) per commit on `dev`. No push, no deploy.
- Delete a Filament resource only when the panel does everything it did.
- Done means: `composer run test` and `tests/Browser/run.sh` pass, `pint` clean.
- Business rules stay in the existing services; a screen calls them, it does not copy them.
- Keep the Filament panel shell: login, profile and the notification bell.
- Design decisions taken without the user are recorded below for review.

## Status
```csv
Item,State
AppSettings,done (309a8d8)
Testimonials,done (3292480)
Shared records screen,done
Instructors,done
ClassCategories,done
StaticPages,done
MerchandiseCategories,done
CenterMerchandises,done
NotificationTemplates,done
AppNotifications,done
Languages,done
RecurrencePatterns,done
Currencies,done
WaitlistEntries,done
BookingSessions,done
Packages,done
Classes,done
Bookings,done
MerchandiseOrders,done
Users,done
Reports page and widgets,done
Independent review,done (8 findings, fixed)
```

## Decisions for review
- Instructors: delete is refused while they teach; permanent delete only when no class (deleted ones included) names them.
- Records screens use one engine instead of one hand-written screen per resource.
- Currencies: delete refused for the base currency and any currency that prices or money records use (the old delete
  silently removed prices and blanked bookings). Class, store categories and repeat patterns in use are refused too.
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
- The `lara-zeus/spatie-translatable` package is still in `composer.json` but no longer used.
- After review: a paid store order can be deleted only by the main admin (never once refunded) and not several at once;
  upcoming-session capacity can be changed from the class page; the verification code is no longer shown under Users.
