# Pharmacy & Dispensary Workbench

<span class="badge-role">ROLE GUARD: SUPERADMIN | ADMIN | PHARMACIST</span>

The **Pharmacy Workbench** coordinates outpatient and inpatient prescription fulfillment, FIFO batch selection, automated stock replenishment, inventory damage write-offs, and over-the-counter supermarket sales.

---

## 1. Visual Tour: High-Density Dispensary Cockpit

![Pharmacy Dispensary Workbench View](/images/workbenches/workbench-layout.jpg)

> [!TIP]
> The Pharmacy Workbench displays active prescriptions, FIFO batch recommendations, and live stock counts within a locked zero-scroll viewport.

---

## 2. Real Routes & Role Authorization

- **Primary Route**: `pharmacy.workbench` (`/pharmacy-workbench`)
- **Authoritative Role Guard**: Defined in `sidebar/_nav-pharmacy.blade.php` as `@hasanyrole('SUPERADMIN|ADMIN|PHARMACIST')`.

---

## 3. Dispensary Workflow & FIFO Control

```mermaid
flowchart TD
    A["Prescription Arrival in Queue (pharmacy.prescription-queue)"] --> B["Pharmacist reviews Dosage & Drug Interactions"]
    B --> C["FIFO Batch Allocation<br/>(Auto-suggests earliest expiring batch)"]
    C --> D["Payment Verification / HMO Clearance"]
    D --> E["Dispense Medication & Print Thermal Drug Labels (pharmacy.dispense)"]
    E --> F["Three-Tier Stock Sync<br/>(stock_batches &rarr; store_stocks &rarr; stocks)"]
    F --> G["Double-Entry Cost of Sales JEs Posted"]
```

### Key Capabilities:
1. **Three-Tier Stock Synchronization**:
   - Every dispense deducts from `stock_batches`, updates `store_stocks`, and recalculates master `stocks`.
2. **Pharmacy Returns & Damages**:
   - Restocking for uncollected items and damage write-offs with automatic GL expense entries (`DR Inventory Loss`, `CR Inventory Asset`), supporting packaging-level selection and live base-unit calculation.
3. **Over-The-Counter Supermarket Checkout**:
   - Rapid retail sales for walk-in buyers with barcode scanner support.

---

## Working a patient: the shelf and the till

**Clinical objective:** bill, adjust and dispense a patient's prescriptions in one place, without pop-ups.

**Where to click:** *Pharmacy* → open a patient → **Checkout**. The left side is the **shelf** (stage tabs **Billing**, **Pending**, **Ready to Dispense**, **History**). The right side is the **till**. On a phone the till is the round bar at the bottom: tap it to open it as a sheet.

1. **Pick items on the shelf.** Every tab groups items by the day they were prescribed (*Today*, *Yesterday*, then the date). Tick single items, or tick **Mark all** on a day to bag that whole day. You can also scan a barcode or type a product code in the scan bar.
2. **Act on them in the till.** Each bagged line shows the price, who pays (patient or HMO) and its quantity:
   - **Quantity (pencil):** set it in packs, for example *1 Tin + 5 tablet*, with a stepper per pack size. The total in base units and the new price show before you press **Apply**. A reason is optional. Billed items can change only while unpaid (and before HMO validation).
   - **Change price** (items still to bill): type the unit price and a reason, then **Apply**.
   - **Substitute** (items to bill, or billed and unpaid): search the product to give instead, set the quantity and a reason, then **Substitute**.
   - **×** takes a line out of the till. It does not change the prescription.
