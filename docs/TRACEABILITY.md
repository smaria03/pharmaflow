# Traceability: requirement → implementation → test

Update this table in the same commit as the code. Status: Planned · In progress · Done (tests pass).

| ID  | Requirement (short)                         | Implemented in                                              | Covered by tests                                                     | Status  |
|-----|---------------------------------------------|-------------------------------------------------------------|----------------------------------------------------------------------|---------|
| M1  | Order from catalog, see availability        | ward/new-order.php, ward/order.php (minimal), OrderService::submit, OrderRules, MedicationRepository, OrderRepository, Model/Medication, assets/js/order-form.js | Unit/StockStatusTest, Unit/MedicationTest, Unit/OrderRulesTest, Integration/OrderServiceTest, e2e/order-flow | Done    |
| M2  | Fair queue, appears within 5 s              | pharmacy/queue.php, OrderRepository::queue, poll.js         | Integration/QueueTest, e2e/order-flow                                | Planned |
| M3  | Confirm shipment updates stock + status     | pharmacy/order.php, ShipmentService::confirm                | Integration/ShipmentServiceTest, e2e/order-flow                      | Planned |
| M4  | Partial shipment, pending keeps its place   | ShipmentService::confirm, order_item_progress view          | Unit/ShipmentRulesTest, Integration/ShipmentServiceTest              | Planned |
| M5  | Ward sees own orders and status             | ward/orders.php, ward/order.php, OrderRepository::forWard   | Integration/AccessControlTest, e2e/order-flow                        | Planned |
| M6  | Admin manages accounts                      | admin/users.php, admin/user-edit.php, UserService           | Integration/UserServiceTest, e2e/first-login                         | Planned |
| M7  | Admin maintains catalog                     | admin/medications.php, admin/medication-edit.php, MedicationService | Integration/MedicationServiceTest                            | Planned |
| M8  | Deliveries and corrections, logged          | admin/stock.php, StockService                               | Integration/StockServiceTest (incl. ledger = balance)                | Planned |
| M9  | Sign in, role-only screens                  | login.php, logout.php, change-password.php, Auth, AuthService, PasswordPolicy, UserRepository, Model/AccessDecision, Model/Role::navigation | Unit/PasswordPolicyTest, Unit/AccessDecisionTest, Unit/RoleTest, Integration/AuthServiceTest, Integration/AuthSessionTest, e2e/access | Done    |
| S1  | Urgent with reason, on top                  | Form side done: ward/new-order.php, OrderService::submit, OrderRules::urgentReasonError, ward/order.php (Urgent label). Queue ordering: OrderRepository::queue (M2) | Unit/OrderRulesTest, Integration/OrderServiceTest, e2e/order-flow; queue ordering: Integration/QueueTest (M2) | In progress |
| S2  | Mark in preparation                         | ShipmentService::startPreparing, Model/OrderStatus          | Unit/OrderStatusTest, Integration/ShipmentServiceTest                | Planned |
| S3  | Low/out stock highlighted                   | admin/medications.php, Model/StockStatus                    | Unit/StockStatusTest                                                 | Planned |
| C1  | Cancel while submitted (if time)            | OrderService::cancel, Model/OrderStatus                     | Unit/OrderStatusTest                                                 | Planned |
| NF1 | Lists refresh within 5 s                    | public/assets/js/poll.js                                    | e2e/order-flow (two browser contexts)                                | Planned |
| NF2 | Stock never negative, atomic shipments      | ShipmentService, StockService, schema CHECKs                | Integration/ShipmentServiceTest (insufficient stock case)            | Planned |
| NF3 | Security basics                             | helpers.php (e, csrf), Auth, repositories                   | Integration/AccessControlTest, security-reviewer subagent report     | Planned |
| NF4 | Usable at 360 px                            | app.css                                                     | e2e/mobile (screenshots of every screen)                             | Planned |
| NF5 | Accessibility AA                            | templates, app.css                                          | Manual checklist in docs/UX_REVIEW.md                                | Planned |
