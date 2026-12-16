# PharmaFlow — MVP Specification

Status: v0.2, refined in the interview session of 12 Nov 2026 (decisions in section 10).
Source: Assignment 1 user stories (M1–M9, S1–S3, C1). Requirement IDs are kept identical.

## 1. Purpose

PharmaFlow replaces phone, paper and email medication ordering between hospital wards and the
central pharmacy. Wards order from a catalog and see live availability and status; the pharmacy
works one prioritized queue backed by live stock levels; every order and stock change is recorded.

## 2. Scope of the MVP

In scope:

- Sign-in, sign-out, forced password change on first sign-in, role-based access (M9, M6)
- Nurse: create an order from the catalog with live availability, optional urgent flag (M1, S1)
- Nurse: list and detail of own ward's orders, with per-item sent/pending and a status timeline (M5)
- Pharmacist: prioritized queue, start and stop preparing, confirm full or partial shipment, close an order
  that can't be fully supplied, open any order by number (M2, S2, M3, M4)
- Administrator: medication catalog, deliveries and stock corrections with history (M7, M8, S3)
- Administrator: user accounts — create, edit, deactivate/reactivate, reset password (M6)
- Administrator: search, filters and pages in the catalog and the user list (S4, S5)
- Nurse: filters on My ward's orders (S6)
- Lists that refresh on their own within 5 seconds of a change (M2, M5)

Could have, only if all of the above is done and tested: nurse cancels an order still `submitted` (C1).

## 3. Out of scope

- Controlled-substance procedures
- Integration with patient records, prescriptions or any external system
- Automatic ordering from suppliers; batch and expiry-date tracking
- Confirmation that the ward physically received a shipment (the ward sees "Sent today at 15:00")
- Email/SMS/push notifications
- Reports, dashboards, data export
- Emergency orders outside the system (handled by phone, as today)
- Multiple pharmacies; a nurse working in more than one ward
- Self-service registration or "forgot password" (the administrator resets passwords)
- Editing an order after it is submitted
- Translations (UI is English only)
- Stock reservation: the stock a nurse sees is shelf stock, not stock minus other wards' open orders
- Login throttling / account lockout after failed attempts (v2, see section 10)
- Unicode normalisation of medication names (v2, see section 10)
- Managing wards in the UI (wards come from `db/seed.sql`)
- Changing a user's username or role after creation (create a new account instead)

## 4. Roles and permissions

| Capability                                  | Nurse         | Pharmacist | Admin |
|---------------------------------------------|---------------|------------|-------|
| Create orders                               | own ward only | –          | –     |
| View orders                                 | own ward only | all        | –     |
| See stock level of a medication             | status label + shelf quantity | yes | yes |
| Start preparing / confirm shipment / close  | –             | yes        | –     |
| Cancel an order (C1, only while submitted)  | own ward only | –          | –     |
| Manage catalog, record deliveries/corrections | –           | –          | yes   |
| Manage user accounts                        | –             | –          | yes   |

Every page and every POST action checks the role on the server. A user without permission gets
HTTP 403 and a friendly "You don't have access to this page" screen. Not signed in → redirect to login.

Sessions:

- Idle timeout by role: nurse 10 minutes (shared ward terminals), pharmacist and admin 30 minutes.
- Polling requests (`?fragment=1`) do NOT count as activity. When the session has expired, a fragment
  request returns HTTP 401 (no HTML), and `poll.js` redirects to login with "Your session expired, please sign in again".
- On every request the user row is re-read. The session ends at once (redirect to login) when the user is
  inactive or `users.session_version` differs from the value stored at sign-in. `session_version` is
  incremented on deactivate, reset password and ward change. On the user's own password change it is
  incremented too, and their current session is updated so they stay signed in.

## 5. Data model

Full definition with all constraints: `db/schema.sql`. Demo data: `db/seed.sql`.

