# Resource inventory

Every Filament resource still under `app/Filament/Admin/Resources` (Merchandise holds three). Moved and deleted:
AppSettings (Operations → Settings), Testimonials, Instructors,
StaticPages, ClassCategories, MerchandiseCategories, AppNotifications, Currencies, NotificationTemplates, Languages,
RecurrencePatterns. "Panel today" comes from the
routes in `routes/web/operations/*.php` only. Each migration's audit must confirm it, field by field.

```csv
Resource,Filament pages,Filament group,Panel today,Risk,Suggested step
Packages,"list, create, edit, view",Configuration,"Packages: list, create, update, delete, assign",Medium: prices and bookings,"Wave 2: compare fields, close gaps in the panel, then delete the Filament resource"
Classes,"list, create, edit, view",Schedule,"Class management: full editing, sessions, images, status, restore",Medium: schedule and bookings,"Wave 2: compare fields, then delete the Filament resource"
WaitlistEntries,"list, view",Bookings,Client waitlists in the Client Workspace,Low: read-only,Wave 2: add a studio-wide waiting list view if staff need it
BookingSessions,"list, view",Bookings,Booking sessions inside client details,Low: read-only,Wave 2
Users,"list, create, edit, view",Users,"Clients: list, create, details",High: roles and admin accounts,"Wave 3: client fields first; staff and admin accounts last, with main-admin rules"
Bookings,"list, create, edit, view",Bookings,"Client bookings: edit, freeze, unfreeze, cancel, refund",High: finance and audit trail,"Wave 3: close remaining gaps, then delete the Filament resource"
Merchandise / CenterMerchandises,"list, create, edit, view; images relation",Store,"Store: item list for selling (`store/items`), no item management","Medium: stock, prices, images",Wave 2: item management in the Store tab
Merchandise / MerchandiseOrders,"list, create, edit, view",Store,"Store: orders, walk-in orders, refund preview and refund",High: money and refunds,"Wave 3: order history view in the panel, then delete the Filament resource"
```

Other Filament parts: the `Reports` page and the dashboard widgets (`StatsOverview`, `AttendanceTrendChart`,
`CategoryPerformanceWidget`, `TopInstructorsWidget`). Moving reports is a separate project: it needs its own audit of
queries, currencies and date ranges.

## Why this order

- **Wave 1** gives the full create, edit and delete pattern (with images and ordering) on low-risk content data, before
  any money is involved.
- **Wave 2** removes duplicate editors where the panel already does most of the work, so staff stop using two tools.
- **Wave 3** handles money, accounts and roles, after the pattern is proven, with finance and main-admin rules reviewed.
- **Developer tools** (languages, recurrence patterns) move only if staff really need them.

The order is a suggestion. Change it when the studio's priorities differ, and record the reason here.
