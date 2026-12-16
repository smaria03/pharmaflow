-- PharmaFlow demo data. Run after schema.sql: psql -d pharmaflow -f db/seed.sql
-- Times are relative to now(), so re-seeding before a demo gives a fresh, realistic queue.
-- Every demo account uses the password: PharmaFlow2026!   (demo only, never real staff data)

BEGIN;

-- unit_code: department codes shared with MedAsset (docs/INTEGRATION_SPEC.md 3.1)
INSERT INTO wards (id, name, unit_code) VALUES
  (1, 'Internal Medicine', 'IM'), (2, 'Surgery', 'SURG'), (3, 'ICU', 'ICU'), (4, 'Oncology', 'ONC'),
  (5, 'Pediatrics', 'PED'), (6, 'Cardiology', 'CARD'), (7, 'Orthopedics', 'ORTH'), (8, 'Neurology', 'NEURO'),
  (9, 'Emergency', 'ED');

INSERT INTO users (id, username, password_hash, role, ward_id, is_active, must_change_password) VALUES
  (1, 'admin.01',    '$2y$12$oW83OikKD6kyvJLwLNdfruTHyUBf.xJmPKXjjep7dRzo6R6tet6Le', 'admin',      NULL, TRUE,  FALSE),
  (2, 'pharm.01',    '$2y$12$oW83OikKD6kyvJLwLNdfruTHyUBf.xJmPKXjjep7dRzo6R6tet6Le', 'pharmacist', NULL, TRUE,  FALSE),
  (3, 'pharm.04',    '$2y$12$oW83OikKD6kyvJLwLNdfruTHyUBf.xJmPKXjjep7dRzo6R6tet6Le', 'pharmacist', NULL, TRUE,  FALSE),
  (4, 'nurse.im01',  '$2y$12$oW83OikKD6kyvJLwLNdfruTHyUBf.xJmPKXjjep7dRzo6R6tet6Le', 'nurse',      1,    TRUE,  FALSE),
  (5, 'nurse.sur02', '$2y$12$oW83OikKD6kyvJLwLNdfruTHyUBf.xJmPKXjjep7dRzo6R6tet6Le', 'nurse',      2,    TRUE,  FALSE),
  (6, 'nurse.icu03', '$2y$12$oW83OikKD6kyvJLwLNdfruTHyUBf.xJmPKXjjep7dRzo6R6tet6Le', 'nurse',      3,    TRUE,  FALSE),
  (7, 'nurse.onc01', '$2y$12$oW83OikKD6kyvJLwLNdfruTHyUBf.xJmPKXjjep7dRzo6R6tet6Le', 'nurse',      4,    TRUE,  FALSE),
  (8, 'nurse.ped01', '$2y$12$oW83OikKD6kyvJLwLNdfruTHyUBf.xJmPKXjjep7dRzo6R6tet6Le', 'nurse',      5,    TRUE,  FALSE),
  (9, 'nurse.ort05', '$2y$12$oW83OikKD6kyvJLwLNdfruTHyUBf.xJmPKXjjep7dRzo6R6tet6Le', 'nurse',      7,    FALSE, FALSE);

-- current_stock is the balance AFTER the seeded movements below
INSERT INTO medications (id, name, strength, form, min_stock, current_stock, is_active) VALUES
  (1,  'Paracetamol',                 '500 mg',          'tablet',  100, 460, TRUE),
  (2,  'Amoxicillin',                 '500 mg',          'capsule',  50,  12, TRUE),
  (3,  'Ceftriaxone',                 '1 g',             'vial',     20,   0, TRUE),
  (4,  'Ibuprofen',                   '400 mg',          'tablet',  100, 310, TRUE),
  (5,  'Sodium chloride 0.9%',        '500 ml',          'bag',      80, 240, TRUE),
  (6,  'Enoxaparin',                  '40 mg/0.4 ml',    'syringe',  60, 140, TRUE),
  (7,  'Omeprazole',                  '20 mg',           'capsule',  80, 220, TRUE),
  (8,  'Metoclopramide',              '10 mg/2 ml',      'ampoule',  30,  45, TRUE),
  (9,  'Furosemide',                  '40 mg',           'tablet',   50,  35, TRUE),
  (10, 'Salbutamol',                  '100 mcg/dose',    'inhaler',  10,  18, TRUE),
  (11, 'Ondansetron',                 '4 mg/2 ml',       'ampoule',  30,  60, TRUE),
  (12, 'Amoxicillin + clavulanic acid','875 mg + 125 mg','tablet',   60, 150, TRUE),
  (13, 'Vancomycin',                  '1 g',             'vial',     15,  22, TRUE),
  (14, 'Ranitidine',                  '150 mg',          'tablet',    0,   0, FALSE),
  (15, 'Heparin',                     '25,000 IU/5 ml',  'vial',     10,  30, TRUE),
  (16, 'Insulin',                     '100 IU/ml',       'vial',     10,  25, TRUE);

