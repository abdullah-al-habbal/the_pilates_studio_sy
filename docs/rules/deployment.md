# Deployment

Workflow: `.github/workflows/deploy.yml` (deploys to Hostinger over Git).

- Push `dev` -> dev server. Push `production` -> production server.
- `main` is the canonical copy of released code.
- `[fresh-migrate]` in the head commit message drops all tables and reseeds
  (DESTRUCTIVE). Never write it unless the user explicitly asks. Normal pushes
  preserve data.
- Never run `migrate:fresh` on production without that flag.
- A successful push does not mean the deploy succeeded; check CI separately.
- Health check: `/api/v1/public/app-version` on each host.
- Syncing branches and release commits: [release-sync.md](release-sync.md).
- Frontend assets: Hostinger has no Node/npm. GitHub Actions runs `npm ci && npm run build`,
  then uploads `public/build` after the git sync: assets first (no delete), then
  `manifest.json`, then verifies every manifest file exists on the server, then prunes
  unreferenced assets. `public/build` stays tracked as a fallback (restored by `git reset`).
  Never rely on a server-side build.
- Hosting status, cron/scheduler/queue plan and open tasks: [../ops/hostinger.md](../ops/hostinger.md).
- Server `.env` files are untracked and never deployed or committed. Change them only by hand on the server,
  back up first, then `php artisan config:clear && php artisan config:cache`. Secrets (mailbox password, `APP_KEY`,
  DB passwords) are typed by the user, never by an agent, and never written to docs.
- Server cron (scheduler, queue worker) is configured in hPanel, not by the workflow: see ops/hostinger.md.
- Server `.env` must be `chmod 600`. Production must keep `APP_DEBUG=false`; otherwise the OTP is returned in API
  responses and logged. Verify the *effective* value from the cached config, not just `.env`.
