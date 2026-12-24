# Operation Panel migration

How we move admin work from Filament (`/admin`) to the Operation Panel (`/admin/operations`), one resource at a time.
The goal is one place where staff do their daily work, in their own language, without technical words.

App Settings was the first resource moved (commit `04a13b0`, December 2026). These files describe what we did and turn it
into a method for the next ones.

## Read in this order

1. [Why and goals](01-why-and-goals.md): the problem with Filament for non-technical staff, the target and the principles.
2. [Case study: App Settings](02-case-study-app-settings.md): what was done from the first audit to the dev deployment.
3. [Architecture blueprint](03-architecture-blueprint.md): the files and layers a migrated screen needs, backend and browser.
4. [UX guidelines](04-ux-guidelines.md): how a screen stays simple, safe and accessible, in Arabic and English.
5. [Data safety and compatibility](05-data-safety.md): migrations, stored formats, the mobile API, history and conflicts.
6. [Testing and release](06-testing-and-release.md): which tests, the migration rehearsal, commit, push to `dev` and QA.
7. [Playbook](07-playbook.md): the step-by-step process for the next resource, with a gate at the end of each phase.
8. [Resource inventory](08-resource-inventory.md): every Filament resource, what the panel already covers, and a suggested order.
9. [Checklists](09-checklists.md): audit, review and release checklists to copy into each migration.

## The method in short

- **Audit first, change nothing:** list every field, every reader (website, mobile API, bookings, finance) and every UX problem.
- **Plan, then build in layers:** `Action → Request/Command → Handler → Service → Repository`, a Blade template, one ES module.
- **Business language:** names, help texts, groups and errors written for staff. Technical keys are shown only under "Technical information".
- **The server owns the data:** search, filters, validation, names and limits all come from the server. The browser only renders.
- **Never lose work or data:** unsaved-changes guard, field-level conflict detection, append-only history, no value rewritten by a migration.
- **One editor only:** once the panel does everything the Filament resource did, the resource is deleted with its code, translations, tests and doc mentions.
- **Prove it:** PHP tests, browser tests in real Chrome, a migration rehearsal on a copy of the structure, then QA on `dev`.
- **Critical review after building:** a separate review pass, then fixes, before the commit.

## Related

- Feature reference: [app settings](../features/app-settings.md)
- Rules: [layer model](../rules/layer-model.md), [deployment](../rules/deployment.md), [testing](../rules/testing.md),
  [tables are CSV](../rules/tables-csv.md)
