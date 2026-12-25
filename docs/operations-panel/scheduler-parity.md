# Scheduler: from its own panel into Operations

The Scheduler panel (`/admin/scheduler`) became the **Schedule** screen of the Operation Panel (`#schedule`), approved by
the owner on 2026-12-25. This table lists everything the old panel did, where it is now, and what proves it. The old panel is
deleted; its addresses lead to the same place in the new one (`OpenOldSchedulerAddressAction`).

Address: `/admin/operations#schedule/date=2026-12-25&instructor_id=3&page=2/12/tab=waitlist`. `12` is the class session.
Its steps: `12/capacity`, `12/walkin`, `12/walkin/new`, `12/join`, `12/assign:ID`, `12/assign-next`, `12/remove:ID`. Without a
date it is today, on the studio clock, and the address then says which day that is.

Proofs: `browser` is `tests/Browser/schedule.mjs` and `schedule-desk.mjs` (English and Arabic), `links` is
`tests/Browser/links.mjs` (every step refreshed, copied, left and returned to), `PHP` is `tests/Feature/Schedule/*` and `tests/Feature/Waitlist/*`, `compared` is one
scenario of 24 actions, run on 2026-12-25 in the old and in the new code: the same 2514 rows in 39 tables after each step
(the script is not kept, because the old code is gone).

Status: `moved` (built and proven), `merged` (the function was already in Operations; one path is left),
`dropped` (with the reason).

## Functions

