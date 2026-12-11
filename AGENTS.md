# AGENTS.md

Entry point for AI agents. Keep this file and `CLAUDE.md` under 50 lines; put
detail in `docs/` and link to it.

## Reading order

1. `docs/STATE.md`: what is true right now
2. `CLAUDE.md`: commands and the imported rules
3. `docs/map/repository.md`: where code lives
4. `docs/map/domain.md`: bookings, refunds, currency model
5. `docs/ops/known-gaps.md`: traps to avoid
6. `docs/ops/hostinger.md`: live infrastructure state and pending tasks

## Docs

```csv
Need,File
Standards,"`docs/rules/non-negotiables.md`, `docs/rules/layer-model.md`"
Images (`Storage::disk('public')->url()` only),`docs/rules/images-and-storage.md`
"Deploy, `[fresh-migrate]`",`docs/rules/deployment.md`
Commit and branch sync,`docs/rules/release-sync.md`
Tests,`docs/rules/testing.md`
"Tables (CSV, in docs and in replies)",`docs/rules/tables-csv.md`
Current project state (timestamped snapshot),`docs/STATE.md`
"Payment ledger, split payments, refunds, exchange rates",`docs/finance/payment-ledger.md`
"Commands, schedule",`docs/ops/commands.md`
"Hostinger status, cron, queue, email, open ops tasks",`docs/ops/hostinger.md`
```

## Graph

If `graphify-out/graph.json` exists, try `graphify query "<question>"` before
raw search, and run `graphify update .` after code changes. It does not exist
in the repo today.
