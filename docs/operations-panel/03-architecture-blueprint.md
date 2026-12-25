# Architecture blueprint

The pieces a screen needs, with the App Settings files as the working example. Replace `Settings` with the
resource name.

## Request flow

```
Sidebar button (data-tab) → tabs.js loads <template id="tpl-…"> → module init(place)
  → OperationsAPI (fetch, JSON, CSRF) → route in routes/web/operations/<area>.php
    → Action → FormRequest (authorize + rules) → Command → Handler (transaction) → Service → Repository → Model
  ← JsonResource in business terms ← standard JSON success / error
```

## Backend files

```csv
Piece,App Settings example,Rule
Routes,`routes/web/operations/settings.php`,"One file per area, required from `routes/web/operations/index.php`, which already applies `web, auth, freeze.user, role.admin`. Only the routes the screen needs: no create or delete when the data is predefined."
Gate,`settings.manage` in `ApplicationServiceProvider`,"One gate per area; checks role and active account. Used by the requests, the actions and the Blade `@can`."
Action,`app/Http/Actions/Web/Admin/Operations/Settings/*Action.php`,"Single `__invoke`. Builds the Command from the request, calls one Handler, catches `\Throwable`, logs with context, returns the standard JSON. Domain exceptions map to clear codes (422, 409)."
FormRequest,"`ListAppSettingsRequest`, `UpdateAppSettingRequest`","`authorize()` uses the gate. Rules follow the kind of record. `toCommand()` returns the Command."
Command,"`app/Commands/Admin/Operations/*Command.php`",Readonly input carrier; holds actor id and IP for the history.
Handler,"`ListAppSettingsHandler`, `UpdateAppSettingHandler`","Business logic. Multi-step writes in one transaction with a row lock. Side effects (log, file removal) after commit; their failure never fails the save."
Domain services,"`SettingCatalog`, `SettingRules`, `SettingValueCodec`, `SettingFields`, `SettingSearch`",Small services with one job each. A single definition source (`config/app_settings.php`) feeds all of them.
Repository,"`AppSettingEloquentRepository`, `AppSettingAuditEloquentRepository`","Persistence only, including `findForUpdateOrFail` for locking."
API resource,`app/Http/Resources/Admin/Operations/AppSettingResource.php`,"Returns the record in business terms and in the panel's language: name, help text, group, editable value, preview data, limits, hints, warnings, versions."
Exception,`AppSettingUpdateException`,"Named cases (`CONFLICT`, `READ_ONLY`) with a stable code the browser can react to."
History,"`app_setting_audits`, `AppSettingAudit`",Append-only table written in the same transaction as the change.
```

## Browser files

```csv
Piece,App Settings example,Rule
Sidebar entry,`resources/views/admin/operations/partials/sidebar.blade.php`,"A `<button data-tab=""…"">` wrapped in `@can`."
Template,"`partials/tab-settings.blade.php`, included in `index.blade.php` inside `<template id=""tpl-settings"">`","Static frame only: title, help line, search box, empty containers, a `role=""status""` region. Wrapped in `@can` so unauthorised staff never receive it."
Tab router,`public/js/operations/modules/tabs.js`,"Add the screen and its init to `SCREENS`. The init gets its `place`: what is open and how it was left is in the address ([design system](13-design-system.md#every-place-has-an-address))."
Module,`public/js/operations/modules/settings.js`,"Vanilla ES module: `init…Tab()` plus helpers. Renders what the server returns. Ignores stale responses with a request counter. Escapes every value it inserts."
API client,`public/js/operations/api.js` (`getSettings`, `getSetting`, `getSettingHistory`, `updateSetting`, `updateSettingImage`),"One method per route. Errors carry `status`, `code` and `errors` so the module can place messages on fields."
Shared UI,"`public/js/operations/modules/shared/`, `resources/css/operations/`, `resources/views/components/operations/`",Everything a screen shows comes from here: [design system](13-design-system.md). No CSS for one screen.
Texts,`resources/lang/{en,ar}/dashboard.php` → `operations_ui.<area>`,"Every visible word in both languages, read in JS through `window.__()`. Server-made texts (names, units, warnings) come in the resource."
```

## Response shapes

- **List:** `{ data: [records], meta: { groups, group, total, missing } }`. The meta lets the page draw filters and notices
  without its own logic.
- **Record:** id, versions, business name, help text, group, `editable`, `kind`, editable `value`, preview data
  (`image_url`, `display`), limits (`min`, `max`, `max_length`, `max_megabytes`), texts (`used_in`, `unit`, `hint`,
  `warning`, `on_text`, `off_text`), flags (`in_use`, `optional`, `needs_confirmation`), `invalid_value`.
- **Errors:** 422 with `errors.{field}`; 409 with `code`, `errors.fields` and `errors.current`; 401, 403, 419 handled as
  "sign in again", "not allowed" and "page too old".

## Single source of definition

For data that is predefined (settings, options, fixed types) keep one config or enum as the only definition, read by:
the seeder, validation, the panel resource, the public API allowlist and typed readers. Migrations are the exception:
they keep their own copy, because a migration must not change once shipped.

## When the resource is a normal table (create and delete allowed)

App Settings has no create or delete. For resources that do (instructors, packages, testimonials…), add:

- `POST` and `DELETE` routes with their own Request, Command and Handler.
- A delete that checks what depends on the record first and explains in plain words why it cannot be deleted.
- Soft delete or archive where history matters (finance, bookings), never a hard delete of referenced rows.
- Paging on the server (`page`, `per_page`) with the totals in `meta`.
