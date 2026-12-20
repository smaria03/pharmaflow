# Architecture

Living description of the system as it is now. Update it when the structure changes.

## Style

Layered monolith, server-rendered PHP pages, one PostgreSQL database (ADR-002).
In MVC terms (ADR-009):

| MVC role                  | PharmaFlow                                                        |
|---------------------------|-------------------------------------------------------------------|
| Controller                | one page file per screen in `public/` (ADR-003: no router, no controller classes) |
| View                      | `templates/`                                                      |
| Model: domain types       | `src/Model/`: enums and read-only entities, no database access   |
| Model: business logic     | `src/Service/`                                                    |
| Model: data access        | `src/Repository/`                                                 |

```
Browser ──HTTP──▶ public/*.php (page = controller)
                    │  Auth guard, CSRF check, read input
                    ▼
                 src/Service/*  (rules, validation, transactions)
                    │
                    ▼
                 src/Repository/*  (SQL via PDO prepared statements)
                    │                 returns src/Model/* objects, never raw arrays
                    ▼
                 PostgreSQL (db/schema.sql)

src/Model/* (enums + entities) is used by every layer above the database and depends on nothing.

MedAsset ──HTTPS + X-API-Key──▶ public/api/v1/index.php (REST entry point, ADR-019: key check, route, JSON)
                                   ▼
                                src/Service/EquipmentDemandService ──▶ src/Repository/EquipmentDemandRepository

public/ward/new-order.php, orders.php ──▶ src/Service/EquipmentService ──▶ src/Integration/MedAssetClient
                                            ──HTTPS + X-API-Key, 3 s──▶ MedAsset E1 GET /equipment (F1, F3)

public/ward/report-fault.php ──▶ src/Service/FaultReportService ──▶ EquipmentService (E1: own ward, available)
                                   └──▶ src/Integration/MedAssetFaultReports ──HTTPS + X-API-Key + Idempotency-Key,
                                        3 s, 1 retry on timeout/5xx──▶ MedAsset E2 POST /fault-reports (F4, ADR-020)
     (MedAssetClient and MedAssetFaultReports share the transport src/Integration/MedAssetHttp)

public/*.php ──render──▶ templates/*.php (HTML, escaped output)
public/assets/js/poll.js ──every 4 s──▶ same page with ?fragment=1 ──▶ swaps the list HTML
```

Dependencies only point downwards. A layer never calls the one above it.
Templates receive Model objects and only read them.

## Folder structure

