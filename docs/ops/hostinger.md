# Hostinger infrastructure status

Last updated 2026-12-08. Items are marked **Verified** (checked by Claude, read-only, over SSH or in the
repo), **Reported** (told to us by the user or the Hostinger Agent; not independently checked) or
**Proposed** (nothing configured yet). No secret values belong in this file.

Deploy mechanics (branches, CI, assets) live in [../rules/deployment.md](../rules/deployment.md).

## Hostinger infrastructure status

```csv
,Production,Dev
Domain,`pilatesstudiosy.com`,`dev.pilatesstudiosy.com`
Deploy branch,`production`,`dev`
App root (Verified),`/home/u781700792/domains/pilatesstudiosy.com/public_html/production`,`/home/u781700792/domains/dev.pilatesstudiosy.com/public_html/dev`
`APP_ENV` (Verified),`production`,`local` (see known-gaps)
"`APP_DEBUG` / `LOG_LEVEL` (Verified effective, from cached config)",`false` / `warning` since 2026-12-07,not checked; `.env` not hardened
`.env` permissions (Verified),`600` since 2026-12-07,`644` (should be `600`)
Config cache (Verified),"cached, rebuilt 2026-12-07 13:58 UTC",cached by every deploy
`QUEUE_CONNECTION` (Verified),`database`,`database`
`MAIL_MAILER` (Verified),"`log` (mail is written to the log, not sent)",`log` (email not in scope for Dev)
Database (Verified in `.env`),`u781700792_prod_pilates`,`u781700792_pilatesDevDB`
```

Each environment is a separate checkout with its own `.env` and database. Shell access: `ssh hostinger-pilates`.

## SSL and Force HTTPS (Reported)

```csv
,Production,Dev
SSL certificate,Active,Active
Force HTTPS,Enabled,Enabled
```

## PHP versions

- **PHP 8.4 is the current version for Production and Dev** (Reported in hPanel; the server CLI
  `/usr/bin/php` is 8.4.28, Verified).
- PHP 8.5 is available in hPanel but has **not** been enabled. No upgrade is planned or part of this work.
  The app targets PHP 8.4+ (`docs/rules/non-negotiables.md`).

## Backup status (Reported)

- A new Hostinger backup was created manually.
- A manual SQL export of the **Production** database was downloaded and saved locally by the user. Claude has
  no access to that file and has not verified it.
- Hostinger reports **automatic daily backups** are enabled for files and databases. These are separate from
  the manual export above. Restore has not been tested.

## Database inventory (Reported)

The hosting account holds three databases: `prod_pilates`, `dev_pilates`, `pilatesDevDB`.

- The `.env` files (Verified) point Production at `u781700792_prod_pilates` and Dev at
  `u781700792_pilatesDevDB` (names carry the account prefix).
- `dev_pilates` is not referenced by either `.env`. Its purpose is **unknown**; do not assume it is unused.
  Do not delete, rename, modify or migrate any database without an explicit decision.

## Cron Jobs status

The user reports that the Laravel scheduler and queue-worker cron jobs are configured on Hostinger. This remains **Reported**, not independently verified over SSH; hPanel is the source of truth.

- **Laravel Scheduler: configured (Reported).**
- **Queue Worker: configured (Reported).**
- The waitlist sweep is live once the Dev release is deployed. If Dev shares Firebase credentials with Production, Dev pushes can reach real devices; QA must use test accounts.

## Scheduler configuration

Source: `routes/console/console.php` (the only console route file loaded, via `bootstrap/app.php`).

```csv
Task,Command,Frequency,Overlap guard,Env condition
1-hour reminders,`sessions:send-reminders`,every 5 minutes,none,none
24-hour reminders,`sessions:remind-24h`,daily 08:00 (app timezone),none,none
Log cleanup,`logs:cleanup`,**not scheduled** (only in the stale `routes/console.php`),n/a,n/a
Waitlist sweep,`waitlist:process`,every minute,`withoutOverlapping()`,none
```

`waitlist:process` closes waitlist entries of started, cancelled or deleted sessions and of closed accounts,
expires due offers, promotes late vacancies to urgent and re-sends missed offers. Live on Dev; it needs the
scheduler cron (reported configured). Waitlist pushes are queued, so they also need the queue-worker cron.

Artisan paths (Verified: both files exist, mode 644, so run them through `php`, not directly):

- Production: `/home/u781700792/domains/pilatesstudiosy.com/public_html/production/artisan`
- Dev: `/home/u781700792/domains/dev.pilatesstudiosy.com/public_html/dev/artisan`

