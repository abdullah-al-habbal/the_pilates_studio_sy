# Statistics

What each figure of Operations → Overview and Reports counts. Code: `app/Services/Dashboard/`,
`app/Services/Reports/BusinessReportService.php`. Tests: `tests/Feature/StatisticsAccuracyTest.php`,
`tests/Feature/OperationsReportFiguresTest.php`.

## Shared rules

- "Today", "this month" and "ended" follow the studio clock (`StudioTime`), through the scopes `ClassSession::ended()`
  and `ClassSession::notStarted()`.
- `Booking::purchases()`: one row per purchase. Freeze-resume copies and requests nobody paid for are left out.
- `Booking::effectiveStatus()`: the stored `active` status goes stale (nothing expires bookings on a schedule, and a used
  walk-in keeps it), so it is read by the rule of `BookingEditService`: no credits is exhausted, past expiry is expired.
- `booking_sessions.attendance_status` is `missed` from the moment a seat is reserved. A stored `missed` therefore means
  "no attendance recorded", never a confirmed no-show, and only once the class has ended.

## Definitions

```csv
Figure,Counts
Active Users / Active Bookings,"Clients with, and packages in, effective status active"
Attendance Rate,"Seats recorded as attended ÷ reserved seats, in classes that ended in the last 30 studio days. Unmarked seats lower it"
No Attendance Recorded,"Reserved seats of ended classes marked missed or never marked; the headline is this calendar month against the whole month before"
Attendance trend,"Attended seats per class date, 30 studio days ending today"
Top categories / instructors,Attended seats
Reserved / Scheduled Sessions,Seats and sessions that have not started
Total Bookings,Purchases (by purchase date in Reports)
Popular Classes,"Attended seats; the average divides by sessions that ended and were not cancelled"
Top Merchandise,"Items ranked by base-currency value at each payment's own rate, amounts shown as paid. A payment without a rate is shown but adds nothing to the rank"
```