```
pharmaflow/
├── CLAUDE.md                 agent memory (rules, commands)
├── SPEC.md                   what to build (source of truth)
├── README.md                 setup, run, test, deploy
├── config.example.php        copy to config.local.php (git-ignored) and fill in
├── db/
│   ├── schema.sql            tables, constraints, view
│   └── seed.sql              realistic demo data
├── docs/
│   ├── ARCHITECTURE.md       this file
│   ├── DECISIONS.md          architecture decision records
│   ├── TRACEABILITY.md       requirement → module → test
│   ├── LESSONS.md            recurring agent mistakes and fixes
│   └── UX_REVIEW.md          LLM UI review findings + before/after (created later)
├── public/                   web root: the only folder reachable from the browser
│   ├── index.php             redirects to the role's home
│   ├── login.php  logout.php  change-password.php
│   ├── ward/                 new-order.php, orders.php, order.php
│   ├── api/v1/               index.php + .htaccess: REST API for MedAsset (E3, ADR-019); JSON, no session
│   ├── pharmacy/             queue.php, order.php
│   ├── admin/                medications.php, medication-edit.php, stock.php, users.php, user-edit.php
│   └── assets/
│       ├── css/app.css       single stylesheet, CSS custom properties for colours
│       └── js/poll.js        list auto-refresh; js/order-form.js for the order form
├── src/
│   ├── bootstrap.php         config, error handling, session, autoloader, helpers
│   ├── helpers.php           e(), csrf_field(), csrf_check(), redirect(), flash(), format_time(), time_tag(), with_query()
│   ├── Database.php          PDO connection (ERRMODE_EXCEPTION, Europe/Lisbon)
│   ├── Auth.php              session side of sign-in: login, logout, currentUser(), requireRole(), requireLogin()
│   ├── ValidationException.php  carries field => message errors
│   ├── StaleOrderException.php  order changed since the form was opened (version or status, SPEC section 6)
│   ├── StaleMedicationException.php  medication changed since the edit form was opened (ADR-014)
│   ├── TemporaryPasswordSession.php  carries a temporary password to the account page: once, 60 s (ADR-015)
│   ├── UnknownDepartmentException.php  department code no ward has (E3 404, ADR-019)
│   ├── Api/                  ApiKey (X-API-Key check), JsonResponse (JSON + error shape)
│   ├── Integration/          MedAssetHttp (curl transport: https, no redirects, 1 MB, timeout) + MedAssetResponse;
│   │                         MedAssetClient (E1), MedAssetFaultReports (E2, one retry, ADR-020), IdempotencyKey;
│   │                         MedAssetUnavailableException (down/slow/5xx), MedAssetRejectedException (4xx)
│   ├── SessionEndedException.php  account changed by an admin since the session started (ADR-013)
│   ├── Model/                enums: OrderStatus, Role, StockStatus, MovementType, MedicationForm, AccessDecision
│   │                         entities (readonly): User, Ward, Medication, Order, OrderItem, QueueEntry, OrderSummary, OrderEvent,
│   │                         StockMovement, TemporaryCredentials (shown once, never stored, ADR-015)
│   │                         lists (S4, S5): Page (one page, SIZE = 10), CatalogFilter, UserFilter, StockFilter,
│   │                         ActiveFilter, SearchText, CatalogPage, AccountsPage; WardOrderFilter, WardStatusFilter (S6);
│   │                         OrderEventKind (status | stop_preparing, ADR-018)
│   │                         A3: EquipmentType, EquipmentDemand, DepartmentDemand, DemandLine (E3 response);
│   │                         Equipment, WardPumps, PumpState (F1/F3: a ward's pumps and the message);
│   │                         FaultReport, FaultReportReceipt (F4: E2 request and answer, not stored)
│   ├── Service/              AuthService, OrderService, QueueService, ShipmentService, StockService,
│   │                         MedicationService, UserService, EquipmentDemandService (E3), EquipmentService (F1/F3),
│   │                         FaultReportService (F4); pure input rules: OrderRules, ShipmentRules,
│   │                         MedicationRules, StockRules, UserRules, PasswordPolicy, FaultReportRules
│   └── Repository/           UserRepository, WardRepository, MedicationRepository,
│                             OrderRepository, ShipmentRepository, StockMovementRepository,
│                             EquipmentDemandRepository (E3)
├── templates/
│   ├── layout.php            top bar, role navigation, flash messages
│   ├── partials/             status-badge.php, stock-badge.php, field-error.php, ...
│   └── <area>/<screen>.php   one template per screen
├── tests/
│   ├── Unit/                 pure logic, no database
│   ├── Integration/          services against the pharmaflow_test database
│   └── e2e/                  Playwright: critical user flows, mobile viewport
└── .claude/                  agents/, commands/, hooks/, settings.json
```

## Request lifecycle (example: confirm shipment, M3/M4)

1. `POST /pharmacy/order.php?id=1042` → `bootstrap.php` starts session, loads config.
2. Page calls `Auth::requireRole(Role::Pharmacist)`, `csrf_check()`, reads `version` and `to_send[order_item_id]`.
3. Page calls `ShipmentService::confirm($user, $orderId, $toSend, $version)`.
4. Service opens a transaction, locks the order row (`OrderRepository::lockForUpdate`), checks version and
   status, then locks the medications `FOR UPDATE` in ascending id order, re-validates quantities against
   the locked stock, inserts shipment, shipment_items, stock_movements, updates current_stock, status
   (+ `updated_at`) and order_events, commits.
5. On `ValidationException` the page re-renders the form with errors and the typed values; on
   `StaleOrderException` it re-renders with fresh values and the "This order changed…" message; on
   success it redirects (POST → redirect → GET) with a flash message.

## Cross-cutting

- **Errors:** `bootstrap.php` sets an exception handler: log the error, show `templates/error.php`, HTTP 500.
- **Sessions:** `session_regenerate_id(true)` on login; idle timeout per role (`Role::idleTimeoutSeconds()`:
  nurse 10 min, others 30 min); polls (`?fragment=1`) don't count as activity and get HTTP 401 when signed out;
  the user row is re-read on every request and the session ends when inactive or `session_version` changed.
  Cookie `HttpOnly`, `SameSite=Lax`. Every page starts with `Auth::requireRole(...)` (or `requireLogin()`).
- **Auto-refresh:** an element with `data-poll` is re-fetched every 4 s with `?fragment=1`; the page
  returns only that partial template, with `fragment_version()` (sha1 of the HTML) in `X-Fragment-Version`.
  `poll.js` swaps the HTML only when the version changed and restores focus by element id. Polling stops while the tab is hidden.
  `data-poll-url` polls another URL: the pharmacy order detail polls only its status banner
  (`?fragment=1&known=<order version>`), which stays empty until the order changes, so the shipment form is never replaced.
- **Deployment (FEUP):** the project folder is uploaded to `~/public_html/pharmaflow/`. `src/`, `templates/`,
  `db/`, `tests/`, `docs/` and `config.local.php` are protected with `.htaccess` (`Require all denied`).
  The app URL is `https://<feup-host>/~<user>/pharmaflow/public/`. Links are built with `url()` from `base_url` in config.
