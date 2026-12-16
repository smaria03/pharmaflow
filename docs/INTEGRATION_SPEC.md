# PharmaFlow ⇄ MedAsset — Integration Specification

Status: **AGREED v1.0 (16 Dec)** between Maria (PharmaFlow) and Iara (MedAsset).
Path: **Integration** (Assignment 3). Both products stay independent, keep all existing features and talk
**only through the REST APIs below**. Each of us builds and tests our own side against this contract.

## 1. Features and priorities

| # | Feature | Direction | Priority |
|---|---------|-----------|----------|
| F1 | **Availability warning:** when a nurse adds a pump-dependent medication to an order, PharmaFlow shows whether an infusion pump is available in her unit | PharmaFlow → MedAsset (E1) | **Must** |
| F2 | **Equipment demand:** the MedAsset manager dashboard shows, per department, how many open medication orders need an infusion pump | MedAsset → PharmaFlow (E3) | **Must** |
| F3 | **Ward equipment panel:** nurses see their unit's equipment and availability inside PharmaFlow | PharmaFlow → MedAsset (E1) | Should |
| F4 | **Fault reporting from PharmaFlow:** creates the fault report and work order in MedAsset | PharmaFlow → MedAsset (E2) | Should |

Out of scope: shared accounts, patient data, syncing catalogs or users, other equipment types.

## 2. Systems

| System | Owner | API base URL | Repository (private) |
|--------|-------|--------------|----------------------|
| PharmaFlow | Maria | `https://gnomo.fe.up.pt/~up202603524/pharmaflow/public/api/v1` | github.com/ssmaria03/pharmaflow |
| MedAsset | Iara | `https://gnomo.fe.up.pt/~up202400750/medasset/api/v1` | github.com/iaraalexandra60-alt/MedAsset |

Verified by Iara: the FEUP server supports URL rewriting, custom HTTP headers and outgoing HTTPS requests.
Both work on an `assignment-3` branch.

## 3. Shared vocabulary

### 3.1 Department codes (used in every API call)
Each app keeps its own names; the APIs only use these codes.

| Code | PharmaFlow ward | MedAsset department |
|------|-----------------|---------------------|
| `ICU`  | ICU | Intensive Care Unit |
| `CARD` | Cardiology | Cardiology |
| `ED`   | Emergency (added in A3) | Emergency Department |
| `ONC`  | Oncology | Oncology (added in A3) |
| `RAD`  | — | Radiology |
| `IM`, `SURG`, `PED`, `ORTH`, `NEURO` | Internal Medicine, Surgery, Pediatrics, Orthopedics, Neurology | — (future development) |

### 3.2 Equipment type
`infusion_pump` only (new `type` field in MedAsset). Other MedAsset types are out of scope.

### 3.3 Medications that require an infusion pump (PharmaFlow)
New field `medications.requires_equipment` (NULL or `'infusion_pump'`), set explicitly per medication:
Ceftriaxone 1 g vial, Vancomycin 1 g vial, Sodium chloride 0.9% 500 ml bag, Heparin 25,000 IU/5 ml vial
(new), Insulin 100 IU/ml vial (new). An order "requires a pump" if at least one of its lines does.

### 3.4 Order statuses counted as demand
`submitted`, `in_preparation`, `partially_sent`. Not sent, closed or cancelled.

## 4. Conventions (all endpoints)

1. JSON, UTF-8, `snake_case` fields; times in ISO 8601 with offset.
2. **Authentication:** header `X-API-Key`. Each provider issues one key to the other app. Keys live only in
   `config.local.php` (never in git) and are exchanged privately. Missing or wrong key → `401`.
3. **Errors:** `{"error": {"code": "...", "message": "..."}}` with the matching status:
   400 `invalid_parameter` · 401 `unauthorized` · 404 `unknown_department` / `unknown_equipment` ·
   405 `method_not_allowed` · 422 `validation_failed` (+ `fields`) · 500 `internal_error`.
4. **Versioning:** `/api/v1/` in every path. Adding optional fields is not breaking; renaming/removing is (`/v2/`).
5. **Callers:** timeout 3 s. On timeout, network error, 401 or 5xx the caller keeps working and shows
   "Equipment status unavailable right now" / "Medication demand unavailable right now". Failures are logged
   without the key.

## 5. Endpoints

### E1 — `GET /equipment` · provider MedAsset (implemented by Iara)
Query: `department` (required, code), `type` (optional).

`GET /api/v1/equipment?department=ICU&type=infusion_pump` → **200**
```json
{
  "department": { "code": "ICU", "name": "Intensive Care Unit" },
  "type": "infusion_pump",
  "counts": { "total": 2, "available": 2, "unavailable": 0 },
  "equipment": [
    { "code": "EQ-0001", "name": "Infusion Pump", "type": "infusion_pump",
      "department": "ICU", "location": "ICU Room 3", "available": true },
    { "code": "EQ-0007", "name": "Infusion Pump", "type": "infusion_pump",
      "department": "ICU", "location": "ICU Room 2", "available": true }
  ]
}
```
- Unknown department → **404** `unknown_department`. Known department, no matching equipment → **200**,
  zero counts, empty list. Missing `department` → 400.