PHP binary: `/usr/bin/php` (8.4.28, Verified). `disable_functions` blocks `exec`, `shell_exec`, `popen`,
`passthru`, `system` but **not** `proc_open`, which `schedule:run` uses (Verified list; not yet proven by a run).

**Proposed** hPanel cron, frequency **every minute** (`* * * * *`; required because a task runs every 5 minutes):

```
/usr/bin/php /home/u781700792/domains/pilatesstudiosy.com/public_html/production/artisan schedule:run >> /dev/null 2>&1
/usr/bin/php /home/u781700792/domains/dev.pilatesstudiosy.com/public_html/dev/artisan schedule:run >> /dev/null 2>&1
```

Risks:
- Neither reminder task has `withoutOverlapping()`/`onOneServer()`. Each client gets one reminder per class and kind:
  `SessionReminderService` claims it in the cache first, so the cache store must be shared and lasting. A slow run
  could overlap the next minute's tick. Do not create duplicate cron entries.
- Dev scheduler: dev reminders go to dev data, but if Dev uses the same Firebase credentials as Production,
  dev pushes could reach real devices. **Unverified**; check before enabling Dev. Enabling Production first is the safer order.
- Reminder notifications are queued, so enabling the scheduler without a worker only fills the `jobs` table.
  Enable both together (or the worker first).
- Cron runs from a different working directory and environment than the deploy; always use absolute paths.

## Queue Worker configuration

- Connection: `database` on both (Verified), table `jobs`, queue `default`, `retry_after` 90 s
  (`config/queue.php` defaults, not overridden in `.env`).
- Queued work (Verified in code): `SendOtpJob` (tries 3, backoff 10 s), `SessionReminderNotification`
  (tries 3, backoff method), `ManualPushNotification` (tries 3, backoff method), and the queued listeners
  `CreateInitialBookingForUserSuccessfullyRegisteredListener` and `CreateDefaultUserSettingListener`.
  No per-job `$timeout` or memory settings.
- Jobs need a worker for anything to be delivered. OTP and registration follow-up work depend on it.
- Hostinger shared hosting has no Supervisor/systemd access for us, so a long-lived `queue:work` is not an option
  (it would be killed and can duplicate). Use a short-lived worker started by cron.

**Proposed** hPanel cron, every minute, one command per app, guarded by `flock` so a second run exits at once
(`flock` is already used by the deploy script):

```
flock -n /tmp/pilates_prod_queue.lock /usr/bin/php /home/u781700792/domains/pilatesstudiosy.com/public_html/production/artisan queue:work --stop-when-empty --max-time=55 --tries=3 --timeout=60 --memory=128 >> /dev/null 2>&1
flock -n /tmp/pilates_dev_queue.lock /usr/bin/php /home/u781700792/domains/dev.pilatesstudiosy.com/public_html/dev/artisan queue:work --stop-when-empty --max-time=55 --tries=3 --timeout=60 --memory=128 >> /dev/null 2>&1
```

- Duplicate prevention: separate lock file per app, `flock -n` (skip if held), and `--max-time=55` so a worker
  ends before the next minute. `--timeout=60` is below `retry_after` 90, which avoids a job being retried while
  still running.
- No `queue:restart` is needed after deploys, because workers are short-lived and pick up new code.
- Alternative to the second cron entry: schedule `queue:work` inside the scheduler with `withoutOverlapping()`.
  That needs a code change and was not made.
- Not yet tested on the server. Nothing was run during this documentation task (no `queue:work`,
  `schedule:run`, migrations or `.env` changes).

## Email (Production only)

Only Production email is in scope. Dev stays on `MAIL_MAILER=log`; do not create a Dev mailbox.

**Service (Reported by Hostinger, not independently verified):**
- Plan: Starter Business Email, free trial, active; expires **2027-12-07** (renew or replace before then).
- Mailbox `no-reply@pilatesstudiosy.com`: created, status Active, 1 GB allowance.
- Sending limit: 100 messages per day per mailbox.
- The mailbox password is secret: never put it in the repo, docs, chat or CI logs.

**DNS (observed by the user in the Hostinger DNS zone of `pilatesstudiosy.com`; presence only):**

```csv
Type,Name,Value
MX,`@`,`mx1.hostinger.com` (priority 5)
MX,`@`,`mx2.hostinger.com` (priority 10)
TXT,`@`,`v=spf1 include:_spf.mail.hostinger.com ~all`
CNAME,`hostingermail-a._domainkey`,`hostingermail-a.dkim.mail.hostinger.com`
CNAME,`hostingermail-b._domainkey`,`hostingermail-b.dkim.mail.hostinger.com`
CNAME,`hostingermail-c._domainkey`,`hostingermail-c.dkim.mail.hostinger.com`
TXT,`_dmarc`,`v=DMARC1; p=none`
```

