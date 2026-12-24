# Case study: App Settings

The first resource moved from Filament to the Operation Panel. Commit `04a13b0` on `dev`: 76 files, deployed to the dev
server in December 2026 for QA. Feature reference: [app settings](../features/app-settings.md).

## Phases we went through

```csv
Phase,What happened,Output
1. Audit (no changes),"Read every setting, every place that reads it (website, landing VO, bookings, waitlist, mobile API) and the Filament screens. Listed UX, data and security problems.",Audit report and a migration plan
2. Build,"Backend layers, Blade template, ES module, translations, routes, gate. Filament kept unchanged at first.",Working Settings tab
3. Server-side rule,"All search and group filtering moved to the server; checked in the browser.",No client-side filtering left
4. Critical review,"A separate review of the finished work, without changing code. Findings grouped A–E by severity.",Review findings
5. Remediation,"Every finding fixed: single definition file, typed values, conflicts per field, history, read-only Filament, accessibility, error statuses.","Code, tests and docs"
6. Commit,"Full diff reviewed, secrets scan, Pint, JS syntax checks, full PHP suite, browser tests, migration rehearsal.",One local commit
7. Push and dev deploy,"Normal push to dev (never force). The CI workflow deployed and ran the two new migrations on the dev database.",Ready for QA
```

## What staff see now

- **Sidebar → Settings** (only active admins with `settings.manage`).
- **Groups** on the side: Studio information, Website home page, Brand colors, Social media, Bookings and waiting list,
  Mobile app and system, Other.
- **Search box** above: searches names, help texts and group names in both languages, ignoring Arabic diacritics and
  letter forms (أ/ا, ة/ه, ى/ي). The server answers; the browser only shows the result.
- **Each row:** the business name, a short help text, a preview of the current value (color swatch, image thumbnail,
  On/Off, the number with its unit), and badges such as "Not in use" or "Not valid, needs a new value".
- **Details dialog:** what it does, where it is used, current value, last update, change history, and a folded
  "Technical information" part with the key for support.
- **Edit dialog:** one control per kind of value, with limits shown before typing, an extra confirmation for risky
  settings (walk-in price, app link prefix), and plain-language errors next to the field.

## What changed underneath

```csv
Area,Before,After
Definition,"Keys, types and defaults spread over the seeder, Filament and readers","`config/app_settings.php` is the only definition: kind, group, order, limits, names, help texts, default, public, in_use, optional"
Names,Only the technical key,"`app_settings.name` column (en/ar), filled by migration `2026_12_18_000100` without touching any value"
Validation,Free text in Filament,"`SettingRules` per kind (email, phone, link prefix, localized text, opening hours, number, toggle, image, color, social link)"
Stored format,Unchanged contract but nothing enforced it,"`SettingValueCodec` converts between stored text and the edited value; the stored format stays the same"
Reading in code,"Untyped reads, guesses on bad data","`AppSettingService::value()`, `get()`, `raw()`, `getTranslated()`; bad stored text gives the default"
Concurrency,Last save wins,"Each field (value, value_en, value_ar, description_en, description_ar) has a version; a stale field gives 409 `SETTING_CONFLICT`"
History,None,"`app_setting_audits` (append-only, migration `2026_12_18_000200`): old and new text, admin, IP, time"
Public API,All rows returned,"Only definitions with `public => true`; unknown keys never returned"
Errors,Some HTTP errors became 500,"405, 413, 419, 429, 503 keep their status in JSON responses"
Access,Admin role only,"Admin role and active account (`settings.manage`); deactivated admins refused on Operations and Scheduler routes"
Filament,Full editor,"Read-only list and view, with an ""Edit in Operations"" button; edit and create have no route"
Website,Raw values printed,"Escaped and validated output (JSON-LD, colors, links, app prefix); opening hours localized"
```

## Problems found on the way, and the lesson for next time

```csv
Problem,Lesson
Search was first done in the browser on the loaded list,"Decide at the start that lists, search and filters are server-side. Check it in review."
"Filament could still save, silently overwriting panel changes","Make the old screen read-only in the same release as the new editor."
Some stored values were not valid for their type,"Never replace them silently: show them as a problem and let an admin choose a new value."
The help texts had several historical wordings,"A migration may only fill what is empty or still has a known shipped wording. An admin's own text is kept."
`classes.js` rewrote the address to `#classes` after leaving its tab,"Other tab modules may react to address changes. Browser-test tab switching, Back and Forward."
Fixed header covered a button in browser tests,"Write browser tests that click like a user and wait for real DOM states, not timers."
The first dev deploy failed to connect over SSH,"A push is not a deploy: check the CI run, rerun failed jobs, confirm migrations and the health check."
```

## Known open items left after the migration

- How the mobile app uses each setting, and `maintenance_mode` in particular, is not confirmed, so all 41 remain public.
- Real opening days and the purpose of `cta_subtitle` to be confirmed with the studio.
- Hostinger PHP upload limits and database version not verified.
- Not tested on MySQL or PHP 8.4 (tested on MariaDB 11.8 and PHP 8.5).
