# Nursing API Contracts & Route Specifications

<span class="badge-role">AUTHORITATIVE ROLE GUARD: SUPERADMIN | ADMIN | super-admin | NURSE</span>

This reference specifies the JSON payloads, request parameters, and response structures for the core endpoints exposed under `routes/nursing_workbench.php`.

---

## 1. Shift Lifecycle Endpoints

### Start Shift
- **Route**: `POST /nursing-workbench/shift/start`
- **Controller**: `App\Http\Controllers\ShiftController@startShift`

#### Request Payload
```json
{
  "ward_id": 4,
  "shift_type": "morning",
  "notes": "Commencing Morning Shift coverage for Female Surgical Ward."
}
```

#### Success Response (`200 OK`)
```json
{
  "success": true,
  "message": "Shift started successfully.",
  "shift": {
    "id": 182,
    "user_id": 14,
    "ward_id": 4,
    "shift_type": "morning",
    "started_at": "2026-11-09 07:00:00",
    "status": "active"
  }
}
```

---

### End Shift & Handover
- **Route**: `POST /nursing-workbench/shift/end`
- **Controller**: `App\Http\Controllers\ShiftController@endShift`

#### Request Payload
```json
{
  "shift_id": 182,
  "handover_notes": "All 18 patients stable. Bed 4 Eze Halima received IV Ceftriaxone 1g at 14:00. Drain output 45ml clear serosanguinous.",
  "census_summary": {
    "total_admitted": 18,
    "transfers": 1,
    "discharges": 2,
    "critical_count": 0
  }
}
```

#### Success Response (`200 OK`)
```json
{
  "success": true,
  "message": "Shift ended and handover report drafted successfully.",
  "handover_id": 94
}
```

---

## 2. Bedside Vitals & MEWS Score Recording

### Save Vital Signs
- **Route**: `POST /nursing-workbench/vitals`
- **Controller**: `App\Http\Controllers\NursingWorkbenchController@saveVitals`

#### Request Payload
```json
{
  "patient_id": 42,
  "admission_id": 88,
  "systolic_bp": 120,
  "diastolic_bp": 80,
  "pulse_rate": 78,
  "respiratory_rate": 16,
  "temperature": 36.8,
  "oxygen_saturation": 98,
  "avpu_scale": "Alert",
  "pain_score": 2,
  "blood_glucose": 5.4,
  "notes": "Patient resting comfortably. Post-op Day 2."
}
```

#### Success Response (`200 OK`)
```json
{
  "success": true,
  "message": "Vitals recorded successfully.",
  "data": {
    "id": 512,
    "patient_id": 42,
    "mews_score": 0,
    "mews_status": "Low Risk",
    "recorded_at": "2026-11-09 14:15:00",
    "vital_summary": "BP: 120/80 mmHg | HR: 78 bpm | Temp: 36.8 °C | SpO2: 98% | MEWS: 0"
  }
}
```

---

## 3. Electronic Medication Administration (eMAR)

### Administer Dose from Schedule
- **Route**: `POST /nursing-workbench/schedule/{scheduleId}/administer`
- **Controller**: `App\Http\Controllers\NursingWorkbenchController@administerFromSchedule`

#### Request Payload
```json
{
  "batch_id": 204,
  "store_id": 2,
  "dose_given": "1g",
  "route": "Intravenous",
  "injection_site": "Left Forearm IV Cannula",
  "administered_at": "2026-11-09 14:00:00",
  "administration_notes": "Infused in 100ml Normal Saline over 30 mins. No adverse reaction observed."
}
```

#### Success Response (`200 OK`)
```json
{
  "success": true,
  "message": "Medication administered and ward stock decremented.",
  "record": {
    "id": 1024,
    "schedule_id": 412,
    "status": "administered",
    "batch_code": "LOT-CEF-2026-09",
    "stock_balance": 48
  }
}
```

---

## 4. Nurse-Initiated Clinical Orders (Auto-Save Endpoints)

### Add Single Consumable / Product
- **Route**: `POST /nursing-workbench/clinical-requests/add-prescription`
- **Controller**: `App\Http\Controllers\NursingWorkbenchController@nurseAddSinglePrescription`

