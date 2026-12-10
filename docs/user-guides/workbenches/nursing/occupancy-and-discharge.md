# Ward Occupancy, Consumables Billing & Discharge Clearance

<span class="badge-role">ROLE GUARD: SUPERADMIN | ADMIN | super-admin | NURSE | BILLER | DOCTOR</span>

The **Ward Occupancy, Bed Census & Discharge Clearance** subsystem governs physical bed turnover, ward transfers, consumable billing, and the formal **"Patient Out"** discharge pathway that releases inpatients, settles nursing folios, and decontaminates bed spaces.

---

## 1. Visual Tour: Ward Dashboard & Bed Census

![Ward Bed Census & Dashboard](/images/workbenches/nursing-ward-occupancy.jpg)

> [!NOTE]
> The **Ward Occupancy Dashboard** provides a high-density, real-time matrix of all hospital wards (*Female Surgical*, *Male Medical*, *ICU*, *Paediatrics*). Note the live bed tiles showing occupancy status (`OCCUPIED` in blue with patient name and length of stay, `VACANT` in green, `RESERVED` in yellow, `CLEANING` in orange), ward occupancy rates, and single-click bed transfer actions.

---

## 2. Stepped Inpatient Stay & Discharge Flow

```mermaid
flowchart TD
    A["Patient Admitted to Ward (Bed Requests Queue)"] --> B["1. Bed Allocation & Ward Census Entry:<br/>Nurse assigns Bed 4 in Female Surgical Ward (Eze Halima)"]
    
    B --> C["2. Inpatient Procedures & Consumables Utilization (#procedures-tab):<br/>Nurse performs daily wound dressing & IV cannula care<br/>Multi-token search logs [Product] items & [Service] nursing care"]
    
    C --> D["3. Inter-Ward Transfer (if clinical escalation occurs):<br/>Transfers patient from General Ward to ICU via /admission/{id}/transfer-ward"]
    
    C --> E["4. Doctor Signs Inpatient Discharge Memo:<br/>Encounter marked complete -> Patient queues in Discharge Requests Queue"]
    
    E --> F["5. Nursing Discharge Protocol (Patient Out Pathway):<br/>- Review Take-Home Medications (TTOs) with patient<br/>- Deliver wound care & dietary counseling<br/>- Reconcile Nursing Billing Folio (#billing-tab)"]
    
    F --> G["6. Cashier Billing Settlement (Billing Workbench):<br/>Cashier verifies discharge clearance & issues receipt"]
    
    G --> H["7. Bed Release & Housekeeping Handover:<br/>Nurse clicks 'Complete Discharge & Release Bed'<br/>Bed status updates to CLEANING -> Housekeeper decontaminates bed space"]
```

---

## 3. Ward Occupancy, Bed Census & Ward Transfers

Efficient hospital bed management prevents emergency department holding bottlenecks:

### 1. Clinical & Operational Objective
Track physical bed space utilization in real time, assign admitted patients to verified vacant beds, and coordinate audited inter-ward transfers.

### 2. Exact UI Location / Where to Click
- Click the **Ward Dashboard** button on the quick action rail (`#btn-ward-dashboard` or route `/nursing-workbench/wards`).
- Filter by ward (e.g. `Female Surgical Ward` or `All Wards`).

### 3. Ward Bed States
- **`OCCUPIED` (Blue Tile)**: Displays occupant name, hospital file number (`14-32-97`), admission date, and current Length of Stay (ALOS e.g. `Day 2`).
- **`VACANT / AVAILABLE` (Green Tile)**: Clean, disinfected bed ready for immediate patient intake.
- **`RESERVED` (Yellow Tile)**: Held for a patient undergoing surgery in Operating Theatre.
- **`CLEANING / DIRTY` (Orange Tile)**: Released by discharged patient; awaiting housekeeping terminal cleaning.
- **`ISOLATION / MAINTENANCE` (Red Tile)**: Out of service or reserved for infectious contact precautions.

### 4. Interactive Admission Widget Popup & Inter-Ward Bed Actions
Instead of crowding the patient header with separate buttons, admitted patients show a single compact, clickable **Admission Widget** (`Ward · Bed · Day N`, wrapping cleanly on smaller screens). Clicking it opens the **Admission & Stay Details** popup displaying:
- **Stay & Bed Overview**: Ward, Bed, Daily Rate, Admission Date, Clinician, and Admission Reason.
- **Days Stayed So Far & Daily Bed Billing Progress**: Real-time `Days Stayed`, `Bed Days Billed / Days Admitted` progress bar, Next Drop Schedule, and inline **Pause / Resume Auto-Bill** or **Drop Today's Bill** controls.
- **Bills So Far (Stay Folio Breakdown)**: Real-time `Total Billed`, `HMO Covered`, `Paid`, and `Balance Due` alongside itemized category pills (`Beds`, `Services`, `Consumables`, `Lab / Imaging / Rx Orders`) and a shortcut to open the Billing Sheet.
- **Consolidated Footer Controls** (for Nurses/Midwives): **`Assign Bed`**, **`Transfer Bed`**, or **`Discharge & Release Bed`**, opening a scrollable window with the confirm button pinned cleanly in the footer. When no active admission exists and **Hospital Config → Nurse Can Admit Patient** is enabled, a single **`Admit`** control appears in the header.

