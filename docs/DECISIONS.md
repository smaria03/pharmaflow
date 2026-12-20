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

## ADR-010 — Stale-form check for stock corrections
- **Date:** 2026-11-20 · **Status:** Accepted
- **Context:** A correction (M8) stores the difference between the counted quantity and the stock. If a
  shipment or delivery happens between opening the form and saving it, a difference computed against the
  stock at save time silently mixes a count made against the old level with the new level.
- **Decision:** Same principle as the order version check (SPEC section 6). The correction form carries
  the stock level it displayed as a hidden `shown_stock` field. `StockService::recordCorrection` locks the
  medication row `FOR UPDATE`; if `current_stock` differs from `shown_stock`, nothing is saved and the form
  is shown again with the new level and "Stock changed since you opened this form (now N). Please recount."
  The typed count is cleared, the reason is kept. Deliveries need no check: they add a quantity received.
- **Consequences:** On a busy medication an admin may have to recount. No extra column is needed: the stock
  value itself is the version. Covered by `Integration/StockServiceTest` (shipment between load and save →
  rejected, ledger unchanged) and `e2e/admin-catalog` (delivery in a second tab).

## ADR-011 — `closed` status for orders that can't be fully supplied
- **Date:** 2026-11-12 (SPEC interview; recorded 2026-11-21) · **Status:** Accepted
- **Context:** Some orders can never be completed: the medication is out of stock with no delivery in sight,
  or the doctor changes the treatment. Without a way to end them they stay in the queue with pending
  quantities. `cancelled` (C1) doesn't fit: it is the nurse's action before preparation and suggests that
  nothing was sent.
- **Decision:** A new final status `closed`. A pharmacist may close any open order (`submitted`,
  `in_preparation`, `partially_sent`), with or without earlier shipments, with a mandatory reason of
  5–200 characters. The reason is the note of the `closed` row in `order_events`, and the database enforces it
  (`order_events_closed_reason`). There is no stock change. Closing uses the version check (ADR-012).
  The status label is "Closed – not fully supplied", and unsent quantities show as "Not supplied" instead of "Pending".
- **Consequences:** The queue holds only orders that still need work, and the ward sees why an order ended.
  `OrderStatus` and both status CHECK constraints have one more value. Pending quantities stay unsupplied for good.
  The seed has one closed order (#1007, Surgery) for the demo.

## ADR-012 — Stale-form check for order actions, using `orders.updated_at` as the version
- **Date:** 2026-11-12 (SPEC interview; recorded 2026-11-21) · **Status:** Accepted
- **Context:** Two pharmacists can open the same order, and a nurse can cancel while a pharmacist starts it.
  Polling refreshes lists, but a form already on screen keeps its old values. A shipment confirmed against
  old pending quantities could send too much, or act on an order that is already finished.
- **Decision:** Every write to an order (status change or shipment) sets `orders.updated_at` to `now()`, and
  at least one microsecond later than before, so the version always changes. That timestamp, to the microsecond (`Order::version()`), is the order's version. Every action form (start
  preparing, confirm, close, cancel) carries it as a hidden `version` field. In one transaction the service
  locks the order row `FOR UPDATE` and, for a shipment, then the medication rows in ascending id order.
  It compares the version with `hash_equals` and checks that the current status allows the action.
  Otherwise nothing is saved (`StaleOrderException`), and the page is shown again with fresh data and
  "This order changed since you opened it. Check the new values and try again."
- **Consequences:** No extra column: `updated_at` already exists, and the order row is the unit of change.
  Every order write must set `updated_at`, which `OrderRepository::updateStatus` does.
  A user may have to redo an action after a colleague's change. Covered by
  `Integration/ShipmentServiceTest`, `Integration/OrderActionsTest` and `e2e/shipment`. ADR-010 and ADR-014
  apply the same principle to stock corrections and medication edits.

## ADR-013 — `users.session_version` ends a user's sessions at once
- **Date:** 2026-11-12 (SPEC interview; recorded 2026-11-21) · **Status:** Accepted
- **Context:** With PHP's default file sessions, the server can't find or delete one user's sessions. A
  deactivated user, a reset password or a nurse moved to another ward must not keep a working session,
  especially on shared ward terminals.
- **Decision:** `users.session_version` (integer, starts at 1) is stored in the session at sign-in. On every
  request `Auth` re-reads the user row and ends the session (redirect to login) if the user is inactive
  or the version differs. The version is incremented on deactivate, password reset and ward change. On the
  user's own password change it is incremented too, and their current session is updated
  (`Auth::refreshSessionVersion`) so they stay signed in.
