# Testimonials (Operations → Testimonials)

What clients say about the studio, shown on the website home page. Managed in the Operation Panel by active admins
(`testimonials.manage`). There is no Filament resource.

## What staff can do

- Search (name, role and text, English and Arabic), show all, on the website, or hidden, and sort by website order,
  newest or oldest. 20 per page. Each card shows when it was added and changed.
- Add and edit. Name (100) and text (500) are required in both languages; role (100) and photo are optional.
- Move up and down (only in website order with no search or filter), show or hide, delete one or several
  (permanent, removes the photo files).

## Rules

- A new testimonial goes last. A move renumbers `sort_order` 1, 2, 3…
- Editing sends the version the admin opened; a change by someone else meanwhile gives 409 `TESTIMONIAL_CONFLICT`.
  Moving does not count as a change.
- Without a photo the website shows the first letter of the name.
- No change history is kept; saves and deletes are written to the log. No database migration.

## Code

```csv
Piece,Where
Routes,`routes/web/operations/testimonials.php`
Actions,`app/Http/Actions/Web/Admin/Operations/Testimonials/`
Handlers,`app/Handlers/Admin/Operations/*Testimonial*`
Screen,"`partials/tab-testimonials.blade.php`, `public/js/operations/modules/testimonials.js`"
Tests,"`tests/Feature/OperationsTestimonialsTest.php`, `tests/Browser/testimonials.mjs`"
```