#### Request Payload
```json
{
  "patient_id": 42,
  "admission_id": 88,
  "product_id": 158,
  "quantity": 1,
  "dosage": "1 cannula stat",
  "duration": 1,
  "store_id": 2
}
```

#### Success Response (`200 OK`)
```json
{
  "success": true,
  "item_id": 789,
  "item_name": "IV Cannula 20G Pink",
  "unit_price": 250.00,
  "total_price": 250.00,
  "message": "Item added to clinical request."
}
```

---

## 5. Bed Management & Ward Census

### Complete Ward Discharge & Bed Flow
- **Settings**: `application_status.nurse_can_admit` and `application_status.nurse_can_discharge` (default `true`; mirrored in `App\Support\ClientSettings::workbench()` and `ClientSettings.nurseCanAdmit` / `ClientSettings.nurseCanDischarge` in `client_app`).
- **Patient Header Bed Payload**: `Patient::activeAdmissionSummary()` attaches `is_admitted` and `admission` (`id`, `status`, `ward_id`, `ward_name`, `bed_id`, `bed_name`, `bed_label`, `daily_rate`, `days_admitted`, `admitted_date`, `auto_bed_billing_paused`, `discharged`) across Nursing, Maternity, Pharmacy, Lab, Imaging, Billing, and Reception patient detail endpoints.
- **Unified Flow Endpoints** (exposed on `nursing-workbench.*`, `api/mobile/nursing/*`, and `api/mobile/maternity/*`):
  - `POST /nursing-workbench/admit-patient` (`NursingWorkbenchController@admitPatient`) — enforces `nurse_can_admit` for nurses, creates `AdmissionRequest` + `AdmissionChecklist`, optionally assigns `bed_id`.
  - `GET /nursing-workbench/admission/{admissionId}/discharge-preview` (`NursingWorkbenchController@getDischargePreview`) — returns stay summary, unpaid bed bill blockers, `can_nurse_discharge`, `can_release_bed`, and discharge checklist.
  - `POST /nursing-workbench/admission/{admissionId}/complete-discharge` (`NursingWorkbenchController@completeDischarge`) — enforces `nurse_can_discharge` unless the admission is already in `discharge_requested` / `discharge_checklist`, optionally completes pending checklist items (`complete_checklist`), stores `discharge_reason` / `discharge_note` / `followup_instructions`, and releases the bed.

#### Request Payload (`completeDischarge`)
```json
{
  "discharge_reason": "Discharged to home",
  "discharge_note": "Surgical wound healed with primary intention.",
  "followup_instructions": "Review in surgical outpatient clinic in 7 days.",
  "complete_checklist": true
}
```

#### Success Response (`200 OK`)
```json
{
  "success": true,
  "message": "Patient discharged successfully and bed released"
}
```

---

## 6. Services Rendered Sheet & Billing Mode

Controlled by `application_status.nursing_billing_mode` (`sheet` | `tabbed`, exposed via `ClientSettings::workbench()['nursing_billing_mode']` on web and `GET /api/mobile/staff/settings` on native).

### Get Services Rendered Sheet & Live Accumulation
- **Routes**:
  - Web: `GET /nursing-workbench/patient/{patientId}/billing-sheet`, `GET /nursing-workbench/search-products?term=&product_type=consumable|drug|utility`
  - Mobile (`nursing`, `maternity`, `surgery`): `GET /api/mobile/{workspace}/patient/{patientId}/billing-sheet`, `GET /api/mobile/{workspace}/search-products?product_type=`
- **Controller / Service**: `NursingWorkbenchController@getBillingSheet` → `App\Services\NurseBillingSheetService@getSheetPayload` (loads pinned rows plus active `consumable`, `drug`, and `utility` products and nursing services with per-row `product_type`, `product_types` list, and HMO `coverage_mode` / `tariff_coverage_mode`; batched stock + HMO queries). Each `day_entries[date].entries[]` item includes rich signature metadata (`item_name`, `item_type`, `base_unit_name`, `signed_by`, `signed_initials`, `signed_at`, `signed_at_full`, `payable`, `claims`, `coverage_mode`, `validation_status`, `auth_code`, `hmo_name`, `payment_ref`, `is_medication`, `dose`, `is_paid`, `delivered`, `can_remove`) rendered as interactive pills with HTML tooltips and the `#bk-signature-modal` detail dialog in `public/js/billing-shared.js`.

