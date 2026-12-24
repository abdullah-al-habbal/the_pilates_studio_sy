# Testimonials (Operations → Testimonials)

What clients say about the studio, shown on the website home page. Managed in the Operation Panel by active admins
(`testimonials.manage`). Filament (`/admin/testimonials`) is view-only and links to the panel.

## What staff can do

- Search (name, role and text, English and Arabic) and show all, on the website, or hidden. 20 per page.
- Add and edit. Name (100) and text (500) are required in both languages; role (100) and photo are optional.
- Move up and down (only with no search or filter), show or hide, delete (permanent, removes the photo file).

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