- PharmaFlow treats 404 for a ward MedAsset doesn't have (e.g. `IM`) as "no equipment registered", not as an error.

### E2 — `POST /fault-reports` · provider MedAsset (Should, F4)
Headers: `X-API-Key`, `Idempotency-Key: <uuid>`.
```json
{ "equipment_code": "EQ-0002",
  "description": "Screen goes black after a few minutes; alarms still sound.",
  "reported_by": { "username": "nurse.im01", "role": "nurse", "department": "ICU" },
  "source": "pharmaflow" }
```
→ **201** `{ "fault_report_id": 11, "work_order_id": 11, "work_order_state": "open", "created_at": "..." }`
- 404 `unknown_equipment`, 422 for an invalid description (exact length rule: Iara's current form).
- Same `Idempotency-Key` again → 200 with the original response, no duplicate.
- MedAsset shows "Reported via PharmaFlow by nurse.im01 (ICU)".

### E3 — `GET /equipment-demand` · provider PharmaFlow (Maria)
Query: `type` (required), `department` (optional code). Without `department`: **all departments in one call**
(for the MedAsset dashboard).

`GET /api/v1/equipment-demand?type=infusion_pump` → **200**
```json
{
  "type": "infusion_pump",
  "counted_statuses": ["submitted", "in_preparation", "partially_sent"],
  "departments": [
    { "code": "ICU", "name": "ICU", "open_orders": 2, "urgent_orders": 1,
      "medications": [
        { "name": "Vancomycin 1 g vial", "quantity_pending": 6 },
        { "name": "Sodium chloride 0.9% 500 ml bag", "quantity_pending": 20 } ] },
    { "code": "ONC", "name": "Oncology", "open_orders": 1, "urgent_orders": 0,
      "medications": [ { "name": "Ceftriaxone 1 g vial", "quantity_pending": 10 } ] }
  ],
  "total_open_orders": 3,
  "generated_at": "2026-12-16T10:42:00+00:00"
}
```
- Only departments with at least one counted order are listed (MedAsset shows 0 for the others).
- `open_orders` counts orders, not lines; `quantity_pending` = ordered − already sent.
- Unknown `type` → 200 with empty `departments`. Unknown `department` code → 404 `unknown_department`.
  Missing `type` → 400. Wrong/missing key → 401.

## 6. What users see

| App | Where | Behaviour | Other app unavailable |
|-----|-------|-----------|-----------------------|
| PharmaFlow | New order (nurse) | Pump-dependent lines show "⚠ No infusion pump available in ICU (2 unavailable)" or "✓ 2 infusion pumps available in ICU"; ordering is never blocked | "Equipment status unavailable right now" |
| PharmaFlow | My ward's orders → Ward equipment (F3) | Unit's equipment with availability; Report fault per device (F4) | Neutral message, no Report button |
| MedAsset | Manager dashboard | Per department: open medication orders needing an infusion pump, next to pump availability | "Medication demand unavailable right now" |

## 7. Test plan

| # | Risk | Test | Side |
|---|------|------|------|
| T1 | Contracts drift | Provider responses match section 5 (fields, types); consumer parses the documented examples | both |
| T2 | Other app slow/down | URL pointed at a dead/slow endpoint: page still loads, neutral message, nothing wrong saved | both |
| T3 | Authentication | No key / wrong key → 401 with error shape | both |
| T4 | Data on one side only | Ward MedAsset doesn't have (`IM`) → "no equipment registered"; department with no orders → absent from demand | both |
| T5 | Bad input | Missing/invalid parameters → 400/422 | both |
| T6 | Duplicates | Same Idempotency-Key twice → one fault report | MedAsset |
| T7 | Business rules | Demand counts only open orders and pump-dependent medications; warning only on those lines | PharmaFlow |
| T8 | End to end | Pump made unavailable in MedAsset → warning in PharmaFlow; IV order placed in PharmaFlow → demand rises in MedAsset | both |
| T9 | Regressions | All existing tests of both apps still pass | both |

## 8. Demo scenario
1. Nurse (ICU) orders Vancomycin → "✓ 2 infusion pumps available in ICU".
2. MedAsset: both ICU pumps become unavailable (fault reports).
3. Nurse orders again → "⚠ No infusion pump available in ICU".
4. MedAsset manager dashboard: "ICU: 2 open medication orders need an infusion pump" → assigns that repair first.
5. Repair completed and approved → PharmaFlow shows the pump available again.
6. Resilience: one app's URL broken → the other keeps working with the neutral message.
