# Act 3: Pharmacy and the Four Ways to Pay

**Who:** Pharmacist (`PHARMACIST`) prescribes, bills and dispenses; cashier (`BILLER` or `ACCOUNTS`) collects.
**Where:** Pharmacy → **Pharmacy Workbench**; Billing → **Billing Workbench**.

The cashier must start a billing shift first: the Billing Workbench shows **Start Your Shift** until one is open.

## 1. The pharmacist bills paracetamol

**Where:** Pharmacy Workbench → find the patient → **Checkout**. A billed item sits under **Pending** (awaiting payment) until the cashier takes payment, then moves to **Ready to Dispense**.

![Pending: awaiting payment](/images/workbenches/playbook/pharmacy-staff-billed.jpg)

| Patient | File | Tablets | Bill | Paid by |
|---|---|---|---|---|
| Uche Yusuf | 000006 | 20 | ₦200 | Cash |
| Obi Sunday | 18-34-30 | 100 | ₦1,000 | Billed to staff member Dung Salamatu |
| Lawal Esther Joseph | 16-45-25 | 50 | ₦500 | The patient's own account (overdraft) |

Ifeanyi Daniel Mercy's ward bill from Act 2 is billed to the organisation that covers the patient, Apollos Technologies.

## 2. The cashier takes payment

**Where:** Billing Workbench → find the patient → **Billing** tab → tick the items (or the header box for all) → **Process Payment**. The **Checkout** window shows the account balance, subtotal, discount and **Total Payable**, then asks for the **Payment Method**.

| Payment method | Extra field | Journal |
|---|---|---|
| Cash, POS, Transfer, Mobile | Bank for POS and transfer | DR Cash or Bank / CR Revenue |
| Bill to Organization | **Select Organization to Bill** | DR 1131 AR – Organisations / CR Revenue; an organisation bill is opened |
| Bill to Staff | **Select Staff to Bill** | DR 1130 AR – Staff / CR Revenue; a staff bill is opened |
| Pay from Account Balance | none (the balance may go below zero) | DR 2200 Customer Deposits / CR Revenue |

**Reference Number** is optional on all of them.

### Cash: Uche Yusuf

![Checkout, cash](/images/workbenches/playbook/billing-cash-modal.jpg)

- ₦200. JE 85258: **DR 1010 Cash in Hand ₦200 / CR 4000 Revenue ₦200**.

### Bill to organisation: Ifeanyi Daniel Mercy → Apollos Technologies

Everything on the patient's open bill goes to the organisation: 26 lines, ₦20,735, including the ₦1,835 from the ward in Act 2.

![The patient's 26 billing items](/images/workbenches/playbook/billing-organisation-items.jpg)

![Checkout, bill to organisation](/images/workbenches/playbook/billing-organisation-modal.jpg)

- JE 85264: **DR 1131 AR – Organisations ₦20,735 / CR 4000 Revenue ₦20,735**. The narration names the patient (with file number) and the organisation.
- Organisation bill #2 opens with ₦20,735 outstanding, status **Awaiting audit** (Act 4).

### Bill to staff: Obi Sunday → Dung Salamatu

Staff member Dung Salamatu takes responsibility for Obi Sunday's bill. All 22 open lines, ₦28,700 including the ₦1,000 of paracetamol, are charged to Dung Salamatu and later recovered from Dung Salamatu's salary.

![Obi Sunday's 22 billing items](/images/workbenches/playbook/billing-staff-items.jpg)

![Checkout, bill to staff](/images/workbenches/playbook/billing-staff-modal.jpg)

- JE 85260: **DR 1130 AR – Staff ₦28,700 / CR 4000 Revenue ₦28,700**, narrated "Patient: Obi Sunday (File 18-34-30) | Billed to Staff: Dung Salamatu (Staff EMP-001)".
- Staff bill #442 opens with ₦28,700 outstanding, status **Awaiting audit**.

### Pay from account (overdraft): Lawal Esther Joseph

The patient's account balance is ₦0. Paying all 78 lines (₦71,100) from the account takes it to **−₦71,100**: the patient now owes the hospital.

![Lawal Esther Joseph's billing items](/images/workbenches/playbook/billing-overdraft-items.jpg)

![Checkout, pay from account balance](/images/workbenches/playbook/billing-overdraft-modal.jpg)

- **DR 2200 Customer Deposits ₦71,100 / CR 4000 Revenue ₦71,100** (JE 85268). No cash moves; the debit on the patient's deposit account is what the patient owes.
- Earlier, pay-from-account checkouts were wrongly booked as cash paid out of the till. The update that fixed this also corrects the old ones when the system is upgraded: each wrong entry is reversed and re-posted (see the [developer reference](/developer/workbenches/accounting/store-accounts-payroll-flows#5-commands)). This story's entry was corrected that way: JE 85262 was reversed by JE 85267.

## 3. The pharmacist dispenses from the story's batch

Once paid (or charged), the item is **Ready to Dispense**. The pharmacist dispenses from the Pharmacy store, batch PB-PCM-2612, and it moves to **History**.

![Uche Yusuf's dispensing history](/images/workbenches/playbook/pharmacy-cash-dispensed.jpg)

![Obi Sunday: dispensed](/images/workbenches/playbook/pharmacy-staff-dispensed.jpg)

![Lawal Esther Joseph: dispensed](/images/workbenches/playbook/pharmacy-overdraft-dispensed.jpg)

**Patient Paid** is the bill line's total (₦200 for 20 tablets). It used to multiply that total by the quantity again (it showed ₦4,000).

| Dispensed | Cost at ₦4 | Cost journal (DR 5010 Cost of Pharmacy Sales / CR 1300) |
|---|---|---|
| 20 | ₦80 | JE 85259 |
| 100 | ₦400 | JE 85261 |
| 50 | ₦200 | JE 85263 |

Batch PB-PCM-2612: 1,000 in − 200 to the ward − 20 − 100 − 50 = **630 left**. The Pharmacy's paracetamol card: 2,750 − 170 = **2,580**.

## Handover

Two credit bills now wait for Ops Audit, and one patient is overdrawn. Next, [Act 4](./audit-and-receivables).