Records being present is **not** proof that SPF/DKIM pass or that mail is delivered; that is only shown by a
real test message (headers show `spf=pass`, `dkim=pass`). DMARC `p=none` is monitor-only. No DNS record was
changed. Claude did not query DNS.

**Proposed Production `.env` (nothing applied yet):**

```
MAIL_MAILER=smtp
MAIL_HOST=smtp.hostinger.com
MAIL_PORT=465
MAIL_SCHEME=smtps
MAIL_USERNAME=no-reply@pilatesstudiosy.com
MAIL_PASSWORD=<set by the user directly on the server, never committed>
MAIL_FROM_ADDRESS=no-reply@pilatesstudiosy.com
MAIL_FROM_NAME="Pilates Studio"
```

`MAIL_ENCRYPTION=ssl` (Hostinger's wording) is not read by Laravel 13. `config/mail.php` has no encryption key;
the transport picks `smtps` automatically when the port is 465 (`MailManager`), so `MAIL_SCHEME=smtps` is
only an explicit, equivalent setting. Verified in the code, not yet by a live send.

### Laravel SMTP readiness (Verified in repo, no code change needed)

- `config/mail.php` has an `smtp` mailer reading `MAIL_HOST/PORT/USERNAME/PASSWORD/SCHEME` and
  `MAIL_FROM_ADDRESS/NAME`. The proposed settings work as-is.
- The app sends exactly **one** kind of email: `OtpMail` (view `emails/auth/otp.blade.php`, subject
  "Your Verification Code", English only), sent by `SendOtpJob` (queued, 3 tries, 10 s backoff) from
  `AuthService::sendOtp`: registration, login while unverified, and OTP resend. All other notifications
  (`SessionReminderNotification`, `ManualPushNotification`) use the FCM channel, not email.
- **OTP email needs the queue worker** (see Queue Worker section). Without the cron worker, switching to SMTP
  still sends nothing. Enable the worker first.
- Production today: `MAIL_MAILER=log`, `MAIL_HOST=127.0.0.1`, `MAIL_PORT=2525`, `MAIL_USERNAME=null`,
  `MAIL_FROM_ADDRESS=hello@pilatesstudiosy.com` (Verified), `MAIL_FROM_NAME` inherits `APP_NAME`
  ("Pilates Studio Backend"), and `bootstrap/cache/config.php` exists (config is cached).

Risks:
1. **OTP exposure whenever debug is on (fixed on Production 2026-12-07, still open on Dev).** `AuthService::sendOtp` writes the OTP to the
   log, and the unverified-login response in `AuthController` returns the OTP in JSON, when
   `app.debug`, `APP_ENV=local` or `RETURN_OTP_IN_RESPONSE` is on. Production had `APP_DEBUG=true` until 2026-12-07, so anyone
   who attempted login for an unverified account receives its OTP. This defeats email verification. Set
   `APP_DEBUG=false` (done on Production; Dev: `APP_ENV=local` has the same effect). Keep it off when enabling SMTP.
   Verified 2026-12-07 after the fix: effective `app.debug=false`, no "OTP for user" lines in the log.
   `RETURN_OTP_IN_RESPONSE=false` is already set.
2. From address must equal the authenticated mailbox. The current `hello@pilatesstudiosy.com` must change to
   `no-reply@pilatesstudiosy.com`, or Hostinger may reject or rewrite the message.
3. 100 messages/day per mailbox: each registration, unverified login and resend sends one OTP. A burst of users
   or retries (3 tries per job) can hit the cap; failures land in `failed_jobs`.
4. No bounce handling, no reply address, no rate limit on OTP resend was verified. `no-reply` mail may reach spam
   until SPF/DKIM are confirmed.
5. Failed sends only appear in `failed_jobs` and `storage/logs`; nothing alerts. Optionally use the existing
   `failover` mailer (`smtp`, then `log`) later; not proposed now.

### Safe Production procedure (not executed yet)

Prerequisites: queue-worker cron running; `APP_DEBUG=false`; user has the mailbox password.

1. Back up first: copy `.env` to `.env.bak.<date>` on the server (the Hostinger backup and the manual SQL export
   already exist, see Backup status). `.env` is untracked, so deploys do not overwrite it.
2. The **user** edits the Production `.env` over SSH or hPanel File Manager, sets the values above and types the
   password themselves. Claude must not be given or write the password. Keep `.env` at `chmod 600`.
3. Rebuild the cache from the app root (the deploy also does this on every push):
   `/usr/bin/php artisan config:clear && /usr/bin/php artisan config:cache`.
   Queue workers are short-lived (`--max-time=55`), so no `queue:restart` is needed.
4. Check effective config without printing secrets (never run `config:show mail` / `env` on shared screens, it
   prints the password):
   `/usr/bin/php artisan tinker --execute="dump(config('mail.default'), config('mail.mailers.smtp.host'), config('mail.mailers.smtp.port'), config('mail.mailers.smtp.username'), config('mail.from.address'), filled(config('mail.mailers.smtp.password')));"`
   Expected: `smtp`, `smtp.hostinger.com`, `465`, `no-reply@pilatesstudiosy.com`, the same From, `true`.

### Controlled SMTP test (proposed; no email sent so far)

Needs a recipient address chosen by the user (ideally a Gmail/Outlook inbox they control, to read headers).

1. Run in the app root: `/usr/bin/php artisan tinker --execute="Mail::raw('SMTP test', fn (\$m) => \$m->to('<recipient chosen by the user>')->subject('Pilates SMTP test'));"`
   This sends synchronously, so SMTP errors print immediately (auth failure, TLS, From rejected).
2. Confirm: message arrives (check spam); in "show original" headers look for `spf=pass`, `dkim=pass`
   (DMARC alignment) and `From: no-reply@pilatesstudiosy.com`.
3. Check `storage/logs/laravel.log` for mail or transport errors; check `failed_jobs` is unchanged.
4. Then test the real path once: resend OTP for a test account and confirm the job is processed by the worker and the
   mail arrives. Only then treat email as live.
5. Rollback: restore `.env.bak.<date>` (or set `MAIL_MAILER=log`) and run `config:cache`.

## Remaining operational tasks

1. Create the Production **Scheduler** cron and **Queue Worker** cron in hPanel (commands above); watch
   `storage/logs` and the `jobs` / `failed_jobs` tables for a few cycles. Then do Dev.
2. Decide what to do with Production's pending queue jobs before the worker starts (they will be processed on
   the first run). Inspect them first.
