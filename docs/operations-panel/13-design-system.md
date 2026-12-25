# Design system

The Operation Panel has one of everything. A new page is built from the parts below, without new CSS. If a part does not
fit, change the part, so that every page gets it. `tests/Unit/OperationsDesignSystemTest.php` fails when a page brings its
own colour, corner, shadow, table, dialog, date format or inline handler.

## Where things are

```csv
What,Where
"Colours, corners, shadows, control height",`resources/css/operations/tokens.css`. The only file with colour values; dark mode is set here and nowhere else
"Buttons, links, fields, checks, switch",`controls.css`
"Cards, titles, badges, notices, tiles, empty, skeleton",`surfaces.css`
"Dialogs, form actions, toasts, menus",`overlays.css`
"Tables, pages, search and filter bar",`tables.css`
"Page frame, menu",`shell.css`
Calendar,`pickers.css`
Blade parts,`resources/views/components/operations/`
Browser parts,`public/js/operations/modules/shared/`
Words,"`operations_ui.records.*` (`resources/lang/{en,ar}/records/common.php`): Save, Cancel, Close, Edit, Delete, Try again…"
```

## One winner for each thing

```csv
Need,Use,Not
Main action of a page or form,`.btn .btn-primary`,A colour of its own
Other action,`.btn`; in a tight row `.btn-sm`; only an icon `.btn-icon` with an `aria-label`,
Quiet action beside others,`.btn .btn-quiet`,
Something that cannot be undone,"`.btn .btn-danger`; in the question itself, `.btn-solid` too",
"Pressed, current, chosen, working","`aria-pressed`, `aria-current`, a checked input inside, `aria-busy`: the look follows",A class for the state
Status,"`badge(text, tone)`, tone: success, danger, warning, info, muted",Colours per page
A message in the page,"`notice(text, tone)`, `empty()`, `loading()`, `showFailed()`",
Text colours,"`text-ink`, `text-muted`, `text-accent-ink`, `text-success`, `text-warning`, `text-danger`","`text-slate-500`, `dark:`"
Surfaces,"`.card`, `.well` inside a card, `border-line`",
Page title,`<x-operations.page-header>`: the same words as in the menu,
Figures,`<x-operations.tiles>` or `tiles()`,
Names and values,`facts()`,
How much is taken,"`meter(percent, text)`: a bar, and the words that say the same",
"Parts of one place, one at a time","`tablistHtml()` and `wireTablist()` (`shared/tablist.js`): arrow keys, and the open one in the address",Buttons that look pressed
Days with something on them,`markDays()` of `pickers.js`; every day can still be chosen,
Money,"`money()` and `MoneyText`: 1,234.00 USD (the currency's `decimal_places` and code)",`number_format` and a symbol
"Date, time","`dateText()`, `dateTimeText()`, `timeText()` and `StudioTime`: 25 Dec 2026, 9:05 AM. Latin digits in both languages",`toLocaleString`
```

## A list

Server: a request that extends `ListPageRequest` (page, per_page, search, sort, filters), a query that ends its order with
the id, `DatabaseSearch` for the search, and `{ data, meta: { pagination } }` as the answer.

```blade
<x-operations.page-header :title="$t('title')" :description="$t('description')" />
<div class="toolbar">
    <x-operations.search id="things-search" />
    <x-operations.filter list="things" name="status" :label="$common('status')" :options="$statuses" />
</div>
<x-operations.list name="things" :title="$t('title')" :columns="[$t('name'), $t('status')]" />
```

```js
const list = new List("things", {
    place, columns: 3,                          // its address keeps search, filters, sort and page
    defaults: { sort: "newest" },               // what goes without saying stays out of the address
    source: OperationsAPI.getThings,
    item: (thing) => tableRow(COLUMNS, [esc(thing.name), badge(thing.status), `<button type="button" data-do="open" data-id="${thing.id}" class="btn">…</button>`]),
});
onPress(list.root, { open: ({ dataset }) => place.go(dataset.id) });
list.load();
place.opens({ id: (at, id) => openThing(at, id, () => list.load()) });
```

`fixed: ["date"]` names what is always chosen, like the day of the Schedule: it is not counted as a filter and "Reset" keeps
it. When the server chose it (`meta.chosen`), the address says it from then on.

`List` does the rest: waiting while someone types, dropping late answers, paging, page size, Back and refresh, selecting
several, the empty, loading and failed states, and keeping the keyboard where it was.

## Every place has an address

