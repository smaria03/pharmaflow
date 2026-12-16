-- PharmaFlow database schema (PostgreSQL 13+)
-- Run: psql -d pharmaflow -f db/schema.sql
-- Re-running drops and recreates every table (development only).

DROP VIEW  IF EXISTS order_item_progress;
DROP TABLE IF EXISTS order_events, stock_movements, shipment_items, shipments,
                     order_items, orders, medications, users, wards CASCADE;

-- Hospital wards. A nurse belongs to exactly one ward.
-- unit_code: the department code shared with MedAsset (docs/INTEGRATION_SPEC.md 3.1, ADR-019)
CREATE TABLE wards (
    id        SERIAL PRIMARY KEY,
    name      TEXT NOT NULL UNIQUE CHECK (length(trim(name)) > 0),
    unit_code TEXT NOT NULL UNIQUE CHECK (unit_code ~ '^[A-Z]{2,10}$')
);

-- Staff accounts. Accounts are deactivated, never deleted (order history must stay intact).
CREATE TABLE users (
    id                   SERIAL PRIMARY KEY,
    username             TEXT NOT NULL UNIQUE CHECK (username ~ '^[a-z0-9._]{3,40}$'),
    password_hash        TEXT NOT NULL,
    role                 TEXT NOT NULL CHECK (role IN ('nurse', 'pharmacist', 'admin')),
    ward_id              INTEGER REFERENCES wards(id) ON DELETE RESTRICT,
    is_active            BOOLEAN NOT NULL DEFAULT TRUE,
    must_change_password BOOLEAN NOT NULL DEFAULT TRUE,
    -- incremented on deactivate, password reset/change and ward change; a session whose stored
    -- value differs is ended on its next request (SPEC section 4)
    session_version      INTEGER NOT NULL DEFAULT 1 CHECK (session_version > 0),
    created_at           TIMESTAMPTZ NOT NULL DEFAULT now(),
    -- nurses must have a ward; pharmacists and admins must not
    CONSTRAINT users_nurse_has_ward CHECK ((role = 'nurse') = (ward_id IS NOT NULL))
);

-- Medication catalog. current_stock is a cached balance of stock_movements,
-- always updated in the same transaction as the movement (see docs/DECISIONS.md, ADR-004).
CREATE TABLE medications (
    id            SERIAL PRIMARY KEY,
    name          TEXT NOT NULL CHECK (length(trim(name)) > 0),
    strength      TEXT NOT NULL CHECK (length(trim(strength)) > 0),
    form          TEXT NOT NULL CHECK (form IN ('tablet', 'capsule', 'vial', 'ampoule', 'bag',
                                                'syringe', 'oral solution', 'inhaler')),
    min_stock     INTEGER NOT NULL CHECK (min_stock >= 0),
    current_stock INTEGER NOT NULL DEFAULT 0 CHECK (current_stock >= 0),
    is_active     BOOLEAN NOT NULL DEFAULT TRUE,
    -- equipment needed to give it (INTEGRATION_SPEC 3.3): NULL, or 'infusion_pump' (Model\EquipmentType)
    requires_equipment TEXT CHECK (requires_equipment IN ('infusion_pump')),
    created_at    TIMESTAMPTZ NOT NULL DEFAULT now()
);
-- no duplicate medications (case-insensitive name + strength, same form)
CREATE UNIQUE INDEX medications_unique_idx ON medications (lower(name), lower(strength), form);

