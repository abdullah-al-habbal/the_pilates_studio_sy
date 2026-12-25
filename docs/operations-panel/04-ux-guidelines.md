# UX guidelines

What made the Settings screen easy for non-technical staff. Apply all of it to every screen.

## 1. Words

- **Name things as staff know them:** "Price of a single class", not `walk_in_price`; "Waiting list reply time", not
  `waitlist_response_minutes`.
- **Say what it does and where:** every record shows "What it does" and "Where it is used" (for example "Bottom of every
  page of the website").
- **Units and limits before typing:** "minutes", the currency code, "Whole number from 5 to 1440", "up to 5 MB".
- **Errors in plain words, next to the field:** "Enter the full link, starting with https://", never a rule name.
- **Warn about real effects:** a short warning for settings with a big or surprising effect (price changes, app links), and
  a "Not in use" badge when saving has no visible effect today.
- **Hide the technical part, do not delete it:** keys and identifiers sit in a folded "Technical information" section for
  support.
- **Both languages for everything,** written by a person, not machine-translated word for word. Arabic uses Arabic day names
  and right-to-left layout.

## 2. Finding things

- **Groups** that match how staff think (Studio information, Brand colors, Bookings and waiting list), not database tables.
- **One search box** that searches names, help texts and group names in both languages, whatever the panel language.
  Normalise Arabic (diacritics, أ/ا, ة/ه, ى/ي) and case on the server.
- **Server-side only:** search, filters, sort and paging are query parameters handled by the server. The browser waits
  300 ms after typing, does not search while an input method is composing a word, and keeps only the newest answer.
- **No flicker:** previous rows stay, dimmed with `aria-busy`, until the answer arrives.
- **Say the result count** to screen readers through a `role="status"` region.
- **Empty, loading and error states** with a clear next step ("Try again" button, "Sign in (opens in a new tab)").

## 3. Viewing and editing

- **List shows a preview** of each value: color swatch, image thumbnail, On/Off with its meaning, number with unit.
- **One native `<dialog>`** for details and editing. A press outside closes it only when nothing would be lost.
- **The right control for each kind of value:**

```csv
Kind of value,Control
Text in two languages,"Two boxes, English and Arabic, with a character counter and limit"
Long text,Text area with the limit shown
Number,Number box with unit and allowed range; Arabic digits accepted and converted
On/off,"Switch, with a sentence that says what On and Off mean for this setting"
Color,Color picker plus the #RRGGBB code; editing either updates the other
Image,"Upload button, preview of the new image before saving, accepted types and real size limit"
Email / phone / link,"Box with the matching input type, an example and format checks"
Opening hours,"Text area with the expected form shown (Sun–Thu: 8AM–8PM, Fri: Closed), English or Arabic"
Risky value,Extra confirmation tick box before saving
```

- **Send only what changed.** "Save" with nothing changed just closes and says "Nothing changed."
- **Stored values that are not valid** are shown as a problem with the bad text, and the admin chooses a new value. They
  are never replaced silently.

## 4. Never losing work

- **Unsaved changes:** closing, Esc, Back, a changed address or leaving the tab asks first; reload and closing the browser
  use `beforeunload`. The "You have unsaved changes" message has reserved space so buttons do not move under the pointer.
- **Errors keep the typed text.** A 422 places each message on its field and moves focus to the first error.
- **Conflicts:** when another admin changed the same field meanwhile, nothing is saved; the dialog lists those fields with
  their new text and offers "Load their version". Other fields keep what this admin typed.
- **Signed out or page expired (401, 419):** say so and offer sign-in in a new tab; what was typed stays.
- **No permission (403):** say the account is no longer allowed.
- **While saving:** the button says "Saving…", is disabled, and the dialog cannot be closed until the result is shown.

## 5. Accessibility

- Every control has a visible label; hints and errors are linked with `aria-describedby`; invalid fields get `aria-invalid`.
- Focus returns to the row button that opened the dialog, even after the list was redrawn.
- Results and status messages are announced through `role="status"` and `role="alert"`.
- Keyboard only must work: Tab order, Esc, Enter to save.
- Text size at least `text-base` in inputs (avoids zoom on phones) and buttons large enough to tap.
- Light and dark themes both checked.

## 6. Consistency with the rest of the panel

- Build it from the [design system](13-design-system.md) only.
- Keep the address in step with the screen (`#settings`), so Back, Forward and reload behave as staff expect.
- Check that other tabs still behave after switching to and from the new tab.
