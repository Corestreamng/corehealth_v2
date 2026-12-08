# Store, Accounts & Payroll Flows: Developer Reference

<span class="badge-role">GUARDS: Store workbench SUPERADMIN | ADMIN | super-admin | STORE · Batch payables SUPERADMIN | ADMIN | super-admin | ACCOUNTS · Payroll SUPERADMIN | ADMIN | HR MANAGER</span>

This page covers the plumbing behind the [Store, Accounts & Payroll Playbook](/user-guides/playbook/): how stock, credit bills and payroll post to the ledger, and the records that join them. Every posting runs in an Eloquent observer through `AccountingService::createAndPostAutomatedEntry()`; nothing here writes journals directly.

## 1. Posting rules

| Event | Debit | Credit | Where |
|---|---|---|---|
| Manual batch, **On Credit** | Inventory (1300 pharmacy / 1310 supplies / 1320 lab) | 2100 Accounts Payable + supplier sub-account `2100.SUP.{id}` | `StockBatchAccountingObserver::created` |
| Manual batch, **Petty Cash / Till** | Inventory | 1030 Petty Cash (or `payment_account_code`) | same |
| Manual batch, **Opening Stock** | Inventory | 3100 Retained Earnings | same |
| Manual batch, **Donation** (₦0) | none | none | same (skipped: no value) |
| Requisition transfer between stores booked in **different** inventory accounts | destination inventory | source inventory | `StockBatchAccountingObserver::reclassTransfer` (batch `source = transfer_in`) |
| Supplier pays a credit batch (no PO) | 2100 + supplier sub-account | bank's GL account, else 1020; 1010 for cash | `StockBatchPaymentObserver` |
| Any stock **issue** to a patient, drug chart or department | 5010 (pharmacy) / 5020 (supplies) | the issuing store's inventory account | `StockDispenseCostObserver` → `InventoryCostService::postForTransaction` |
| Bill to staff / organisation | 1130 AR Staff / 1131 AR Organisations | income | `PaymentObserver` |
| Checkout paid from the patient's account (`ACC_WITHDRAW`, method `ACCOUNT`), including an overdraft | 2200 Customer Deposits | revenue | `PaymentObserver::createPatientAccountJournalEntry` (decided by the method: Billing links the bill lines only after the payment is saved) |
| Organisation pays its bills | bank (or 1010 cash) | 1131 AR Organisations | `PaymentObserver` (`ORGANIZATION_BILL_SETTLEMENT`); organisation named on the entry by `OrganizationController@settleBill` |
| Return on an **unpaid** PO | 2100 + supplier sub-account | 1300 | `PurchaseOrderReturnObserver` (mirrors the PO receipt); paid or part-paid PO → DR 1200 supplier receivable |
| Staff bill recovered from salary | 2050 Salaries Payable | 1130 AR Staff | `PaymentObserver` (method `PAYROLL_DEDUCTION`) |
| Payroll approved | 6040 Salaries & Wages (gross) | 2050 net + each pay head's liability; deductions without one → 2050 | `PayrollBatchObserver` |
| Payroll paid | 2050 | bank | `PayrollBatchObserver` |
| Payroll expense approved (`reference_type = payroll_batch`) | none (already expensed above) | none | `ExpenseObserver` skips it |

**Cost of an issue is always the batch cost** of the batch FIFO/FEFO actually drew from. `StockUtilization` is one of `InventoryCostService::costedSources()`; it has no observer of its own. The old one priced departmental use at the catalogue buy price and posted before stock left (it posted ₦1,500 for ₦4,000 of gloves). `tests/Feature/Inventory/ExpressStockAndTallyAccountingTest::test_unbilled_stock_utilization_generates_departmental_supplies_used_journal_entry` sets a different catalogue price and fails if it is ever used again.

## 2. Tables (additive only)

| Table / column | Purpose |
|---|---|
| `stock_batch_payments` | Payments against a credit batch with no PO: `stock_batch_id`, `supplier_id`, `amount`, `payment_method` (cash, bank_transfer, cheque), `bank_id`, `payment_date`, `reference_number`, `journal_entry_id`, `paid_by` |
| `staff_bill_payroll_deductions` | A staff bill reserved for, then recovered from, a payroll: `staff_bill_id`, `staff_user_id`, `amount`, `status` (`reserved` → `deducted`, or `released`), `payroll_batch_id`, `payroll_item_id`, `payment_id`, `deducted_at` |
| `payroll_batches.recover_staff_bills` | Per batch: deduct staff bills (default on) |
| `application_status.credit_bills_require_audit` | Hospital Config: staff and organisation bills start as `pending_audit` until Ops Audit marks them audited (default on) |
| Pay head `STAFF_BILL_RECOVERY` | Deduction line on the payslip; liability account 2050 |

Migration `2026_12_07_120000_link_stock_utilization_movements_to_journals` points old departmental-use movements at the entry the retired observer posted, so the cost backfill does not cost them twice. It changes no amounts.

