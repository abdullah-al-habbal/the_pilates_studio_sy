# Panel audit

Started 2026-12-25. Compared against commit `e031225`.

## Baseline

- Branch `dev`, clean tree, head `1a3c047`. `composer run test`: 841 passed (4997 assertions).
- **The panel was already pushed and deployed to the dev server before this audit**: `origin/dev` is at `1a3c047` and
  GitHub Actions run `51672503624` succeeded. `main` and `production` are at `2514ad7`, without these screens.

## Findings (initial comparison)

```csv
Id,Severity,Area,Original behaviour,Current behaviour,Correction
C1,High,Class sessions and images,"Add, edit, delete sessions; upload, set main, delete class images","The only code that does this (`showClass`) is never called: no way to reach it",Put both on the class page
C2,Medium,Session form,All three statuses offered,"Only scheduled and cancelled, untranslated; saving a completed session silently reschedules it",Offer every status from the server
C3,Medium,Session create/edit,Raw database error on a slot a deleted session holds,Same (500),Refuse with a readable message
C4,Decision,Booked sessions,Status and capacity of a booked session editable,"Every change refused (rule in `ClassSessionManagementService`, older than these screens); capacity still editable in the Scheduler",Owner decision
C5,Low,Class page,Translated,English headings and raw status values; dead edit link on deleted classes,Translate and hide
R1,Medium,Reports custom range,Missing end: nothing fails; date inputs limit each other,End date alone gives an error box,Fix validation and limit inputs
R2,Medium,Reports top items,"""Sold"" counts every order ever, deleted ones too (bug)",Same,Count the orders behind the period's revenue
S1,High,Toasts,Messages escaped,"`innerHTML` of server messages that can carry class titles (stored XSS)",Write text only
S2,Low,Store order delete,n/a,Refund check runs before the row lock,Check again inside the lock
```