- **Consequences:** One primary-key read per request, which is cheap, and no session table. Changes take
  effect on the user's next request, including polls. The sign-in check and the own-password change are done (M9,
  `Integration/AuthSessionTest`, `Integration/AuthServiceTest`). Deactivate, reset and ward change are done (M6,
  `Integration/UserAccountActionsTest`, `e2e/first-login`).
- **Update 2026-11-22 (M6):** the own-password change no longer overwrites an administrator's action made while
  the user was on Change password. `AuthService::changePassword` receives the user as the session knows it and
  saves only while `is_active` and `session_version` still match; the UPDATE carries the same condition
  (`WHERE … AND is_active AND session_version = :expected`), so a reset or deactivation committed between the
  check and the save also wins. Otherwise nothing is saved and the session ends (`SessionEndedException`).
  Covered by `Integration/PasswordChangeRaceTest`. The own-password change also issues a new session id and
  CSRF token (`Auth::refreshSessionVersion`), as sign-in does, so a copied old id is no longer signed in
  (`e2e/first-login`).

## ADR-014 — Stale-form check for medication edits
- **Date:** 2026-11-21 · **Status:** Accepted
- **Context:** Two administrators can edit the same medication. Without a check, the later save silently
  overwrites the earlier one; for example, it reactivates a medication the other admin had just deactivated.
- **Decision:** Same principle as ADR-012, without a schema change. The edit form carries
  `Medication::version()`, a SHA-256 hash of the values it was loaded with: name, strength, form, minimum
  level and active. `MedicationService::update` locks the row `FOR UPDATE`. If the stored values no longer
  match, nothing is saved (`StaleMedicationException`), before any field is validated. The form is shown again
  with the fresh values and "This medication changed since you opened it. Check the new values and try again."
  Stock is not part of the version, so shipments and deliveries don't interrupt an edit.
- **Consequences:** An edit that changes nothing doesn't change the version, so it doesn't invalidate other
  open forms. Adding a medication needs no check. Covered by `Integration/MedicationStaleEditTest`,
  `Unit/MedicationTest` and `e2e/admin-catalog` (a second tab saves first).

## ADR-015 — A temporary password is shown once, through a one-time session key
- **Date:** 2026-11-22 · **Status:** Accepted
- **Context:** M6: creating an account or resetting a password generates a temporary password that the
  administrator must see exactly once. Rendering it straight from the POST response leaves a browser re-POST on
  reload (a second reset, or a duplicate-username error); a password in the URL or a flash message would end up in
  history, logs or a later page.
- **Decision:** Post/Redirect/Get. `TemporaryPasswordSession` keeps `{user_id, password, issued_at}` under one
  session key; the page redirects to `admin/user-edit.php?id=N`, and on that GET reads and deletes the key before
  rendering. It is shown only when `user_id` matches the account on screen and it is at most 60 s old; every
  signed-in request (`Auth::currentUser`) drops an expired one. The password: 12 characters from `random_int` over letters and digits
  without lookalikes (0/O, 1/l/I), hashed with `AuthService::HASH_OPTIONS`; the plain value is never stored in the
  database. Signed-in pages are `Cache-Control: no-store` (`Auth::guard`), so Back shows nothing either.
- **Consequences:** The plain password sits in the server-side session file for at most 60 s (or until the next
  request after that). If the administrator loses it, they reset again. Two administrators editing one account: the last save wins
  (only the ward is editable and the actions are idempotent; SPEC section 10). Covered by `e2e/first-login`
  (reload no longer shows it), `Unit/TemporaryPasswordSessionTest` (once, 60 s), `Integration/AuthSessionTest`
  (dropped on any request) and `Unit/Service/UserRulesTest` (length, alphabet).

