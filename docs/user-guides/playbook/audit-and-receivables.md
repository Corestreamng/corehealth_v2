# Act 4: Ops Audit and Receivables

**Who:** Auditor (`AUDITOR` / `AUDIT`); accountant (`ACCOUNTS`).
**Where:** Internal Audit → **Audit Workbench** → **1. Receivables & Debtors**; Accounting → Reports → **Aged Receivables**; the organisation's **Outstanding Bills** page (HMO → Billing Organizations).

With **Audit Staff & Organisation Bills Before They Become Receivables** on (Hospital Config), the two credit bills from Act 3 start as **Awaiting audit**. Nobody can deduct a staff bill from salary until the auditor has checked it.

## 1. The auditor releases the staff bill

**Where:** Receivables & Debtors → **Audit Register** → **Staff Receivables**. Each row is one staff bill: the staff member (with staff number), the patient it was for (with file number), the checkout payment, the amount due and its status.

![Staff bill #442 awaiting audit](/images/workbenches/playbook/audit-staff-bill-awaiting.jpg)

Click **Stamp**, tick **I confirm**, then **Stamp Records**. **Flag** instead raises a query, and a queried bill cannot be stamped until the query is resolved.

![Confirm stamp](/images/workbenches/playbook/audit-staff-bill-stamp.jpg)

The bill is now **Audited** and a **Receivable**: payroll can recover it.

![Staff bill #442 audited, now a receivable](/images/workbenches/playbook/audit-staff-bill-released.jpg)

Stamping a whole view (**Stamp View**) releases every unqueried bill in it the same way.

## 2. The organisation's bill

**Where:** the **Corporate / Retainership** tab. Apollos Technologies' bill #2 (₦20,735) is stamped the same way. The view below was taken after the part payment in step 4, so it shows ₦5,735 due.

![Organisation bill audited](/images/workbenches/playbook/audit-organisation-bill-audited.jpg)

## 3. Aged receivables: who owes what, and for how long

**Where:** Accounting → Reports → **Aged Receivables**. The top cards age everything owed: **Current**, **1-30**, **31-60**, **61-90** and **Over 90 Days**. The cards below split it by who owes it, and each has its own tab.

![Aged receivables summary](/images/workbenches/playbook/aged-receivables-summary.jpg)

| Card / tab | What it lists | In the story |
|---|---|---|
| Patient Overdrafts | Patients whose account is below zero | Lawal Esther Joseph, ₦71,100, Current |
| HMO Claims | Claims not yet remitted | |
| GL Accounts | Other receivable ledger accounts | |
| Organisations | Each organisation bill still owed: billed, paid, outstanding | Apollos Technologies, bill #2 |
| Staff Receivables | Each staff bill still owed, and how much an unpaid payroll is already deducting | Dung Salamatu, bill #442, ₦28,700 |

Staff and organisation debts are listed **bill by bill** in their own tabs. Their control accounts (1130 and 1131) are not added again under GL Accounts, so the total counts each debt once.

![The overdraft, Current](/images/workbenches/playbook/aged-receivables-overdraft.jpg)

![Dung Salamatu's staff bill](/images/workbenches/playbook/aged-receivables-staff.jpg)

## 4. The organisation pays part of its bill

**Where:** HMO → **Billing Organizations** → open Apollos Technologies → **View All Bills**, or **Settle** on the Organisations tab of Aged Receivables. Tick the bills being paid, then:

| Field | Required | Notes |
|---|---|---|
| Payment Method | Yes | Cash, POS, Transfer, Cheque or Waiver |
| Bank | For POS, transfer and cheque | |
| Amount Paid | Yes | May be less than the selected total: oldest bill first |
| Discount / Waiver | Optional | Written off, not paid |
| Notes / Reference | Optional | |

Apollos Technologies pays **₦15,000** of ₦20,735 by transfer to Zenith.

![Settlement form](/images/workbenches/playbook/organisation-settlement-form.jpg)

- JE 85266: **DR 1020 Bank ₦15,000 / CR 1131 AR – Organisations ₦15,000**, narrated "Organisation: Apollos Technologies (1 bill(s), ₦15,000.00 cleared)".
- Bill #2: ₦20,735 − ₦15,000 = **₦5,735** still owed. The organisation's balance is always the sum of its unpaid bills.

![Outstanding bills after the part payment](/images/workbenches/playbook/organisation-settlement-after.jpg)

![Aged receivables, Organisations tab: billed ₦20,735, paid ₦15,000, outstanding ₦5,735](/images/workbenches/playbook/aged-receivables-organisations.jpg)

Organisation settlement used to fail every time (it tried to update a balance the system does not store). It now records the payment, and the organisation's balance is worked out from its bills.

## Handover

Dung Salamatu's ₦28,700 is an audited receivable. Next, [Act 5](./payroll-recovery): payroll takes it back.