**Credit bills and Ops Audit.** `StaffBill` and `OrganizationBill` move themselves from `pending_audit` to `pending` when saved with `is_audited` true (model `saving` hook), so every audit path releases them: the Stamp tick (`audit.mark.stamp`), Stamp View (`audit.mark.bulk-stamp`, which also sets the bills' audit columns), resolving a query with stamp, and `audit.audit.mark-audited`. Ops Audit's Staff Receivables tab lists `StaffBill` rows (it listed bill lines and stamped them as `ProductRequest`).

**Aged receivables.** `ReportService::getAgedReceivables()` adds `organization_receivables` (each outstanding `OrganizationBill`: billed, paid, outstanding, ageing). GL Accounts leaves out 1130 and 1131 (`ReportService::RECEIVABLES_SHOWN_BY_BILL`), which are listed bill by bill; they used to be counted twice. The staff app's aged receivables shows the new section from the same endpoint. `Organization::balance` is computed from outstanding bills (there is no stored column).

**Create Payroll Batch estimate.** `hr.payroll.staff-summary` (and the custom staff list) return `staff_bill_recovery` overall, per department, per employment type and per staff member, from `StaffBillPayrollRecovery::estimateForStaff()`: audited bills' outstanding less what unpaid batches reserve, capped at net pay. The modal subtracts it from **Est. Net Payable** while `recover_staff_bills` is ticked.

**Data corrections run by migrations.** `2026_12_07_130000_name_parties_in_journal_narrations` runs `accounting:fix-narrations --apply` and `2026_12_07_130100_repost_account_checkouts_to_revenue` runs `accounting:repost-account-checkouts --apply` on `php artisan migrate`. Both skip work already done and log instead of failing the deploy.

## 3. Services

- `App\Services\SupplierBatchPayables`: `outstanding()`, `balanceOf()`, `pay()` (refuses overpayment). Balance = cost × received − approved supplier credit notes − payments.
- `App\Services\StaffBillPayrollRecovery`: `recoverableBills()`, `reservedByBill()`, `deduct()` (capped at net pay; the rest waits for the next payroll), `release()` (reject, regenerate, delete), `settle()` (on Mark Paid: one `STAFF_BILL_SETTLEMENT` payment per staff member, allocated oldest bill first).
- `App\Services\Inventory\TallyTransactionDetails`: one tally line in full: movement and value, batch, source document (requisition, bill line, prescription, utilisation, drug-chart dose, PO, return, immunisation), patient, every journal with its lines, Ops Audit status.
- `App\Support\Accounting\Narration`: how parties are named in journal narrations: patients `Surname Firstname Othername (File …)`, staff `Name (Staff EMP-…)`, suppliers, stores, HMOs. Never "Unknown". `appendToPaymentJournal()` adds a party to a payment's entry once, for records linked after the payment is posted (staff and organisation bills, organisation settlements, payroll recoveries).

## 4. Routes

| Route | Name | Controller |
|---|---|---|
| `GET /accounting/reports/batch-payables` | `accounting.reports.batch-payables` | `Accounting\SupplierBatchPaymentController@index` |
| `POST /accounting/reports/batch-payables/{batch}/pay` | `accounting.reports.batch-payables.pay` | `…@store` |
| `GET /inventory/store-workbench/tally-card/transaction/{transaction}` | `inventory.store-workbench.tally-card.transaction` | `StoreWorkbenchController@tallyTransaction` |
| `POST /audit-workbench/audit-workbench/mark-audited` | `audit.audit.mark-audited` | moves a staff/organisation bill from `pending_audit` to `pending` |
| `POST /audit-workbench/settle-bills` | `audit.settle-bills` | refuses the part of a bill already reserved for a payroll |
| `POST /hr/payroll/{payrollBatch}/mark-paid` | `hr.payroll.mark-paid` | settles the recovered staff bills |
| `api/mobile/accounting/batch-payables`, `…/{batch}/pay`, `api/mobile/store/tally-card/transaction/{transaction}` | | same controller methods |

## 5. Commands

- `php artisan accounting:fix-narrations` previews, and `--apply` writes, proper names into journal narrations that say "Unknown" (payments, HMO claim validations, PO payments). Text only; each change is audited.
- `php artisan accounting:backfill-inventory-cost` (existing) now includes departmental use.
- `php artisan accounting:repost-account-checkouts` previews, and `--apply` corrects, pay-from-account checkouts that were booked DR 2200 / CR cash or bank: each wrong entry is reversed and DR 2200 / CR revenue is posted on its original date. `--payment=<id>` limits it to chosen payments.

## 6. Staff app

The staff app's Store tally card inspector loads `tally-card/transaction/{id}` (`TallyLineDetails`). Payables has a "Credit batches (no PO)" view with Pay. The payroll sheet has the "Deduct staff bills" switch, and payslips show the recovery. See the parity table in [Native Client](/developer/native-client).

## Regression walk

`node tools/story/99_regression.js` (server on 127.0.0.1:8000, anonymised data, after the story scripts) opens every screen and window this flow uses without saving anything: tally line Details, Credit Batches and Pay, Aged Receivables tabs, Ops Audit tabs, organisation bills, dispensing history, the four checkout methods, the payroll estimate with and without staff bills, and payslips. Any page error, 5xx response or missing figure fails it.

`node tools/story/98_staff_bill_e2e.js <patient_id> <staff_user_id>` saves for real: Bill to Staff at checkout, checks the bill waits for audit and its journal names the staff member, stamps it in Ops Audit, then checks the Create Payroll Batch estimate deducts exactly that amount. It stops before creating a batch.