### 5. Multi-Level Packaging on Consumables & Medication Chart
Both inpatient **Consumables Billing** (Sheet Mode *Mix Packs* and Tabbed Mode) and the **Nurse Medication Chart** (**Schedule Timing**, **Scheduled Administration**, and **Ward Stock Direct Administration**) support **Pharmacy-style multi-level pack steppers** (e.g., `1 Box + 2 Pack + 3 Pieces`), computing base units and live totals automatically.

---

## 4. Nursing Procedures & Consumables Utilization

![Nursing Procedures & Consumable Billing](/images/workbenches/nursing-tab-procedures.jpg)

During daily bedside care, nurses administer clinical procedures and consume ward floor supplies:

### 1. Clinical & Operational Objective
Document performed nursing procedures, record consumed materials using intelligent search, and separate inventory stock reductions (`[Product]`) from billable clinical care (`[Service]`).

### 2. Exact UI Location / Where to Click
- Click the **Procedures** tab (`#procedures-tab`) or **Clinical Requests** tab (`#clinical-requests-tab`).

> **Quantity in packs.** Every medication added here shows the same **Quantity** strip as the doctor's prescription screen (one stepper per pack size plus single units), in both dose modes. When Hospital Config → **Prescriptions Require Billing** is off, the quantity is required: the drug stays a draft (**Not ordered yet · set the quantity**) until it is set, then it is billed and goes straight to the pharmacy's Dispense list. See [Doctor clinical orders](../doctor/clinical-orders.md#b-prescribing-new-medications).

![Quantity set: billed and ready to dispense](/images/workbenches/doctor-prescription-qty-billed.png)
- In the item search bar, enter keywords using `ClinicalSearchHelper`.

### 3. Intelligent Multi-Token Search & Dual Badge Invariant
- **Typo-Resilient Multi-Token Resolution**: Typing `wound dress` instantly matches `Private ward - wound dressing kit`.
- **Dual Badge Visual Separation**:
  - **`[Product]` Badge (Green)**: Represents physical inventory items drawn from Ward Floor Stock (e.g. `Vicryl Suture Pack`, `IV Cannula 18G`, `Adhesive Dressing 10x10cm`). Consuming increments the patient's materials bill and decrements ward inventory.
  - **`[Service]` Badge (Blue)**: Represents clinical nursing care labor (e.g. `Surgical Wound Dressing Procedure`, `Urinary Catheterization Fee`, `IV Cannulation Service Fee`). Generates professional revenue without inventory decrement.

---

## 5. Patient Out: The Inpatient Discharge Clearance Protocol

![Nursing Billing & Folio Settlement](/images/workbenches/nursing-tab-billing.jpg)

When the attending surgeon certifies that the patient is clinically fit to return home:

### 1. Clinical & Operational Objective
Coordinate patient departure, counsel on take-home medications, reconcile all bedside consumables and procedures, ensure financial clearance, and release the physical bed space for new admissions.

### 2. Step-by-Step Discharge Protocol
1. **Discharge Memo Verification**:
   - The attending surgeon files the electronic discharge summary on the Doctor Workbench.
   - The patient automatically queues in the nurse's **Discharge Requests Queue** (`/nursing-workbench/queue/discharge-requests`).
2. **Take-Home Medications (TTOs) & Patient Education**:
   - Nurse inspects prescribed discharge medications (*Oral Antibiotics*, *Analgesics*).
   - Educates patient and family regarding dose schedules, red-flag symptoms (fever $>38^\circ\text{C}$, surgical wound redness, severe abdominal pain), and clinic follow-up date (7 days at Surgical Outpatient Clinic).
### 3. Nursing Billing Reconciliation & Services Rendered Sheet
Nurses open the **Billing** tab to record daily services and consumables rendered to admitted or visiting patients, and to track real-time folio accumulation. Administrators choose the default layout under **Administration → Hospital Config → Nursing & Maternity Billing Mode**:
- **Sheet Mode (Default)**: Opens a unified **Services Rendered Sheet** showing the patient's active admission (`Ward / Bed / Day`), day selector (`Today`, `Yesterday`, or any day since admission), dispensing store selector, **Product Type Filter** (`All Product Types`, `Consumable`, `Drug`, `Utility` — treating billable ward drugs alongside supplies), and a live 4-metric accumulation strip (**Selected Day**, **Total Accumulated Bill**, **HMO / Paid**, **Balance Due**) that updates instantaneously as items are staged.
  - **1-Click Daily Signing, Rich Signatures & Multi-Level Packaging**: Tap **`+`** on any service, consumable, or drug row (or search in **Quick Search** to inspect an item's live rate and stage quantities manually) to choose pack/unit sizes or mix multi-level packages with the base-unit equivalent subtext always displayed, preview projected totals and HMO coverage badges (`Express` / `Primary · Auth` / `Secondary · Auth`) immediately, then click **Sign & Bill Selected** to commit all staged items in one step with nurse signature and FIFO stock deduction. Each signed day pill displays a status icon, quantity, staff initials, and time; hovering reveals a summary tooltip, and clicking the pill opens a **Signature Details** modal with the full signatory, timestamp, payable vs. HMO claim, payment/delivery status, and an **Undo / Remove** action when eligible. Staged items and open pack steppers clear automatically after signing, and the sheet refreshes only after completed actions.
  - **Customizing the Ward Sheet**: Use **Quick Search** (filtered by the active Product Type) to find any hospital service, consumable, or drug and click **Pin** (`★`) to keep it pinned at the top while still showing the full consumables and drug catalog below. Wrongly signed items that are still unpaid and undispensed can be undone directly from the day cell (reversing consumable stock automatically).
  - **Direct Lab / Imaging & History**: Separate tabs in the same panel handle one-click Direct Lab/Imaging billing and full **Billing History**.
- **Tabbed Mode**: Uses the traditional separate **Services**, **Labs**, **Imaging**, **Consumables**, and **Billing History** tabs with Product Type filtering (`Consumable`, `Drug`, `Utility`), multi-level pack selection, and always-visible base-unit equivalent subtext.
- **Consumable Store Price vs. Medication (`Med (Tariff + Rx)`) Context**: In both **Sheet Mode** and **Tabbed Mode**, leaving **Med (Tariff + Rx)** unchecked bills the item as a **Ward Consumable at the selected store's selling price** (`Store Override` or global product price fallback), bypassing HMO drug tariffs **even for `drug`-type items** stocked on the ward (such as IV fluids or injectables). Checking **Med (Tariff + Rx)** switches the live unit rate to the **HMO Drug Tariff** (or standard drug rate), asks for a dose/frequency, and records a linked prescription entry. Pharmacy Workbench prescriptions remain unchanged on HMO tariffs.

![Nursing Billing Sheet with Store Rate and Med Context](/images/workbenches/nursing-billing-med-context.jpg)
- **Daily Bed Auto-Billing Monitor & Unified Admission Breakdown (All Views)**: Sheet Mode, Tabbed Mode, and the clickable Patient Header **Admission Widget** (`Ward · Bed · Day`) display the same synced real-time stay folio breakdown (Beds, Services, Consumables, Lab/Imaging/Rx, HMO Claims Summary, Discounts, Daily Bed Auto-Billing status/pause controls, and expandable Day-by-Day Timeline + Printable Bill) matching the **HMO Workbench Admissions Tab** and **Ops Audit Admission Details** view.

4. **Billing Workbench Financial Clearance**:
   - Cashier at Billing Workbench verifies that the HMO claim or cash co-payment has been completed and stamps the discharge slip electronically.
5. **Pre-Flight Clearance, Pending-Bill Sign-Off, Checklist & Bed Release**:
   - Clinicians and nurses open **Release Bed & Complete Discharge** from the patient header bar (also integrated into Doctor `new_encounter` Admit/Discharge when **Hospital Config → Doctor Does Full Discharge** is enabled, and directly on Nursing/Maternity when **Nurse Can Discharge Patient** is enabled).
   - The scrollable clearance window displays any unpaid stay/bed charges or pending HMO claim validations upfront while keeping **`Complete Discharge & Release Bed`** pinned in the footer so long discharge checklists never push the confirm button off-screen.
   - When urgent bed turnover is needed before settlement, checking **Sign off & release bed with pending bills** and entering a sign-off reason (with presets such as *Family settling at Cashier*, *HMO / Corporate pending*, or *Approved credit release*) releases the physical bed, records the signed-off balance and author for audit in HMO Workbench & Ops Audit, and keeps unpaid charges queued for Cashier settlement.

---

## Downstream Operational Impact
- **Zero Bed Holding Bottlenecks**: Immediate bed release upon discharge minimizes waiting times in the Emergency Room and Recovery Room.
- **Accurate Billing Audit Trail**: Dual `[Product]` / `[Service]` classification guarantees that every used dressing kit and procedure fee is captured on the final hospital statement with zero revenue leakage.

---

## Developer Reference
👉 **[Read Nursing Architecture & Controller Reference](/developer/workbenches/nursing)**  
👉 **[Read Nursing API Contracts & Route Specifications](/developer/workbenches/nursing/api-contracts)**  
👉 **[Read Nursing Database Schema & Models Reference](/developer/workbenches/nursing/database-and-models)**

