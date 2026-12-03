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
   - Restocking for uncollected items, damage write-offs with automatic GL expense entries (`DR Inventory Loss`, `CR Inventory Asset`).
3. **Over-The-Counter Supermarket Checkout**:
   - Rapid retail sales for walk-in buyers with barcode scanner support.

---

## Billing at ordering (optional)

**Where to click:** *Hospital Configuration* → *Order Billing* → **Prescriptions Require Billing**, then **Save Configuration**.

![Order Billing switches in Hospital Configuration](/images/workbenches/hospital-config-order-billing.png)

- **On (default):** the pharmacist sets the quantity and bills each prescription.
- **Off:** the prescriber must set the quantity in packs (for example 2 Boxes + 3 Strips); a prescription without one is not accepted. It is billed when ordered and lands directly in **Dispense**. Prescriptions copied in bulk (treatment plans, re-prescribe) that carry no quantity wait under **Needs quantity** for the pharmacist.
- **Payment still comes first:** unpaid items and HMO items awaiting validation cannot be dispensed.

## Dismissed prescriptions (trash and restore)
Select items in a stage and press **Dismiss**: you may type a **reason** (recorded with who dismissed it and when). Dispensed items cannot be dismissed. Dismissed items leave the queue and sit in the **Dismissed** panel (the round bin button at the bottom right): search by patient, file number or product, tick **Only the selected patient**, page through the list, and press **Restore**. A restored prescription returns to the stage it was at: billed items wait to be dispensed, unbilled items wait to be billed.

![Dismissed panel on the Pharmacy workbench](/images/workbenches/web-pharmacy-dismissed-panel.png)

## 4. Cross-Module Data & Patient Flows

- **Doctor (`encounters.create`)**: Doctor prescription orders post directly to the pharmacy prescription queue.
- **Billing (`billing.workbench`)**: Payments cleared at the cashier update prescription readiness from unpaid to ready-for-dispense.
- **Store (`inventory.store-workbench.index`)**: Stock replenishment requisitions transfer batches from the Central Store to the Dispensary.

---

## Developer Reference
👉 **[Read the Pharmacy & Dispensary Developer API Reference](/developer/workbenches/pharmacy)**

## What stays in your hands (the bag and the dispense cart)
Items you tick are only ever for the patient on screen. They are cleared when you open another patient, when you leave the patient (queue, Returns, Damages, Stock or Summary reports), after a bill or dispense succeeds, and with **Esc** or **Clear**. The dispense cart is rebuilt from your ticked items every time it opens, so an earlier patient's items can never be dispensed by mistake. If someone else bills, pays, dispenses or dismisses an item while you hold it, it drops out of your selection at the next refresh and you are told.

## My Transactions (the Transactions Console)
**My Transactions** opens the shared Transactions Console. Everyone gets **What I did**: your stages here (**Billed by me**, **Dispensed by me**, **Returns I raised**) with your counts, a *where is it now* filter (needs my attention, waiting on others, done), department and category totals that filter the list, and one row per item. Staff with biller rights (for example an administrator) also see **My Transactions** (money collected) and **Manage Transactions**, exactly as on the Billing and Reception workbenches.

![What I did](/images/workbenches/pharmacy-console-what-i-did.png)

