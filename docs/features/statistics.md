# Statistics

What each figure of Operations → Overview and Reports counts. Code: `app/Services/Dashboard/` (`StatsService` headline,
`OverviewService` tiles, `BusinessHealthService` owner figures), `app/Services/Reports/BusinessReportService.php`.
Tests: `StatisticsAccuracyTest`, `BusinessHealthTest`, `AttendanceRecordingTest`, `StudioClockFormsTest`,
`OperationsReportFiguresTest`, all in `tests/Feature/`.

## Shared rules

- "Today", "this month" and "ended" follow the studio clock (`StudioTime`), through the scopes `ClassSession::ended()`
  and `ClassSession::notStarted()`. Dates typed or shown in the panel are studio dates; UTC is stored.
- `Booking::purchases()`: one row per purchase. Freeze-resume copies and requests nobody paid for are left out.
- `Booking::paid()`: origin `paid` or `legacy`, or a paid amount. `unpaid()` is its opposite: sign-up gifts and packages
  given away. They are counted once, in Free Packages, and in no other sales or credits figure.
- `Booking::effectiveStatus()`: the stored `active` status goes stale, so no credits is exhausted and past expiry is
  expired. Packages in a freeze chain take the state of the last link.
- Sales figures include what staff bought for themselves, as revenue does. Figures about people count clients only.
- Attendance: `booking_sessions.attendance_status` is `missed` from the moment a seat is reserved. It is an absence only
  when `attendance_updated_by` is set (`markedMissed()`); without it nobody recorded anything (`unmarked()`). All three
  scopes, `attended()` included, need a reserved seat in a class that has ended.
- Attended can be recorded from one hour before the start, missed from the start.

## Definitions

```csv
Figure,Counts
Active Users / Active Bookings,"Clients with, and paid packages in, effective status active"
Credits Sold,"Credits of paid packages, less those released (refund, freeze carry-over, cancellation)"
Credits Consumed,"Credits taken from paid packages, less seats in classes still ahead, which are shown apart"
Attendance Rate,"Attended ÷ (attended + marked missed), classes that ended in the last 30 studio days. Seats not marked are shown and left out"
No Attendance Recorded,"Seats marked missed or never marked, this month so far against the same days of last month"
Attendance trend,"Attended seats per class date, 30 studio days ending today"
Top categories / instructors,Attended seats
Packages Sold,"Paid purchases; equals Active + Exhausted + Expired + Frozen + Cancelled Packages"
Late Cancellations,"Seats cancelled inside the window with the credit kept (`cancellation_type` 3)"
Cancelled Seats,"Seats cancelled now; one booked again is not counted"
Reserved / Scheduled Sessions,Seats and sessions that have not started
Popular Classes,"Attended seats; the average divides by sessions that ended and were not cancelled"
Top Merchandise,"Items ranked by base-currency value at each payment's own rate, amounts shown as paid. A payment without a rate is shown but adds nothing to the rank"
Today's revenue (menu),"Packages and store sales less refunds, all currencies, in the base currency"
Report currencies,"Active ones, and switched-off ones that have money in the period"
```

## Business Health

```csv
Figure,Counts
Paid Visits This Week,"Different clients who attended on a paid package in the last 7 studio days, and in the 7 before"
Renewal Rate,"Of clients whose paid package ended 31 to 60 days ago (expiry or last class), those who bought another within 30 days"
Class Fill Rate,"Reserved seats ÷ places, classes that ended in the last 30 days; overbooked classes are counted apart"
Sessions Owed to Clients,"Unused sessions of active and frozen paid packages plus seats still ahead, valued at the purchase price per session"
Packages Ending in 14 Days,Active paid packages and the sessions left on them
Sessions Lost to Expiry,"Unused sessions of paid packages that expired in the last 30 days"
Free Package to Paid,"Clients given the sign-up package in the last 90 days, and those who bought a package after it"
Fullest / Emptiest Start Time,"Fill rate per class start time, last 30 days"
```
