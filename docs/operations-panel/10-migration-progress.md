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
ClassCategories,todo
StaticPages,todo
MerchandiseCategories,todo
CenterMerchandises,todo
NotificationTemplates,todo
AppNotifications,todo
Languages,todo
RecurrencePatterns,todo
Currencies,todo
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
