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

## 3. Models
- `Staff`: Cadre, specialization, Spatie user linkage, professional body credentials.
- `LocumPass`: Shift-bounded token with sha256 PIN hash and expiration timestamps.

👉 **[Read User Story Guide for Human Resources](/user-guides/workbenches/hr)**

