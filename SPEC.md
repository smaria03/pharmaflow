# PharmaFlow — MVP Specification

Status: DRAFT v0.1, to be refined in an agent interview session before implementation.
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
- Pharmacist: prioritized queue, start preparing, confirm full or partial shipment (M2, S2, M3, M4)
- Administrator: medication catalog, deliveries and stock corrections with history (M7, M8, S3)
- Administrator: user accounts — create, edit, deactivate/reactivate, reset password (M6)
- Lists that refresh on their own within 5 seconds of a change (M2, M5)

Could have, only if all of the above is done and tested: nurse cancels an order still `submitted` (C1).

## 3. Out of scope

- Controlled-substance procedures
- Integration with patient records, prescriptions or any external system
- Automatic ordering from suppliers; batch and expiry-date tracking
- Confirmation that the ward physically received a shipment (the ward sees "Sent at HH:MM")
- Email/SMS/push notifications
- Reports, dashboards, data export
- Emergency orders outside the system (handled by phone, as today)
- Multiple pharmacies; a nurse working in more than one ward
- Self-service registration or "forgot password" (the administrator resets passwords)
- Editing an order after it is submitted
- Translations (UI is English only)

## 4. Roles and permissions

| Capability                                  | Nurse         | Pharmacist | Admin |
|---------------------------------------------|---------------|------------|-------|
| Create orders                               | own ward only | –          | –     |
| View orders                                 | own ward only | all        | –     |
| See stock level of a medication             | status label + quantity | yes | yes |
| Start preparing / confirm shipment          | –             | yes        | –     |
| Manage catalog, record deliveries/corrections | –           | –          | yes   |
| Manage user accounts                        | –             | –          | yes   |

Every page and every POST action checks the role on the server. A user without permission gets
HTTP 403 and a friendly "You don't have access to this page" screen. Not signed in → redirect to login.

## 5. Data model

Full definition with all constraints: `db/schema.sql`. Demo data: `db/seed.sql`.

| Table            | Purpose                                         | Key relationships                                  |
|------------------|-------------------------------------------------|----------------------------------------------------|
| wards            | Hospital wards                                  | –                                                  |
| users            | Staff accounts, role, active flag               | ward_id → wards (required for nurses only)         |
| medications      | Catalog + cached current_stock + min_stock      | –                                                  |
| orders           | A ward's request; status, urgent flag + reason  | ward_id → wards, created_by → users                |
| order_items      | Medication and quantity ordered                 | order_id → orders, medication_id → medications     |
| shipments        | One per "Confirm shipment"                      | order_id → orders, sent_by → users                 |
| shipment_items   | Quantity of each item in a shipment             | PK (shipment_id, order_item_id)                    |
| stock_movements  | Ledger of every stock change (audit trail)      | medication_id, user_id, shipment_id (for shipments)|
| order_events     | Status history of an order (audit + timeline)   | order_id, user_id                                  |
| order_item_progress (view) | Sent and pending quantity per item    | derived from order_items + shipment_items          |

Invariants (enforced by the database where possible, otherwise by the service layer in a transaction):

- `medications.current_stock` = sum of that medication's `stock_movements.quantity`, and is never negative.
- For each order item, the total quantity shipped never exceeds `qty_ordered`.
- Every status change of an order inserts exactly one `order_events` row.
- Nothing is ever deleted: users and medications are deactivated, orders are cancelled.

Stock status shown everywhere: **Out of stock** when `current_stock = 0`; **Low** when
`0 < current_stock < min_stock`; **In stock** otherwise. Status is always shown as text, never by colour alone.

## 6. Order status model

```
submitted ──start preparing──▶ in_preparation ──confirm, everything sent──▶ sent
    │                               │
    │                               └──confirm, something still pending──▶ partially_sent
    │                                                                         │
    │◀───────────────────────────── start preparing again ◀──────────────────┘
    └──cancel (C1, nurse, only while submitted)──▶ cancelled
```