```csv
Nr,Function,Old place,New place,Status,Proof
1,Classes of a day with start and end time and minutes,`render.js` sessionList; `templates.js` sessionCard,`schedule.js` list,moved,browser
2,Class title and instructor on each,sessionCard,`schedule.js` list,moved,browser
3,"Seats taken of all, with a bar",sessionCard,`schedule.js` list,moved,browser
4,How many have checked in,sessionCard,`schedule.js` list,moved,browser
5,"Open, limited (75 % and more) or full",sessionCard,`schedule.js` list,moved,seen on screenshots; PHP for the figures
6,How many wait; urgent free spot,`templates.js` waitlistBadges,`schedule.js` list,moved,browser; PHP
7,Total of the day and the date in words,`header.blade.php`; render.header,summary above the list,moved,seen on screenshots
8,"10 per page, previous and next; a page too far leads to the last one",`events.js` changePage; loadSessions,`shared/list.js`,moved,browser; links
9,"Loading, nothing on this day, failed with try again",main/*.blade.php; render.states,`shared/list.js`,moved,browser
10,Choose a day,flatpickr in `events.js`,date field,moved,browser; links
11,Days that have classes are marked in the calendar,initFlatpickr; onDayCreate,`pickers.js` marked days,moved,browser
12,Button Today,btn-today,`schedule.js`,moved,browser
13,"Button Refresh: classes, filters, calendar",btn-refresh,`schedule.js`,moved,browser
14,Filter by instructor,input-instructor,`schedule.js` filter,moved,browser; links
15,Filter by category,input-category,`schedule.js` filter,moved,browser; PHP
16,A filter that failed to load says so,`filter-status`,`shared/class-filters.js`,moved,browser
17,"Day, page, filters, class and tab in the address; Back and Forward",`url-state.js`,`shared/place.js`,moved,links; browser
18,"One class: title, date, time, instructor, seats",`modal.js`; modal/header.blade.php,`schedule-session.js`,moved,browser
19,A class that is gone: message and back to the list,modal.open 404,place.fail(),moved,browser; links
20,Failed to load: try again,modal.retry,Dialog.load(),moved,browser
21,"Who has booked: name, phone, credits left",attendees tab; bookingCard,`schedule-session.js` attendees,moved,browser
22,Seat bar in the class,attendeesTab,`schedule-session.js`,moved,browser
23,Mark attended,toggleAttendance,`schedule-session.js` attendees,moved,browser; compared
24,Mark missed,toggleAttendance,`schedule-session.js` attendees,moved,browser; compared
25,A recorded one shows its badge and has no buttons,bookingCard,`schedule-session.js` attendees,moved,browser
26,Marking keeps the scroll position; the list behind follows,toggleAttendance,`schedule-session.js`,moved,browser
27,"Change capacity: now, reserved, least; 1 to 500, reason required",capacity-adjust.blade.php; saveCapacity,`schedule-session.js` capacity,moved,browser; PHP
28,Raising the capacity opens spots for the waitlist; lowering takes them back,UpdateSessionCapacityHandler,the same handler,moved,PHP; compared
29,Walk-in: a full class says so,walkin-tab.blade.php,`schedule-walkin.js`,moved,browser
30,"Walk-in: choose several members, search by name or phone",`walkin.js` select; filter,`schedule-walkin.js`; searched by the server,moved,browser
31,Walk-in: never more than there are free spots,_updateSubmitButtonState,`schedule-walkin.js`,moved,browser; PHP
32,Walk-in: take a chosen one away again,walkin.remove,`schedule-walkin.js`,moved,browser
33,"Walk-in: uses a credit of the active package, else sells the walk-in package",BookingSessionService::oneTimeAttend,the same service,moved,PHP; compared
34,Walk-in: attended at once when check-in is open; reserved before that,oneTimeAttend,the same service,moved,browser; PHP; compared
35,"Walk-in: new member with name, phone, email (optional), default password",walkin-new-member.blade.php,`schedule-walkin.js`,merged,browser; compared
36,"Walk-in: phone or email already used, said while typing",walkin.validateField,`schedule-walkin.js`,merged,browser; PHP
37,Waitlist: why nobody can be added now,waitlist-state,`schedule-waitlist.js`,moved,browser; PHP
38,"Waitlist: urgent spot, number of open spots",waitlist-urgent,`schedule-waitlist.js`,moved,browser; PHP
39,"Waitlist: position, name, phone, credits, can take a spot, added by staff, offer end",entryRow,`schedule-waitlist.js`,moved,browser; PHP
40,Waitlist: assign the spot to the next one,waitlist.assign(),`schedule-waitlist.js`,moved,browser; compared
41,Waitlist: assign the spot to one person,waitlist.assign(id),`schedule-waitlist.js`,moved,links; compared
42,Waitlist: add a client; only those who may join are offered,waitlist.add,`schedule-waitlist.js`; searched by the server,moved,browser; PHP
43,Waitlist: an overlapping one can be replaced,WAITLIST_TIME_CONFLICT,`schedule-waitlist.js`,moved,browser; compared
44,Waitlist: remove (asks first),waitlist.remove,`schedule-waitlist.js`; the client's waitlists use the same endpoint,merged,browser; compared
45,Waitlist: a refusal loads the queue again and says why,refreshAfterRefusal,`schedule-waitlist.js`,moved,browser; PHP
46,Number on each tab,modal/tabs.blade.php,`schedule-session.js`,moved,browser
47,Esc and a press outside close; the capacity dialog first,events.bind,`shared/dialog.js`,moved,browser; links
48,Messages after each action,`toaster.js`,`shared/toast.js`,moved,browser
49,English and Arabic,`scheduler_ui.*`; `waitlist.admin.*`,`operations_ui.schedule.*`; `waitlist.admin.*`,moved,browser: no text without a translation
50,Dark mode,`dark:` classes,design tokens,moved,design; seen on screenshots
51,Link from the menu with the number of classes today,sidebar.blade.php,the menu entry of the screen,moved,browser (`auth.mjs`)
52,Link in the header of Operations,`layouts/operations.blade.php`,the same button leads to `#schedule`,moved,browser (`auth.mjs`)
53,Link back to Operations,header.blade.php,,dropped,the screen is in Operations itself
54,Bell: the urgent alert opens the class,WaitlistAdminAlertService,the alert leads to the waitlist of the class,moved,PHP for the address; the address itself in the browser
55,A client's waitlists lead to the class,`client-waitlists.js`,a link to the waitlist tab,moved,browser
56,Classes of a day when adding one to a package,`booking-sessions.js`,the list endpoint of the screen,merged,browser (`records`)
```

Not there in the old panel either: dragging, a right-click menu, several at once, print, export, refreshing by itself.

## Endpoints

Both groups have the same middleware: `web`, `auth`, `auth.session`, `freeze.user`, `role.admin`. Every admin may use all of
them; there is no gate inside.

```csv
Old (/admin/scheduler),New (/admin/operations),Status,Proof
GET /,GET / (#schedule); the old address redirects,moved,PHP and browser
GET /instructors,GET /classes/options,merged,PHP and browser
GET /categories,GET /classes/options,merged,PHP and browser
GET /sessions,GET /schedule,moved,PHP and browser
GET /sessions/days-in-month,GET /schedule/days,moved,PHP and browser
GET /sessions/{id},GET /schedule/{id},moved,PHP and browser
POST /sessions/{id}/attendance/{seat},POST /schedule/{id}/attendance/{seat},moved,PHP and browser
POST /sessions/{id}/capacity,POST /schedule/{id}/capacity,moved,PHP and browser
GET /users?session_id&purpose,"GET /schedule/{id}/people?for&search&page, a page at a time",moved,PHP and browser
GET /walkin/validate,GET /clients/contact?field&value,moved,PHP and browser
POST /sessions/{id}/walkin/existing,POST /schedule/{id}/walk-ins,moved,PHP and browser
POST /sessions/{id}/walkin/new,POST /schedule/{id}/walk-ins/new,moved,PHP and browser
GET /sessions/{id}/waitlist,GET /schedule/{id}/waitlist,moved,PHP and browser
POST /sessions/{id}/waitlist,POST /schedule/{id}/waitlist,moved,PHP and browser
POST /sessions/{id}/waitlist/assign,POST /schedule/{id}/waitlist/assign,moved,PHP and browser
DELETE /sessions/{id}/waitlist/{entry},DELETE /schedule/{id}/waitlist/{entry},moved,PHP and browser
```

## Bugs of the old panel

```csv
Nr,Bug,Fix,Status,Proof
B1,"""Today"" was today in London: between 00:00 and 03:00 in Damascus the panel opened yesterday",the server says which day it is (`StudioTime`),fixed,PHP; browser from another time zone
B2,The calendar marked the day before each class day,days are compared as dates and not as instants,fixed,browser
B3,When the marked days failed to load no day could be chosen,every day can always be chosen,fixed,browser
B4,A capacity below the reserved seats answered 500,"422, beside the field",fixed,PHP; browser
B5,"Names, titles and phones were put into the page as markup, also inside `onclick`",`esc()`; no inline handlers,fixed,browser with a name that is markup
B6,A new member who was refused only read "check the form"; it stayed blocked,the reason above the form; it can be sent again,fixed,browser; PHP
B7,Messages of the server were English in the Arabic panel,translated,fixed,PHP
B8,"When only some of the chosen members could be added, nobody was told about the others",they are named with the reason,fixed,PHP; browser
B9,An error of the database was shown to staff as it was,logged; staff read a sentence,fixed,PHP
B10,The Arabic page was not right to left,the layout of Operations,fixed,browser
B11,A member who had cancelled this class could not be chosen as a walk-in when they came after all,only seats that are taken count,fixed,PHP
B12,"The member list, every client of the studio, was loaded with each class",the server searches,fixed,PHP
B13,"With as many members chosen as there are spots, the button was blocked: the last spot could never be given",only more than there are spots is refused,fixed,browser
B14,A class that is not there answered 500 when its capacity was changed,404,fixed,PHP
B15,Two people at the desk: the second one turned around what the first had recorded,"refused with what was recorded, and the class is read again",fixed,PHP; browser with two pages and at the same moment
B16,Two people at the desk: a capacity was changed over a newer one without a word,"refused, with the capacity as it is now",fixed,PHP
B17,"After a deadlock the walk-ins were reported as added, though nothing was written",the deadlock is passed on and the action tried again or refused,fixed,PHP
B18,Two registrations with the same phone at the same moment showed the error of the database,"422, beside the field",fixed,browser: two at the same moment
- Assigning a spot asks first, like removing and like the Waitlist screen.
- Adding walk-ins is a step of its own and no longer a tab, so what was chosen survives a refresh.
- Marking what is already recorded is refused. The old panel hid the buttons, but its server accepted it.

## For the owner to decide

The time at which attendance can be recorded differs, as it did before: the Schedule takes "attended" from one hour before
the start and "missed" from the start; a client's package and Booking sessions take "attended" from the start and "missed"
from the end.

## Tests

```csv
Old test,Now,Status
SchedulerWalkInTest,the same on the new endpoints,done
AttendanceRecordingTest,the same on the new endpoints,done
SchedulerJsTranslationKeysTest,"the browser scripts fail on an untranslated text (`harness.mjs`)",done
"AdminRequestBoundsTest, AdminRouteIdConstraintTest, ClassFilteringTest",the same on the new endpoints,done
"OperationsAlertsTest, OperationsSignInTest",the new addresses,done
"Waitlist/*: SchedulerWaitlistAdmin, SchedulerWaitlistStates, WaitlistAssign, WaitlistCapacityCap, WaitlistTimeConflict, ClientWorkspaceWaitlists",the same on the new endpoints,done
,"`tests/Feature/Schedule/*` and `tests/Browser/schedule{,-desk}.mjs`",done
```
