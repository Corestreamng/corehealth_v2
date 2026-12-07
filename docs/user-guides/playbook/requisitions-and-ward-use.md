# Act 2: Requisitions and Ward Use

**Who:** Ward nurse (`NURSE`) requests and uses stock; store keeper (`STORE`) and pharmacist approve and fulfil.
**Where:** Store / Inventory → **Requisitions** and **My Stock**; Nursing → **Nursing Workbench**; Store Workbench → Tally Card.

## 1. The ward requests stock

St. Mary's Ward store raises two requisitions:

| Requisition | From | Items |
|---|---|---|
| REQ2026120001 | Central Store | 60 gloves, 100 syringes, 20 giving sets |
| REQ2026120002 | Pharmacy | 200 paracetamol tablets |

The issuing store sees each one under **Incoming – To Fulfil**, approves it, and fulfils it by picking the batches to issue from.

![Central Store requisition awaiting fulfilment](/images/workbenches/playbook/requisition-central-pending.jpg)

![Central Store requisition fulfilled](/images/workbenches/playbook/requisition-central-fulfilled.jpg)

| Field | Required | Notes |
|---|---|---|
| Items and quantities | Yes | The requester asks; the issuer may issue less |
| Batch per item | Yes, at fulfilment | Defaults to the earliest expiry; the issuer can choose another batch |

Each issue becomes two tally card lines: **Transfer Out** in the issuing store and **Transfer In** in the ward store, carrying the batch's cost.

**The ledger.** Central Store and the ward both keep stock in 1310, so the gloves, syringes and giving sets post **no journal**: the value only changes shelves. Paracetamol moves from the Pharmacy (1300) to the ward (1310), so the system moves its value too:

- 200 × ₦4 = ₦800. JE 85251: **DR 1310 Inventory – Medical Supplies ₦800 / CR 1300 Inventory – Pharmacy ₦800**.

![Pharmacy requisition awaiting fulfilment](/images/workbenches/playbook/requisition-pharmacy-pending.jpg)

![Pharmacy requisition fulfilled](/images/workbenches/playbook/requisition-pharmacy-fulfilled.jpg)

## 2. The nurse bills consumables to a patient

**Patient:** Ifeanyi Daniel Mercy (File 21-73-37), admitted on St. Mary's Ward.
**Where:** Nursing Workbench → open the patient → **Billing** → **Consumables**.

1. **Step 1: Select Dispensing Store**: St. Mary's Ward store.
2. **Step 2: Search Consumable**, then the quantity. The batch is picked first-in, first-out (FIFO), or you can choose one.
3. **Add Consumable**.

![Consumables tab, ward store selected](/images/workbenches/playbook/nurse-consumables-tab.jpg)

| Item | Qty | Price | Patient pays | Cost (batch used) | Cost journal |
|---|---|---|---|---|---|
| Gloves | 4 | ₦350 | ₦1,400 | 4 × ₦400 (older ward batch, FIFO) = ₦1,600 | JE 85252 |
| Giving set | 1 | ₦250 | ₦250 | donated, ₦0 | none |
| Syringes | 3 | ₦55 | ₦165 | 3 × ₦30 = ₦90 | JE 85253 |

The cost journal is posted the moment stock leaves the shelf: **DR 5020 Cost of Medical Supplies Used / CR 1310** at the cost of the batch actually used. The charge waits in Billing for the cashier (Act 3).

![Billing history with the three consumables](/images/workbenches/playbook/nurse-consumables-billed.jpg)

## 3. A dose from ward stock on the drug chart

**Where:** Nursing Workbench → **Medication Chart**. The nurse gives 2 paracetamol tablets and chooses **ward stock** as the source, so the dose comes off the ward's own shelf and is charged to the patient.

![Medication chart overview](/images/workbenches/playbook/nurse-drug-chart-ward-stock.jpg)

- Patient pays 2 × ₦10 = **₦20**. Cost 2 × ₦4 = ₦8, JE 85254: **DR 5010 Cost of Pharmacy Sales / CR 1310**.
- The patient's ward bill so far: ₦1,400 + ₦250 + ₦165 + ₦20 = **₦1,835**.

## 4. Departmental use (not billed to anyone)

**Where:** Store / Inventory → **My Stock** → choose the ward store → **Record Usage** on the product → **Department / Internal Use** → **Record Utilization**. The ward uses 10 gloves for cleaning, not for a patient.

![My Stock, St. Mary's Ward store](/images/workbenches/playbook/my-stock-ward.jpg)

![My Stock history after the use](/images/workbenches/playbook/my-stock-after-use.jpg)

- FIFO takes the older ward batch at ₦400: 10 × ₦400 = **₦4,000**. **DR 5020 Cost of Medical Supplies Used / CR 1310 ₦4,000** (JE 85257).
- The cost is always the batch's own cost, never the catalogue price. An earlier version used the catalogue price (₦150) and posted ₦1,500. That entry (JE 85255) was reversed (JE 85256) and re-costed.

## 5. The tally cards tell the whole story

| Card | Opening | In | Out | Closing |
|---|---|---|---|---|
| Central Store – gloves | 4,100 | +200 (Act 1) | −60 to the ward | **4,240** |
| Pharmacy – paracetamol | 1,950 | +1,000 (Act 1) | −200 to the ward | **2,750** (2,580 after Act 3) |
| Ward – gloves | 10,898 | +60 | −4 patient, −10 departmental | **10,944** |

![Ward glove tally card](/images/workbenches/playbook/tally-card-ward-gloves.jpg)

![Pharmacy paracetamol tally card](/images/workbenches/playbook/tally-card-pharmacy-paracetamol.jpg)

### Every tally card line in full

Each line has a **Details** button. It opens everything about that movement on one panel:

- **Movement**: type, quantity, balance before and after, value (quantity × batch cost), who and when.
- **Reference**: the requisition, bill line, prescription, departmental use or drug-chart dose behind it, with the patient's name and file number, and a link to open it.
- **Batch**: number, expiry, cost, supplier, how it was obtained.
- **Ledger**: every journal for the line, with its debit and credit lines and a link to the entry.
- **Ops Audit**: whether the line has been audited or queried.

![Details of the departmental-use line](/images/workbenches/playbook/tally-line-details-departmental.jpg)

![The same line's ledger section](/images/workbenches/playbook/tally-line-details-departmental-ledger.jpg)

The staff app's tally card inspector shows the same details.

## Handover

The ward's charges wait in Billing. Next, [Act 3](./pharmacy-and-billing): the Pharmacy dispenses and the cashier collects.