### Batch Sign Sheet Items & Multi-Level Packaging
- **Routes**: `POST /nursing-workbench/billing/sign-sheet`, `POST /nursing-workbench/billing/add-consumable`, & `POST /api/mobile/{workspace}/billing/sign-sheet`
- **Payload**: `{ patient_id, store_id?, service_date?, admission_id?, scope?, items: [{ item_type: 'service'|'product', item_id, qty?, packaging_id?, packaging_breakdown?: [{ packaging_id, count }], batch_id?, is_medication?, dose? }] }`
- **Medication Chart Packaging**: `MedicationChartController@storeTiming`, `@administer`, and `@administerDirect` (`ward_stock`) accept `packaging_breakdown` / `packaging_id` via `ClinicalOrderBillingService::resolvePackQuantityOrSingle()` and persist `qty`, `packaging_id`, `packaging_qty`, `packaging_breakdown`, and `packaging_label` across `medication_schedules` and `medication_administrations`.
- **Guarantees**: Single DB transaction checking `bill-consumable-from-store` gate and aggregated stock before creating `ProductOrServiceRequest` records (with explicit unit `amount`, `admission_request_id`, `order_date`, FIFO batch deduction, and multi-level packaging base-unit conversion).

### Pin / Unpin Sheet Rows
- `POST /nursing-workbench/billing/sheet-items` (`PinSheetItem`: `nurse_billing_sheet_items`)
- `DELETE /nursing-workbench/billing/sheet-items/{id}`

### Daily Bed Auto-Billing, Pending-Bill Sign-Off & Unified Breakdown Sync
- **Routes**:
  - `GET /nursing-workbench/patient/{patientId}/bed-billing-status` (`getBedBillingStatus`, also exposed at `GET /api/mobile/{nursing,maternity}/patient/{patientId}/bed-billing-status` and `GET /api/mobile/shared/patient/{patientId}/admission-overview`) & `GET /admission-module/admission/{id}/detail` (also `GET /api/mobile/shared/admission/{id}/detail` and `OpsAuditBaseController@getRecordDetails`) — all delegate stay calculations to `NurseBillingSheetService::stayFolioForAdmission()`, keeping Patient Header Overview, HMO Workbench `#pf-tab-admissions`, and Ops Audit `admission` details identical (`stay_summary`/`folio_breakdown`, `bed_billing`, `hmo_claims`, `release_signoff`, `categories`, `timeline`).
  - `POST /nursing-workbench/admission/{admissionId}/complete-discharge` (also under `mobile/{nursing,maternity,surgery,doctor}` when `doctor_full_discharge` or `nurse_can_discharge` applies) accepts `{ pending_bills_signoff?: bool, pending_bills_signoff_reason?: string }` to release beds with pending charges/HMO claims while stamping `bed_release_signoff*` audit columns on `admission_requests` and keeping unpaid `ProductOrServiceRequest` rows queued for Cashier.
  - `POST /nursing-workbench/admission/{admissionId}/bed-billing/toggle-pause` (`{ paused: bool, reason?: string }`) & `POST /nursing-workbench/admission/{admissionId}/bed-billing/bill-today` (`DailyBedBillingService@billTodayNow`).
- **Shared-Hosting Pseudo-Cron**: `AppServiceProvider::processDailyBedBills()` delegates to `DailyBedBillingService::runDailySweepIfDue()` behind a non-blocking `storage/framework/bed_billing.lock` file lock, gated by `application_status.auto_bed_billing_enabled` (default `true`) and per-admission `auto_bed_billing_paused`.

---

## Developer Reference
👉 **[Read Nursing Developer Architecture](/developer/workbenches/nursing)**  
👉 **[Read Nursing Database Schema & Models Reference](/developer/workbenches/nursing/database-and-models)**

