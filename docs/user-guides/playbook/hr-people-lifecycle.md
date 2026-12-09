# Act 6: People, from Leave to Exit and Payroll

**Who:** HR manager (`HR MANAGER`), the staff member through **Staff Workspace** (ESS), a payroll approver (`PAYROLL APPROVER`) and the accountant (`ACCOUNTS`).
**Where:** Human Resources → Leave, Discipline, Payroll, Import; Staff Workspace → My Disciplinary.

This act follows people the way the earlier acts followed stock: one record at a time, from the first click to the ledger. Every figure below was produced by running it on the web and in the staff app.

```mermaid
flowchart LR
  L[Leave request<br/>notice, balance, overlap] --> A[Supervisor / HR approve<br/>reject, cancel, recall]
  Q[Disciplinary query] --> R[Staff replies<br/>in My Disciplinary] --> D{HR decision}
  D -->|warning| W[Closed]
  D -->|suspension| S[Login off → lifted]
  D -->|termination| T[Access revoked → exit completed]
  T --> E[Final settlement expense]
  P[Salary profiles] --> B[Payroll batch] --> G[Submit → Approve → Paid]
  G --> J[6040 / 2050 / 1010]
```

## 1. Leave: the rules are checked before anyone approves

**Where:** Human Resources → Leave → **Leave Requests** → **New Request**.

![Leave Requests](/images/workbenches/playbook/hr-leave-requests.jpg)

![New Leave Request](/images/workbenches/playbook/hr-leave-new.jpg)

| Field | Required | Notes |
|---|---|---|
| Staff | Yes | Searchable list of staff |
| Leave Type | Yes | Annual Leave: 30 days a year, 14 days' notice, 12 months of service |
| Start / End Date | Yes | Start cannot be in the past; end cannot be before start |
| Reason | Yes | Up to 1,000 characters |
| Relief Staff | Optional | Cannot be the person asking |
| Handover Notes, Contact During Leave | Optional | |

What the system refuses, with the message the user sees:

| Try | Answer |
|---|---|
| Empty form | Each required field is named |
| Start date in the past, or end before start | The date field is flagged |
| Starting in 2 days | "This leave type requires at least 14 days notice." |
| 43 days against 30 | "Insufficient leave balance. Available: 30 days, Requested: 43 days." |
| Dates overlapping an existing request | "You have an existing leave request that overlaps with these dates." |

**Example:** Ekanem Bala asks for Fri 8 – Tue 12 January 2027. The weekend does not count, so the request is **3 days**. Created by HR it skips the supervisor stage ("Auto-approved (created by HR)") and waits for **HR final approval**; approving an already approved request, or approving before the supervisor stage, is refused with its reason and the page shows that reason, not "success". **Recall** needs a reason (here: "Ward emergency") and puts the request in **Recalled**.

**Next:** staff see their own requests in **My Leave** and can cancel one that is still pending; supervisors decide in **Team Approvals**.

## 2. Discipline: query, reply, decision

**Where:** Human Resources → Discipline → **Disciplinary** → **Issue Query**.

![Disciplinary Queries](/images/workbenches/playbook/hr-disciplinary.jpg)

![Issue Disciplinary Query](/images/workbenches/playbook/hr-query-new.jpg)

Three queries were issued to the demo doctor, then answered from **My Disciplinary** (only the queried staff member can reply; HR cannot answer for them):

| Query | Subject | Decision | Result |
|---|---|---|---|
| DQ2026000012 | Late to ward round | Warning | Closed |
| DQ2026000013 | Medication error | Suspension, paid, 5 days | Suspension created, login off |
| DQ2026000014 | Falsified record | Termination, involuntary, misconduct | Termination created, access revoked |

The rules around the decision:

- A decision before the reply is refused: "This query is not ready for a decision."
- **Suspension** needs the type (paid/unpaid), the number of days and the start date. **Termination** needs the type, reason category, notice date and a last working day on or after it.
- Only a newly issued query can be deleted ("Only newly issued queries can be deleted"); a closed one cannot be decided again or edited.

## 3. Suspension and exit

![Staff Suspensions](/images/workbenches/playbook/hr-suspensions.jpg)

**Lift** a suspension from its row. Lifting restores the account only while the person is still suspended. A second lift answers "This suspension is already lifted", and a suspension lifted after the person was terminated leaves them terminated.

![Staff Terminations](/images/workbenches/playbook/hr-terminations.jpg)

**Complete exit** (the green tick) records clearance, the exit interview and the final payment. Entering a **final settlement** of ₦150,000 creates a salaries expense (EXP-2026-0003, status pending) for **Accounts** to approve.

## 4. Payroll for the month

**Where:** Human Resources → Payroll → **Create Payroll Batch**; the batch → **Submit**, **Approve**, **Mark as Paid**.

Batch PAY2026120005 pays two staff for February 2027:

