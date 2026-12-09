# Human Resources & ESS Developer API Reference

<span class="badge-role">AUTHORITATIVE ROLE GUARD: SUPERADMIN | ADMIN | HR</span>

## 1. Controllers & Route Contracts
- **Primary Controller**: `App\Http\Controllers\HR\StaffController` and `App\Http\Controllers\LocumPassController`.
- **Primary Routes**:
  - `GET /hr/staff` (`hr.staff.index`) — Staff master and status governance.
  - `POST /hr/staff/status` (`hr.staff.update_status`) — Active, on-leave, suspended, terminated toggles.
  - `POST /locum/pass/generate` (`locum.pass.generate`) — 6-digit PIN pass generation with automated TTL.

## 2. Payroll and staff bills
- `PayrollService` deducts approved staff bills from net pay when the batch's `recover_staff_bills` is on (pay head `STAFF_BILL_RECOVERY`, capped at net pay), releases them on reject/regenerate/delete, and settles them on Mark Paid (`hr.payroll.mark-paid`).
- `PayrollBatchObserver` books approval (DR 6040 / CR 2050 and pay-head liabilities) and payment (DR 2050 / CR bank). The payroll expense approved in Accounts posts nothing more.
- The Create Payroll Batch estimate subtracts staff bill recovery (`staff_bill_recovery` from `hr.payroll.staff-summary`, via `StaffBillPayrollRecovery::estimateForStaff()`).
- Details: [Store, Accounts & Payroll flows](/developer/workbenches/accounting/store-accounts-payroll-flows).

## 3. Guards found by the end-to-end walk
Each rule below has a test in `tests/Feature/HR/HrLifecycleGuardsTest.php` and a check in `tools/story/hr/`.

| Rule | Where |
|---|---|
| A suspension can be lifted once. Lifting restores the staff member and their login only while they are still `suspended`: someone terminated, resigned or retired since stays so. The `updated` hook in `StaffSuspension` is the single place that restores them. A second lift answers 422 "already lifted". | `StaffSuspension::lift()`, `StaffSuspensionController@lift` |
| A custom or department payroll selection must name who is paid (`staff_ids` / `departments` required for that `selection_mode`). It used to create a batch for everyone. | `PayrollBatchController@store` |
| Batch numbers (`PAYyyyymmNNNN`, unique) count deleted batches, so creating a batch after deleting the month's last draft no longer collides. | `PayrollBatch::generateBatchNumber()` |
| Refusing a stage change (submit, approve of the wrong stage) is HTTP 422, not 500. | `PayrollBatchController@submit`, `@approve` |
| Imports (master, qualifications, trainings) check the file extension (`xlsx`, `xls`, `csv`). `mimes:csv` refused plain CSV (sniffed as `text/plain`), including the downloadable template. | the three import methods |
| Grade level + step is unique: a duplicate is a 422 on `step`, not a SQL error. | `GradeLevelController` |
| The web HR route group uses `mobile.json`: an AJAX post answered with a redirect and a flash `error` becomes a 422 JSON message, so a refused approval no longer toasts "success". | `routes/hr.php` |
| `GET create` / `edit` pages whose Blade view does not exist (the web uses modals) redirect to the list instead of a 500. | the HR controllers |
| `GET /hr/payroll/banks` (also `mobile/hr/payroll/banks`) lists banks with a ledger account, for the Mark paid form. | `PayrollBatchController@banks` |
| Payroll **approve** and **Mark paid** need `payroll-batch.approve`, **reject** needs `payroll-batch.reject`. `HR MANAGER` creates and submits batches; the `PAYROLL APPROVER` role (see `HrPermissionsSeeder`), `ADMIN` and `SUPERADMIN` approve. | seeder, `routes/hr.php` |

## 4. End-to-end walk
Scripts in `tools/story/hr/` drive the real UI and endpoints against the local database (anonymised data only; the demo doctor `doctor@demo.corestream.ng` is the queried staff member, because only the queried staff can respond).

| Script | What it covers |
|---|---|
| `01_web_crawl.js` | Every HR page, modal dropdown and download; page errors and 4xx/5xx. Set `HR_EMAIL` / `HR_PASSWORD` to run it as another user. |
| `02_leave.js`, `03_discipline.js`, `04_exit.js` | Leave (validation, notice, balance, overlap, approvals, recall), discipline (query, response, decisions), suspension lift, exit and final settlement |
| `05_validation_sweep.js`, `10_forms_fill.js`, `06_ui_modals.js` | Every create form empty (422 with fields), filled and saved from the real modal, errors shown on screen |
| `07_payroll.js`, `08_pay_and_books.js`, `09_expense_approval.js` | Batch create → submit → approve → paid, wrong-stage refusals, downloads, journals, expense approval posts nothing more |
| `11_imports.js`, `12_ess_registry.js` | Import with a plain CSV, ESS as the demo doctor, registry filters |
| `13_mobile_api.js`, `15_mobile_lifecycle.js` | What the staff app calls: every mobile HR GET and the refusals over JSON |
| `14_native_walk.js` | The Flutter web build of the staff app (`flutter build web`, served on port 8099): each HR destination, its New form and an empty save |

## 5. Models
- `Staff`: Cadre, specialization, Spatie user linkage, professional body credentials.
- `LocumPass`: Shift-bounded token with sha256 PIN hash and expiration timestamps.

👉 **[Read User Story Guide for Human Resources](/user-guides/workbenches/hr)**