-- A3: medications given with an infusion pump (INTEGRATION_SPEC 3.3, set explicitly per medication)
UPDATE medications SET requires_equipment = 'infusion_pump' WHERE id IN (3, 5, 13, 15, 16);

INSERT INTO orders (id, ward_id, created_by, status, is_urgent, urgent_reason, created_at, updated_at) VALUES
  (1001, 1, 4, 'sent',           FALSE, NULL, now() - interval '6 hours',    now() - interval '5 hours 15 minutes'),
  (1002, 4, 7, 'partially_sent', FALSE, NULL, now() - interval '4 hours',    now() - interval '3 hours 20 minutes'),
  (1003, 3, 6, 'in_preparation', FALSE, NULL, now() - interval '3 hours',    now() - interval '2 hours 50 minutes'),
  (1004, 2, 5, 'submitted',      FALSE, NULL, now() - interval '2 hours',    now() - interval '2 hours'),
  (1005, 5, 8, 'submitted',      FALSE, NULL, now() - interval '40 minutes', now() - interval '25 minutes'),
  (1006, 1, 4, 'submitted',      TRUE,  'Post-op patient, next dose due within the hour',
                                              now() - interval '10 minutes', now() - interval '10 minutes'),
  -- A3 demo: an urgent IV order in ICU; with #1003 (ICU) and #1002 (Oncology) the equipment demand (E3)
  -- is exactly the example in docs/INTEGRATION_SPEC.md section 5
  (1008, 3, 6, 'submitted',      TRUE,  'Septic shock, fluid resuscitation started',
                                              now() - interval '5 minutes',  now() - interval '5 minutes'),
  -- closed after a partial shipment (M4): the ward sees "Closed – not fully supplied" and 6 "Not supplied"
  (1007, 2, 5, 'closed',         FALSE, NULL, now() - interval '1 day 4 hours', now() - interval '1 day 2 hours');

INSERT INTO order_items (id, order_id, medication_id, qty_ordered) VALUES
  (1, 1001, 1, 30), (2, 1001, 7, 20), (3, 1001, 5, 10),
  (4, 1002, 3, 30), (5, 1002, 5, 10),
  (6, 1003, 6, 20), (7, 1003, 13, 6), (8, 1003, 8, 10), (9, 1003, 11, 10), (10, 1003, 9, 10),
  (11, 1004, 1, 40), (12, 1004, 4, 30), (13, 1004, 12, 20),
  (14, 1005, 10, 4),
  (15, 1006, 1, 40), (16, 1006, 2, 20),
  (17, 1007, 3, 10), (18, 1007, 5, 10),
  (19, 1008, 5, 20);

INSERT INTO shipments (id, order_id, sent_by, sent_at) VALUES
  (1, 1001, 2, now() - interval '5 hours 15 minutes'),
  (2, 1002, 3, now() - interval '3 hours 20 minutes'),
  (3, 1007, 2, now() - interval '1 day 3 hours');

-- order 1002 is partial: 20 of 30 Ceftriaxone sent, 10 pending
INSERT INTO shipment_items (shipment_id, order_item_id, quantity) VALUES
  (1, 1, 30), (1, 2, 20), (1, 3, 10),
  (2, 4, 20), (2, 5, 10),
  (3, 17, 4), (3, 18, 10);   -- order 1007: the last 4 Ceftriaxone vials, all 10 sodium chloride

