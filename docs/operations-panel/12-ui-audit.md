# Interface audit

2026-12-25, branch `dev`, starting from `5bb17b7`. Every screen and dialog of the panel, opened in Chrome before and after.
The Scheduler and the statistics calculations were not changed.

## Coverage

"Verified" means opened in real Chrome in English and Arabic at 1440, 820 and 375 pixels after the change, with no script
error, no sideways scrolling, a name on every control and no missing translation.

```csv
Screen,List comes from the server,Changed,Status
Overview `#overview`,Not a list,No (statistics phase),Verified; open item 1
Reports `#reports`,Not a list,No (statistics phase),Verified
Clients `#clients`,"Search, ranking, pages, page size",Yes,Verified
Store `#store`,"Search, pages, page size",Yes,Verified
Finance `#finance`,"Category suggestions, 20 at a time",Yes,Verified
Classes `#classes`,"Search, 5 filters, 8 sorts, pages, page size",Yes,Verified
Push notifications `#notifications`,Client picker,Yes,Verified
Expense approvals `#approvals`,"Search, pages, page size",Yes,Verified
Testimonials `#testimonials`,"Search, filter, sort, pages, page size",Yes,Verified
Settings `#settings`,"41 fixed rows, searched in PHP",Colours only,Verified
16 record screens (`Screens/*`),"Search, filters, sorts, pages, page size, long lists as pickers",Yes,Verified
Class page and class edit page,"Sessions paged; wizard pickers searched",Yes,Verified
Profile and sign-in,Not a list,Colours only,Verified
```

Dialogs. "Exercised" means opened and used at 1440 pixels in English and at 375 in Arabic (most also at 820).

```csv
Dialog,Status
"Client details, booked classes, edit booking, freeze question, refund, quick order (choosing an item), add client",Exercised
"Assign package: list, add, edit, confirm, past purchase (first step)",Exercised
"Quick sale with the client picker, reject an expense, currency rates",Exercised
"Class wizard steps 1 and 2, add instructor, session form, delete session and photo",Exercised
"Record form, record details, unsaved-changes guard, bulk actions","Exercised, all 16 screens on a phone (`records.mjs`)"
"Past purchase sessions and review, wizard steps 3 to 5, client waiting lists, quick order payment form","Exercised up to the last button; saving is covered by PHP tests, not in Chrome"
```

## Findings and corrections

```csv
Id,Severity,Finding,Correction
U1,High,A client's name was put into the clients list as markup (stored script injection); store and package names too,All of them are escaped; pinned in `lists.mjs`
U2,High,"Packages, store items and pending expenses were sent whole: 61, 302 and 205 rows, up to 607 queries",Pages of 20 with search
U3,High,"Records forms and filters carried up to 300 options each, and nothing beyond them could be chosen",Pickers that search on the server
U4,Medium,Equal sort values could repeat or skip rows between pages,Every order ends with the id
U5,Medium,The clients list ran up to 55 queries,8 queries whatever the page size
U6,Medium,"The shared dialog had no role, name or focus handling",Native `<dialog>`
U7,Medium,"The menu did not fit the screen and could not be shortened","Sections fold, the menu shrinks to icons, both are remembered"
U8,Medium,The daily snapshot pushed every screen down,"Folds to one line, remembered; figures unchanged"
U9,Medium,"Clients overflowed on phones; unlabelled controls in Clients, Finance, Classes and Notifications",Rows become cards; every control has a name
U10,Low,"Messages showed `&amp;` for names, because plain text was escaped twice",Passed as text
U11,Low,"English words in Arabic: status, connection label, class edit page, phone, currency",Translated
U12,Low,Pale grey text and blue buttons were below 4.5:1 contrast,Darker greys; `primary-600` slightly darker
```

## Shared parts for new screens

- `modules/shared/records.js`: `pagedList` (search, pages, page size, newest answer wins), `renderPager`, `wireFilters`,
  `badgeHtml`, `emptyHtml`, `failedHtml`.
- `modules/shared/lookup.js`: `lookupHtml` + `wireLookup`, a combobox for any list too long for a dropdown.
- `OperationsUI.openModal`, `OperationsUI.confirm` (answers true/false, or what its form collects).
- `.ops-table-box` / `.ops-table`: a table whose rows become cards when narrow; cells carry `data-label`.
- Server: `ListPageRequest`, `DatabaseSearch` (every word must match, Arabic letter forms equal), `App\Records\Lookup`.

## Lists still sent whole, on purpose

```csv
List,Rows,Why
Class filters: instructors and categories,tens,Reference lists kept as dropdowns
Settings,41,Fixed catalogue
Currencies and languages in forms,a few,Reference lists
Scheduler walk-in and waiting-list client picker (`scheduler/users`),every client,The Scheduler is out of scope; open item 2
```

## Speed

Measured with 1,508 clients, 1,501 bookings, 3,001 booked seats, 401 classes and 302 items: every list answers in under
75 ms, its slowest single query under 17 ms. No index was added: `EXPLAIN` shows full scans only on these small tables.
Search looks inside words, which an ordinary index cannot speed up.

## Open items

```csv
Id,Where,Problem,Impact,Next step
1,Overview,"""Show the numbers"" under the charts is under 24 pixels high; pale text stays",Hard to press on a phone,Statistics phase (`insights` views)
2,Scheduler,`scheduler/users` sends every client (1508 rows),Slower with each new client,Use the clients cursor list; needs approval to touch the Scheduler
3,Clients,"""Best user"" and ""Most attended"" are the same ranking",One button is useless,Owner decides what best user means
4,Client details,All packages and purchases of one client are sent,Long dialog for old clients,Page them when it becomes a problem
5,Panel,flatpickr and the font come from outside servers,No date picker when they are blocked,Host them with the project
6,Dialogs,"Sales, package assignment, refunds and class creation were not submitted in Chrome",A fault after pressing the last button would show only in PHP tests,Submit one of each during QA on Dev
```
