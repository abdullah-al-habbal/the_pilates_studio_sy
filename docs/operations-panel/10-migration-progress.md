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
CenterMerchandises,todo
NotificationTemplates,done
AppNotifications,done
Languages,done
RecurrencePatterns,done
Currencies,done
WaitlistEntries,todo
BookingSessions,todo
Packages,todo
Classes,todo
Bookings,todo
MerchandiseOrders,todo
Users,todo
Reports page and widgets,todo
Independent review,todo
```

## Decisions for review
- Instructors: delete is refused while they teach; permanent delete only when no class (deleted ones included) names them.
- Records screens use one engine instead of one hand-written screen per resource.
- Currencies: delete refused for the base currency and any currency that prices or money records use (the old delete
  silently removed prices and blanked bookings). Class, store categories and repeat patterns in use are refused too.
- Website page text is now cleaned of scripts when saved (known gap for newly saved pages).