-- A ward's request to the central pharmacy.
CREATE TABLE orders (
    id            SERIAL PRIMARY KEY,
    ward_id       INTEGER NOT NULL REFERENCES wards(id) ON DELETE RESTRICT,
    created_by    INTEGER NOT NULL REFERENCES users(id) ON DELETE RESTRICT,
    status        TEXT NOT NULL DEFAULT 'submitted'
                  CHECK (status IN ('submitted', 'in_preparation', 'partially_sent', 'sent', 'closed', 'cancelled')),
    is_urgent     BOOLEAN NOT NULL DEFAULT FALSE,
    urgent_reason TEXT,
    created_at    TIMESTAMPTZ NOT NULL DEFAULT now(),
    -- set on every status change or shipment; doubles as the version for stale-form checks
    updated_at    TIMESTAMPTZ NOT NULL DEFAULT now(),
    CONSTRAINT orders_urgent_needs_reason
        CHECK (NOT is_urgent OR (urgent_reason IS NOT NULL AND length(trim(urgent_reason)) > 0))
);
-- order numbers shown to users (#1001, #1002, ...)
ALTER SEQUENCE orders_id_seq RESTART WITH 1001;
CREATE INDEX orders_queue_idx ON orders (status, is_urgent DESC, created_at);
CREATE INDEX orders_ward_idx  ON orders (ward_id, created_at DESC);

-- One line per medication in an order.
CREATE TABLE order_items (
    id            SERIAL PRIMARY KEY,
    order_id      INTEGER NOT NULL REFERENCES orders(id) ON DELETE RESTRICT,
    medication_id INTEGER NOT NULL REFERENCES medications(id) ON DELETE RESTRICT,
    qty_ordered   INTEGER NOT NULL CHECK (qty_ordered > 0),
    UNIQUE (order_id, medication_id)
);

-- Each "Confirm shipment" creates one shipment. An order has 0..n shipments
-- (more than one when it was partially sent first).
CREATE TABLE shipments (
    id       SERIAL PRIMARY KEY,
    order_id INTEGER NOT NULL REFERENCES orders(id) ON DELETE RESTRICT,
    sent_by  INTEGER NOT NULL REFERENCES users(id) ON DELETE RESTRICT,
    sent_at  TIMESTAMPTZ NOT NULL DEFAULT now()
);
CREATE INDEX shipments_order_idx ON shipments (order_id);

-- Quantity of each order item sent in a shipment (association table, composite PK).
-- Rule enforced in ShipmentService: total sent per item <= qty_ordered, and the
-- item belongs to the shipment's order.
CREATE TABLE shipment_items (
    shipment_id   INTEGER NOT NULL REFERENCES shipments(id) ON DELETE RESTRICT,
    order_item_id INTEGER NOT NULL REFERENCES order_items(id) ON DELETE RESTRICT,
    quantity      INTEGER NOT NULL CHECK (quantity > 0),
    PRIMARY KEY (shipment_id, order_item_id)
);

-- Ledger of every stock change: the audit trail for stock.
-- quantity is signed: + delivery, - shipment, +/- correction.
CREATE TABLE stock_movements (
    id            SERIAL PRIMARY KEY,
    medication_id INTEGER NOT NULL REFERENCES medications(id) ON DELETE RESTRICT,
    user_id       INTEGER NOT NULL REFERENCES users(id) ON DELETE RESTRICT,
    type          TEXT NOT NULL CHECK (type IN ('delivery', 'correction', 'shipment')),
    quantity      INTEGER NOT NULL CHECK (quantity <> 0),
    reason        TEXT,
    shipment_id   INTEGER REFERENCES shipments(id) ON DELETE RESTRICT,
    created_at    TIMESTAMPTZ NOT NULL DEFAULT now(),
    CONSTRAINT stock_delivery_positive  CHECK (type <> 'delivery' OR quantity > 0),
    CONSTRAINT stock_shipment_linked    CHECK (type <> 'shipment' OR (quantity < 0 AND shipment_id IS NOT NULL)),
    CONSTRAINT stock_correction_reason  CHECK (type <> 'correction' OR (reason IS NOT NULL AND length(trim(reason)) > 0))
);
CREATE INDEX stock_movements_med_idx ON stock_movements (medication_id, created_at DESC);

-- Status history of an order: the audit trail for orders and the ward's timeline.
CREATE TABLE order_events (
    id         SERIAL PRIMARY KEY,
    order_id   INTEGER NOT NULL REFERENCES orders(id) ON DELETE RESTRICT,
    user_id    INTEGER NOT NULL REFERENCES users(id) ON DELETE RESTRICT,
    status     TEXT NOT NULL
               CHECK (status IN ('submitted', 'in_preparation', 'partially_sent', 'sent', 'closed', 'cancelled')),
    note       TEXT,
    -- what the event records: a status change, or Stop preparing (S2b, ADR-018), which returns to the status
    -- the order had before Start preparing
    kind       TEXT NOT NULL DEFAULT 'status' CHECK (kind IN ('status', 'stop_preparing')),
    created_at TIMESTAMPTZ NOT NULL DEFAULT now(),
    -- closing an order requires the pharmacist's reason
    CONSTRAINT order_events_closed_reason
        CHECK (status <> 'closed' OR (note IS NOT NULL AND length(trim(note)) > 0)),
    CONSTRAINT order_events_stop_preparing_status
        CHECK (kind <> 'stop_preparing' OR status IN ('submitted', 'partially_sent'))
);
CREATE INDEX order_events_order_idx ON order_events (order_id, created_at);
CREATE INDEX order_events_time_idx  ON order_events (created_at DESC);

-- Sent / pending quantity per order item, derived from shipments (no duplicated data).
CREATE VIEW order_item_progress AS
SELECT oi.id                                     AS order_item_id,
       oi.order_id,
       oi.medication_id,
       oi.qty_ordered,
       COALESCE(SUM(si.quantity), 0)::INTEGER                  AS qty_sent,
       (oi.qty_ordered - COALESCE(SUM(si.quantity), 0))::INTEGER AS qty_pending
FROM order_items oi
LEFT JOIN shipment_items si ON si.order_item_id = oi.id
GROUP BY oi.id;
