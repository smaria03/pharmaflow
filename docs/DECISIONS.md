# Architecture Decision Records

Format: title, date, status, context, decision, consequences. Newest at the bottom.

## ADR-001 — Plain PHP 8 + PostgreSQL, hosted on the FEUP server
- **Date:** 2026-11-11 · **Status:** Accepted
- **Context:** The app must be online and reachable by other applications in later assignments. FEUP
  provides Apache + PHP + PostgreSQL for free, and the course teaches PHP with PDO.
- **Decision:** PHP 8 without a framework, PDO (`pgsql`), PostgreSQL, vanilla JavaScript, one CSS file.
- **Consequences:** No build step, simple deploy (copy files). We write our own small helpers for
  routing-by-file, CSRF and escaping. Very well represented in model training data.

## ADR-002 — Layered architecture
- **Date:** 2026-11-11 · **Status:** Accepted
- **Context:** Small app, one domain, one developer, 4 days. The lecture recommends layered for small apps.
- **Decision:** Pages (controllers) → Services → Repositories → database, plus templates for HTML.
- **Consequences:** Easy for the agent to follow. Risk: layers blur as the app grows, mitigated by the
  rules in CLAUDE.md and by keeping files under 250 lines.

## ADR-003 — One PHP file per page, no router
- **Date:** 2026-11-11 · **Status:** Accepted
- **Context:** The FEUP server runs Apache; URL rewriting may not be available.
- **Decision:** Each screen is a file under `public/` that handles its own GET and POST.
- **Consequences:** Works on any Apache. Some repetition (guard + bootstrap at the top of every page).

## ADR-004 — Stock as a ledger plus a cached balance
- **Date:** 2026-11-11 · **Status:** Accepted
- **Context:** We need an audit trail of every stock change AND a fast, lockable current level that can
  never go negative.
- **Decision:** Every change is a row in `stock_movements`. `medications.current_stock` caches the sum and is
  updated in the same transaction, with `SELECT … FOR UPDATE` and a `CHECK (current_stock >= 0)`.
- **Consequences:** Controlled redundancy. An integration test checks that the cached balance equals the ledger.

## ADR-005 — Shipments as their own tables
- **Date:** 2026-11-11 · **Status:** Accepted
- **Context:** An order can be sent in several parts (M4); the ward needs sent/pending per item and when.
- **Decision:** `shipments` + `shipment_items`; sent and pending are derived by the view `order_item_progress`.
- **Consequences:** No duplicated "qty_sent" column to keep in sync; full history of each partial shipment.

## ADR-006 — Polling for live updates
- **Date:** 2026-11-11 · **Status:** Accepted
- **Context:** M2/M5 require changes to appear within 5 s. WebSockets are not available on shared Apache hosting.
- **Decision:** Lists re-fetch their HTML fragment every 4 s; polling pauses when the tab is hidden.
- **Consequences:** Simple and robust. Slight extra load, irrelevant at hospital scale (8 wards).

## ADR-007 — Nothing is deleted
- **Date:** 2026-11-11 · **Status:** Accepted
- **Context:** Accountability: who ordered what, who sent what. Deleting a user or medication would break history.
- **Decision:** Users and medications are deactivated; orders are cancelled. Foreign keys use `ON DELETE RESTRICT`.
- **Consequences:** Lists filter on `is_active`. Data grows slowly; acceptable.

## ADR-008 — Testing tools
- **Date:** 2026-11-11 · **Status:** Accepted
- **Context:** Assignment requires automated tests for main logic and critical flows.
- **Decision:** PHPUnit for unit tests (no DB) and integration tests (against `pharmaflow_test`, reset before
  each test class). Playwright for 3–4 end-to-end flows, including a 360 px viewport run.
- **Consequences:** Composer and Node are dev-only; nothing from `vendor/` or `node_modules/` is deployed.

## ADR-009 — Model layer: enums and read-only entities
- **Date:** 2026-11-11 · **Status:** Accepted
- **Context:** With plain arrays, status and role strings (`'partially_sent'`, `'nurse'`) end up repeated
  across pages, services and templates, and typos fail silently. A full MVC framework with controller classes
  and a router is unnecessary for 12 screens (ADR-003).
- **Decision:** Add `src/Model/`. PHP backed enums for `OrderStatus`, `Role`, `StockStatus`, `MovementType`, holding
  the rules that belong to the value (allowed transitions, labels, stock status from quantity and minimum).
  Readonly entity classes for `User`, `Ward`, `Medication`, `Order`, `OrderItem`, `Shipment`, `OrderEvent`.
  Repositories map rows to these objects. Business logic that needs the database stays in services.
  Pages in `public/` remain the controllers.
- **Consequences:** Requires PHP ≥ 8.1 (check the FEUP server version; fall back to classes with constants if older).
  Slightly more code per entity; in return status rules are unit-testable in one place and the agent has
  one source of truth for every allowed value.
