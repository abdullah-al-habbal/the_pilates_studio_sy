# Records screens (Operation Panel)

One list, form and detail screen, drawn from what the server describes. Each kind of record is a class in
`app/Records/Screens`, listed in `config/operations_screens.php` (sidebar order). Address: `/admin/operations#{key}`.

## Adding a screen
- Extend `App\Records\Screen`: `key`, `group`, `model`, `card`; then what applies of `query`, `searchable`, `filters`,
  `sorts`, `fields`, `save`, `detail`, `actions`/`run`, `canDelete`, `gate`.
- Business rules stay in services: `save` and `run` call them. A refusal is a `RecordRefusedException` with text for staff.
- Texts: `resources/lang/{en,ar}/records/screens/{key}.php`.

## What every screen gets
Server search (both languages), filters, sorting, 20 per page, several-at-once actions, soft delete / restore / permanent
delete for soft-deleting models, photo upload, unsaved-changes guard, and 409 `RECORD_CONFLICT` when someone else saved
meanwhile.

## Code
```csv
Piece,Where
Routes,`routes/web/operations/records.php`
Actions and requests,"`app/Http/Actions/Web/Admin/Operations/Records/`, `app/Http/Requests/Admin/Operations/*Record*`"
Rules of the engine,`app/Services/Records/RecordsService.php`
Browser,"`public/js/operations/modules/records.js`, `record-dialog.js`, `record-fields.js`, and the shared parts of the [design system](../operations-panel/13-design-system.md)"
Permission,"`records.manage` (active admin) unless the screen's `gate` says otherwise"
Tests,"`tests/Feature/OperationsRecordsTest.php`, one file per screen, `tests/Browser/records.mjs`"
```

## Overview and Reports
`/admin/operations#overview` (every admin) and `#reports` (`finance.view-reports`, main admin) are server-rendered
fragments: `app/Services/Dashboard/OverviewService.php`, `app/Services/Reports/BusinessReportService.php`, views in
`resources/views/admin/operations/insights/`, script `public/js/operations/modules/insights.js`. Tests:
`tests/Feature/OperationsInsightsTest.php`.