3. **Bill.** With items to bill in the till, the main button reads **Bill N item(s)**. Billed items move to **Pending** until paid or validated by the HMO.
4. **Dispense.** Ready items show the stock in your store and the batch that will be used (oldest first; **Change** picks another batch). Press **Dispense N item(s)**, then **Confirm dispense** in the till.
5. **Dismiss** (till footer): a red panel asks for an optional reason and dismisses everything in the till.
6. **Scrollable till & compact footer:** When many items are bagged, the till caps at 80% of the screen height and scrolls its item list internally while keeping the totals and footer actions (**Bill / Dispense**, **Print**, **Dismiss**, **Clear**) pinned and visible.
7. **Free-form items** (external medications, not billed) sit on their own cards. **Dispense Free-Form** opens the quantity on the card itself: set it with **−**/**+**, then **Confirm dispense** (or **Cancel**).

   ![Free-form item: quantity and confirm on the card](/images/workbenches/pharmacy-freeform-inline-dispense.png)

An item with nothing to pay and nothing to claim (a ₦0 bill) is **Ready to Dispense** as soon as it is billed.

![Day groups on the shelf; the till refusing an item whose quantity changed](/images/workbenches/pharmacy-till-day-groups.png)

| Quantity in packs | Dispense confirm | Dismiss | Phone |
|---|---|---|---|
| ![Pack quantity editor in the till](/images/workbenches/pharmacy-till-pack-quantity.png) | ![Dispense confirmation in the till](/images/workbenches/pharmacy-till-dispense.png) | ![Dismiss panel in the till](/images/workbenches/pharmacy-till-dismiss.png) | ![The till as a sheet on a phone](/images/workbenches/pharmacy-till-phone.png) |

**The till is never out of date.** It is checked against the server whenever you switch tab, every auto-refresh and after every action. Items that someone else billed, paid, dispensed or dismissed drop out, and changed quantities are updated, each with a message. If a quantity changed just before you pressed **Confirm dispense**, nothing is dispensed: you are told and the till shows the new quantity.

**Handover:** billed items go to the cashier (**Billing workbench**) or to HMO validation; dispensed items appear under **History** and in the patient's medication records.

## Billing at ordering (optional)

**Where to click:** *Hospital Configuration* → *Order Billing* → **Prescriptions Require Billing**, then **Save Configuration**.

![Order Billing switches in Hospital Configuration](/images/workbenches/hospital-config-order-billing.png)

- **On (default):** the pharmacist sets the quantity and bills each prescription.
- **Off:** the prescriber must set the quantity in packs (for example 2 Boxes + 3 Strips); a prescription without one is not accepted. It is billed when ordered and lands directly in **Dispense**. The **Billing** tab is renamed **Needs quantity** and hidden while empty: it only holds prescriptions copied in bulk (treatment plans, re-prescribe) that carry no quantity, and older requests. Set their quantity in the till, then bill them.
- **Default quantity to 1**: Hospital Config → **Default Pharmacy Quantity to 1** (on by default). When enabled, the real prescription dispense quantity (`product_requests.qty`) defaults to 1 base unit regardless of any quantity calculated inside the structured dose string (`Qty: N`). Manual pack/quantity edits remain fully functional.
- **Payment still comes first:** unpaid items and HMO items awaiting validation cannot be dispensed.

## Dismissed prescriptions (trash and restore)
Bag items and press **Dismiss** in the till: you may type a **reason** (recorded with who dismissed it and when). Dispensed items cannot be dismissed. Dismissed items leave the queue and sit in the **Dismissed** panel (the round bin button at the bottom right): search by patient, file number or product, tick **Only the selected patient**, page through the list, and press **Restore**. A restored prescription returns to the stage it was at: billed items wait to be dispensed, unbilled items wait to be billed.

![Dismissed panel on the Pharmacy workbench](/images/workbenches/web-pharmacy-dismissed-panel.png)

## 4. Cross-Module Data & Patient Flows

- **Doctor (`encounters.create`)**: Doctor prescription orders post directly to the pharmacy prescription queue.
- **Billing (`billing.workbench`)**: Payments cleared at the cashier update prescription readiness from unpaid to ready-for-dispense.
- **Store (`inventory.store-workbench.index`)**: Stock replenishment requisitions transfer batches from the Central Store to the Dispensary.

---

## Developer Reference
👉 **[Read the Pharmacy & Dispensary Developer API Reference](/developer/workbenches/pharmacy)**

## What stays in your hands (the till)
Items you tick are only ever for the patient on screen. The till is cleared when you open another patient, when you leave the patient (queue, Returns, Damages, Stock or Summary reports), after a bill, dispense or dismiss succeeds, and with **Esc** or **Clear bag**. An earlier patient's items can never be dispensed by mistake.

## My Transactions (the Transactions Console)
**My Transactions** opens the shared Transactions Console. Everyone gets **What I did**: your stages here (**Billed by me**, **Dispensed by me**, **Returns I raised**) with your counts, a *where is it now* filter (needs my attention, waiting on others, done), department and category totals that filter the list, and one row per item. Staff with biller rights (for example an administrator) also see **My Transactions** (money collected) and **Manage Transactions**, exactly as on the Billing and Reception workbenches.

![What I did](/images/workbenches/pharmacy-console-what-i-did.png)

## Aggregate and Physical Stock Audit (staff app)
![Aggregate: Given out by category](/images/workbenches/pharmacy-aggregate-desktop.png)

**Aggregate (Dispense & Requisition):** what the store gave out or received over a period, by category, product or destination, with revenue and profit. Like the web, it is open to the roles that can see the inventory summary (administrators, store and accounts staff).
![Physical stock audit: filters, preview and CSV](/images/workbenches/pharmacy-physical-audit-desktop.png)

**Physical Stock Audit:** choose store, category, stock status (all, in stock, low, out, expiring in 90 days, expired) and a drug search; **Preview and print** shows the count sheet, **Download CSV** gives the spreadsheet version.


