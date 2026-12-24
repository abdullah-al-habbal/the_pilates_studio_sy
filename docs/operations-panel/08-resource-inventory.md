# Resource inventory

Every Filament resource under `app/Filament/Admin/Resources` (Merchandise holds three), as of commit `04a13b0`. "Panel today" comes from the
routes in `routes/web/operations/*.php` only. Each migration's audit must confirm it, field by field.

```csv
Resource,Filament pages,Filament group,Panel today,Risk,Suggested step
AppSettings,"list, view (create and edit have no route)",Configuration,Settings tab: full management,Done,"QA on dev, then production; later remove the unused Filament pages"
Testimonials,"list, view (create and edit have no route)",Configuration,Testimonials tab: full management,Done,"QA on dev, then production; later remove the unused Filament pages"
Instructors,"list, create, edit, view",Configuration,"Used by class management (`classes/options`), no own screen",Low–medium: images; used by classes and the mobile API,Wave 1
ClassCategories,"list, create, edit, view",Configuration,"Used by class management, no own screen",Low–medium: used by classes and reports,Wave 1
StaticPages,"list, create, edit, view",Configuration,None,"Medium: rich text, shown raw on the website today (known gap)",Wave 1; plan safe rich-text editing first
Packages,"list, create, edit, view",Configuration,"Packages: list, create, update, delete, assign",Medium: prices and bookings,"Wave 2: compare fields, close gaps in the panel, then make Filament read-only"
Classes,"list, create, edit, view",Schedule,"Class management: full editing, sessions, images, status, restore",Medium: schedule and bookings,"Wave 2: compare fields, then make Filament read-only"
AppNotifications,"list, view",Users,Push notifications: send,Low: history only,Wave 2: add a sent-notifications history view to the panel
NotificationTemplates,"list, create, edit, view",Configuration,None,"Low–medium: placeholders in texts",Wave 2
WaitlistEntries,"list, view",Bookings,Client waitlists in the Client Workspace,Low: read-only,Wave 2: add a studio-wide waiting list view if staff need it
BookingSessions,"list, view",Bookings,Booking sessions inside client details,Low: read-only,Wave 2
Currencies,"list, create, edit, view",Configuration,"Rate updates in finance (rate modal), no currency management",High: exchange-rate snapshots and money,Wave 3: with finance owners; keep audit of rates
Users,"list, create, edit, view",Users,"Clients: list, create, details",High: roles and admin accounts,"Wave 3: client fields first; staff and admin accounts last, with main-admin rules"
Bookings,"list, create, edit, view",Bookings,"Client bookings: edit, freeze, unfreeze, cancel, refund",High: finance and audit trail,"Wave 3: close remaining gaps, then make Filament read-only"
Languages,"list, create, edit, view",Configuration,None,Low but technical,Decide: may stay in Filament as a developer tool
RecurrencePatterns,"list, create, edit, view",Configuration,Used inside class sessions,Medium: technical scheduling data,Decide: may stay in Filament as a developer tool
Merchandise / CenterMerchandises,"list, create, edit, view; images relation",Store,"Store: item list for selling (`store/items`), no item management","Medium: stock, prices, images",Wave 2: item management in the Store tab
Merchandise / MerchandiseCategories,one manage page,Store,None,Low,Wave 1 or with CenterMerchandises
Merchandise / MerchandiseOrders,"list, create, edit, view",Store,"Store: orders, walk-in orders, refund preview and refund",High: money and refunds,"Wave 3: order history view in the panel, then make Filament read-only"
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
