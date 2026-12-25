# Commands

```csv
Task,Command
First-time setup,"`composer run setup` (or `cp .env.example .env`, `composer install`, `npm install && npm run build`, `php artisan key:generate`, `php artisan migrate:fresh --seed`)"
"Dev stack (server, queue, pail, vite)",`composer run dev` (`dev:win` on Windows)
Local reset + reseed + dev,`composer run restart-local`
Assets,`npm run dev` / `npm run build`
Format,`./vendor/bin/pint`
Tests,see [../rules/testing.md](../rules/testing.md)
```

Artisan commands:

```csv
Command,Purpose,Schedule
`sessions:send-reminders`,"1-hour session reminders, once per client and class",every 5 min
`sessions:remind-24h`,"reminders for the whole next studio day, once per client and class",daily 08:00
`php artisan db:seed --class=WaitlistQaSeeder`,"waitlist QA accounts and every scenario (idempotent, refuses production, not in DatabaseSeeder); password `password`",manual (local/Dev)
`waitlist:process`,"close waitlist entries of started / cancelled sessions and closed accounts",every minute
`finance:backfill-exchange-snapshots`,backfill missing snapshots,manual
`finance:verify-daily-balance`,verify daily totals,manual
`config:validate-financial`,validate financial config,manual
`finance:verify-payments [--legacy]`,"read-only ledger integrity report; also lists purchases with a paid amount and no ledger line",manual
`logs:cleanup`,prune logs (`CleanupLogsCommand`),"not scheduled, see known-gaps"
```

Production/Dev servers have **no cron configured yet** (scheduler and queue worker pending); proposed entries are in [hostinger.md](hostinger.md).

Production email (OTP via SMTP) and the verification/test procedure: [hostinger.md](hostinger.md).