Refresh, Back, Forward and a copied link show the same place, down to the dialog on top and its step
(`shared/place.js`): `#clients/filter=best_seller&page=2/12/refund-order:5`. A segment is a place (`12` is the record,
`kind` or `kind:ID` a dialog); one with `=` says how the place before it was left.

- **A button that opens something calls `place.go("refund")`**, never the function that draws it. `place.opens({ refund: (at) => … })`
  says what can be opened from here, once that is known. The function gets its own place and gives it to the dialog.
- **A step, a tab or a day** is a param: `place.set({ step: "review" }, { push: true })`, and `place.onParams` for Back.
- **An address only opens.** It never saves, pays or deletes: that is always a press on a button.
- **Only positions and ids** are in it, and the search of a list. Names, phones, amounts and notes never are.
- **Something that is gone or not allowed:** `place.fail()`, a calm word, and the page behind works. `place.load(request)`
  does it for a 403, 404 or 410, so the server has to answer 404, not 500, for a record that is not there.
- **What is typed** is kept in this tab by `modal.watch(form)` (`shared/draft.js`), until it is saved, discarded or
  someone signs out. `draft.part(name, read)` keeps what is not a named control. Passwords and files are never kept.
  Without a draft (a copied link) a wizard opens the last step that can be shown, and says so.

`tests/Browser/links.mjs` proves it for every dialog and step: refresh, new tab, Back and Forward, both languages, desktop
and phone. A new dialog gets a line there.

## A dialog and a form

```js
const form = modal.show(t("edit_title"), `<form novalidate class="space-y-5">
    ${formAlert()}
    ${fieldHtml({ prefix: "thing", name: "price", type: "number", label: t("price"), value: thing.price, required: true })}
    ${formActions()}</form>`, { place }).querySelector("form");
modal.watch(form);                              // kept through a refresh, and never lost without asking
form.addEventListener("submit", (event) => {
    event.preventDefault();
    if (!requireFilled(form)) return;
    modal.submit(form, async () => {            // once, however often it is pressed; errors go beside their fields
        await OperationsAPI.saveThing(thing.id, Object.fromEntries(new FormData(form)));
        modal.close();
        toast(common("saved_message"), "success");
    });
});
```

- **Question before something happens:** `await confirm({ place, title, text, action, run })`. `run` works while the question is
  open, so a refusal is read where it was asked.
- **Another content in the same dialog:** `modal.show()` again, with `back: { label, run }`.
- **A dialog above it** (currency rates): its own `new Dialog(id)`. Esc closes only the one on top.
- **Too many choices for a dropdown:** `lookupHtml()` and `wireLookup()`, searched by the server.
- **Dates:** `type: "date"`, `"time"` or `"datetime"`. **Two languages:** `bilingualHtml()`. **Payment:** `mountPayment()`.

## Much data: a little at a time

1. **At once:** what the record is and what staff decide on: its main facts, figures, the current package.
2. **Folded, under its title with how many there are:** what belongs to it and what is seldom asked for. Newest five first.
   Empty lists share one line ("Nothing yet: Refunds, Waiting list").
3. **See all 24:** the list screen, already filtered for this client or package, with its search and pages.

```csv
Need,Use
A fold in script-made markup,"`fold(key, title, html, { count, isOpen, isCard })`, several in `folds([...])` (`shared/fold.js`)"
A fold in Blade,"`<x-operations.fold key title :count>`; figures inside it: `<x-operations.tiles inside>`"
The way to all of them,"`seeAll(url, count)`"
A long table that is all there,"`table(caption, columns, rows, { first: 8 })`"
Details of a records screen,"`'folded' => true` on a section, `$this->related(title, columns, query, row, address)` for a list, `personFilter()` for its filter"
```

A fold stays as it was left until the browser tab is closed, also after a refresh, and is part of a copied link. `key` names it and is used once.
Never fold a warning, a required field or the reason something is not possible; `related()` never hides that there is more.

## Behaviour that is the same everywhere

- Every button in script-made markup has `data-do="name"`; `onPress(root, { name })` says what it does. No `onclick`.
- Every value goes through `esc()`; every name that may be in the other language is inside `<bdi>`.
- Sides are `start` and `end`, never left and right, so Arabic needs nothing of its own.
- Rows of a table become cards when the box is narrow, not when the window is.

## Proof

`tests/Browser/run.sh density` measures every page, details dialog and form with a client of many years, and fails when a
dialog is more than one and a half screens high before anything is unfolded.

`tests/Browser/run.sh design:en design:ar edges flows lists` opens every screen and dialog in both languages on a desktop
and a phone, light and dark, and fails on a button, field, link or table that is not a shared part.