## ADR-016 — Touch targets: 44 px for controls, WCAG 2.5.8 for text links
- **Date:** 2026-11-22 · **Status:** Accepted
- **Context:** NF4 asked for touch targets of at least 44 px everywhere. The UX review (#18) found text links of
  18 px: inline links inside sentences, standalone links under a table or a heading, and later the table usernames
  and error-summary entries. Making every link 44 px would put large gaps inside sentences and lists. WCAG 2.2
  SC 2.5.8 (AA) asks for 24 px, and exempts links inside a sentence.
- **Decision:** NF4 now says: buttons and form controls at least 44 px; text links meet WCAG 2.2 SC 2.5.8 (at least
  24 px, or inline in a sentence). Standalone links get `display: inline-block` (`.link-standalone`,
  `.users-table th a`, `.error-summary a`), so the whole 24 px line is the target. Navigation, back links and the
  catalog's Stock/Edit links keep 44 px.
- **Consequences:** A new standalone link needs one of those classes, or the 44 px back-link style.
  `e2e/mobile` (NF4 target sizes) checks every role's screens and the error states, at desktop and 360 px.
  It treats a link as standalone when it is the only text in its parent element.

## ADR-017 — Catalog and user lists are searched, filtered and paged in PHP
- **Date:** 2026-11-22 · **Status:** Accepted
- **Context:** S4 and S5 add search, filters and pages of 10 to the catalog and the user list. The catalog's
  order (Out of stock, Low, then alphabetical, inactive last) and the meaning of Low come from
  `StockStatus::for()` in the model. Paging in SQL (`LIMIT/OFFSET`) would need the same rule again as a SQL
  `CASE` expression, and the two could drift.
- **Decision:** The service reads the whole list (already one query), keeps the rows the filter `matches()`,
  and `Page::of()` takes one page (`Page::SIZE = 10`). Search is case-insensitive and matches any part
  (`mb_stripos`). Search, filters and page are GET parameters. The list page redirects (303) to the canonical
  address whenever the URL is not exactly what is shown: an invalid or out-of-range page, a default value such
  as `status=all`, spaces around the search, or unknown parameters. The edit, stock and account pages carry the
  list's state as `?list=`. Before saving returns there, `CatalogFilter::listPathFrom()` and
  `UserFilter::listPathFrom()` rebuild it from the list's own parameters only, so it can never become another
  URL (no open redirect).
- **Consequences:** Every list request reads the whole table. That is fine for tens to hundreds of rows (NF6,
  under 1 s). If a list ever reaches thousands of rows, move filtering and paging into SQL and keep the order
  rule in one place, e.g. a generated column or a view. Covered by `Unit/Model/PageTest`,
  `Unit/Model/ListFilterTest` (including crafted `list=` values), `Unit/PaginationTemplateTest`,
  `Integration/ListPagesTest` and `e2e/lists`.
- **Update 2026-11-22 (S6):** My ward's orders filters in SQL instead. That list already has a 50-row limit in
  SQL, and filtering in PHP after the limit could miss matching orders. The status groups come from
  `WardStatusFilter::statuses()` (built on `OrderStatus::open()`), so the rule is still defined once. The canonical
  redirect ignores poll.js's `fragment` parameter: redirecting a poll would silently stop the 4-second refresh.
  Covered by `Integration/WardOrderFiltersTest` (including the limit after filtering) and `e2e/ward-filters`.

## ADR-018 — Start preparing is a gate; Stop preparing is recorded as its own event kind
- **Date:** 2026-11-22 · **Status:** Accepted (reverses part of S2: "a courtesy, not a gate")
- **Context:** Confirm shipment was allowed straight from Submitted, so two pharmacists could work on one order
  without either marking it, which S2 exists to prevent. Making Start preparing a gate creates a new problem: an
  order left In preparation by a pharmacist who is called away would block shipping. So "Stop preparing" (S2b),
  until now out of scope, becomes necessary.
- **Decision:**
  - `OrderStatus::canShip()` is In preparation only. `ShipmentService::confirm()` checks it inside the locked
    transaction, so a crafted POST is refused like a stale form. Close order stays allowed from any open status.
  - Stop preparing (any pharmacist, with the order version) returns In preparation to Submitted, or to Partially
    sent when something was already shipped (`OrderStatus::afterStopPreparing()`). `created_at` is unchanged, so
    the queue place is kept.
  - New column `order_events.kind` (`status` | `stop_preparing`, default `status`, CHECK-constrained; a
    `stop_preparing` row can only carry `submitted` or `partially_sent`). The event stores the status the order
    returns to, and `OrderEvent::label()` shows "Stopped preparing". The label can't be inferred from neighbouring
    events, because a partial shipment also writes `partially_sent` after `in_preparation`.
- **Consequences:** every shipment now needs Start preparing first, which is one more click for the pharmacist and
  a more truthful queue. Tests that confirmed straight from Submitted now start preparing first
  (`ShipmentTestCase::prepared()`). Covered by `Unit/Model/OrderStatusTest` (transition matrix),
  `Unit/Model/OrderEventTest`, `Integration/PreparingTest`, `Integration/SchemaEnumTest` (kind) and
  `e2e/preparing` (disabled button and hint, crafted POST refused, stop and start again, stale stop refused).

## ADR-019 — Integration with MedAsset over REST only; one API entry point; server-side calls that degrade
- **Date:** 2026-12-16 · **Status:** Accepted (Assignment 3; contract: `docs/INTEGRATION_SPEC.md` v1.0)
- **Context:** PharmaFlow and MedAsset (Iara) must cooperate on infusion pumps: nurses see whether a pump is
  available (F1, F3), and MedAsset's manager sees how many open orders need one (F2). Both apps stay independent,
  on different FEUP accounts and databases, and are built and tested separately.
- **Decision:**
  - **REST only, no shared database.** Each side calls the other's versioned JSON API (`/api/v1/`). Departments
    are matched by a shared code (`wards.unit_code`), not by names or ids, so neither app imports the other's data.
  - **One API entry point: `public/api/v1/index.php`** (+ `.htaccess` rewrite; the PHP dev server falls back to it).
    It is a deliberate, small exception to ADR-003 (no router): a table of resource → method, because REST paths
    have no `.php`. It plays the role of a page: authenticate, read input, call one service method, send JSON.
    `PHARMAFLOW_API` makes `bootstrap.php` skip the session and answer uncaught errors with the JSON
    `500 internal_error` (never a stack trace).
  - **Authentication:** `X-API-Key`, compared in constant time (`hash_equals`) against the keys in
    `config.local.php` (`api.inbound_keys`). Keys shorter than 32 characters count as not configured, so an empty
    placeholder never opens the API. The key is checked before routing, so nothing is revealed without it. Keys are
    never accepted in the query string (they would end up in access logs).
  - **E3 lives in the normal layers:** `EquipmentDemandService` (parameter rules, unknown department) →
    `EquipmentDemandRepository` (one prepared query over `order_item_progress`) → Model `EquipmentDemand`,
    `DepartmentDemand`, `DemandLine`, whose `toArray()` is the documented JSON shape.
  - **PharmaFlow as caller (F1, F3)** calls MedAsset on the server when the page renders, with a 3 s timeout. Any
    failure (timeout, network, 401, 5xx, unexpected JSON) shows "Equipment status unavailable right now" and is
    logged without the key. Ordering is never blocked by MedAsset.
  - **`src/Integration/MedAssetClient`** sits where a repository would, but over HTTPS: no rules, Model objects
    out, `MedAssetUnavailableException` for every failure. https only (plain http just for the local stub on
    127.0.0.1/localhost, so the key is never sent unencrypted), no redirects, 1 MB cap, TLS verified, timeout clamped
    to 0.5–5 s, at most 100 devices and only those of the requested department and type; a missing curl extension
    also gives the neutral message (security review A3). Only a 404 with code `unknown_department` means "no equipment registered"; any other 404 (e.g. a
    wrong base URL) counts as unavailable. Counts are taken from the listed devices of type `infusion_pump`, not
    from `counts`, so the message stays right even if MedAsset ignored `?type=`.
  - **One E1 call per page**, never in the 4-second polls: F3's panel is rendered only on a full load of My ward's
    orders. New order puts the message in `data-equipment-*` and `order-form.js` copies it onto new pump lines.
  - **Tests use a stub** (`tests/stub/medasset.php`) whose answer depends on the department, so every case is
    reachable with a seeded nurse: ICU available, ONC none, IM 404, PED empty, SURG 500, CARD bad JSON; a
    `SLOW` code that no ward has answers after 5 s (client test only: `php -S` serves one request at a time, so a
    slow answer for a real ward would stall every parallel e2e test; LESSONS.md).
- **Consequences:** a slow MedAsset can delay the New order page by up to 3 s. That is accepted for the MVP,
  because it needs no extra endpoint or JavaScript. The API is read-only and has no rate limit; it is
  server-to-server, so there is no CORS. Contract tests: `Unit/Model/EquipmentDemandTest` (the documented example),
  `Unit/Api/ApiKeyTest`, `Integration/EquipmentDemandServiceTest`, `e2e/api-equipment-demand` (real HTTP: shape,
  401, 400, 404, 405). Client side: `Unit/Integration/MedAssetParseTest` (the documented E1 example),
  `Unit/Model/WardPumpsTest`, `Integration/MedAssetClientTest` and `Integration/EquipmentServiceTest` (stub),
  `e2e/equipment`.

## ADR-020 — Fault reporting to MedAsset (F4): our rule first, one retry with the same Idempotency-Key
- **Date:** 2026-12-20 · **Status:** Accepted (Assignment 3; contract: `docs/INTEGRATION_SPEC.md` E2, v1.1)
- **Context:** F4 is PharmaFlow's first write to another system. A nurse reports a fault on an infusion pump from
  Ward equipment, and MedAsset opens a fault report and a work order. A write that times out may still have been
  made, so a blind retry could create two work orders. MedAsset's final E2 contract gives an `Idempotency-Key` for
  this, and a set of 4xx errors.
- **Decision:**
  - **Our rule, checked first:** only nurses; only an *available* device of the nurse's *own ward*, according to
    E1 at that moment; description 10–1000 characters after trimming (`mb_strlen`). MedAsset's 403 and 409 are a
    second line of defence. If E1 can't answer, nothing is sent and the nurse sees "MedAsset is unavailable right
    now, your report was not sent".
  - **A new UUID v4 key for every submit** (`Integration/IdempotencyKey`, `random_bytes`). It is reused only for the
    automatic retry. If the nurse resubmits after "not sent" and the first report did get through, MedAsset answers
    409 `equipment_unavailable` (the device now has an open repair), so a duplicate is still refused. A key carried
    in the form was rejected, because editing the text after an error would trigger `idempotency_key_reused`.
  - **One retry, only when it is safe and useful:** on a timeout, network error or 5xx, once, with the same key. A
    4xx is never retried. Worst case is 3 s (E1) + 2 × 3 s (E2) = about 9 s, accepted for a rare action.
  - **Answers to messages** (`FaultReportService`): 201, or 200 replay → flash "Fault reported to MedAsset (work
    order #N)" and back to Ward equipment (Post/Redirect/Get, which reloads the panel). 409 `equipment_unavailable` →
    "This device already has an open repair in MedAsset". 404 → "MedAsset does not know this device". 403 →
    "MedAsset did not accept a report for this device from your ward". 422 with `description` → on the Description
    field. 400, 401, 409 `idempotency_key_reused`, 413, 415, other 422 fields, or E1 down before sending → "MedAsset is
    unavailable right now, your report was not sent". These are configuration or contract problems the nurse can't
    fix, so they are logged. **Unconfirmed** (`MedAssetUnconfirmedException`, security review F4): after a timeout,
    network error or 5xx on both attempts, or a 202 or other 2xx, or a 200/201 whose body can't be read, the report may
    have been made. The message is "MedAsset did not confirm your report. Check Ward equipment before reporting
    again." and never "not sent". The typed description is always given back.
  - **Transport shared with E1:** `Integration/MedAssetHttp` (https only, TLS verified, no redirects, 1 MB, timeout
    clamped). `MedAssetClient` (E1) and `MedAssetFaultReports` (E2) use it. Log lines name the device code and the
    status, error code and field names (sanitised). They never contain the API key, the `Idempotency-Key` or the
    description, which is free text a nurse may type anything into.
  - **Nothing is stored in PharmaFlow.** The work order lives in MedAsset. The panel shows the device as
    unavailable once MedAsset marks it so.
- **Accepted risk (security review F4, Low):** the 1 MB response cap is `CURLOPT_MAXFILESIZE`. libcurl before 8.4
  checks it only against an announced `Content-Length`, so a broken or hostile MedAsset could stream a larger chunked
  answer until the timeout (at most 5 s). FEUP's PHP 8.3.6 comes with a newer libcurl that enforces it during the
  transfer, MedAsset is a known partner behind HTTPS with our key, and the window is limited by the timeout. So no
  custom write callback was added.
- **Consequences:** reporting depends on both E1 and E2 being up. The stub (`tests/stub/medasset-faults.php`)
  implements the contract (key, 415, 413, 400, 422 with field list, replay and both 409s). Test-only markers in
  the description (`[stub:503]`, `[stub:202]`, `[stub:slow]`, `[stub:flaky]`, `[stub:403]`, `[stub:404]`, `[stub:415]`,
  `[stub:422-…]`) reach the cases that no seeded ward device can, without changing the seed. Tests:
  `Unit/Service/FaultReportRulesTest`, `Unit/Integration/IdempotencyKeyTest`, `Unit/Integration/MedAssetFaultParseTest`,
  `Integration/MedAssetFaultReportsTest`, `Integration/FaultReportServiceTest`, `e2e/fault-report`.
