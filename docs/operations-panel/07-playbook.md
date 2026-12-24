# Playbook: migrating one Filament resource

One resource per migration, one commit per resource. Each phase ends with a gate: do not go on until it is met.
Copy the checklists from [09-checklists.md](09-checklists.md) into the task.

## Phase 0: Choose and frame

- Pick the next resource from [08-resource-inventory.md](08-resource-inventory.md).
- Write down the scope: which screens, which actions (list, view, create, edit, delete, special actions), what is out of
  scope (other panels, other modules).
- **Gate:** scope agreed with the product owner.

## Phase 1: Audit (no changes)

1. **Fields:** every column, its type, nullability, translation, stored format, and real values seen in the data.
2. **Readers:** every place that reads or writes the model (see [05-data-safety.md](05-data-safety.md)): website, mobile
   API, scheduler, finance, jobs, Filament.
3. **Rules:** validation today, business rules, states and allowed transitions, money and currency rules.
4. **Filament UX problems:** technical words, wrong controls, missing safety, hard-to-find actions.
5. **Panel overlap:** what the Operation Panel already does for this data, and what is missing.
6. **Risks:** data loss, broken API contracts, finance impact, permissions.
- **Gate:** audit report reviewed; open questions listed (for example "is this field used by the mobile app?").

## Phase 2: Plan

- Screen design in words: groups or filters, list columns and previews, the details view, the edit form with one control
  per field, confirmations, empty and error states, Arabic and English texts.
- Backend: routes, gate, actions, requests, commands, handlers, services, repository methods, resource shape, history
  table if needed.
- Data: migrations (add or fill only), single definition source if the data is predefined.
- Filament: a function by function list (columns, filters, sorting, bulk actions, delete and restore, relation managers) with
  where each one lives in the panel. The resource is deleted in the same commit.
- Tests: feature, unit, browser scenarios.
- **Gate:** plan approved.

## Phase 3: Build

Order that worked for App Settings:

1. Definition source and domain services (rules, codec, search) with unit tests.
2. Migrations, model changes, repository.
3. Requests, commands, handlers, actions, resource, routes, gate, with feature tests.
4. Blade template, sidebar entry, `tabs.js` wiring, `api.js` methods, the ES module, translations in both languages.
5. Readers hardened where the audit found problems (typed reads, defaults, escaping), with tests.
6. Filament resource deleted, with its translation keys, tests and doc mentions. Links to its routes point at the panel.
7. Docs: feature page, `docs/index.md`, `docs/STATE.md`, known gaps.
- Rules while building: server-side search and filters, layer model, `declare(strict_types=1)`, transactions for
  multi-step writes, no change to unrelated modules.
- **Gate:** all tests written and passing locally; the screen checked in a real browser in both languages.

## Phase 4: Critical review

- A separate pass that only reviews, against the [review checklist](09-checklists.md#review): correctness, data safety,
  API contracts, security, UX, accessibility, tests, docs.
- Findings ranked by severity; nothing is hidden.
- **Gate:** findings listed and accepted for fixing.

## Phase 5: Remediation

- Fix every accepted finding, add a test for each bug fixed, rerun everything.
- **Gate:** all findings closed or explicitly left open with a reason in `docs/ops/known-gaps.md`.

## Phase 6: Commit

- Run the full pre-commit list from [06-testing-and-release.md](06-testing-and-release.md).
- One commit on `dev`, no push yet unless asked.
- **Gate:** commit hash, files, test results reported.

## Phase 7: Push, dev deploy, QA

- Push normally to `dev` when asked; watch the CI deploy; confirm migrations and the health check.
- Send the QA brief. Fix what QA reports in follow-up commits.
- **Gate:** QA sign-off.

## Phase 8: Production and clean-up

- Release to production only with explicit approval, following `docs/rules/release-sync.md`.

## Size and timing

App Settings, a small table with 41 fixed rows, needed 76 files including tests and docs. Resources with create and delete,
images, relations or money will be larger. Split a large resource into stages (for example view and search first, then
editing), each one shippable, rather than one huge change.
