# Store, Accounts & Payroll Playbook

One month at the hospital, told as a story. Stock comes in four ways, moves to a ward and the pharmacy, is used on patients and in the department, is paid for four ways, is checked by Ops Audit, and finally comes back out of a staff member's salary. At every step you see the screen, what to fill in, the stock count and the journal the system posts.

Everything here was run on the system with anonymised test data. Every figure is from the run, and the journals are the real entries (their numbers are shown, e.g. JE 85247).

## The cast

| Person | Role in the system | What they do in the story |
|---|---|---|
| Store keeper | `STORE` | Receives stock, fulfils requisitions, reads the tally card |
| Ward nurse | `NURSE` | Requests stock for the ward, uses it on patients and in the department |
| Pharmacist | `PHARMACIST` | Prescribes, bills and dispenses paracetamol |
| Cashier | `BILLER` | Collects payment four ways in the Billing Workbench |
| Auditor | `AUDITOR` / `AUDIT` | Releases staff and organisation bills into receivables |
| Accountant | `ACCOUNTS` | Pays the supplier, reads aged payables and receivables, settles the organisation, approves the payroll expense |
| HR manager | `HR MANAGER` | Runs payroll with staff bill recovery and marks it paid |

`SUPERADMIN` and `ADMIN` can do all of it. Each workbench shows only to the roles in its sidebar section.

## The products and stores

| Product | Sale price | Stores |
|---|---|---|
| Disposable gloves | ₦350 each | Central Store → St. Mary's Ward store |
| 5 ml needles & syringes | ₦55 each | Central Store → ward |
| Giving set | ₦250 each | Central Store → ward |
| Paracetamol 500 mg | ₦10 per tablet | Pharmacy → ward and patients |

The Central Store and the ward store both keep their stock in **1310 Inventory – Medical Supplies**. The Pharmacy keeps its stock in **1300 Inventory – Pharmacy**.

## The story at a glance

```mermaid
flowchart LR
  A[Act 1<br/>Stock in: credit, cash,<br/>donation, opening stock] --> B[Act 2<br/>Requisitions to the ward;<br/>ward and departmental use]
  A --> P[Supplier paid<br/>₦20,000 of ₦30,000]
  B --> C[Act 3<br/>Pharmacy dispenses;<br/>Billing collects four ways]
  C --> D[Act 4<br/>Ops Audit releases credit bills;<br/>aged receivables; organisation pays part]
  D --> E[Act 5<br/>Payroll deducts the staff bill;<br/>payroll expense approved]
  E --> H[Act 6<br/>Leave, discipline, exit<br/>and the payroll books]
```

| Act | Page | What happens |
|---|---|---|
| 1 | [Stock in and paying the supplier](./stock-in) | Four batches: on credit, petty cash, donation, opening stock. Supplier paid in part. |
| 2 | [Requisitions and ward use](./requisitions-and-ward-use) | Two requisitions to St. Mary's Ward. Nurse bills consumables, gives a dose from ward stock, logs departmental use. Every tally card line opens in full. |
| 3 | [Pharmacy and the four ways to pay](./pharmacy-and-billing) | Cash, bill to organisation, bill to staff, pay from account (overdraft). |
| 4 | [Ops Audit and receivables](./audit-and-receivables) | Credit bills wait for audit, then become receivables. The organisation pays part. |
| 5 | [Payroll recovers the staff bill](./payroll-recovery) | The staff bill comes off the payslip and is settled when payroll is paid. |
| 6 | [People, from leave to exit and payroll](./hr-people-lifecycle) | Leave rules and approvals, discipline to suspension and exit, the payroll books (6040 / 2050 / 1010), imports, and who may do what. |

## Where the money ends up

| Account | Story movements | Net effect |
|---|---|---|
| 1310 Inventory – Medical Supplies | +30,000 gloves, +15,000 syringes, +800 paracetamol moved to the ward, −1,600 −90 −8 ward use, −4,000 departmental | +40,102 |
| 1300 Inventory – Pharmacy | +4,000 opening, −800 to the ward, −80 −400 −200 dispensed | +2,520 |
| 2100 Accounts Payable (Apollos Technologies) | +30,000 credit batch, −20,000 paid | owes ₦10,000 |
| 1030 Petty Cash | −15,000 syringes | −15,000 |
| 1020 Bank | −20,000 supplier, +15,000 organisation, −1,587,250 salaries | |
| 1010 Cash in Hand | +200 cash sale | +200 |
| 1130 AR – Staff | +28,700 billed to Dung Salamatu, −28,700 recovered from salary | 0 |
| 1131 AR – Organisations | +20,735 billed to Apollos Technologies, −15,000 paid | owes ₦5,735 |
| 2200 Customer Deposits | −71,100 paid from Lawal Esther Joseph's account (overdraft) | the patient owes ₦71,100 |
| 4000 Revenue | 200 + 20,735 + 28,700 + 71,100 | +120,735 |
| 5010 / 5020 Cost of goods and supplies used | 680 dispensed + 1,698 ward use + 4,000 departmental | +6,378 |
| 6040 Salaries & Wages | January payroll gross | +1,689,000 |

## Settings that shape the story

- **Hospital Config → Audit Staff & Organisation Bills Before They Become Receivables** (on by default). Bills charged to a staff member or an organisation wait in Ops Audit; payroll only deducts audited staff bills. With it off, they are receivables straight away.
- **Create Payroll Batch → Deduct staff bills** (on by default). Each batch can switch recovery off.

## For developers

Posting rules, tables, routes and commands behind this story: [Store, Accounts & Payroll flows](/developer/workbenches/accounting/store-accounts-payroll-flows).
