# Scheduler: from its own panel into Operations

The Scheduler panel (`/admin/scheduler`) becomes the **Schedule** screen of the Operation Panel (`#schedule`), approved by
the owner on 2026-12-25. This table lists everything the old panel does, where it is now, and what proves it. The old panel
is deleted when every row is `moved`.

Address: `/admin/operations#schedule/date=2026-12-25&instructor_id=3&page=2/12/tab=walkin&who=new`. `12` is the class
session; `capacity` and `remove:ID` open above it. Without a date it is today, on the studio clock.

Status: `open`, `moved` (built and proven), `merged` (the function was already in Operations; one path is left),
`dropped` (with the reason).

## Functions

```csv
Nr,Function,Old place,New place,Status,Proof
1,Classes of a day with start and end time and minutes,`render.js` sessionList; `templates.js` sessionCard,`schedule.js` list,open,
2,Class title and instructor on each,sessionCard,`schedule.js` list,open,
3,"Seats taken of all, with a bar",sessionCard,`schedule.js` list,open,
4,How many have checked in,sessionCard,`schedule.js` list,open,
5,"Open, limited (75 % and more) or full",sessionCard,`schedule.js` list,open,
6,How many wait; urgent free spot,`templates.js` waitlistBadges,`schedule.js` list,open,
7,Total of the day and the date in words,`header.blade.php`; render.header,summary above the list,open,
8,"10 per page, previous and next; a page too far leads to the last one",`events.js` changePage; loadSessions,`shared/list.js`,open,
9,"Loading, nothing on this day, failed with try again",main/*.blade.php; render.states,`shared/list.js`,open,
10,Choose a day,flatpickr in `events.js`,date filter,open,
11,Days that have classes are marked in the calendar,initFlatpickr; onDayCreate,`pickers.js` marked days,open,
12,Button Today,btn-today,`schedule.js`,open,
13,"Button Refresh: classes, filters, calendar",btn-refresh,`schedule.js`,open,
14,Filter by instructor,input-instructor,`schedule.js` filter,open,
15,Filter by category,input-category,`schedule.js` filter,open,
16,A filter that failed to load says so,`filter-status`,`shared/class-filters.js`,open,
17,"Day, page, filters, class and tab in the address; Back and Forward",`url-state.js`,`shared/place.js`,open,
18,"One class: title, date, time, instructor, seats",`modal.js`; modal/header.blade.php,`schedule-session.js`,open,
19,A class that is gone: message and back to the list,modal.open 404,place.fail(),open,
20,Failed to load: try again,modal.retry,Dialog.load(),open,
21,"Who has booked: name, phone, credits left",attendees tab; bookingCard,`schedule-session.js` attendees,open,
22,Seat bar in the class,attendeesTab,`schedule-session.js`,open,
23,Mark attended,toggleAttendance,`schedule-session.js` attendees,open,
24,Mark missed,toggleAttendance,`schedule-session.js` attendees,open,
25,A recorded one shows its badge and has no buttons,bookingCard,`schedule-session.js` attendees,open,
26,Marking keeps the scroll position; the list behind follows,toggleAttendance,`schedule-session.js`,open,
27,"Change capacity: now, reserved, least; 1 to 500, reason required",capacity-adjust.blade.php; saveCapacity,`schedule-session.js` capacity,open,
28,Raising the capacity opens spots for the waitlist; lowering takes them back,UpdateSessionCapacityHandler,the same handler,open,
29,Walk-in: a full class says so,walkin-tab.blade.php,`schedule-walkin.js`,open,
30,"Walk-in: choose several members, search by name or phone",`walkin.js` select; filter,`schedule-walkin.js`; searched by the server,open,
31,Walk-in: never more than there are free spots,_updateSubmitButtonState,`schedule-walkin.js`,open,
32,Walk-in: take a chosen one away again,walkin.remove,`schedule-walkin.js`,open,
33,"Walk-in: uses a credit of the active package, else sells the walk-in package",BookingSessionService::oneTimeAttend,the same service,open,
34,Walk-in: attended at once when check-in is open; reserved before that,oneTimeAttend,the same service,open,
35,"Walk-in: new member with name, phone, email (optional), default password",walkin-new-member.blade.php,`schedule-walkin.js`,open,
36,"Walk-in: phone or email already used, said while typing",walkin.validateField,`schedule-walkin.js`,open,
37,Waitlist: why nobody can be added now,waitlist-state,`schedule-waitlist.js`,open,
38,"Waitlist: urgent spot, number of open spots",waitlist-urgent,`schedule-waitlist.js`,open,
39,"Waitlist: position, name, phone, credits, can take a spot, added by staff, offer end",entryRow,`schedule-waitlist.js`,open,
40,Waitlist: assign the spot to the next one,waitlist.assign(),`schedule-waitlist.js`,open,
41,Waitlist: assign the spot to one person,waitlist.assign(id),`schedule-waitlist.js`,open,
42,Waitlist: add a client; only those who may join are offered,waitlist.add,`schedule-waitlist.js`; searched by the server,open,
43,Waitlist: an overlapping one can be replaced,WAITLIST_TIME_CONFLICT,`schedule-waitlist.js`,open,
44,Waitlist: remove (asks first),waitlist.remove,`schedule-waitlist.js`; the client's waitlists use the same endpoint,open,
45,Waitlist: a refusal loads the queue again and says why,refreshAfterRefusal,`schedule-waitlist.js`,open,
46,Number on each tab,modal/tabs.blade.php,`schedule-session.js`,open,
47,Esc and a press outside close; the capacity dialog first,events.bind,`shared/dialog.js`,open,
48,Messages after each action,`toaster.js`,`shared/toast.js`,open,
49,English and Arabic,`scheduler_ui.*`; `waitlist.admin.*`,`operations_ui.schedule.*`; `waitlist.admin.*`,open,
50,Dark mode,`dark:` classes,design tokens,open,
51,Link from the menu with the number of classes today,sidebar.blade.php,the menu entry of the screen,open,
52,Link in the header of Operations,`layouts/operations.blade.php`,,open,
53,Link back to Operations,header.blade.php,,open,
54,Bell: the urgent alert opens the class,WaitlistAdminAlertService,the alert leads to `#schedule/ID`,open,
55,A client's waitlists lead to the class,`client-waitlists.js`,a link to the waitlist tab,open,
56,Classes of a day when adding one to a package,`booking-sessions.js`,the list endpoint of the screen,open,
```

Not there in the old panel either: dragging, a right-click menu, several at once, print, export, refreshing by itself.

## Endpoints

Both groups have the same middleware: `web`, `auth`, `auth.session`, `freeze.user`, `role.admin`. Every admin may use all of
them; there is no gate inside.

```csv
Old (/admin/scheduler),New (/admin/operations),Status,Proof
GET /,GET / (#schedule),open,
GET /instructors,GET /classes/options,open,
GET /categories,GET /classes/options,open,
GET /sessions,GET /schedule,open,
GET /sessions/days-in-month,GET /schedule/days,open,
GET /sessions/{id},GET /schedule/{id},open,
POST /sessions/{id}/attendance/{seat},POST /schedule/{id}/attendance/{seat},open,
POST /sessions/{id}/capacity,POST /schedule/{id}/capacity,open,
GET /users?session_id&purpose,"GET /schedule/{id}/people?for&search&page, a page at a time",open,
GET /walkin/validate,GET /schedule/available,open,
POST /sessions/{id}/walkin/existing,POST /schedule/{id}/walk-ins,open,
POST /sessions/{id}/walkin/new,POST /schedule/{id}/walk-ins/new,open,
GET /sessions/{id}/waitlist,GET /schedule/{id}/waitlist,open,
POST /sessions/{id}/waitlist,POST /schedule/{id}/waitlist,open,
POST /sessions/{id}/waitlist/assign,POST /schedule/{id}/waitlist/assign,open,
DELETE /sessions/{id}/waitlist/{entry},DELETE /schedule/{id}/waitlist/{entry},open,
```

## Bugs of the old panel

```csv
Nr,Bug,Fix,Status,Proof
B1,"""Today"" was today in London: between 00:00 and 03:00 in Damascus the panel opened yesterday",the server says which day it is (`StudioTime`),open,
B2,The calendar marked the day before each class day,days are compared as dates and not as instants,open,
B3,When the marked days failed to load no day could be chosen,every day can always be chosen,open,
B4,A capacity below the reserved seats answered 500,"422, beside the field",open,
B5,"Names, titles and phones were put into the page as markup, also inside `onclick`",`esc()`; no inline handlers,open,
B6,A new member who was refused only read "check the form"; it stayed blocked,the reason above the form; it can be sent again,open,
B7,Messages of the server were English in the Arabic panel,translated,open,
B8,"When only some of the chosen members could be added, nobody was told about the others",they are named with the reason,open,
B9,An error of the database was shown to staff as it was,logged; staff read a sentence,open,
B10,The Arabic page was not right to left,the layout of Operations,open,
B11,A member who had cancelled this class could not be chosen as a walk-in when they came after all,only seats that are taken count,open,
B12,"The member list, every client of the studio, was loaded with each class",the server searches,open,
B13,"With as many members chosen as there are spots, the button was blocked: the last spot could never be given",only more than there are spots is refused,open,
B14,A class that is not there answered 500 when its capacity was changed,404,open,
```

## Tests

```csv
Old test,Now,Status
SchedulerWalkInTest,the same on the new endpoints,open
AttendanceRecordingTest,the same on the new endpoints,open
SchedulerJsTranslationKeysTest,"the browser scripts fail on an untranslated text (`harness.mjs`)",open
"AdminRequestBoundsTest, AdminRouteIdConstraintTest, ClassFilteringTest",the same on the new endpoints,open
"OperationsAlertsTest, OperationsSignInTest",the new addresses,open
"Waitlist/*: SchedulerWaitlistAdmin, SchedulerWaitlistStates, WaitlistAssign, WaitlistCapacityCap, WaitlistTimeConflict, ClientWorkspaceWaitlists",the same on the new endpoints,open
,`tests/Feature/Schedule/*` and `tests/Browser/schedule.mjs`,open
```
