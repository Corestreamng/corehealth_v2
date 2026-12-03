# Imaging & Radiology Developer API Reference

<span class="badge-role">AUTHORITATIVE ROLE GUARD: SUPERADMIN | ADMIN | RADIOLOGIST</span>

## 1. Controllers & Route Contracts
- **Primary Controller**: `App\Http\Controllers\ImagingWorkbenchController`.
- **Primary Routes (`routes/web.php`)**:
  - `GET /imaging-workbench` (`imaging.workbench`) — Radiology queue and modality worklist.
  - `GET /imaging-workbench/queue` (`imaging.queue`) — Live imaging requests DataTable feed.
  - `GET /imaging-workbench/imaging-service-requests/{id}` (`imaging.getRequest`) — Single investigation details.
  - `GET /imaging-workbench/imaging-service-requests/{id}/attachments` (`imaging.getAttachments`) — Attachment and scan image viewer.

## 2. Models & Schema Fields
- `ImagingServiceRequest`: Tracks `entered_by_name`, `approved_by_name`, and modality classifications.

## Order billing switches (`lab_requires_billing`, `imaging_requires_billing`, `pharmacy_requires_billing`)
- Columns on `application_status` (default `1`), toggled in Hospital Config → *Order Billing*, exposed as `requiresBilling` in `WORKBENCH_CONFIG` and in `ClientSettings::workbench()` (`GET /api/mobile/staff/settings`).
- `App\Services\ClinicalOrderBillingService` is the single place that bills an order: `billServiceRequest()` (lab/imaging, 1 → 2), `billPrescription()` (1 → 2), `priceService()` / `priceProduct()` (tariff or standard price), `resolvePackQuantity()` (pack breakdown → base units, recomputed server-side).
- `App\Observers\ClinicalOrderAutoBillObserver` (registered in `AppServiceProvider`) bills every new `LabServiceRequest`, `ImagingServiceRequest` and `ProductRequest` at creation when its switch is off, whatever created it. Free-form orders are skipped; prescriptions are billed only when the prescriber set the quantity (`ProductRequest::$qtyFromPrescriber`, set by `ClinicalOrdersTrait::applyPrescribedQuantity`). A billing failure is logged and leaves the order in the billing queue; it never breaks the clinical save.
- Delivery still goes through `HmoHelper::canDeliverService()` (payment / HMO validation).
- With `pharmacy_requires_billing` off the prescriber's quantity is **required**: the single-add endpoints (`encounters/{e}/add-prescription`, nursing `clinical-requests/add-prescription`, maternity `enrollment/{id}/add-prescription` and its batch) return `422 {code: "qty_required"}` without `qty` or `packaging_breakdown` (free-form `FF_` items excepted). The orders kit therefore keeps a new medication as a **draft row** and POSTs it only when the first pack quantity is entered; later changes travel with the debounced dose `PUT` (`packaging_breakdown`) and re-price the bill while it is unpaid (`ClinicalOrderBillingService::repriceUnpaidPrescription`, `quantityEditable`).
- Tests: `tests/Feature/ClinicalOrders/RequiresBillingSettingsTest.php`.

## 3. Testing Verification
```bash
vendor/bin/phpunit tests/Feature/Imaging/
```

👉 **[Read User Story Guide for Imaging](/user-guides/workbenches/imaging)**

## Result templates

Imaging services use the same V1 master templates and links as the laboratory: see [Laboratory API → Result templates](/developer/workbenches/laboratory#result-templates-v1-master-templates-and-links).
