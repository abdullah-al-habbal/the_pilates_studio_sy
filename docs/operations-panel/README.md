# Operation Panel

The Operation Panel (`/admin/operations`) is where staff do their daily admin work, in their own language, without
technical words. The scheduler, once a panel of its own, is its [Schedule](scheduler-parity.md) screen. Sign-in, account and alerts:
[sign-in](../features/sign-in.md).

App Settings (commit `04a13b0`, December 2026) is the worked example. These files turn it into a method for new screens.

## Read in this order

1. [Why and goals](01-why-and-goals.md): what makes an admin tool hard for non-technical staff, the target and the principles.
2. [Case study: App Settings](02-case-study-app-settings.md): what was done from the first audit to the dev deployment.
3. [Architecture blueprint](03-architecture-blueprint.md): the files and layers a screen needs, backend and browser.
4. [UX guidelines](04-ux-guidelines.md): how a screen stays simple, safe and accessible, in Arabic and English.
5. [Data safety and compatibility](05-data-safety.md): migrations, stored formats, the mobile API, history and conflicts.
6. [Testing and release](06-testing-and-release.md): which tests, the migration rehearsal, commit, push to `dev` and QA.
7. [Playbook](07-playbook.md): the step-by-step process for the next screen, with a gate at the end of each phase.
8. [Screens](08-screens.md): every screen of the panel and its address.
9. [Checklists](09-checklists.md): audit, review and release checklists to copy into each task.
10. [Design decisions](10-design-decisions.md): choices made while building the screens, for review.
11. [Panel audit](11-panel-audit.md): findings of 2026-12-25 and their corrections.
12. [Interface audit](12-ui-audit.md): every screen and dialog, server-side lists, open items.
13. [Design system](13-design-system.md): the shared parts every page is made of. Read it before drawing anything.

## The method in short

- **Audit first, change nothing:** list every field, every reader (website, mobile API, bookings, finance) and every UX problem.
- **Plan, then build in layers:** `Action → Request/Command → Handler → Service → Repository`, a Blade template, one ES module.
- **Business language:** names, help texts, groups and errors written for staff. Technical keys are shown only under "Technical information".
- **The server owns the data:** search, filters, validation, names and limits all come from the server. The browser only renders.
- **Never lose work or data:** unsaved-changes guard, field-level conflict detection, append-only history, no value rewritten by a migration.
- **One editor only:** each kind of data is edited in one place.
- **Prove it:** PHP tests, browser tests in real Chrome, a migration rehearsal on a copy of the structure, then QA on `dev`.
- **Critical review after building:** a separate review pass, then fixes, before the commit.

## Related

- Feature reference: [app settings](../features/app-settings.md)
- Rules: [layer model](../rules/layer-model.md), [deployment](../rules/deployment.md), [testing](../rules/testing.md),
  [tables are CSV](../rules/tables-csv.md)
