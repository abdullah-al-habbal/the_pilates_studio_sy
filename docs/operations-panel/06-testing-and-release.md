# Testing and release

No test is reported as passed unless it ran after the last relevant change.

## Tests to write for each screen

```csv
Level,App Settings example,What it covers
Feature: panel,`tests/Feature/OperationsAppSettingsTest.php`,"Access (guest, non-admin, inactive admin), list, group filter, search in both languages, show, update per kind, validation messages, 409 conflict, history"
Feature: changes,`tests/Feature/AppSettingChangesTest.php`,"Only changed fields saved, audit rows, files stored and removed, side effects after commit"
Feature: exposure,`tests/Feature/AppSettingExposureTest.php`,"Public API allowlist, unknown keys hidden, website output escaped"
Feature: readers,"`AppSettingTypedValuesTest`, `AppSettingTranslationTest`, `SchedulerWalkInTest`","Typed reads, defaults on bad data, every reader that depends on the data"
Unit,"`tests/Unit/OpeningHoursTest.php`, `tests/Unit/UploadLimitTest.php`",Parsers and small rules
Design,`tests/Unit/OperationsDesignSystemTest.php`,"No colours, corners, tables, dialogs, formats or handlers of a page's own"
Browser,"`tests/Browser/run.sh [name…]`, `seed.php`, `harness.mjs`, `settings.mjs`","Real Chrome on a temporary database and storage: search, groups, dialog, every editor, unsaved guard, Back and Forward, conflict, focus return, Arabic layout"
```

The browser runner creates its own database, storage folder and CSS build, and removes them at the end. It refuses to run
with a cached config, so it cannot write to the real database. Add a new `.mjs` file per screen, reuse the runner, and
add the screen and its dialogs to `design.mjs`, which checks that they are made of the shared parts.

## Before the commit

```csv
Check,Command or action
Format,`./vendor/bin/pint`
JS syntax,`node --check` on every changed file in `public/js`
PHP suite,`composer run test` (needs `pilates_studio_test_db`)
Browser tests,`tests/Browser/run.sh`
Migration rehearsal,"On temporary databases: upgrade from the production structure (no admin value changed), unknown keys kept, rollback and re-migrate, fresh install. Drop the databases after."
Diff review,"Whole `git diff`: no unrelated files, no `.env`, no `public/storage`, no temporary artifacts"
Secrets scan,"Search the diff for passwords, tokens and keys"
Docs,"Feature doc, `docs/index.md`, `docs/STATE.md`, `docs/ops/known-gaps.md` updated"
```

## Release path

1. **One commit on `dev`,** message in the project style, ending with the co-author line.
2. **Push normally** after checking that `origin/dev` has no unexpected commits. Never force push.
3. **CI deploys `dev`** (`.github/workflows/deploy.yml`): git sync, composer, `migrate --force`, caches, health check,
   asset upload. A push is not a deploy: watch the run, rerun a job that failed to connect, confirm the migrations ran and
   the health check passed.
4. **QA on the dev server:** give QA a short list of what to try (the new screen in both languages, the website parts that
   read the data, error cases). QA reports issues.
5. **Production** only with explicit approval, through the release process in `docs/rules/release-sync.md`.

## QA brief template

- Where: the dev server, Operations → <screen>, in Arabic and English, desktop and phone.
- Try: search, each filter, viewing, editing every kind of field, a wrong value, closing with unsaved changes, two admins
  editing the same record.
- Check also: the website pages and mobile app screens that show this data.
- Known issues: list them so QA does not report them again.
