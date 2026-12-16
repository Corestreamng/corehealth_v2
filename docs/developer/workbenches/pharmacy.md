# Pharmacy & Dispensary Developer API Reference

<span class="badge-role">AUTHORITATIVE ROLE GUARD: SUPERADMIN | ADMIN | PHARMACIST</span>

## 1. Controllers & Route Contracts
- **Primary Controller**: `App\Http\Controllers\PharmacyWorkbenchController`.
- **Primary Routes (`routes/web.php`)**:
  - `GET /pharmacy-workbench` (`pharmacy.workbench`) — Prescription fulfillment queue and workbench cockpit.
  - `GET /pharmacy-workbench/prescription-queue` (`pharmacy.prescription-queue`) — Active prescription DataTable feed.
  - `POST /pharmacy-workbench/dispense` (`pharmacy.dispense`) — FIFO batch dispensing action.
  - `POST /pharmacy-workbench/dispense-free-form` (`pharmacy.dispense-free-form`) — Free-form medication dispensing.
  - `GET /pharmacy-workbench/product/{id}/stock` (`pharmacy.product-stock`) — Batch stock availability query.

## 2. Models & Observers
- `StockBatch` & `StockBatchObserver`: Enforces FIFO allocation by earliest expiry date.
- `StoreStock`: Store-level batch quantity mappings (`store_stocks` table).
- `DamageReport` & `DamageReportObserver`: Posts balancing JEs (`DR 5000 Expense, CR 1200 Inventory`).

## Order billing and quantity switches (`lab_requires_billing`, `imaging_requires_billing`, `pharmacy_requires_billing`, `pharmacy_default_qty_to_one`)
- Columns on `application_status` (default `1`), toggled in Hospital Config → *Order Billing*, exposed as `requiresBilling` and `pharmacyDefaultQtyToOne` in `WORKBENCH_CONFIG` and in `ClientSettings::workbench()` (`GET /api/mobile/staff/settings`).
- `pharmacy_default_qty_to_one` (default `true`): when enabled, the real prescription dispense quantity (`product_requests.qty`) defaults to 1 base unit regardless of any quantity calculated inside the structured dose string (`Qty: N`), while manual pack/quantity edits remain fully functional.
- `App\Services\ClinicalOrderBillingService` is the single place that bills an order: `billServiceRequest()` (lab/imaging, 1 → 2), `billPrescription()` (1 → 2), `priceService()` / `priceProduct()` (tariff or standard price), `resolvePackQuantity()` (pack breakdown → base units, recomputed server-side).
- `App\Observers\ClinicalOrderAutoBillObserver` (registered in `AppServiceProvider`) bills every new `LabServiceRequest`, `ImagingServiceRequest` and `ProductRequest` at creation when its switch is off, whatever created it. Free-form orders are skipped; prescriptions are billed only when the prescriber set the quantity (`ProductRequest::$qtyFromPrescriber`, set by `ClinicalOrdersTrait::applyPrescribedQuantity`). A billing failure is logged and leaves the order in the billing queue; it never breaks the clinical save.
- Delivery still goes through `HmoHelper::canDeliverService()` (payment / HMO validation).
- With `pharmacy_requires_billing` off the prescriber's quantity is **required**: the single-add endpoints (`encounters/{e}/add-prescription`, nursing `clinical-requests/add-prescription`, maternity `enrollment/{id}/add-prescription` and its batch) return `422 {code: "qty_required"}` without `qty` or `packaging_breakdown` (free-form `FF_` items excepted). The orders kit therefore keeps a new medication as a **draft row** and POSTs it only when the first pack quantity is entered; later changes travel with the debounced dose `PUT` (`packaging_breakdown`) and re-price the bill while it is unpaid (`ClinicalOrderBillingService::repriceUnpaidPrescription`, `quantityEditable`).
- Tests: `tests/Feature/ClinicalOrders/RequiresBillingSettingsTest.php`.

## 3. Testing Verification
```bash
vendor/bin/phpunit tests/Feature/Pharmacy/FifoDispenseTest.php
vendor/bin/phpunit tests/Feature/Pharmacy/PharmacyReturnsTest.php
```

👉 **[Read User Story Guide for Pharmacy](/user-guides/workbenches/pharmacy)**