INSERT INTO stock_movements (medication_id, user_id, type, quantity, reason, shipment_id, created_at) VALUES
  -- opening count two days ago
  (1,  1, 'correction', 290, 'Opening stock count', NULL, now() - interval '2 days'),
  (2,  1, 'correction',  12, 'Opening stock count', NULL, now() - interval '2 days'),
  (3,  1, 'correction',   4, 'Opening stock count', NULL, now() - interval '2 days'),
  (4,  1, 'correction', 310, 'Opening stock count', NULL, now() - interval '2 days'),
  (5,  1, 'correction', 270, 'Opening stock count', NULL, now() - interval '2 days'),
  (6,  1, 'correction', 140, 'Opening stock count', NULL, now() - interval '2 days'),
  (7,  1, 'correction', 240, 'Opening stock count', NULL, now() - interval '2 days'),
  (8,  1, 'correction',  45, 'Opening stock count', NULL, now() - interval '2 days'),
  (9,  1, 'correction',  35, 'Opening stock count', NULL, now() - interval '2 days'),
  (10, 1, 'correction',  18, 'Opening stock count', NULL, now() - interval '2 days'),
  (11, 1, 'correction',  60, 'Opening stock count', NULL, now() - interval '2 days'),
  (12, 1, 'correction', 150, 'Opening stock count', NULL, now() - interval '2 days'),
  (13, 1, 'correction',  22, 'Opening stock count', NULL, now() - interval '2 days'),
  (15, 1, 'correction',  30, 'Opening stock count', NULL, now() - interval '2 days'),
  (16, 1, 'correction',  25, 'Opening stock count', NULL, now() - interval '2 days'),
  -- supplier delivery yesterday
  (1,  1, 'delivery',   200, NULL, NULL, now() - interval '1 day'),
  (3,  1, 'delivery',    20, NULL, NULL, now() - interval '1 day'),
  -- shipments
  (1,  2, 'shipment',   -30, NULL, 1, now() - interval '5 hours 15 minutes'),
  (7,  2, 'shipment',   -20, NULL, 1, now() - interval '5 hours 15 minutes'),
  (5,  2, 'shipment',   -10, NULL, 1, now() - interval '5 hours 15 minutes'),
  (3,  3, 'shipment',   -20, NULL, 2, now() - interval '3 hours 20 minutes'),
  (5,  3, 'shipment',   -10, NULL, 2, now() - interval '3 hours 20 minutes'),
  (3,  2, 'shipment',    -4, NULL, 3, now() - interval '1 day 3 hours'),
  (5,  2, 'shipment',   -10, NULL, 3, now() - interval '1 day 3 hours');

INSERT INTO order_events (order_id, user_id, status, note, created_at) VALUES
  (1001, 4, 'submitted',      NULL, now() - interval '6 hours'),
  (1001, 2, 'in_preparation', NULL, now() - interval '5 hours 40 minutes'),
  (1001, 2, 'sent',           NULL, now() - interval '5 hours 15 minutes'),
  (1002, 7, 'submitted',      NULL, now() - interval '4 hours'),
  (1002, 3, 'in_preparation', NULL, now() - interval '3 hours 40 minutes'),
  (1002, 3, 'partially_sent', 'Ceftriaxone short: 10 vials pending', now() - interval '3 hours 20 minutes'),
  (1003, 6, 'submitted',      NULL, now() - interval '3 hours'),
  (1003, 2, 'in_preparation', NULL, now() - interval '2 hours 50 minutes'),
  (1004, 5, 'submitted',      NULL, now() - interval '2 hours'),
  (1005, 8, 'submitted',      NULL, now() - interval '40 minutes'),
  (1005, 3, 'in_preparation', NULL, now() - interval '30 minutes'),
  (1006, 4, 'submitted',      'Urgent', now() - interval '10 minutes'),
  (1008, 6, 'submitted',      'Urgent', now() - interval '5 minutes'),
  (1007, 5, 'submitted',      NULL, now() - interval '1 day 4 hours'),
  (1007, 2, 'in_preparation', NULL, now() - interval '1 day 3 hours 30 minutes'),
  (1007, 2, 'partially_sent', NULL, now() - interval '1 day 3 hours'),
  (1007, 2, 'closed',         'Ceftriaxone out of stock. The surgeon switched the patient to cefazolin.',
                              now() - interval '1 day 2 hours');

-- S2b: pharm.04 stopped preparing #1005 (back to Submitted, same place in the queue)
INSERT INTO order_events (order_id, user_id, status, note, kind, created_at) VALUES
  (1005, 3, 'submitted', NULL, 'stop_preparing', now() - interval '25 minutes');

-- move sequences past the explicit ids used above
SELECT setval('wards_id_seq',           (SELECT max(id) FROM wards));
SELECT setval('users_id_seq',           (SELECT max(id) FROM users));
SELECT setval('medications_id_seq',     (SELECT max(id) FROM medications));
SELECT setval('orders_id_seq',          (SELECT max(id) FROM orders));
SELECT setval('order_items_id_seq',     (SELECT max(id) FROM order_items));
SELECT setval('shipments_id_seq',       (SELECT max(id) FROM shipments));

COMMIT;
