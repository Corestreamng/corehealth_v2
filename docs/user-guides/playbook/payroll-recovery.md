# Act 5: Payroll Recovers the Staff Bill

**Who:** HR manager (`HR MANAGER`) runs payroll; an approver approves it; the accountant (`ACCOUNTS`) approves the payroll expense.
**Where:** Human Resources → **Payroll**; Store / Inventory → **Expenses** (or Accounting → Expenses).

## 1. Create January's payroll with "Deduct staff bills" on

**Where:** Payroll → **Create Payroll Batch**.

| Field | Required | Notes |
|---|---|---|
| Payroll Month | Yes | January 2027 |
| Work Period Start / End | Yes | Sets the pro-rata factor in **Days Summary** |
| Description | Optional | "January 2027 salaries" |
| Deduct staff bills | On by default | Audited staff bills come off net pay as **Staff Bill Recovery** |
| Staff Selection Mode | Yes | All Staff, By Department or Custom Selection |

![Create Payroll Batch](/images/workbenches/playbook/payroll-create-batch.jpg)

The figures at the bottom include staff bills while **Deduct staff bills** is ticked: **Total Deductions** shows "incl. ₦28,700 staff bills" and **Est. Net Payable** is ₦1,615,950 − ₦28,700 = **₦1,587,250**, the same as the generated batch. Untick the box and the ₦28,700 drops out of both. Each person's recovery is capped at their net pay, and an amount another unpaid batch already holds is not counted twice.

## 2. The payslip shows the recovery

**Where:** the batch → **Payslips**.

![Dung Salamatu's payslip](/images/workbenches/playbook/payroll-payslips.jpg)

| Dung Salamatu (EMP-001) | ₦ |
|---|---|
| Basic salary | 100,000 |
| Housing allowance | 4,000 |
| **Gross** | **104,000** |
| PAYE | −3,000 |
| Staff Bill Recovery (bill #442, Obi Sunday) | −28,700 |
| **Net pay** | **72,300** |

Rules the system follows:

- Only **audited** staff bills are deducted. One still awaiting audit stays for a later payroll.
- The recovery never exceeds net pay. Any remainder waits for the next payroll.
- While the batch is unpaid, the amount is **reserved**. Accounts cannot also take cash for that part of the bill, and Aged Receivables shows it as "In payroll".
- Rejecting, regenerating or deleting the batch frees the bills again.

## 3. Submit, approve, mark as paid

**Submit** (HR) → **Approve** (approver). On approval the salary cost is booked:

| JE 85269 (January 2027 salaries) | Debit | Credit |
|---|---|---|
| 6040 Salaries & Wages Expense (gross, 8 staff) | 1,689,000 | |
| 2050 Salaries Payable: net pay | | 1,587,250 |
| 2050 Salaries Payable: staff bill recovery | | 28,700 |
| 2050 Salaries Payable: PAYE and other deductions | | 73,050 |

Check: ₦1,587,250 + ₦28,700 + ₦73,050 = ₦1,689,000.

**Mark as Paid** asks for the **Payment Source**: Bank Transfer (choose the bank) or Cash.

![Mark as Paid](/images/workbenches/playbook/payroll-mark-paid.jpg)

Only banks linked to a ledger account are listed. Accounts sets the link on the bank's record (Accounting → Banks).

On Mark as Paid:

- Salaries leave the bank. JE 85270: **DR 2050 ₦1,587,250 / CR 1020 Bank ₦1,587,250**.
- The staff bill is settled from salary. JE 85271: **DR 2050 ₦28,700 / CR 1130 AR – Staff ₦28,700**, narrated "Recovered from salary: Dung Salamatu (Staff EMP-001) | Payroll PAY2026120003 | Staff bill(s) #442".
- Bill #442 is **Paid**, ₦0 outstanding.

Ops Audit's **Payroll Deductions** tab now shows Dung Salamatu's ₦28,700 recovered and nothing left to deduct.

![Ops Audit, Payroll Deductions](/images/workbenches/playbook/audit-payroll-deductions.jpg)

The ₦73,050 of PAYE and other deductions stays in 2050 until it is remitted through Accounting's Statutory Remittances page.

## 4. Accounts approves the payroll expense

Marking the batch paid creates an expense record for the month (category **Salaries**, reference `payroll_batch #12`), pending approval.

![Payroll expense pending](/images/workbenches/playbook/payroll-expense-pending.jpg)

The accountant clicks **Approve**. The salary cost is already in the ledger from the approval in step 3, so approving the expense posts **nothing more**: it completes the record only (the journal count was the same before and after).

![Payroll expense approved](/images/workbenches/playbook/payroll-expense-approved.jpg)

## Final status

| Item | Status at the end of the story |
|---|---|
| Apollos Technologies (supplier), credit batch PB-GLV-2612 | ₦10,000 still to pay |
| Gloves: Central 4,240 · Ward 10,944 | Every movement on the tally card, each with its details and journals |
| Paracetamol: Pharmacy batch PB-PCM-2612 | 630 left |
| Uche Yusuf | Paid cash ₦200 |
| Apollos Technologies (organisation), bill #2 | Audited; ₦15,000 paid; ₦5,735 owed |
| Lawal Esther Joseph | Account −₦71,100 (Patient Overdrafts, Current) |
| Dung Salamatu, staff bill #442 | Audited, recovered from January salary, Paid |
| January payroll PAY2026120003 | Paid; expense approved |

Back to the [playbook overview](./).