| Staff | Gross | Deductions | Net |
|---|---|---|---|
| Ekanem Bala | 250,000 | 11,250 | 238,750 |
| Bitrus Esther Sunday | 265,000 | 12,000 | 253,000 |
| **Total** | **515,000** | **23,250** | **491,750** |

![Payroll batch details](/images/workbenches/playbook/hr-payroll-batch.jpg)

The ledger after approval and payment:

| Entry | Debit | Credit |
|---|---|---|
| JE-202612-0047 approval | 6040 Salaries & Wages Expense 515,000 | 2050 Salaries Payable 491,750 and 23,250 (deductions) |
| JE-202612-0048 payment (cash) | 2050 Salaries Payable 491,750 | 1010 Cash in Hand 491,750 |

The linked expense (EXP2026120004, ₦491,750) is approved by Accounts and **posts nothing more**, so the salaries are counted once.

What the system refuses:

| Try | Answer |
|---|---|
| Work period ending before it starts; a month not written as year-month | The field is flagged |
| **Custom** selection with nobody chosen (or **By Department** with no department) | "The staff ids field is required when selection mode is custom." No batch is made |
| A staff member without a salary profile | Left out: three chosen, two paid |
| Staff who already have payroll for the month | The web and the app ask which Draft payrolls to replace; the rest are skipped |
| Approving or paying a draft; submitting twice; deleting a submitted batch; reverting an approved one | Refused with the stage in the message (HTTP 422) |
| **Reject** without a reason | "comments" is required |
| **Mark as Paid** with no source, or a bank transfer with no bank | "Please select the payment source" / "Please select a bank for bank transfer payments." |

The staff app now asks for the bank on a transfer too. Staff bills come off net pay as in [Act 5](/user-guides/playbook/payroll-recovery).

## 5. Bringing staff in by file

**Where:** Human Resources → **Import** → **Download Template**, fill it in, choose a mode, **Import Staff Data**.

![Master Staff Import](/images/workbenches/playbook/hr-import-result.jpg)

A plain CSV works (the template itself uploads). Rows are matched by **Employee Number**, then email. A row for an unknown person in **update** mode, or a row without a name, is skipped and listed as a warning ("Row 2: Staff 'Nobody Ghost' not found for update."); nothing is created by mistake. The qualification and training imports follow the same rules. Anything that is not `.xlsx`, `.xls` or `.csv` is refused.

## 6. Who can do what

A user with **only the HR MANAGER role** (not an admin) opens every HR page and saves every HR form above. Two things need another role on purpose, to keep payroll approval apart from payroll preparation:

- **Approve**, **Reject** and **Mark as Paid** on a payroll batch need `payroll-batch.approve` / `payroll-batch.reject`: `PAYROLL APPROVER`, `ADMIN` or `SUPERADMIN`.
- **Team Approvals** and **Team Calendar** are for unit and department heads.

## 7. The same story in the staff app

The staff app (Human Resources) runs the same rules, because it calls the same controllers: a refused action shows its message, a required field shows "Required", and every list loads. The staff app also does the leave balance set-up, the CSV exports and imports, the leave-calendar clashes and the duplicate-payroll question. The forms carry the web's fields: **Relief staff** on a leave request, and the full set of limits on a leave type.

![New leave request in the staff app](/images/workbenches/playbook/hr-native-leave-new.jpg)

![New leave type in the staff app](/images/workbenches/playbook/hr-native-leave-type-new.jpg)

![Disciplinary queries in the staff app](/images/workbenches/playbook/hr-native-disciplinary.jpg)

![Leave calendar in the staff app](/images/workbenches/playbook/hr-native-calendar.jpg)

![Suspend staff with optional disciplinary query link in the staff app](/images/workbenches/playbook/hr-native-suspend.jpg)

Compared with the web it still lacks the items listed in [Staff App: HR API](/developer/native-client-hr).

## What the end-to-end run found and fixed

| Found | Fixed |
|---|---|
| Lifting a suspension reactivated a staff member terminated meanwhile, and could be done twice | Lift once; restore only while suspended |
| A custom payroll selection with nobody chosen paid everyone | Required for custom and department modes |
| Creating a batch after deleting the month's last draft failed on a duplicate batch number | Deleted batches are counted |
| Plain CSV files, including the template, were refused | Checked by extension |
| A refused leave approval showed "success" on the web | The web HR routes answer JSON errors like the app |
| Leave Requests: the New Request button did nothing (a second copy of jQuery wiped select2) | Duplicate script removed |
| Duplicate-staff dialog: avatars "EUNDEFINED", "-6 New Staff" | Initials and counts fixed |
| A duplicate grade level and step returned a SQL error | A validation message |
| Nine `/create` and `/edit` addresses returned a server error | They open the list |
| Native Mark paid had no bank picker; several web fields were missing in the app | Added |