- "Confirm shipment" is also allowed directly from `submitted` or `partially_sent` (S2 is a courtesy, not a gate).
- After a confirmation: all items have `qty_pending = 0` → `sent`; otherwise → `partially_sent`.
- A shipment must contain at least one item with quantity > 0.
- **Queue** = orders with status `submitted`, `in_preparation` or `partially_sent`,
  ordered by `is_urgent DESC, created_at ASC`. A partially sent order keeps its original `created_at`,
  so it keeps its place.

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
Every screen has a top bar with the PharmaFlow name, the user's ward or area, the username and "Sign out".

## 8. User stories and acceptance criteria

### M1 — Nurse orders from the catalog and sees availability (Must)
As a nurse, I want to order from the medication catalog and see availability, so I know what I can get.
- Only active medications can be added; search by name filters the list as the nurse types.
- Each line shows the medication, its stock status label and the quantity available.
- Quantity is a whole number from 1 to 9999. The same medication can't be added twice (adding it again updates the quantity).
- An order needs at least one item. Submitting creates the order with status `submitted` and an `order_events` row, then shows the order detail with a success message.
- Ordering more than the available stock is allowed, with a warning ("Only 12 available: the rest will stay pending").
- Server-side validation errors are shown next to the field; entered data is kept.

### M2 — Pharmacist sees a fair queue (Must)
As a pharmacist, I want pending orders listed by arrival time, so I process them fairly.
- Queue shows ward, received time, number of items, urgent flag and status, ordered as in section 6.
- A new order appears within 5 seconds without reloading the page.
- Empty queue shows "No pending orders".

### M3 — Pharmacist confirms a shipment (Must)
As a pharmacist, I want to confirm a shipment, so stock is updated and the ward is informed.
- Order detail shows, per item: ordered, already sent, pending, in stock, and an editable "To send" (default = min(pending, in stock)).
- "To send" is a whole number from 0 to min(pending, in stock). Server re-checks this inside the transaction.
- Confirming, in ONE transaction: locks the affected medication rows, creates a `shipments` row, its `shipment_items`, one `stock_movements` row per item (negative quantity), reduces `current_stock`, sets the new status, inserts an `order_events` row.
- If stock changed meanwhile and is now insufficient, nothing is saved and the pharmacist sees an error with the new values.
- The ward sees "Sent" with the time.

### M4 — Partial shipment when stock is short (Must)
As a pharmacist, I want to send what is available when stock is short, so care is not delayed.
- If any item still has quantity pending after a confirmation, the order becomes `partially_sent`.
- It stays in the queue in its original position until everything is sent.
- The ward sees sent and pending per item and a note "N still pending".

### M5 — Nurse follows own ward's orders (Must)
As a nurse, I want to see the status of my ward's orders, so I don't need to call the pharmacy.
- Only orders of the nurse's own ward are listed (requesting another ward's order by URL → 403).
- List shows order number, time, item count, urgent flag and status; newest first.
- Detail shows items with ordered/sent/pending and a timeline from `order_events`.
- Status updates within 5 seconds without reloading the page.

### M6 — Administrator manages accounts (Must)
As an administrator, I want to create accounts for nurses and pharmacists, so only authorized staff use the system.
- Username: unique, 3–40 characters, lowercase letters, digits, dot, underscore. Role required. Ward required for nurses and not allowed for others.
- Creating an account (or "Reset password") generates a temporary password shown ONCE to the administrator; the user must change it at first sign-in.
- Accounts can be deactivated and reactivated, never deleted. A deactivated user cannot sign in. An admin cannot deactivate their own account.

### M7 — Administrator maintains the catalog (Must)
As an administrator, I want to add and edit medications, so wards order from an accurate catalog.
- Name, strength, form (fixed list) and minimum level are required; minimum is a whole number ≥ 0.
- Duplicate name + strength + form (case-insensitive) is rejected with a clear message.
- Inactive medications are hidden from ordering but remain visible in existing orders.
- Stock is NOT edited here; it only changes through M8 or shipments.

