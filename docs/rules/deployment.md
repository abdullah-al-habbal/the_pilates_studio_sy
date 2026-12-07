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
