# Act 1: Stock In and Paying the Supplier

**Who:** Store keeper (`STORE`), then the accountant (`ACCOUNTS`).
**Where:** Sidebar → Store / Inventory → **Store Workbench** → Tally Card → **Add Batch**. Then Accounting → Reports → **Aged Payables**.

Stock that arrives without a purchase order is recorded as a manual batch. What the hospital owes, or has spent, depends on how the batch was obtained, so the modal asks for the **Acquisition Type** and shows the journal it will post before you save (**Real-time ledger impact**).

## The four ways stock comes in

| Field | Required | Notes |
|---|---|---|
| Store, Product, Batch Number, Quantity | Yes | Quantity is in the chosen **Packaging Unit**; the line under it shows the base units |
| Cost Price | Yes, unless donated | Per packaging unit; the green box shows the cost per base unit that is saved |
| Acquisition Type | Yes | **On Credit (AP Debt)**, **Petty Cash / Till**, or **Opening Stock (Equity)** |
| Supplier | Yes for credit | The payable is opened in this supplier's own account |
| Mark as Donation | Optional | Cost becomes ₦0; no journal |
| Expiry Date, Batch Name, Notes | Optional | Expiry drives FEFO when stock is issued |

### 1. On credit: 200 gloves from Apollos Technologies

Two packs of 100 at ₦15,000 a pack, payable in 30 days.

![Add Stock Batch, on credit: DR 1310, CR 2100 Apollos Technologies](/images/workbenches/playbook/intake-credit.jpg)

- Unit cost = ₦15,000 ÷ 100 = **₦150** per glove; value = 200 × ₦150 = **₦30,000**.
- Journal JE 85247: **DR 1310 Inventory – Medical Supplies ₦30,000 / CR 2100 Accounts Payable ₦30,000** in Apollos Technologies' sub-account.

### 2. Petty cash: 500 syringes

Five packs of 100 at ₦3,000, paid from the petty cash float.

![Add Stock Batch, petty cash](/images/workbenches/playbook/intake-cash.jpg)

- 500 × ₦30 = **₦15,000**. JE 85248: **DR 1310 / CR 1030 Petty Cash ₦15,000**. Nothing is owed.

### 3. Donation: 100 giving sets

Tick **Mark as Donation**. The cost is ₦0, so the stock count rises but no journal is posted and nothing is owed.

![Add Stock Batch, donation at ₦0](/images/workbenches/playbook/intake-donation.jpg)

### 4. Opening stock: 1,000 paracetamol tablets in the Pharmacy

Stock found on the shelf when the system went live, counted at ₦4 a tablet.

![Add Stock Batch, opening stock](/images/workbenches/playbook/intake-opening.jpg)

- 1,000 × ₦4 = **₦4,000**. JE 85249: **DR 1300 Inventory – Pharmacy / CR 3100 Retained Earnings ₦4,000**. It is the hospital's own value brought onto the books, not a purchase.

### The tally card after intake

Open the tally card for one product to follow its running balance. The Central Store's glove card: **Stock In** 4,100 + 200 = **4,300** (cost ₦150 on the batch line). The line under it is Act 2's requisition, **Transfer Out** 4,300 − 60 = **4,240**, and its reference links to the requisition and the ward store. Every line has a **Details** button (see [Act 2](./requisitions-and-ward-use#every-tally-card-line-in-full)).

![Tally card after the intakes](/images/workbenches/playbook/tally-card-after-intake.jpg)

## Paying the supplier for a credit batch

**Who:** Accountant. **Where:** Accounting → Reports → **Aged Payables** → **Credit Batches** tab → **Pay** on the batch's row. Credit batches have no purchase order, so they are paid here, batch by batch. The summary card also shows a **Credit batches (no PO)** total.

Apollos Technologies is paid ₦20,000 of the ₦30,000 by bank transfer from Zenith.

![Pay supplier for a credit batch](/images/workbenches/playbook/pay-supplier-modal.jpg)

| Field | Required | Notes |
|---|---|---|
| Amount | Yes | Cannot exceed what is still owed on the batch (₦30,000 less earlier payments and supplier credit notes) |
| Payment method | Yes | Cash, bank transfer or cheque |
| Bank | For transfer and cheque | The bank's ledger account is credited |
| Date, reference | Date yes, reference optional | |

- JE 85250: **DR 2100 Accounts Payable (Apollos Technologies) ₦20,000 / CR 1020 Bank ₦20,000**.
- Still owed: ₦30,000 − ₦20,000 = **₦10,000**, shown against the batch and in the supplier's ageing.

![Aged payables after the part payment](/images/workbenches/playbook/aged-payables-after-payment.jpg)

## Handover

The stock now waits in the Central Store and the Pharmacy. Next, [Act 2](./requisitions-and-ward-use): the ward requests what it needs.
