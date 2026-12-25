# Staff sign-in, account and alerts

Staff use one session (guard `web`) for the Operation Panel and the Scheduler Panel. Customers use the mobile API with
tokens (`AuthController`, `AuthService`), which is separate. Tables: `users`, `sessions`, `notifications`; none of its own.

## Rules
- Only active admins get in (`User::canAccessOperations()`). `EnsureUserIsAdmin` (`role.admin`) checks it on every request,
  so a deactivated admin is stopped at once. Wrong password, customer and deactivated account all get the same answer.
- At most 5 attempts a minute per account and address, and 20 per address.
- After signing in, staff land on the page they asked for, otherwise on `/admin/operations`. `/admin` leads there too.
- A new email or password needs the current password. A new password signs out the other devices (`auth.session`).
- There is no "forgot password" page: another admin sets a new password under Users (for a main admin account, only a main
  admin can).

## Alerts (bell in the header)
`WaitlistAdminAlertService` sends `UrgentVacancyNotification` (stored in `notifications`) to every active admin, in
the default language. The panel shows title and text as plain text, never as HTML.

Migration `2026_12_25_000100_convert_stored_admin_alerts` rewrites alerts stored before it to
`{title, body, url, url_label}`. It cannot be undone (`down()` does nothing).

## Language
The chosen language is kept in a cookie of its own (`locale`), read before the session: a slower request that ends after the
switch writes an old copy of the session back. Test: `tests/Feature/LocaleSwitchTest.php`.

## Code
```csv
Piece,Where
Routes,"`routes/web/auth.php`, `routes/web/operations/alerts.php`"
Actions,"`app/Http/Actions/Web/Admin/Auth/`, `app/Http/Actions/Web/Admin/Operations/Alerts/`"
Rules,"`app/Services/Auth/AdminAuthService.php`, `app/Handlers/Admin/Auth/`, `app/Handlers/Admin/Operations/*Alert*`"
Views,"`resources/views/layouts/operations-guest.blade.php`, `resources/views/admin/operations/auth/`, `partials/alerts-menu.blade.php`"
Browser,"`public/js/operations/guest.js`, `modules/{alerts,menu,password-toggle}.js`"
Tests,"`tests/Feature/OperationsSignInTest.php`, `tests/Feature/OperationsAlertsTest.php`, `tests/Browser/auth.mjs`"
```
