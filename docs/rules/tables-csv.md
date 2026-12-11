# Tables are CSV

Every table is written as CSV in a fenced ```` ```csv ```` block, never as a Markdown
pipe table (`| a | b |`). This applies to:

- every Markdown file in the repo (`CLAUDE.md`, `AGENTS.md`, `docs/**`, READMEs), new or edited;
- reports, summaries and any other reply an agent gives in conversation.

Rules:

- First row is the header.
- Quote a cell with `"` when it contains a comma, a quote or a line break; double inner quotes (`""`).
- Keep inline code backticks inside cells as they are.
- Prose and bullet lists stay Markdown; only tables change.

Example:

```csv
Check,Result
composer run test,"480 passed, 1806 assertions"
./vendor/bin/pint --test,passed
```