## The till (reference)
- **One place to act.** `public/js/pharmacy-till.js` (`window.PharmTill`, loaded last in `_scripts.blade.php`) renders the bag (`pharmBag` in `pharmacy-dispensing.js`) and owns every action, inline: pack quantity (`POST /pharmacy-workbench/prescription/{id}/adjust-quantity` with `packaging_breakdown`), price (`.../adjust-price`), substitute (`.../adapt`, product search `GET /pharmacy-workbench/search-products`), dismiss (`POST /product-dismiss-patient-ajax`) and dispense (`POST /pharmacy-workbench/dispense-with-batch`, store = `WORKBENCH_CONFIG.activeStoreId`, stock from `GET /pharmacy-workbench/product-batches`). The cart-review, dispense-cart, dismiss, quantity, price and adaptation modals were removed; `openQtyAdjustmentModal` / `openPriceAdjustmentModal` / `openAdaptationModal` now bag the item and open the matching till editor.
- **Packs.** Levels come from `GET /products/{id}/packagings`. `adjustBilledQuantity` accepts `packaging_breakdown` (or `new_qty`), recomputes the total with `ClinicalOrderBillingService::resolvePackQuantity`, stores `packaging_id` / `packaging_qty` / `packaging_breakdown`, and re-prices a billed bill with `ClinicalOrderBillingService::priceProduct` (tariff or standard price, keeping a price override). Same total in different packs records the packs only.
- **Day groups.** `prescBillList`, `prescPendingList`, `prescReadyList`, `prescHistoryList` (`EncounterController`) and `prescription-data` return `day` (`Y-m-d` of `created_at`, hospital time). `PharmTill.groupByDay(type)` runs in each DataTable `drawCallback` and inserts a header row with **Mark all** per day.
- **Never stale.** `PharmTill.reconcile()` fetches `GET /pharmacy-workbench/patient/{id}/prescription-data` on every stage-tab switch, every auto-refresh (even while items are ticked) and after each action; `pharmPruneBag(items)` drops items that changed stage and updates quantity / money of the rest. `dispense-with-batch` takes `expected_qty[{id}]` and refuses an item whose quantity differs (`validation_errors[].stale = true`), so a stale till never dispenses.
- **Free-form dispense** is inline on the card (`pharmacy-core.js`, `.dispense-freeform-inline-btn` → `.ff-dispense-editor`, `POST /pharmacy-workbench/dispense-free-form`); the `dispenseFreeFormModal` was removed.
- **Ready** includes a bill that owes nothing (payable ≤ 0 and claims ≤ 0, not a bundle child), as `HmoHelper::canDeliverService` already allows: `prescReadyList`, `prescription-data` (`is_ready`) and the patient's ready count. Test: `PharmacyTillActionsTest::test_a_zero_bill_is_ready_to_dispense`.
- `pharmResetCarts()` (`pharmacy-dispensing.js`) empties the bag, ticked rows and till state (`PharmTill.reset()`); it runs from `loadPatient()`, from `hideAllViews()` and after a till action.
- With `pharmacyRequiresBilling: false` in `WORKBENCH_CONFIG`, `pharmSyncBillingStage()` renames the Billing tab **Needs quantity** and hides it while empty.
- Tests: `tests/Feature/Pharmacy/PharmacyTillActionsTest.php`.
- My Transactions is the shared `admin.shared._my_transactions_modal` (`activityWorkbench = pharmacy`). The "What I did" pane is `public/js/my-activity.js` over `GET /billing-workbench/my-activity` (`ProcessedTransactionsController@activity`, stages declared in `App\Services\MyActivity\MyActivityService`). The cash tabs render only with biller rights (`ReceptionWorkbenchController::userCanBill`).
- `GET /pharmacy-workbench/prescription-queue` returns the whole list as before; with DataTables parameters (`length`, `start`, `search[value]`) it returns one page (`draw`, `recordsTotal`, `recordsFiltered`, `data`), which the staff app uses.
- **Till viewport cap & compact footer:** `layoutPharmRegister()` (`public/js/pharmacy-dispensing.js`) and `.pharm-till-body` (`public/css/pharmacy-workbench.css`) constrain the till to `min(80vh, calc(100vh - (top + 18)px))` with internal body scrolling and a compact static footer (2-column totals + single-row secondary actions).
- **Returns & Damages packaging & header contrast:** `PharmacyReturnsController` and `PharmacyDamagesController` (`public/js/pharmacy-stock.js`) support packaging-level quantities and base-unit display; `.queue-view-header` action buttons in `_returns.blade.php`, `_damages.blade.php`, and `_stock_reports.blade.php` use high-contrast button styles (`workbench-cockpit-scaling.css` also enforces a dark-text fallback for `.btn-outline-light` inside light `.queue-view-header` bars).

## Aggregate and physical audit routes (staff app)
`GET /api/mobile/pharmacy/reports/summary` and `reports/drill-down` → `InventoryReportController::getSummary|getDrillDown` with the web route's roles (`SUPERADMIN|ADMIN|super-admin|STORE|ACCOUNTS`); `reports/export-stock` → `PharmacyReportsController::exportStock` (CSV); the count sheet is `GET /api/mobile/print/pharmacy-stock` (`PharmacyReportsController::printStock`, params `store_id`, `category_id`, `stock_level`, `search`); `print/inventory-summary` is open to the `pharmacy` workspace too.
