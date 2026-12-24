# Data safety and compatibility

A migrated screen changes how data is edited, never what is already stored or how others read it.

## Rules

```csv
Rule,How App Settings applied it
Never delete existing values or unknown rows,"A key without a definition is kept, shown read-only under ""Other"" and never returned by the public API."
Never rewrite an admin's value in a migration,"`2026_12_18_000100` adds `name` and fills only empty names. Help texts are replaced only when they still hold a known shipped wording; an admin's own text is kept. `value` is never touched."
Keep stored formats,"`true`/`false`, `{""en"",""ar""}`, `{""url"",""icon""}`, `#RRGGBB`, a path on the public disk, English opening hours. `SettingValueCodec` converts only for the screen."
Keep API contracts,The mobile API returns the same keys and shapes. Only the allowlist (`public => true`) limits what is returned.
Report missing rows,A defined setting without a row is named in a notice and uses its default.
Bad stored data is visible,`invalid_value` in the resource; readers fall back to the default instead of guessing.
Every change is recorded,"`app_setting_audits` in the same transaction: old and new text of the changed fields, admin, IP, time."
Last save does not silently win,"Each field has a version (`xxh128` of its stored text). A stale version on a changed field gives 409; untouched fields never conflict."
Files are safe,"New image stored before the row points at it; removed if the transaction fails. The replaced image is deleted after commit, only if under the setting's folder and no longer used."
Migrations are reversible,`down()` drops only what `up()` added; rollback and re-migrate were rehearsed.
```

## Before writing a migration

1. Read the production structure (column types, nullability, existing values patterns) from a safe copy, never production
   credentials.
2. List every value that exists today, including old wordings shipped by earlier seeders.
3. Write the migration to add or fill only; guard every change with `WHERE … IS NULL` or a match on a known shipped text.
4. Keep the migration's data inside the migration file (not read from config), so later config changes cannot alter it.
5. Never add `[fresh-migrate]` to a commit message.

## Who reads the data

Before changing a resource, list every reader and keep each one working:

```csv
Reader,Where to look
Website,"`resources/views/landing/**`, `app/ValueObjects/Landing/*`"
Mobile API,"`routes/api/**`, `app/Http/Controllers/Api/V1/*`, `app/Http/Resources/Api/V1/*`, `docs/api/*`"
Bookings and scheduler,"`app/Services/BookingSession/*`, `app/Services/Waitlist/*`, the Scheduler panel"
Finance,"`app/Services/Finance/*`, payment ledger (`docs/finance/payment-ledger.md`)"
Jobs and commands,"`app/Console/*`, `app/Jobs/*`, `routes/console.php`"
Filament,`app/Filament/Admin/Resources/*`
```

Search the whole code base for the model, the table name and each column name.

## Access

- One gate per area, checked by the requests, the actions and the Blade `@can`. The gate also checks that the account is
  active.
- Routes inherit `auth`, `freeze.user` and `role.admin` from `routes/web/operations/index.php`.
- Finance-sensitive actions keep their stricter gates (for example main admin for refunds).