### M8 — Administrator records deliveries and corrections (Must)
As an administrator, I want to record deliveries and stock corrections, so levels match the shelves.
- Delivery: quantity received, whole number 1–99999; stock increases by it.
- Correction: the administrator enters the counted quantity (≥ 0) and a mandatory reason; the system stores the difference. Counted = current → "No change to record".
- Every change is saved as a `stock_movements` row with user and time, in the same transaction as the stock update.
- The stock page shows the medication's movement history (newest first): date, type, quantity, reason or order number, user.

### M9 — Staff sign in and see only their screens (Must)
As a staff member, I want to sign in and see only my role's screens, so data stays protected.
- Wrong username or password → one generic error ("Username or password is incorrect"), without saying which.
- Deactivated account → the same generic error.
- Successful sign-in regenerates the session id. Sessions expire after 30 minutes of inactivity.
- `must_change_password` → user is sent to Change password and can't use other pages until done. New password: at least 10 characters, different from the current one, typed twice.
- Navigation shows only the current role's screens; direct URLs to other roles' pages return 403.

### S1 — Urgent orders (Should)
As a nurse, I want to flag an order as urgent with a reason, so critical needs are handled first.
- Reason required (5–200 characters) when urgent is on.
- Urgent orders are always above non-urgent ones in the queue and are visibly marked (label + icon, not colour only).

### S2 — In preparation (Should)
As a pharmacist, I want to mark an order In preparation, so no colleague prepares it twice.
- Allowed from `submitted` or `partially_sent`. Status changes for everyone viewing the queue within 5 s.
- The queue shows which pharmacist is preparing it. The ward sees "In preparation".

### S3 — Stock warnings (Should)
As an administrator, I want low and empty stock highlighted, so I reorder before wards run short.
- Catalog lists Out of stock first, then Low, then the rest alphabetically.
- A count of Low/Out items is shown at the top of the catalog.

### C1 — Cancel (Could)
As a nurse, I want to cancel an order not yet started, so the pharmacy doesn't waste effort.
- Only while `submitted`; asks for confirmation; status `cancelled`, event logged, no stock change; disappears from the queue.

## 9. Non-functional requirements

| ID   | Requirement |
|------|-------------|
| NF1  | **Freshness:** queue, ward order list and order detail reflect changes within 5 s (polling every 4 s; polling pauses when the tab is hidden). |
| NF2  | **Integrity:** shipments, deliveries and corrections are atomic transactions with row locks; stock can never go negative even with two pharmacists confirming at once. |
| NF3  | **Security:** prepared statements for every query; `htmlspecialchars` on every output; CSRF token on every POST form; `password_hash`/`password_verify`; server-side validation of every input; role check on every page; DB credentials only in `config.local.php` (not in git); `display_errors` off in production. |
| NF4  | **Mobile:** every screen usable at 360 px width without horizontal scrolling; touch targets at least 44 px. |
| NF5  | **Accessibility:** WCAG 2.1 AA contrast; every input has a label; full keyboard use with visible focus; status never conveyed by colour alone; one `h1` per page. |
| NF6  | **Performance:** every page responds in under 1 s with the seed data. |
| NF7  | **Hosting:** runs on the FEUP Apache server (PHP 8 + PostgreSQL) and is reachable at a public URL. |
| NF8  | **Time:** all times shown in Europe/Lisbon, format HH:MM (today) or DD/MM HH:MM. |
| NF9  | **Errors:** unexpected errors show a friendly page and are logged server-side; no stack traces to the user. |

## 10. Open questions (resolve in the interview session)

1. Should pharmacists also be able to record deliveries, or only the administrator (Assignment 1 assumption)?
2. Does the nurse see the exact quantity in stock or only the label?
3. Order number shown as `#1042` (database id) — acceptable?
4. Is a 30-minute idle timeout right for shared ward terminals?
