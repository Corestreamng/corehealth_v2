# Imaging & Radiology Workbench

<span class="badge-role">ROLE GUARD: SUPERADMIN | ADMIN | RADIOLOGIST</span>

The **Imaging & Radiology Workbench** provides radiologists and imaging technologists with an integrated suite for managing X-Ray, Ultrasound, CT, MRI, and Mammography orders, capturing diagnostic observations, uploading images, and issuing finalized consultant reports.

---

## 1. Visual Tour: Radiology Cockpit

![Imaging & Radiology Workbench View](/images/workbenches/workbench-layout.jpg)

> [!TIP]
> The Imaging Workbench provides instant modality queue filtering and direct DICOM image inspection within a locked zero-scroll viewport.

---

## 2. Real Routes & Role Authorization

- **Primary Route**: `imaging.workbench` (`/imaging-workbench`)
- **Authoritative Role Guard**: Defined in `sidebar/_nav-radiology.blade.php` as `@hasanyrole('SUPERADMIN|ADMIN|RADIOLOGIST')`.

---

## 3. Radiology Workflow

```mermaid
flowchart TD
    A["Imaging Order Receipt (encounters.create)"] --> B["Modality Worklist (imaging.queue: X-Ray, US, CT)"]
    B --> C["Radiographer Image Capture & Upload (imaging.getAttachments)"]
    C --> D["Radiologist Evaluation & Report Generation"]
    D --> E["Consultant Dual Attestation & Approval"]
    E --> F["Integrated EHR Availability (encounters)"]
```

---

## Billing at ordering (optional)

**Objective:** let radiology start work without a separate billing step.

**Where to click:** *Hospital Configuration* → *Order Billing* → **Imaging Requests Require Billing**, then **Save Configuration**.

![Order Billing switches in Hospital Configuration](/images/workbenches/hospital-config-order-billing.png)

- **On (default):** new requests wait under **Awaiting Billing** until someone bills them.
- **Off:** each request is billed the moment the doctor, nurse or midwife orders it and goes straight to **Results**. The **Awaiting Billing** queue disappears, and comes back as **Unbilled (older requests)** only while requests made before the switch remain.
- **Payment still comes first:** an unpaid item, or an HMO item still awaiting validation, cannot be scanned until the cashier or HMO desk clears it.
- **Free-form (external) requests** are never billed and keep their own Free-Form tab.

**Handover:** the cashier sees the bill immediately in the Billing Workbench; HMO items go to the HMO desk for validation.

---

## 4. Cross-Module Data & Patient Flows

- **Doctor**: Attending clinicians view imaging reports and diagnostic summaries directly within the patient encounter history.
- **Cashier**: Cleared radiology service fees update request status to ready-for-capture.

---

## Developer Reference
👉 **[Read the Imaging Developer Reference](/developer/workbenches/imaging)**

## Trash & Dismissed
The bin button opens **Dismissed** and **Deleted** lists with who, when and why (an optional reason). **Restore** returns a dismissed scan to the stage it was at (a billed scan goes back to awaiting result, never to billing again) and a deleted scan as it was.

![Imaging trash panel](/images/workbenches/web-imaging-trash-panel.png)

## Result templates

Imaging report layouts are master templates kept under **Administration → Result Templates** and linked to each imaging service. Editing a master updates every linked service. See [Result Templates](/user-guides/workbenches/result-templates).