3. ~~Production `APP_DEBUG=false`, `LOG_LEVEL=warning`, `chmod 600 .env`, `config:cache`~~ **Done 2026-12-07.**
   Still open: `chmod 600 .env` on **Dev**, and Dev `APP_DEBUG`/`LOG_LEVEL`; needs the user's approval.
4. Confirm the Dev `APP_ENV=local` and `APP_URL` intent.
5. Production email: after the worker and `APP_DEBUG=false`, follow the SMTP procedure above (user supplies the
   mailbox password, then run the controlled test). Dev stays on `log`.
6. Schedule `logs:cleanup` (the stale `routes/console.php` holds it) or remove the stale file.
7. Remove stale `public/build/build/` on both servers and decide on `public/fcm-test.html`.
8. Identify the purpose of the `dev_pilates` database. Do not delete anything meanwhile.
9. Optional: test a backup restore on Dev.
10. Renew or replace the free-trial email plan before 2027-12-07.
11. Confirm SPF/DKIM pass from a real test message; consider tightening DMARC after that (decision for later).

## Done so far

- 2026-12: CI builds frontend assets and uploads them (Hostinger has no usable Node in PATH);
  `dev`, `main`, `production` synced; landing crash and `no_expiry` translation fixed.
- Read-only scan of both servers: no duplicate deployments, separate DBs; findings in known-gaps.
- Verified/reported in this file: SSL, Force HTTPS, PHP 8.4, backups, database inventory, email setup.
- 2026-12-07 Production hardening (user edited `.env`, then Claude ran in the Production app root only):
  `chmod 600 .env` (exit 0), `php artisan config:clear` (exit 0), `php artisan config:cache` (exit 0).
  Before the rebuild the cache was stale (still `debug=true`, level `debug`, `.env` `644`), which is why the
  `.env` edit alone had no effect. After: `app.debug=false`, `single`/`daily` level `warning`,
  `configurationIsCached()=true`, `.env` `600`, `return_otp_in_response=false`, `mail.default=log`.
  Lesson: any `.env` change needs `config:clear && config:cache` to take effect (see deployment.md).
- Not done: any cron, any DNS change, any SMTP test, any Dev server change, the `.env` SMTP edit.
