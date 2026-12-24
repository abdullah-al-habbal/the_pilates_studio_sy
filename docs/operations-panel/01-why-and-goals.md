# Why and goals

## The problem

Generic admin tools are made for developers. The staff who run the studio find these things hard:

- **Technical words on screen:** keys such as `waitlist_response_minutes`, column types (`json`, `boolean`), raw JSON values
  like `{"en":"…","ar":"…"}`.
- **Generic forms:** every value is a text box, whatever it holds (a color, a number of minutes, a switch, an image).
  Nothing stops a wrong format, and the website or the mobile app can break silently.
- **Hard to find things:** long tables, many menu entries, filters that need knowledge of the data model.
- **No safety net:** no warning before leaving a form, no protection when two admins edit the same thing, no history of
  who changed what.
- **Two places to work:** daily work (clients, store, finance, classes) in one tool and configuration in another.

## The target

The Operation Panel (`/admin/operations`) is the single, simple hub for daily admin work:

- One sidebar, one look, one way of searching, editing and saving.
- Every screen speaks business language in Arabic and English, right to left when Arabic.

## Principles

```csv
Principle,What it means in practice
Business language,"Names, help texts, group names and errors are written for staff. The technical key is kept only under ""Technical information"" for support."
One editor per thing,"Each kind of data has one editor, so no second one can overwrite changes."
Server-side data work,"Search, filters, sorting, paging and validation run on the server. The browser never filters a list it was given."
The right control for each value,"A switch for on/off, a color picker for colors, a number with its unit and range, an image upload with preview, two side-by-side boxes for Arabic and English."
Never lose work,"Unsaved-changes warning (close, Esc, Back, reload, leaving the tab); what was typed stays after an error."
Never lose data,"Migrations add, never rewrite admin values; unknown rows are kept and shown read-only; every change is recorded."
Safe together,"Two admins editing at once: only a real conflict on the same field stops a save, and it is explained."
Same contracts,"The website, bookings and the mobile API keep reading the same stored formats."
Accessible,"Keyboard use, focus return, screen-reader announcements, labels and error links, large enough targets."
Proven before release,"Automated PHP and browser tests, a migration rehearsal, then QA on the dev server."
```

## Out of scope when building a screen

- Changing business rules on the way. A rule found to be wrong is reported and fixed separately, with approval.
- Touching other panels (for example the Scheduler Panel) or other modules (product search, finance search) unless asked.