| Table            | Purpose                                         | Key relationships                                  |
|------------------|-------------------------------------------------|----------------------------------------------------|
| wards            | Hospital wards; `unit_code` = department code shared with MedAsset (A3) | –                      |
| users            | Staff accounts, role, active flag, session_version | ward_id → wards (required for nurses only)      |
| medications      | Catalog + cached current_stock + min_stock; `requires_equipment` (A3) | –                    |
| orders           | A ward's request; status, urgent flag + reason; updated_at = version | ward_id → wards, created_by → users |
| order_items      | Medication and quantity ordered                 | order_id → orders, medication_id → medications     |
| shipments        | One per "Confirm shipment"                      | order_id → orders, sent_by → users                 |
| shipment_items   | Quantity of each item in a shipment             | PK (shipment_id, order_item_id)                    |
| stock_movements  | Ledger of every stock change (audit trail)      | medication_id, user_id, shipment_id (for shipments)|
| order_events     | Status history of an order (audit + timeline)   | order_id, user_id                                  |
| order_item_progress (view) | Sent and pending quantity per item    | derived from order_items + shipment_items          |

Invariants (enforced by the database where possible, otherwise by the service layer in a transaction):

- `medications.current_stock` = sum of that medication's `stock_movements.quantity`, and is never negative.
- For each order item, the total quantity shipped never exceeds `qty_ordered`.
- Every status change of an order inserts exactly one `order_events` row. A shipment always inserts
  one event, even when the status stays `partially_sent`, so every shipment appears on the timeline.
- `order_events.kind` says what the event records: `status` (a status change), or `stop_preparing` (S2b), which
  carries the status the order returns to (`submitted` or `partially_sent`) and shows as "Stopped preparing"
  (ADR-018).
- Every write to an order (status change or shipment) sets `orders.updated_at = now()`. It is used as
  the order's version for stale-form checks (section 6).
