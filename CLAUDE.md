# PharmaFlow

Ward-to-pharmacy medication ordering and stock management. Plain PHP 8 + PostgreSQL, no framework,
deployed on the FEUP Apache server. Individual university MVP, due 15 Nov.

Read before any change: `SPEC.md` (what to build), `docs/ARCHITECTURE.md` (where code goes),
`docs/DECISIONS.md` (why). If the spec is unclear or silent, ASK — do not invent behaviour.

## Commands
- Run locally: `php -S localhost:8000 -t public`
- Reset dev DB: `psql -d pharmaflow -f db/schema.sql -f db/seed.sql`
- Reset test DB: `psql -d pharmaflow_test -f db/schema.sql -f db/seed.sql`
- Unit + integration tests: `composer test`
- End-to-end tests (server must be running on :8000): `npx playwright test`
- Lint one file: `php -l path/to/file.php`

## Architecture rules (layered — see docs/ARCHITECTURE.md)
- `public/` pages: read input, check role, call ONE service method, render a template. No SQL.
- `src/Service/`: business rules, validation, transactions. No HTML, no `$_POST`/`$_GET`.
- `src/Repository/`: SQL only, always PDO prepared statements with placeholders. Never concatenate input into SQL.
- `src/Model/`: enums (`OrderStatus`, `Role`, `StockStatus`, `MovementType`) and readonly entity classes.
  No database, no I/O. Small rules on the type itself are fine (`OrderStatus::canShip()`, `StockStatus::for($stock, $min)`).
  Repositories return Model objects, not arrays. Never write status or role strings outside their enum.
- `templates/`: HTML only. Print every dynamic value with `e()`. No queries.
- Keep PHP and JS files under 250 lines. `app.css` may be longer, but must stay organised in commented
  sections (`/* Base */`, `/* Layout */`, `/* Forms */`, `/* Badges */`, `/* Pharmacy queue (M2) */`, …);
  add new rules to the matching section or a new one. New table or column → update `db/schema.sql`, `db/seed.sql` and SPEC section 5 together.
- No new dependencies, frameworks or build tools without asking. Vanilla JS and one CSS file.

## Security checklist (every feature)
Role checked on the server · input validated on the server · output escaped with `e()` ·
CSRF token on every POST · secrets only in `config.local.php` · stock changes inside a transaction.

## Workflow
1. Work on ONE requirement ID at a time (e.g. M3). Explore → plan → wait for approval → implement.
2. Write or update the tests for that requirement first; they must fail, then pass.
3. Show the real test output before saying something works. Never claim "done" without it.
4. Update `docs/TRACEABILITY.md` (module + test) for the requirement.
5. Propose a commit message: `M3: confirm shipment updates stock and status`.
6. When the same mistake happens twice, add a line to `docs/LESSONS.md`.
7. Deferred items go into TRACEABILITY.md as a Planned row immediately.

## Style
- PHP: `declare(strict_types=1);`, namespace `PharmaFlow\`, PSR-12, typed params and returns.
- Target PHP 8.3 (FEUP server runs 8.3.6, verified 2026-11-18). Local PHP is 8.5: do NOT use
  features newer than 8.3 (no property hooks, asymmetric visibility, pipe operator, `array_find`).
- UI text in English, sentence case. Status labels: Submitted, In preparation, Partially sent, Sent, Closed – not fully supplied, Cancelled.
- Times in Europe/Lisbon, always with the day ("Today 15:00", NF8): print them with `time_tag()` (sentence form inside a sentence).
