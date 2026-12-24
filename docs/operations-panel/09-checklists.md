# Checklists

Copy these into the task for each migration and tick them as you go.

## Audit

- [ ] Scope written: screens, actions, out-of-scope modules.
- [ ] Every field: type, nullable, translated, stored format, real values.
- [ ] Every reader and writer found (website, mobile API, scheduler, finance, jobs, Filament).
- [ ] Current validation and business rules listed.
- [ ] Filament UX problems listed in staff terms.
- [ ] What the Operation Panel already covers, and the gaps.
- [ ] Risks and open questions listed. No code changed.

## Build

- [ ] Routes in `routes/web/operations/<area>.php`, only the ones needed.
- [ ] Gate checks role and active account; used in requests, actions and `@can`.
- [ ] Action → Request → Command → Handler → Service → Repository; `declare(strict_types=1)` everywhere.
- [ ] Multi-step writes in one transaction; side effects after commit.
- [ ] Resource returns business names, help texts, previews, limits and warnings in the panel language.
- [ ] Search, filters, sort and paging on the server.
- [ ] One control per kind of value; limits shown before typing.
- [ ] Texts in English and Arabic; Arabic layout checked.
- [ ] Unsaved-changes guard: close, Esc, Back, tab change, reload.
- [ ] Errors placed on fields; typed text kept; 401, 403, 409, 413, 419 handled.
- [ ] Conflict detection where two admins can edit the same record.
- [ ] History of changes where staff need to know who changed what.
- [ ] Every Filament function available in the panel, then the resource, its translations, tests and doc mentions deleted.
- [ ] Docs: feature page, `docs/index.md`, `docs/STATE.md`, known gaps.

## Review

- [ ] **Correctness:** every action does what the plan says; edge cases (empty, too long, wrong type, missing row).
- [ ] **Data safety:** no stored value rewritten; unknown rows kept; migration reversible; files cleaned on failure.
- [ ] **Contracts:** website and mobile API read the same formats; public fields unchanged.
- [ ] **Security:** gate on every route; output escaped in Blade and JS; uploads checked by content; no secrets in code.
- [ ] **UX:** no technical words outside "Technical information"; clear empty, loading and error states.
- [ ] **Accessibility:** labels, `aria-describedby`, `aria-invalid`, focus return, live regions, keyboard only.
- [ ] **Server-side:** no list filtered or searched in the browser.
- [ ] **Other tabs:** switching tabs, Back and Forward still work everywhere.
- [ ] **Tests:** each rule and each bug has a test; browser scenarios cover the main paths.

## Release

- [ ] `./vendor/bin/pint` passed.
- [ ] `node --check` on changed JS passed.
- [ ] `composer run test` passed (count recorded).
- [ ] `tests/Browser/run.sh` passed (count recorded).
- [ ] Migration rehearsal: upgrade, unknown rows kept, rollback, re-migrate, fresh install; temporary databases dropped.
- [ ] Diff reviewed; no `.env`, `public/storage`, temporary files or secrets.
- [ ] One commit on `dev`; no `[fresh-migrate]`.
- [ ] Pushed normally when asked; remote has no unexpected commits; never forced.
- [ ] CI deploy succeeded; migrations ran; health check passed.
- [ ] QA brief sent; known issues listed.
- [ ] Production only with explicit approval.