- A `closed` event always has a note (the pharmacist's reason). The database enforces this.
- Once a medication appears in any order item or stock movement, its name, strength and form can't change (M7).
- Nothing is ever deleted: users and medications are deactivated, orders are cancelled or closed.
- Order numbers are shown as `#` + `orders.id`; the sequence starts at 1001.

Integration with MedAsset (Assignment 3, `docs/INTEGRATION_SPEC.md`, ADR-019):

- `wards.unit_code`: required, unique, upper case (`^[A-Z]{2,10}$`): IM, SURG, ICU, ONC, PED, CARD, ORTH, NEURO,
  and ED for the Emergency ward added in A3. The REST APIs only use these codes, never ward names or ids.
- `medications.requires_equipment`: NULL, or `infusion_pump` (`Model\EquipmentType`). Set in `db/seed.sql` for
  Ceftriaxone 1 g, Vancomycin 1 g, Sodium chloride 0.9% 500 ml, Heparin 25,000 IU/5 ml and Insulin 100 IU/ml
  (the last two added in A3). Not editable in the admin catalog yet (Planned).
- Equipment demand (E3) counts an order when it is Submitted, In preparation or Partially sent and at least one of
  its lines needs the equipment and still has quantity pending > 0 (`order_item_progress`).

Stock status shown everywhere: **Out of stock** when `current_stock = 0`; **Low** when
`0 < current_stock < min_stock`; **In stock** otherwise. Status is always shown as text, never by colour alone.

## 6. Order status model

```
submitted ──start preparing──▶ in_preparation ──confirm, everything sent──▶ sent
    ▲                            │   ▲    │
    └──stop preparing (S2b)──────┘   │    └──confirm, something still pending──▶ partially_sent
                                     │                                               │
                                     └──────────── start preparing again ◀───────────┤
             partially_sent ◀──stop preparing (S2b), after a shipment── in_preparation
    submitted ──cancel (C1, nurse, only while submitted)──▶ cancelled

submitted / in_preparation / partially_sent ──close (pharmacist, reason required)──▶ closed
```

- Open statuses: `submitted`, `in_preparation`, `partially_sent`. Final statuses: `sent`, `closed`, `cancelled`.
- "Confirm shipment" is allowed only from `in_preparation`: Start preparing comes first (S2 is a gate, ADR-018).
  The server refuses a shipment from `submitted` or `partially_sent`, like any stale action.
  Any pharmacist may confirm, stop preparing or close an order that is `in_preparation`, including one another
  pharmacist started.
- **Stop preparing** (S2b): from `in_preparation` back to `submitted`, or to `partially_sent` if something was
  already shipped. The order keeps its place in the queue (`created_at` is unchanged).
- After a confirmation: all items have `qty_pending = 0` → `sent`; otherwise → `partially_sent`.
- A shipment must contain at least one item with quantity > 0.
- **Close** (M4): allowed from any open status, with or without earlier shipments. No stock change.
  Pending quantities stay unsupplied for good. Status label: "Closed – not fully supplied".
- **Queue** = orders with an open status, ordered by `is_urgent DESC, created_at ASC`.
  A partially sent order keeps its original `created_at`, so it keeps its place.

Concurrency (every status-changing action: start preparing, stop preparing, confirm, close, cancel):

- Every action form carries the order's `updated_at` as a hidden `version` field.
- In one transaction: `SELECT … FOR UPDATE` the order row first, then (for a shipment) the medication rows
  in ascending id order, which avoids deadlocks between two pharmacists.
- If the version differs, or the current status doesn't allow the action, nothing is saved. The page is
  shown again with fresh data and "This order changed since you opened it. Check the new values and try again."

## 7. Screens

| #  | Screen                    | Path                          | Role       | Assignment 1 slide |
|----|---------------------------|-------------------------------|------------|--------------------|
| 1  | Sign in                   | /login.php                    | all        | 8                  |
| 2  | Change password           | /change-password.php          | all        | –                  |
| 3  | New order                 | /ward/new-order.php           | nurse      | 7                  |
| 4  | My ward's orders          | /ward/orders.php              | nurse      | 7                  |
| 5  | Order detail (ward)       | /ward/order.php?id=           | nurse      | 8                  |
| 6  | Pharmacy queue            | /pharmacy/queue.php           | pharmacist | 9                  |
| 7  | Order detail (pharmacy)   | /pharmacy/order.php?id=       | pharmacist | 9                  |
| 8  | Catalog and stock         | /admin/medications.php        | admin      | 10                 |
| 9  | Add/edit medication       | /admin/medication-edit.php    | admin      | 10                 |
| 10 | Record stock change + history | /admin/stock.php?medication_id= | admin  | 10                 |
| 11 | User accounts             | /admin/users.php              | admin      | 11                 |
| 12 | Add/edit user             | /admin/user-edit.php          | admin      | 11                 |

After sign-in each role lands on its home: nurse → My ward's orders, pharmacist → Queue, admin → Catalog.
The queue has a "Go to order #" number field that opens screen 7 for any order, including finished ones.
Finished orders are read-only there. An unknown number shows "Order #N not found".
Every screen has a top bar with the PharmaFlow name, the user's ward or area, the username and "Sign out".

## 8. User stories and acceptance criteria

### M1 — Nurse orders from the catalog and sees availability (Must)
As a nurse, I want to order from the medication catalog and see availability, so I know what I can get.
- Only active medications can be added; search by name filters the list as the nurse types.
- The catalog on New order shows 10 medications at a time (S7). If the catalog grows beyond about 100
  medications, switch to server-side search (v2).
- Each line shows the medication, its stock status label and the shelf quantity, worded as "12 in pharmacy stock"
  (not "available": other wards' open orders may already need it).
- Quantity is a whole number from 1 to 9999. The same medication can't be added twice (adding it again updates the quantity).
- An order needs at least one item. Submitting creates the order with status `submitted` and an `order_events` row, then shows the order detail with a success message.
- Ordering more than the shelf stock is allowed, with a warning ("Pharmacy has 12 in stock now; the rest may stay pending").
- Server-side validation errors are shown next to the field; entered data is kept. A medication deactivated
  between opening the form and submitting is rejected on that line ("No longer available to order").
- Double submit: the Submit button is disabled after the first click, and the server always redirects after
  the POST. The small remaining risk of a duplicate order is accepted.

### M2 — Pharmacist sees a fair queue (Must)
As a pharmacist, I want pending orders listed by arrival time, so I process them fairly.
- Queue shows ward, received time, number of items, urgent flag and status, ordered as in section 6.
- A new order appears within 5 seconds without reloading the page.
- Empty queue shows "No pending orders".
- An order in preparation shows "In preparation by pharm.01 since 10:42", taken from its latest `in_preparation` event.
- "Go to order #" field (section 7).

### M3 — Pharmacist confirms a shipment (Must)
As a pharmacist, I want to confirm a shipment, so stock is updated and the ward is informed.
- Order detail shows, per item: ordered, already sent, pending, in stock, and an editable "To send" (default = min(pending, in stock)).
- "To send" is a whole number from 0 to min(pending, in stock). Server re-checks this inside the transaction.
- Confirming, in ONE transaction: locks the affected medication rows, creates a `shipments` row, its `shipment_items`, one `stock_movements` row per item (negative quantity), reduces `current_stock`, sets the new status, inserts an `order_events` row.
- If stock changed meanwhile and is now insufficient, nothing is saved and the pharmacist sees an error with the new values.
- If the order itself changed (version check, section 6), nothing is saved and the form reloads with fresh values.
- Items whose medication has since been deactivated can still be shipped.
- The page doesn't swap the form while polling. It polls a small status banner, and if the order changed
  it shows "This order was updated – Reload" without touching what the pharmacist typed.
- The ward sees "Sent" with the time.

### M4 — Partial shipment when stock is short (Must)
As a pharmacist, I want to send what is available when stock is short, so care is not delayed.
- If any item still has quantity pending after a confirmation, the order becomes `partially_sent`.
- It stays in the queue in its original position until everything is sent.
- The ward sees sent and pending per item and a note "N still pending".
- **Close order:** on any open order the pharmacist can choose "Close order", enter a reason (5–200 characters)
  and confirm. In one transaction (with the version check) the status becomes `closed`, an `order_events` row
  stores the reason as its note, and `updated_at` is set. There is no stock change, and the order leaves the queue.
- For a closed order the ward sees "Closed – not fully supplied", the reason in the timeline, and each
  unsent quantity as "Not supplied" instead of "Pending".

### M5 — Nurse follows own ward's orders (Must)
As a nurse, I want to see the status of my ward's orders, so I don't need to call the pharmacy.
- Only orders of the nurse's own ward are listed (requesting another ward's order by URL → 403).
- List shows order number, time, item count, urgent flag and status; newest first.
- List contains every open order plus finished orders (sent, closed, cancelled) from the last 7 days,
  at most 50 rows. Older orders are still reachable by URL.
- Detail shows items with ordered/sent/pending and a timeline from `order_events` (one entry per shipment).
- Status updates within 5 seconds without reloading the page.

### M6 — Administrator manages accounts (Must)
As an administrator, I want to create accounts for nurses, pharmacists and administrators, so only authorized staff use the system.
(Administrators too, for continuity: a second administrator can take over when one is absent or leaves, and
together with the last-administrator rule below there is always someone who can manage accounts.)
- Username: unique, 3–40 characters, lowercase letters, digits, dot, underscore. Role required. Ward required for nurses and not allowed for others.
- Creating an account (or "Reset password") generates a temporary password shown ONCE to the administrator; the user must change it at first sign-in.
  If the account page isn't shown within 60 seconds, the password is discarded (reset again) (ADR-015).
- Accounts can be deactivated and reactivated, never deleted. A deactivated user cannot sign in. An admin cannot deactivate their own account.
  The last active administrator can't be deactivated, also when two administrators deactivate each other at the same moment.
- Editable after creation: a nurse's ward only. Username and role are fixed (create a new account instead).
  After a ward change the nurse sees the new ward's orders; existing orders keep their original ward.
- Deactivate, reset password and ward change end that user's open sessions at once (section 4, `session_version`).

### M7 — Administrator maintains the catalog (Must)
As an administrator, I want to add and edit medications, so wards order from an accurate catalog.
- Name, strength, form (fixed list) and minimum level are required; minimum is a whole number ≥ 0.
- Duplicate name + strength + form (case-insensitive) is rejected with a clear message.
- Inactive medications are hidden from ordering but remain visible in existing orders.
- Once the medication is used in any order item or stock movement, name, strength and form are read-only
  (shown disabled, with "Used in orders – deactivate and add a new medication to change this"). The server
  rejects changes to them. Minimum level and active can always be edited.
- Name and strength are cleaned before they are checked, compared for duplicates and saved: Unicode
  whitespace (e.g. no-break spaces) is trimmed at the ends and every inner run becomes one space. Text that is
  empty after cleaning, or contains control or invisible format characters (zero-width, soft hyphen, bidi
  overrides), is rejected, so a lookalike can't pass the duplicate check.
- The edit form carries the values it was loaded with. If another administrator saved the medication
  meanwhile, nothing is saved and the form shows the fresh values with "This medication changed since you
  opened it. Check the new values and try again." Stock changes don't count (ADR-014).
- Stock is NOT edited here; it only changes through M8 or shipments.

### M8 — Administrator records deliveries and corrections (Must)
As an administrator, I want to record deliveries and stock corrections, so levels match the shelves.
- Delivery: quantity received, whole number 1–99999; stock increases by it.
- Correction: the administrator enters the counted quantity (whole number 0–99999) and a mandatory reason (5–200 characters); the system stores the difference. Counted = current → "No change to record".
- Every change is saved as a `stock_movements` row with user and time, in the same transaction as the stock update.
- The correction form carries the stock it displayed. If the stock changed before saving (e.g. a shipment), nothing is
  saved: "Stock changed since you opened this form (now N). Please recount." (ADR-010)
- The stock page shows the medication's movement history (newest first): date, type, quantity, reason or order number, user.

### M9 — Staff sign in and see only their screens (Must)
As a staff member, I want to sign in and see only my role's screens, so data stays protected.
- Wrong username or password → one generic error ("Username or password is incorrect"), without saying which.
- Deactivated account → the same generic error.
- Successful sign-in regenerates the session id. Sessions expire after inactivity: nurse 10 minutes,
  pharmacist and admin 30 minutes. Polling doesn't count as activity (section 4).
- The user is re-checked on every request; deactivation or a password reset ends an open session at once.
- `must_change_password` → user is sent to Change password and can't use other pages until done. New password: at least 10 characters, different from the current one, typed twice.
- Navigation shows only the current role's screens; direct URLs to other roles' pages return 403.

### S1 — Urgent orders (Should)
As a nurse, I want to flag an order as urgent with a reason, so critical needs are handled first.
- Reason required (5–200 characters) when urgent is on.
- Urgent orders are always above non-urgent ones in the queue and are visibly marked (label + icon, not colour only).

### S2 — In preparation (Should)
As a pharmacist, I want to mark an order In preparation, so no colleague prepares it twice.
- Allowed from `submitted` or `partially_sent`. Status changes for everyone viewing the queue within 5 s.
- The queue shows which pharmacist is preparing it ("In preparation by pharm.01 since 10:42"). The ward sees "In preparation".
- It is a gate (since 22 Nov 2026, ADR-018): Confirm shipment is allowed only while the order is In preparation.
  Before that, the items table shows with its inputs and Confirm shipment disabled, and a visible
  "Start preparing first" hint linked to the button (aria-describedby). Close order stays allowed from any open status.
- Any pharmacist can confirm or close an order In preparation, also one a colleague started.

### S2b — Stop preparing (Should)
As a pharmacist, I want to stop preparing an order, so it goes back to the queue for anyone to pick up.
- Any pharmacist can choose "Stop preparing" on an order In preparation. It returns to Submitted, or to Partially
  sent if something was already shipped, and keeps its place in the queue.
- The timeline shows "Stopped preparing · 10:42 · pharm.04". The queue no longer shows "In preparation by …".
- Uses the stale-form check (section 6). Any pharmacist can then Start preparing again.
- Not to be confused with Cancel (C1): that is the nurse withdrawing an order.

### S3 — Stock warnings (Should)
As an administrator, I want low and empty stock highlighted, so I reorder before wards run short.
- Catalog lists Out of stock first, then Low, then the rest alphabetically.
- A count of Low/Out items is shown at the top of the catalog.

### S7 — Pages on the New order catalog (Should)
As a nurse, I want the catalog in pages, so a long list stays manageable while I build an order.
- 10 medications per page (the same constant as S4/S5). The search still filters all active medications; the
  pages apply to the results. Typing a search returns to page 1.
- "Showing 11–13 of 13" above the list and Previous/Next below it, as in the admin lists. Previous and Next are
  buttons; at the first and last page they are shown but unavailable (aria-disabled), so keyboard focus stays on
  the button. "Showing …" is announced politely to screen readers.
- Changing page never changes "Your order": added lines, quantities and the urgent fields stay, and a medication
  already in the order stays marked ("✓ 7 in your order") on any page.
- Done in the browser over the loaded list. Without JavaScript the whole list shows, with no pager.
- Usable at 360 px and by keyboard only.

### S4 — Catalog search, filters and pages (Should)
As an administrator, I want to search and filter the catalog and see it a page at a time, so I find a medication
quickly in a long list.
- Search by medication name: case-insensitive, matches any part of the name ("amox" finds "Amoxicillin" and
  "Amoxicillin + clavulanic acid"). Spaces at the ends are ignored; an empty search shows everything. At most 100
  characters.
- Filter by stock status: All, In stock, Low, Out of stock, Inactive, i.e. every status shown as a badge
  (UX review #30). In stock, Low and Out of stock list active medications only (as the S3 count does);
  Inactive lists every inactive medication. Search and filter combine (both must match).
- 10 medications per page. The S3 order (Out of stock, Low, then alphabetical; inactive last) runs across pages:
  page 2 continues where page 1 stopped.
- The warning count ("3 medications low or out of stock") stays at the top and always counts the whole
  catalog, whatever the search, filter or page.
- Shared list rules (S4 and S5):
  - Search, filters and page are in the URL (GET), so reload, Back and bookmarks show the same list.
  - Search and filters apply with a Search button (no change of page while choosing an option, WCAG 3.2.2);
    applying them, or clearing them, returns to page 1. A "Clear" link removes search and filters.
  - "Showing 11–14 of 14" is shown above the list. With no results: "No medications match." (or "No accounts
    match.") with the Clear link, and no pagination.
  - Previous and Next keep the search and filters. On the first page Previous is shown but disabled, on the last
    page Next is; both are disabled when there is one page.
  - An invalid or out-of-range page (not a number, 0, negative, beyond the last page) shows the nearest valid
    page (1 or the last), never an error. An unknown filter value counts as All.
  - Page size is one constant for both lists.
  - Usable at 360 px: the search and filters stack, no horizontal scrolling, words never broken.

### S5 — User search, filters and pages (Should)
As an administrator, I want to search and filter the user accounts and see them a page at a time, so I find an
account quickly.
- Search by username: case-insensitive, matches any part ("icu" finds "nurse.icu03"). Same trimming and length
  limit as S4.
- Filters: role (All, Nurse, Pharmacist, Administrator), ward (All or one ward; only nurses have a ward, so a ward
  lists nurses only), status (All, Active, Inactive). Search and every filter combine.
- 10 accounts per page, in the same order as now (active first, then by username), across pages.
- The shared list rules of S4 apply.

### S6 — Filters on My ward's orders (Should)
As a nurse, I want to filter my ward's orders by status and urgency, so I find the ones I am waiting for.
- Status: All, Open (submitted, in preparation, partially sent), Sent, Closed; plus an "Urgent only" checkbox.
  Both combine. Cancelled orders appear under All only (C1 is not built yet).
- Same scope as M5: own ward only; open orders plus orders finished in the last 7 days; at most 50 rows, counted
  after the filter, so a filter never misses a matching order.
- As S4/S5: the filter is in the URL (GET), so reload, Back and bookmarks work; a Filter button applies it; a Clear
  link removes it; an unknown value counts as All and redirects to the canonical address; an empty result says
  "No orders match."
- The list keeps refreshing every 4 s (NF1) with the filter applied: a refresh never resets the filter, and an
  order that comes to match it (e.g. it was just sent) appears without a reload.

### C1 — Cancel (Could)
As a nurse, I want to cancel an order not yet started, so the pharmacy doesn't waste effort.
- Only while `submitted`; asks for confirmation; status `cancelled`, event logged, no stock change; disappears from the queue.
- Uses the version check (section 6). If a pharmacist started it meanwhile, the nurse sees "This order is already being prepared and can't be cancelled".

## 9. Non-functional requirements

| ID   | Requirement |
|------|-------------|
| NF1  | **Freshness:** queue, ward order list and order detail reflect changes within 5 s (polling every 4 s; polling pauses when the tab is hidden). The fragment carries a version/hash; the DOM is replaced only when it changed, and keyboard focus is restored to the same row afterwards. Pharmacy order detail polls only its status banner (M3). Polls don't extend the session (section 4). |
| NF2  | **Integrity:** shipments, deliveries and corrections are atomic transactions with row locks; stock can never go negative even with two pharmacists confirming at once. |
| NF3  | **Security:** prepared statements for every query; `htmlspecialchars` on every output; CSRF token on every POST form; `password_hash`/`password_verify`; server-side validation of every input; role check on every page; DB credentials only in `config.local.php` (not in git); `display_errors` off in production. |
| NF4  | **Mobile:** every screen usable at 360 px width without horizontal scrolling. Buttons and form controls at least 44 px; text links meet WCAG 2.2 SC 2.5.8 (at least 24 px, or inline in a sentence). |
| NF5  | **Accessibility:** WCAG 2.1 AA contrast; every input has a label; full keyboard use with visible focus; status never conveyed by colour alone; one `h1` per page. |
| NF6  | **Performance:** every page responds in under 1 s with the seed data. |
| NF7  | **Hosting:** runs on the FEUP Apache server (PHP 8 + PostgreSQL) and is reachable at a public URL. |
| NF8  | **Time:** all times shown in Europe/Lisbon and always with the day (UX review #33): "Today 15:00", "Yesterday 21:40", "20 Nov 09:15", or "20 Nov 2025 09:15" for another year. Inside a sentence: "Sent today at 15:00", "since yesterday at 21:40", "on 20 Nov at 09:15". Every time is a `<time datetime="…">` with the full date and time as its title. |
| NF9  | **Errors:** unexpected errors show a friendly page and are logged server-side; no stack traces to the user. |

## 10. Decisions and known limitations

Resolved open questions (interview, 12 Nov 2026):

1. Deliveries and corrections: administrator only, as in Assignment 1.
2. Nurse sees status label and shelf quantity, worded as "in pharmacy stock" (no reservation logic).
3. Order number `#1042` = database id, sequence starts at 1001.
4. Idle timeout per role: nurse 10 min, pharmacist and admin 30 min; polling doesn't extend it.

Other decisions: pharmacist can close any open order with a reason (new status `closed`); medication
identity is locked once used; version check on every order action; user re-checked on every request.

Catalog and stock (M7, M8, S3), 20 Nov 2026: inactive medications are listed last with an "Inactive" label
and are not counted in the Low/Out count; deliveries and corrections are allowed on inactive medications;
name 1–100 characters, strength 1–40, minimum level 0–99999; deliveries have no reason field; after adding
a medication the admin returns to the catalog; the stock page shows the full history; a correction is refused
when the stock changed since the form was opened (ADR-010).
User accounts (M6), 22 Nov 2026: administrators can create administrator accounts (continuity) and the last
active administrator can't be deactivated; the temporary password (12 characters) is shown once, on the account
page after a redirect, and expires after 60 s (ADR-015); a password change issues a new session id; Reset password and Deactivate are confirmed in a disclosure; an administrator can't
reset their own password here (Change password is for that); a deactivated account can be reset and stays
inactive; accounts are listed active first, then by username. A password change is refused, and the session
ended, when an administrator reset or deactivated the account meanwhile (ADR-013).
Search, filters and pages for the catalog and user list (S4, S5), 22 Nov 2026: until now both lists showed
every row on one page, with no search or filters. That was an MVP choice made by leaving them out, never written
down, and it no longer holds: the lists grow (every e2e run adds test medications and accounts), and the
administrator has to scroll to find one row. S4 and S5 add them, as Should requirements, with the list state in
the URL. The nurse's catalog search on New order (M1) is unchanged.
New order catalog (M1), 22 Nov 2026: search-first, no pagination. Pagination was considered there and rejected:
a nurse orders several items in a row, and paging between them slows ordering, while typing a few letters finds
any item at once. If the catalog grows beyond about 100 medications, switch to server-side search (v2).
**Reversed the same day (S7):** manual testing showed the full list is long to scan on the ward terminal and at
360 px, and paging in the browser keeps "Your order" and the search intact, so it doesn't slow ordering. The
catalog now shows 10 at a time; the server-side search remains the v2 plan beyond about 100 medications.
Start preparing as a gate (S2), 22 Nov 2026: **reverses** "S2 is a courtesy, not a gate". Confirming straight
from Submitted let two pharmacists work on one order without either marking it, which is exactly what S2 exists
to prevent. Confirm shipment now needs In preparation, enforced in OrderStatus and ShipmentService (ADR-018).
Stop preparing (S2b), 22 Nov 2026: **reverses** "no Stop preparing in v1" (formerly out of scope). With the gate,
an order left In preparation by a pharmacist who is called away would block shipping; any pharmacist can now
return it to the queue. Recorded in `order_events.kind` so the timeline can say "Stopped preparing" (ADR-018).
My ward's orders (S6), 22 Nov 2026: filters by status group and "Urgent only", applied in SQL before the 50-row
limit (ADR-017), and kept by the 4-second refresh, which polls the page's own URL.
Where forms go after saving (UX review #28, #29), 22 Nov 2026: an edit returns to its list with a success message
that names what changed: Save ward, Deactivate and Reactivate → User accounts; Confirm shipment and Close order →
Queue; Add/Edit medication → Catalog. Exceptions: Create account and Reset password stay on the account page (the
temporary password is shown there once); Record delivery/correction and Start preparing stay, because the user
carries on with the same item; New order opens the order (M1). Saving the ward unchanged says "No change: … is
already in …" and signs no one out.
21 Nov 2026: a medication edit is refused when another administrator saved it meanwhile (ADR-014); names
and strengths are cleaned of Unicode whitespace and invisible characters (M7). The closed status, the order
version check and `session_version` are recorded as ADR-011, ADR-012 and ADR-013.

Known limitations (accepted for the MVP):

- No login throttling or lockout. Brute-force protection is planned for v2 (e.g. a short block after
  5 failures, designed so it can't be used to lock colleagues out on shared terminals).
- Two administrators editing the same account: the last save wins (no stale-form check; only the ward is
  editable and deactivate/reactivate/reset are idempotent).
- Double submit of a new order is reduced (button disabled + redirect) but not fully prevented.
- An order left In preparation by an absent pharmacist keeps showing their name until a colleague stops
  preparing it (S2b) or acts on it otherwise.
- Shelf stock shown to nurses can already be needed by orders ahead in the queue.
- Stock is a PostgreSQL `INTEGER`. A delivery that would take a medication above 2,147,483,647 units fails
  with a server error (HTTP 500) and saves nothing. That takes about 21,500 maximum deliveries (99,999 each)
  of one medication, so it is not checked.
- Medication names and strengths are not Unicode-normalised: the same accented letter typed in two ways
  (e.g. "é" as one character or as "e" + accent) counts as different, so such a lookalike passes the duplicate
  check. NFC normalisation (PHP `intl`) is planned for v2.
- Demo accounts with a shared documented password are live on the FEUP server for grading. After grading:
  reset all passwords or reload without seed users.
