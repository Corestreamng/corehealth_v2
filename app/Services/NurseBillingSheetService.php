<?php

namespace App\Services;

use App\Helpers\HmoHelper;
use App\Models\AdmissionRequest;
use App\Models\HmoTariff;
use App\Models\ImagingServiceRequest;
use App\Models\LabServiceRequest;
use App\Models\NurseBillingSheetItem;
use App\Models\Patient;
use App\Models\Product;
use App\Models\ProductOrServiceRequest;
use App\Models\ProductPackaging;
use App\Models\ProductRequest;
use App\Models\Service;
use App\Models\StockBatch;
use App\Models\StockBatchTransaction;
use App\Models\Store;
use App\Models\StoreProductPrice;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;

/**
 * Builds and persists the bedside Services Rendered billing sheet for Nursing & Maternity.
 *
 * All writes run through Eloquent ProductOrServiceRequest models and StockService so the
 * existing 46+ observers (GL journals, FIFO stock, HMO tariffs, audit logs) stay intact.
 */
class NurseBillingSheetService
{
    public function __construct(
        private ClinicalOrderBillingService $orderBilling,
        private StockService $stockService,
        private DailyBedBillingService $bedBillingService,
    ) {
    }

    /**
     * Load the complete sheet payload: admission context, day columns, pinned/default/signed rows,
     * daily tallies per row, and real-time bill accumulation summary.
     */
    public function getSheetPayload(
        int $patientId,
        ?int $storeId = null,
        ?string $date = null,
        string $scope = 'all',
        ?int $admissionId = null,
        ?int $actorId = null
    ): array {
        $patient = Patient::with(['user', 'hmo.scheme'])->findOrFail($patientId);
        $admission = $this->resolveAdmission($patient->id, $admissionId);

        $today = Carbon::today();
        $selectedDate = $date ? Carbon::parse($date)->startOfDay() : $today->copy();
        if ($selectedDate->gt($today)) {
            $selectedDate = $today->copy();
        }

        $admitDate = $admission
            ? Carbon::parse($admission->bed_assign_date ?? $admission->created_at)->startOfDay()
            : null;

        if ($admitDate && $selectedDate->lt($admitDate)) {
            $selectedDate = $admitDate->copy();
        }

        $days = $this->buildDaysList($admitDate, $selectedDate, $today);
        $dayKeys = collect($days)->pluck('date')->flip();

        $billRows = $this->loadPatientBillRows($patient, $admission, $admitDate, $selectedDate);

        // Identify lab/imaging/bed rows so we keep them in summary buckets without cluttering nurse service/consumable rows
        $labBillIds = $this->linkedOrderBillIds(LabServiceRequest::class, $billRows);
        $imagingBillIds = $this->linkedOrderBillIds(ImagingServiceRequest::class, $billRows);
        $bedCatIds = $this->bedCategoryIds();
        $labCatId = (int) (appsettings('investigation_category_id', 2) ?: 2);
        $imgCatId = (int) (appsettings('imaging_category_id', 6) ?: 6);

        $summary = $this->computeSummary($billRows, $selectedDate, $labBillIds, $imagingBillIds, $bedCatIds, $labCatId, $imgCatId);
        $bedBilling = $this->bedBillingService->buildBedBillingStatus($patient, $admission, $billRows);

        // Collect all nurse-renderable signed entries grouped by key ("service:id" / "product:id") and date
        $signedByItemDate = [];
        $extraSignedDefs = [];

        foreach ($billRows as $row) {
            $rowDate = Carbon::parse($row->order_date ?? $row->created_at)->toDateString();
            $isService = (bool) $row->service_id;
            $isProduct = (bool) $row->product_id;
            if (!$isService && !$isProduct) {
                continue;
            }

            // Exclude pure lab/imaging/bed fees from the editable nursing sheet rows (still counted in summary above)
            if ($isService) {
                $catId = (int) optional($row->service)->category_id;
                if (isset($labBillIds[$row->id]) || isset($imagingBillIds[$row->id]) || in_array($catId, $bedCatIds, true) || $catId === $labCatId || $catId === $imgCatId) {
                    continue;
                }
            }

            $key = $isService ? ('service:' . $row->service_id) : ('product:' . $row->product_id);
            $payable = $row->effectivePayable();
            $delivered = (bool) $row->sale || ($row->productRequest && $row->productRequest->status >= 3);
            $breakdown = is_array($row->packaging_breakdown) ? $row->packaging_breakdown : null;
            $product = $row->productRequest ? $row->productRequest->product : null;
            $allowDecimal = $product && $product->allow_decimal_qty;
            $displayQty = $row->packaging_id && $row->packaging_qty ? (float) $row->packaging_qty : (float) ($row->qty ?? 1);
            $pkgName = null;
            $displayLabel = null;
            if (!empty($breakdown) && count($breakdown) > 1) {
                $pkgName = ClinicalOrderBillingService::formatPackBreakdownLabel($breakdown);
                $displayQty = (float) ($row->qty ?? 1);
                $displayLabel = $pkgName;
            } elseif ($row->packaging_id && $row->product && $row->product->packagings) {
                $matchedPkg = $row->product->packagings->firstWhere('id', $row->packaging_id);
                $pkgName = $matchedPkg?->name;
            }

            $entry = [
                'bill_id' => $row->id,
                'item_name' => $isService ? optional($row->service)->service_name : optional($row->product)->product_name,
                'item_type' => $isService ? 'service' : 'product',
                'base_unit_name' => $isService ? null : (optional($row->product)->base_unit_name ?? 'Piece'),
                'qty' => (float) ($row->qty ?? 1),
                'display_qty' => $displayQty,
                'display_label' => $displayLabel,
                'packaging_id' => $row->packaging_id,
                'packaging_name' => $pkgName,
                'packaging_breakdown' => $breakdown,
                'payable' => round($payable, 2),
                'claims' => round((float) ($row->claims_amount ?? 0), 2),
                'coverage_mode' => $row->coverage_mode,
                'validation_status' => $row->validation_status,
                'auth_code' => $row->auth_code,
                'hmo_name' => optional($row->hmo)->name,
                'payment_ref' => optional($row->payment)->reference_no,
                'is_medication' => (bool) $row->productRequest,
                'dose' => optional($row->productRequest)->dose,
                'signed_by_id' => $row->staff_user_id,
                'signed_by' => $row->staff_user_id ? userfullname($row->staff_user_id) : 'System',
                'signed_initials' => $this->initials($row->staff_user_id ? userfullname($row->staff_user_id) : 'SY'),
                'signed_at' => Carbon::parse($row->order_date ?? $row->created_at)->format('h:i a'),
                'signed_at_full' => Carbon::parse($row->order_date ?? $row->created_at)->format('M j, Y · h:i a'),
                'is_paid' => (bool) $row->payment_id,
                'delivered' => $delivered,
                'can_remove' => $actorId !== null && (int) $row->staff_user_id === $actorId && !$row->payment_id && !$delivered,
            ];

            if (!isset($signedByItemDate[$key][$rowDate])) {
                $signedByItemDate[$key][$rowDate] = [
                    'qty' => 0.0,
                    'display_qty' => 0.0,
                    'payable' => 0.0,
                    'claims' => 0.0,
                    'entries' => [],
                ];
            }
            $signedByItemDate[$key][$rowDate]['qty'] += $entry['qty'];
            $signedByItemDate[$key][$rowDate]['display_qty'] += $entry['display_qty'];
            $signedByItemDate[$key][$rowDate]['payable'] += $entry['payable'];
            $signedByItemDate[$key][$rowDate]['claims'] += $entry['claims'];
            $signedByItemDate[$key][$rowDate]['entries'][] = $entry;

            if (!isset($extraSignedDefs[$key])) {
                $extraSignedDefs[$key] = [
                    'item_type' => $isService ? 'service' : 'product',
                    'service' => $row->service,
                    'product' => $row->product,
                ];
            }
        }

        $catalogRows = $this->loadSheetCatalog($scope, $storeId);
        $mergedItems = $this->mergeCatalogAndSignedItems(
            $catalogRows,
            $extraSignedDefs,
            $signedByItemDate,
            $patient,
            $storeId,
            $dayKeys
        );

        return [
            'success' => true,
            'patient' => [
                'id' => $patient->id,
                'name' => $patient->user ? trim($patient->user->surname . ' ' . $patient->user->firstname . ($patient->user->othername ? ' ' . $patient->user->othername : '')) : 'Patient',
                'file_no' => $patient->file_no,
                'is_private' => HmoHelper::isPrivateHmo($patient->hmo_id),
                'hmo_name' => $patient->hmo?->name,
            ],
            'admission' => $admission ? [
                'id' => $admission->id,
                'ward' => optional(optional($admission->bed)->wardRelation)->name ?? ($admission->bed->ward ?? 'Ward'),
                'bed' => optional($admission->bed)->name ?? 'Assigned',
                'admit_date' => $admitDate->toDateString(),
                'admitted_at_label' => $admitDate->format('d M Y'),
                'day_number' => max(1, $admitDate->diffInDays($today) + 1),
            ] : null,
            'selected_date' => $selectedDate->toDateString(),
            'days' => $days,
            'summary' => $summary,
            'bed_billing' => $bedBilling,
            'has_pinned_sheet' => $catalogRows->contains(fn ($r) => (bool) ($r['is_pinned'] ?? false)),
            'product_types' => collect($mergedItems)
                ->where('item_type', 'product')
                ->pluck('product_type')
                ->filter()
                ->unique()
                ->values()
                ->all(),
            'items' => $mergedItems,
        ];
    }

    /**
     * Canonical stay-level billing breakdown & daily bed billing status shared across
     * the Patient Header Overview popup, HMO Workbench Admissions tab, and Ops Audit details.
     */
    public function stayFolioForAdmission(Patient $patient, AdmissionRequest $admission, ?Carbon $asOfDate = null): array
    {
        $admission->loadMissing([
            'bed.wardRelation',
            'preferredWard',
            'bed.service.price',
            'bedBillingPausedBy',
            'bedReleaseSignoffUser',
            'patient.hmo.scheme',
        ]);

        $today = $asOfDate ? $asOfDate->copy()->startOfDay() : Carbon::today();
        $admitDate = Carbon::parse($admission->bed_assign_date ?? $admission->created_at)->startOfDay();
        $endBound = $admission->discharge_date ? Carbon::parse($admission->discharge_date)->endOfDay() : null;
        $losEnd = $admission->discharge_date ? Carbon::parse($admission->discharge_date)->startOfDay() : $today;

        $billRows = $this->loadPatientBillRows($patient, $admission, $admitDate, $today, $endBound);

        $labBillIds = $this->linkedOrderBillIds(LabServiceRequest::class, $billRows);
        $imagingBillIds = $this->linkedOrderBillIds(ImagingServiceRequest::class, $billRows);
        $bedCatIds = $this->bedCategoryIds();
        $labCatId = (int) (appsettings('investigation_category_id', 2) ?: 2);
        $imgCatId = (int) (appsettings('imaging_category_id', 6) ?: 6);

        $staySummary = $this->computeSummary($billRows, $today, $labBillIds, $imagingBillIds, $bedCatIds, $labCatId, $imgCatId);
        $staySummary['days_stayed'] = max(1, $admitDate->diffInDays($losEnd) + 1);
        $staySummary['total_items_count'] = $billRows->count();
        $staySummary['unpaid_items_count'] = $billRows->whereNull('payment_id')->count();

        $bedBilling = $this->bedBillingService->buildBedBillingStatus($patient, $admission, $billRows);
        $hmoClaims = $this->computeHmoClaimsSummary($billRows, $patient);
        $releaseSignoff = $this->formatReleaseSignoff($admission);

        return [
            'bill_rows' => $billRows,
            'summary' => $staySummary,
            'bed_billing' => $bedBilling,
            'hmo_claims' => $hmoClaims,
            'release_signoff' => $releaseSignoff,
        ];
    }

    /**
     * Build a single-call Admission Stay & Bills Overview (bed progress + itemized stay folio totals)
     * for the clickable header Admission Widget popup across Web and Native.
     */
    public function getAdmissionOverview(Patient $patient, ?AdmissionRequest $admission): array
    {
        if (!$admission) {
            return [
                'admission' => null,
                'stay_summary' => null,
                'bed_billing' => $this->bedBillingService->buildBedBillingStatus($patient, null),
                'hmo_claims' => null,
                'release_signoff' => null,
            ];
        }

        $folio = $this->stayFolioForAdmission($patient, $admission);
        $staySummary = $folio['summary'];
        $bedBilling = $folio['bed_billing'];

        $admSummary = $patient->activeAdmissionSummary() ?: [
            'id' => $admission->id,
            'status' => $admission->admission_status ?: ($admission->bed_id ? 'admitted' : 'pending_checklist'),
            'ward_id' => $admission->bed?->ward_id ?? $admission->preferred_ward_id,
            'ward_name' => $admission->bed?->wardRelation?->name ?? ($admission->bed?->ward ?? $admission->preferredWard?->name),
            'bed_id' => $admission->bed_id,
            'bed_name' => $admission->bed?->name,
            'bed_label' => null,
            'bed' => $admission->bed?->name ?? 'N/A',
            'daily_rate' => $admission->bed ? round($admission->bed->getBillingPrice(), 2) : 0.0,
            'days_admitted' => $staySummary['days_stayed'],
            'admitted_date' => $admission->bed_assign_date ? Carbon::parse($admission->bed_assign_date)->format('d M Y') : null,
            'auto_bed_billing_paused' => (bool) ($admission->auto_bed_billing_paused ?? false),
            'reason' => $admission->admission_reason ?? $admission->note ?? 'N/A',
            'discharged' => (bool) $admission->discharged,
        ];
        $admSummary['priority'] = $admission->priority ?? 'routine';
        $admSummary['note'] = $admission->note;
        $admSummary['doctor_name'] = $admission->doctor_id ? userfullname($admission->doctor_id) : null;
        $admSummary['preferred_ward_name'] = $admission->preferredWard?->name;
        $admSummary['admitted_at_label'] = ($admission->bed_assign_date ?? $admission->created_at)
            ? Carbon::parse($admission->bed_assign_date ?? $admission->created_at)->format('d M Y, h:i a')
            : null;
        $admSummary['discharge_at_label'] = $admission->discharge_date
            ? Carbon::parse($admission->discharge_date)->format('d M Y, h:i a')
            : null;

        return [
            'admission' => $admSummary,
            'stay_summary' => $staySummary,
            'bed_billing' => $bedBilling,
            'hmo_claims' => $folio['hmo_claims'],
            'release_signoff' => $folio['release_signoff'],
        ];
    }

    public function computeHmoClaimsSummary(Collection $billRows, Patient $patient): array
    {
        $hmoClaims = [
            'pending' => 0.0,
            'approved' => 0.0,
            'rejected' => 0.0,
            'awaiting_code' => 0.0,
            'express' => 0.0,
            'total_items' => 0,
            'hmo_name' => $patient->hmo?->name,
            'hmo_no' => $patient->hmo_no ?? null,
            'scheme' => $patient->hmo?->scheme?->name,
        ];

        foreach ($billRows as $item) {
            $hmo = (float) ($item->claims_amount ?? 0);
            if ($hmo <= 0) {
                continue;
            }
            $hmoClaims['total_items']++;
            $vs = $item->validation_status ?? 'pending';
            $cm = $item->coverage_mode;

            if ($cm === 'express') {
                $hmoClaims['express'] += $hmo;
            } elseif ($vs === 'approved') {
                $hmoClaims['approved'] += $hmo;
            } elseif ($vs === 'rejected') {
                $hmoClaims['rejected'] += $hmo;
            } elseif ($vs === 'awaiting_code') {
                $hmoClaims['awaiting_code'] += $hmo;
            } else {
                $hmoClaims['pending'] += $hmo;
            }

            if (!$hmoClaims['hmo_name'] && $item->hmo) {
                $hmoClaims['hmo_name'] = $item->hmo->name ?? null;
            }
        }

        foreach (['pending', 'approved', 'rejected', 'awaiting_code', 'express'] as $k) {
            $hmoClaims[$k] = round($hmoClaims[$k], 2);
        }

        return $hmoClaims;
    }

    public function formatReleaseSignoff(AdmissionRequest $admission): array
    {
        $signedOff = (bool) ($admission->bed_release_signoff ?? false);

        return [
            'signed_off' => $signedOff,
            'reason' => $admission->bed_release_signoff_reason,
            'by_id' => $admission->bed_release_signoff_by,
            'by_name' => $admission->bed_release_signoff_by ? userfullname($admission->bed_release_signoff_by) : null,
            'at_label' => $admission->bed_release_signoff_at ? Carbon::parse($admission->bed_release_signoff_at)->format('d M Y, h:i A') : null,
            'unpaid_balance' => $admission->bed_release_unpaid_balance !== null ? round((float) $admission->bed_release_unpaid_balance, 2) : null,
        ];
    }

    /**
     * Sign & bill one or more services/consumables from the sheet atomically.
     */
    public function signSheetBatch(array $data, int $actorId): array
    {
        $patient = Patient::with(['user', 'hmo'])->findOrFail($data['patient_id']);
        $storeId = !empty($data['store_id']) ? (int) $data['store_id'] : null;
        $admissionId = !empty($data['admission_id']) ? (int) $data['admission_id'] : null;
        $admission = $this->resolveAdmission($patient->id, $admissionId);

        $serviceDate = !empty($data['service_date'])
            ? Carbon::parse($data['service_date'])
            : Carbon::today();
        $today = Carbon::today();
        if ($serviceDate->gt($today)) {
            $serviceDate = $today->copy();
        }
        $orderTimestamp = $serviceDate->isSameDay($today)
            ? Carbon::now()
            : $serviceDate->copy()->setTime(12, 0, 0);

        $items = $data['items'] ?? [];
        $hasProduct = collect($items)->contains(fn ($i) => ($i['item_type'] ?? '') === 'product');

        if ($hasProduct) {
            if (!$storeId) {
                throw new \InvalidArgumentException('Please select a dispensing store before signing consumables.');
            }
            $store = Store::findOrFail($storeId);
            $gateCheck = Gate::inspect('bill-consumable-from-store', $store);
            if ($gateCheck->denied()) {
                $ex = new \RuntimeException($gateCheck->message());
                $ex->gateDenied = true;

                throw $ex;
            }
        }

        $createdIds = [];

        DB::transaction(function () use ($items, $patient, $storeId, $admission, $orderTimestamp, $actorId, &$createdIds) {
            $productNeeds = [];
            $resolvedLines = [];

            foreach ($items as $line) {
                $type = $line['item_type'];
                $itemId = (int) $line['item_id'];
                $inputQty = (float) ($line['qty'] ?? 1);
                if ($inputQty <= 0) {
                    continue;
                }

                if ($type === 'service') {
                    $service = Service::with('price')->findOrFail($itemId);
                    $product = $service->product ?? null;
                    $allowDecimal = $product ? $product->allow_decimal_qty : false;
                    $qty = $allowDecimal ? $inputQty : max(1, (int) round($inputQty));
                    $unitPrice = (float) ($service->price->sale_price ?? 0);

                    $resolvedLines[] = [
                        'type' => 'service',
                        'service' => $service,
                        'qty' => $qty,
                        'unit_price' => $unitPrice,
                        'notes' => $line['notes'] ?? null,
                    ];
                } else {
                    $product = Product::with(['price', 'stock', 'storePrices'])->findOrFail($itemId);
                    $breakdownInput = !empty($line['packaging_breakdown']) && is_array($line['packaging_breakdown'])
                        ? $line['packaging_breakdown']
                        : null;
                    $resolved = ClinicalOrderBillingService::resolvePackQuantityOrSingle(
                        $product->id,
                        $breakdownInput,
                        !empty($line['packaging_id']) ? (int) $line['packaging_id'] : null,
                        $inputQty
                    );
                    $baseQty = $resolved['qty'];
                    $packaging = $resolved['packaging_id']
                        ? ProductPackaging::where('product_id', $product->id)->find($resolved['packaging_id'])
                        : null;
                    $isMed = !empty($line['is_medication']);
                    $unitPrice = $isMed
                        ? (float) ($product->price->current_sale_price ?? 0)
                        : $product->resolveSalePrice($storeId);

                    $productNeeds[$product->id] = ($productNeeds[$product->id] ?? 0) + $baseQty;

                    $resolvedLines[] = [
                        'type' => 'product',
                        'product' => $product,
                        'packaging' => $packaging,
                        'packaging_qty' => $resolved['packaging_qty'],
                        'packaging_breakdown' => $resolved['breakdown'],
                        'base_qty' => $baseQty,
                        'unit_price' => $unitPrice,
                        'batch_id' => !empty($line['batch_id']) ? (int) $line['batch_id'] : null,
                        'is_medication' => $isMed,
                        'dose' => $line['dose'] ?? null,
                        'notes' => $line['notes'] ?? null,
                    ];
                }
            }

            if (empty($resolvedLines)) {
                throw new \InvalidArgumentException('No valid items selected to sign.');
            }

            // Pre-verify stock totals per product before creating bills or deducting FIFO batches
            foreach ($productNeeds as $productId => $totalNeeded) {
                $available = $this->stockService->getAvailableStock($productId, $storeId);
                if ($available < $totalNeeded) {
                    $pName = Product::withoutGlobalScope('active')->find($productId)?->product_name ?? "Product #{$productId}";

                    throw new \RuntimeException("Insufficient stock for {$pName} (need {$totalNeeded}, available: {$available})");
                }
            }

            foreach ($resolvedLines as $line) {
                if ($line['type'] === 'service') {
                    /** @var Service $service */
                    $service = $line['service'];
                    $qty = $line['qty'];

                    $billReq = new ProductOrServiceRequest();
                    $billReq->user_id = $patient->user_id;
                    $billReq->patient_id = $patient->id;
                    $billReq->admission_request_id = $admission?->id;
                    $billReq->staff_user_id = $actorId;
                    $billReq->created_by = $actorId;
                    $billReq->service_id = $service->id;
                    $billReq->qty = $qty;
                    $billReq->amount = $line['unit_price'];
                    $billReq->order_date = $orderTimestamp;

                    $this->priceServiceForQty($billReq, $patient->id, $service, $qty);
                    $billReq->save();

                    $createdIds[] = $billReq->id;
                } else {
                    /** @var Product $product */
                    $product = $line['product'];
                    $baseQty = $line['base_qty'];
                    $packaging = $line['packaging'];

                    $billReq = new ProductOrServiceRequest();
                    $billReq->user_id = $patient->user_id;
                    $billReq->patient_id = $patient->id;
                    $billReq->admission_request_id = $admission?->id;
                    $billReq->staff_user_id = $actorId;
                    $billReq->created_by = $actorId;
                    $billReq->product_id = $product->id;
                    $billReq->dispensed_from_store_id = $storeId;
                    $billReq->qty = $baseQty;
                    $billReq->amount = $line['unit_price'];
                    $billReq->order_date = $orderTimestamp;
                    if ($packaging) {
                        $billReq->packaging_id = $packaging->id;
                        $billReq->packaging_qty = $line['packaging_qty'];
                    }
                    if (!empty($line['packaging_breakdown'])) {
                        $billReq->packaging_breakdown = $line['packaging_breakdown'];
                    }

                    $this->orderBilling->priceProduct(
                        $billReq,
                        $patient,
                        $product->id,
                        $product,
                        $baseQty,
                        null,
                        $storeId,
                        !empty($line['is_medication'])
                    );
                    $billReq->save();

                    if ($line['batch_id']) {
                        $this->stockService->dispenseFromBatch(
                            $line['batch_id'],
                            $baseQty,
                            ProductOrServiceRequest::class,
                            $billReq->id,
                            'Signed on services rendered sheet (manual batch)'
                        );
                    } else {
                        $this->stockService->dispenseStock(
                            $product->id,
                            $storeId,
                            $baseQty,
                            ProductOrServiceRequest::class,
                            $billReq->id,
                            'Signed on services rendered sheet (FIFO)'
                        );
                    }

                    if ($line['is_medication']) {
                        $prodReq = new ProductRequest();
                        $prodReq->product_id = $product->id;
                        $prodReq->dose = $line['dose'] ?? '';
                        $prodReq->qty = $baseQty;
                        if ($packaging) {
                            $prodReq->packaging_id = $packaging->id;
                            $prodReq->packaging_qty = $line['packaging_qty'];
                        }
                        if (!empty($line['packaging_breakdown'])) {
                            $prodReq->packaging_breakdown = $line['packaging_breakdown'];
                        }
                        $prodReq->patient_id = $patient->id;
                        $prodReq->doctor_id = $actorId;
                        $prodReq->product_request_id = $billReq->id;
                        $prodReq->status = 2;
                        $prodReq->billed_by = $actorId;
                        $prodReq->billed_date = now();
                        $prodReq->dispensed_from_store_id = $storeId;
                        $prodReq->save();
                    }

                    $createdIds[] = $billReq->id;
                }
            }
        });

        $sheet = $this->getSheetPayload(
            $patient->id,
            $storeId,
            $serviceDate->toDateString(),
            $data['scope'] ?? 'all',
            $admission?->id,
            $actorId
        );
        $sheet['signed_count'] = count($createdIds);
        $sheet['created_bill_ids'] = $createdIds;
        $sheet['message'] = count($createdIds) . ' item(s) signed and added to bill';

        return $sheet;
    }

    /**
     * Pin a service or product onto the ward Services Rendered sheet.
     */
    public function pinSheetItem(string $itemType, int $itemId, string $scope = 'all', ?string $groupLabel = null, ?int $actorId = null): NurseBillingSheetItem
    {
        if (!Schema::hasTable('nurse_billing_sheet_items')) {
            throw new \RuntimeException('Sheet configuration table has not been migrated yet.');
        }

        $query = NurseBillingSheetItem::where('item_type', $itemType)
            ->where('scope', $scope);

        if ($itemType === 'service') {
            Service::findOrFail($itemId);
            $query->where('service_id', $itemId);
        } else {
            Product::findOrFail($itemId);
            $query->where('product_id', $itemId);
        }

        $existing = $query->first();
        if ($existing) {
            $existing->update([
                'is_active' => true,
                'group_label' => $groupLabel ?: $existing->group_label,
            ]);

            return $existing->fresh();
        }

        $maxOrder = (int) NurseBillingSheetItem::max('sort_order');

        return NurseBillingSheetItem::create([
            'item_type' => $itemType,
            'service_id' => $itemType === 'service' ? $itemId : null,
            'product_id' => $itemType === 'product' ? $itemId : null,
            'scope' => $scope,
            'group_label' => $groupLabel,
            'default_qty' => 1,
            'sort_order' => $maxOrder + 1,
            'is_active' => true,
            'created_by' => $actorId,
        ]);
    }

    /**
     * Unpin a custom sheet row by ID.
     */
    public function unpinSheetItem(int $sheetItemId): void
    {
        $item = NurseBillingSheetItem::findOrFail($sheetItemId);
        $item->delete();
    }

    /**
     * Price a service POSR for $qty units, explicitly setting unit amount & zero-claims for SELF/Private.
     */
    public function priceServiceForQty(ProductOrServiceRequest $billReq, int $patientId, Service $service, int $qty = 1): void
    {
        $unitPrice = (float) ($service->price->sale_price ?? 0);
        $billReq->amount = $unitPrice;

        $this->orderBilling->priceService($billReq, $patientId, $service->id);

        // priceService populates single-unit amounts; scale cleanly by $qty
        $billReq->payable_amount = round(((float) ($billReq->payable_amount ?? $unitPrice)) * $qty, 2);
        $billReq->claims_amount = round(((float) ($billReq->claims_amount ?? 0)) * $qty, 2);
    }

    /**
     * Reverse any direct batch stock deductions tied to a consumable POSR before deleting it.
     */
    public function reverseStockForBill(ProductOrServiceRequest $bill): void
    {
        if (!$bill->product_id) {
            return;
        }

        $deductions = StockBatchTransaction::where('reference_type', ProductOrServiceRequest::class)
            ->where('reference_id', $bill->id)
            ->where('type', StockBatchTransaction::TYPE_OUT)
            ->get();

        $affectedStores = [];
        foreach ($deductions as $tx) {
            $batch = StockBatch::find($tx->stock_batch_id);
            if ($batch && $tx->qty > 0) {
                if ($batch->sold_qty >= $tx->qty) {
                    $batch->sold_qty -= $tx->qty;
                }
                $batch->addStock(
                    (int) $tx->qty,
                    StockBatchTransaction::TYPE_RETURN,
                    ProductOrServiceRequest::class,
                    $bill->id,
                    'Reversed removed nurse consumable bill #' . $bill->id
                );
                $affectedStores[$batch->store_id] = true;
            }
        }

        foreach (array_keys($affectedStores) as $storeId) {
            $this->stockService->syncStoreStock((int) $bill->product_id, (int) $storeId);
        }
    }

    public function resolveAdmission(int $patientId, ?int $admissionId = null): ?AdmissionRequest
    {
        if ($admissionId) {
            return AdmissionRequest::with(['bed.wardRelation'])
                ->where('patient_id', $patientId)
                ->find($admissionId);
        }

        return AdmissionRequest::with(['bed.wardRelation'])
            ->where('patient_id', $patientId)
            ->where('discharged', 0)
            ->where('status', 1)
            ->latest('created_at')
            ->first();
    }

    private function buildDaysList(?Carbon $admitDate, Carbon $selectedDate, Carbon $today): array
    {
        if (!$admitDate) {
            return [
                [
                    'date' => $today->toDateString(),
                    'label' => 'Today (' . $today->format('d M') . ')',
                    'short_label' => 'Today',
                    'day_number' => 1,
                    'is_today' => true,
                    'is_selected' => $selectedDate->isSameDay($today),
                ],
            ];
        }

        $totalDays = max(1, $admitDate->diffInDays($today) + 1);
        $days = [];
        $cursor = $admitDate->copy();
        for ($d = 1; $d <= $totalDays; $d++) {
            $dateStr = $cursor->toDateString();
            $days[] = [
                'date' => $dateStr,
                'label' => 'Day ' . $d . ' · ' . $cursor->format('d M'),
                'short_label' => $cursor->isSameDay($today) ? ('Today (D' . $d . ')') : ('D' . $d . ' ' . $cursor->format('d/m')),
                'day_number' => $d,
                'is_today' => $cursor->isSameDay($today),
                'is_selected' => $cursor->isSameDay($selectedDate),
            ];
            $cursor->addDay();
        }

        return $days;
    }

    private function loadPatientBillRows(Patient $patient, ?AdmissionRequest $admission, ?Carbon $admitDate, Carbon $selectedDate, ?Carbon $endBound = null): Collection
    {
        $query = ProductOrServiceRequest::with([
            'service' => fn ($q) => $q->withoutGlobalScope('active')->with(['price', 'category']),
            'product' => fn ($q) => $q->withoutGlobalScope('active')->with(['price', 'category', 'packagings']),
            'payment.user',
            'payment.bank',
            'payment.staffBill',
            'payment.organizationBill',
            'hmo',
            'validator',
            'sale',
            'productRequest',
        ])
            ->where('user_id', $patient->user_id)
            ->where('is_bundle_item', false);

        if ($admission && $admitDate) {
            $query->where(function ($q) use ($admission, $admitDate, $endBound) {
                $q->where('admission_request_id', $admission->id)
                    ->orWhere(function ($q2) use ($admitDate, $endBound) {
                        $q2->whereRaw('COALESCE(order_date, created_at) >= ?', [$admitDate->copy()->startOfDay()]);
                        if ($endBound) {
                            $q2->whereRaw('COALESCE(order_date, created_at) <= ?', [$endBound]);
                        }
                    });
            });
        } else {
            $dayStart = $selectedDate->copy()->startOfDay();
            $dayEnd = $selectedDate->copy()->endOfDay();
            $query->where(function ($q) use ($dayStart, $dayEnd) {
                $q->whereNull('payment_id')
                    ->orWhereRaw('COALESCE(order_date, created_at) BETWEEN ? AND ?', [$dayStart, $dayEnd]);
            });
        }

        return $query->orderByRaw('COALESCE(order_date, created_at) asc')->get();
    }

    private function linkedOrderBillIds(string $modelClass, Collection $billRows): array
    {
        $ids = $billRows->pluck('id')->all();
        if (empty($ids)) {
            return [];
        }

        return $modelClass::whereIn('service_request_id', $ids)
            ->pluck('service_request_id')
            ->flip()
            ->all();
    }

    private function bedCategoryIds(): array
    {
        $configured = (int) (appsettings('bed_service_category_id', 3) ?: 3);

        $ids = DB::table('service_categories')
            ->where(function ($q) use ($configured) {
                $q->where('id', $configured)
                    ->orWhere('category_name', 'like', '%bed%')
                    ->orWhere('category_name', 'like', '%admission%')
                    ->orWhere('category_name', 'like', '%ward%');
            })
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();

        if (!in_array($configured, $ids, true)) {
            $ids[] = $configured;
        }

        return $ids;
    }

    private function computeSummary(
        Collection $billRows,
        Carbon $selectedDate,
        array $labBillIds,
        array $imagingBillIds,
        array $bedCatIds,
        int $labCatId,
        int $imgCatId
    ): array {
        $gross = 0.0;
        $discountTotal = 0.0;
        $hmo = 0.0;
        $payable = 0.0;
        $paid = 0.0;
        $servicesTotal = 0.0;
        $consumablesTotal = 0.0;
        $bedTotal = 0.0;
        $ordersTotal = 0.0;
        $selectedTotal = 0.0;
        $selectedCount = 0;
        $daily = [];

        $selectedKey = $selectedDate->toDateString();

        foreach ($billRows as $row) {
            $qty = max(1, (float) ($row->qty ?? 1));
            $unitBase = (float) ($row->amount ?? 0);
            if ($unitBase <= 0) {
                $unitBase = $row->service_id
                    ? (float) optional(optional($row->service)->price)->sale_price
                    : ($row->product ? $row->product->resolveSalePrice($row->dispensed_from_store_id ? (int) $row->dispensed_from_store_id : null) : 0.0);
            }
            $rowGross = $unitBase * $qty;
            $rowDiscount = $rowGross * (((float) ($row->discount ?? 0)) / 100.0);
            $rowPayable = $row->effectivePayable();
            $rowHmo = (float) ($row->claims_amount ?? 0);
            $rowPaid = $row->payment_id ? $rowPayable : 0.0;

            $gross += $rowGross;
            $discountTotal += $rowDiscount;
            $payable += $rowPayable;
            $hmo += $rowHmo;
            $paid += $rowPaid;

            $dateKey = Carbon::parse($row->order_date ?? $row->created_at)->toDateString();
            if (!isset($daily[$dateKey])) {
                $daily[$dateKey] = ['count' => 0, 'gross' => 0.0, 'payable' => 0.0, 'hmo' => 0.0];
            }
            $daily[$dateKey]['count']++;
            $daily[$dateKey]['gross'] += $rowGross;
            $daily[$dateKey]['payable'] += $rowPayable;
            $daily[$dateKey]['hmo'] += $rowHmo;

            if ($dateKey === $selectedKey) {
                $selectedTotal += $rowPayable;
                $selectedCount++;
            }

            if ($row->product_id) {
                if ($row->productRequest) {
                    $ordersTotal += $rowPayable;
                } else {
                    $consumablesTotal += $rowPayable;
                }
            } elseif ($row->service_id) {
                $catId = (int) optional($row->service)->category_id;
                if (in_array($catId, $bedCatIds, true)) {
                    $bedTotal += $rowPayable;
                } elseif (isset($labBillIds[$row->id]) || isset($imagingBillIds[$row->id]) || $catId === $labCatId || $catId === $imgCatId) {
                    $ordersTotal += $rowPayable;
                } else {
                    $servicesTotal += $rowPayable;
                }
            }
        }

        foreach ($daily as $k => $vals) {
            $daily[$k] = [
                'count' => $vals['count'],
                'gross' => round($vals['gross'], 2),
                'payable' => round($vals['payable'], 2),
                'hmo' => round($vals['hmo'], 2),
            ];
        }

        return [
            'gross_total' => round($gross, 2),
            'discount_total' => round($discountTotal, 2),
            'hmo_covered' => round($hmo, 2),
            'patient_payable' => round($payable, 2),
            'paid_total' => round($paid, 2),
            'balance_due' => round(max(0, $payable - $paid), 2),
            'services_total' => round($servicesTotal, 2),
            'consumables_total' => round($consumablesTotal, 2),
            'bed_total' => round($bedTotal, 2),
            'clinical_orders_total' => round($ordersTotal, 2),
            'selected_date_payable' => round($selectedTotal, 2),
            'selected_date_count' => $selectedCount,
            'daily_totals' => $daily,
        ];
    }

    private function loadSheetCatalog(string $scope, ?int $storeId): Collection
    {
        $rows = collect();
        $seenKeys = [];

        if (Schema::hasTable('nurse_billing_sheet_items')) {
            $pinned = NurseBillingSheetItem::with([
                'service.price',
                'service.category',
                'product.price',
                'product.category',
                'product.packagings',
            ])
                ->where('is_active', true)
                ->whereIn('scope', array_unique(['all', $scope]))
                ->orderBy('sort_order')
                ->orderBy('id')
                ->get();

            foreach ($pinned as $item) {
                if ($item->item_type === 'service' && $item->service) {
                    $seenKeys['service:' . $item->service->id] = true;
                    $rows->push([
                        'sheet_item_id' => $item->id,
                        'item_type' => 'service',
                        'service' => $item->service,
                        'product' => null,
                        'group_label' => $item->group_label ?: (optional($item->service->category)->category_name ?? 'Nursing Services'),
                        'default_qty' => $item->default_qty ?: 1,
                        'is_pinned' => true,
                        'source' => 'sheet',
                    ]);
                } elseif ($item->item_type === 'product' && $item->product) {
                    $seenKeys['product:' . $item->product->id] = true;
                    $rows->push([
                        'sheet_item_id' => $item->id,
                        'item_type' => 'product',
                        'service' => null,
                        'product' => $item->product,
                        'group_label' => $item->group_label ?: 'Consumables & Supplies',
                        'default_qty' => $item->default_qty ?: 1,
                        'is_pinned' => true,
                        'source' => 'sheet',
                    ]);
                }
            }
        }

        // Load full active consumables catalog (in-stock at selected store first, then remaining consumables)
        $inStockMap = [];
        if ($storeId) {
            $inStockIds = StockBatch::where('store_id', $storeId)
                ->active()
                ->hasStock()
                ->distinct()
                ->pluck('product_id')
                ->toArray();
            $inStockMap = array_flip($inStockIds);
        }

        $products = Product::with(['price', 'category', 'packagings'])
            ->where('status', 1)
            ->orderBy('product_name')
            ->get()
            ->sortBy(function ($prod) use ($inStockMap) {
                $type = strtolower((string) ($prod->product_type ?: 'consumable'));
                $typeRank = match ($type) {
                    'consumable', 'utility' => 0,
                    default => 1,
                };
                $inStockRank = isset($inStockMap[$prod->id]) ? 0 : 1;

                return $typeRank . '_' . $inStockRank . '_' . strtolower((string) $prod->product_name);
            });

        foreach ($products as $prod) {
            if (isset($seenKeys['product:' . $prod->id])) {
                continue;
            }
            $seenKeys['product:' . $prod->id] = true;
            $type = strtolower((string) ($prod->product_type ?: 'consumable'));
            $groupLabel = match ($type) {
                'drug' => 'Medications / Drugs (As Consumables)',
                'utility' => 'Utilities & Supplies',
                default => 'Consumables & Supplies',
            };
            $rows->push([
                'sheet_item_id' => null,
                'item_type' => 'product',
                'service' => null,
                'product' => $prod,
                'group_label' => $groupLabel,
                'default_qty' => 1,
                'is_pinned' => false,
                'source' => 'auto',
            ]);
        }

        // Load active nursing services in the configured category
        $nursingCatId = (int) (appsettings('nursing_service_category') ?: appsettings('nursing_category_id') ?: 4);
        $services = Service::with(['price', 'category'])
            ->where('category_id', $nursingCatId)
            ->where('status', 1)
            ->orderBy('service_name')
            ->limit(200)
            ->get();

        foreach ($services as $svc) {
            if (isset($seenKeys['service:' . $svc->id])) {
                continue;
            }
            $seenKeys['service:' . $svc->id] = true;
            $rows->push([
                'sheet_item_id' => null,
                'item_type' => 'service',
                'service' => $svc,
                'product' => null,
                'group_label' => optional($svc->category)->category_name ?? 'Nursing Services',
                'default_qty' => 1,
                'is_pinned' => false,
                'source' => 'auto',
            ]);
        }

        return $rows;
    }

    private function mergeCatalogAndSignedItems(
        Collection $catalogRows,
        array $extraSignedDefs,
        array $signedByItemDate,
        Patient $patient,
        ?int $storeId,
        Collection $dayKeys
    ): array {
        $seenKeys = [];
        $combined = [];

        foreach ($catalogRows as $row) {
            $id = $row['item_type'] === 'service' ? $row['service']->id : $row['product']->id;
            $key = $row['item_type'] . ':' . $id;
            if (isset($seenKeys[$key])) {
                continue;
            }
            $seenKeys[$key] = true;
            $combined[$key] = $row;
        }

        foreach ($extraSignedDefs as $key => $def) {
            if (isset($seenKeys[$key])) {
                continue;
            }
            $seenKeys[$key] = true;
            $combined[$key] = [
                'sheet_item_id' => null,
                'item_type' => $def['item_type'],
                'service' => $def['service'],
                'product' => $def['product'],
                'group_label' => $def['item_type'] === 'service' ? 'Signed Services' : 'Signed Consumables',
                'default_qty' => 1,
                'is_pinned' => false,
                'source' => 'signed',
            ];
        }

        $serviceIds = [];
        $productIds = [];
        foreach ($combined as $row) {
            if ($row['item_type'] === 'service' && $row['service']) {
                $serviceIds[] = $row['service']->id;
            } elseif ($row['item_type'] === 'product' && $row['product']) {
                $productIds[] = $row['product']->id;
            }
        }

        // Batch-load HMO tariffs (only for non-SELF HMO patients)
        $hmoServiceMap = [];
        $hmoProductMap = [];
        $isPrivate = HmoHelper::isPrivateHmo($patient->hmo_id);
        if (!$isPrivate) {
            if (!empty($serviceIds)) {
                $hmoServiceMap = HmoTariff::where('hmo_id', $patient->hmo_id)
                    ->whereIn('service_id', $serviceIds)
                    ->whereNull('product_id')
                    ->get()
                    ->keyBy('service_id')
                    ->all();
            }
            if (!empty($productIds)) {
                $hmoProductMap = HmoTariff::where('hmo_id', $patient->hmo_id)
                    ->whereIn('product_id', $productIds)
                    ->whereNull('service_id')
                    ->get()
                    ->keyBy('product_id')
                    ->all();
            }
        }

        // Batch-load stock counts & per-store selling prices in selected store
        $stockMap = [];
        $storePriceMap = [];
        if ($storeId && !empty($productIds)) {
            $stockMap = StockBatch::where('store_id', $storeId)
                ->whereIn('product_id', $productIds)
                ->active()
                ->hasStock()
                ->selectRaw('product_id, SUM(current_qty) as available')
                ->groupBy('product_id')
                ->pluck('available', 'product_id')
                ->map(fn ($v) => (int) $v)
                ->all();

            $storePriceMap = StoreProductPrice::priceMapForStore($storeId, $productIds);
        }

        $itemsOut = [];
        foreach ($combined as $key => $row) {
            $isService = $row['item_type'] === 'service';
            $entity = $isService ? $row['service'] : $row['product'];
            if (!$entity) {
                continue;
            }

            $globalPrice = $isService
                ? (float) ($entity->price->sale_price ?? 0)
                : (float) ($entity->price->current_sale_price ?? 0);
            $hasStorePrice = !$isService && array_key_exists($entity->id, $storePriceMap);
            $storeUnitPrice = $hasStorePrice ? (float) $storePriceMap[$entity->id] : $globalPrice;

            $tariff = !$isPrivate
                ? ($isService ? ($hmoServiceMap[$entity->id] ?? null) : ($hmoProductMap[$entity->id] ?? null))
                : null;

            $tariffPayable = $tariff ? (float) $tariff->payable_amount : $globalPrice;
            $tariffClaims = $tariff ? (float) $tariff->claims_amount : 0.0;
            $tariffTotal = $tariffPayable + $tariffClaims;

            $unitPrice = $isService ? $globalPrice : $storeUnitPrice;
            if ($isService) {
                $payableUnit = $tariffPayable;
                $claimsUnit = $tariffClaims;
                $coverageMode = $tariff?->coverage_mode;
            } elseif (!$isPrivate && $tariff) {
                // Consumables use Store Selling Price as total, while following HMO tariff coverage & validation rules.
                $claimsRatio = $tariffTotal > 0 ? ($tariffClaims / $tariffTotal) : 0.0;
                $claimsUnit = round($storeUnitPrice * $claimsRatio, 2);
                $payableUnit = round(max(0, $storeUnitPrice - $claimsUnit), 2);
                $coverageMode = $tariff->coverage_mode;
            } else {
                $payableUnit = $storeUnitPrice;
                $claimsUnit = 0.0;
                $coverageMode = 'none';
            }

            $packagings = [];
            $defaultPkgId = null;
            if (!$isService && $entity->relationLoaded('packagings')) {
                foreach ($entity->packagings->sortBy('level') as $pkg) {
                    if ($pkg->is_default_dispense) {
                        $defaultPkgId = $pkg->id;
                    }
                    $packagings[] = [
                        'id' => $pkg->id,
                        'name' => $pkg->name,
                        'level' => (int) $pkg->level,
                        'base_unit_qty' => (float) $pkg->base_unit_qty,
                        'is_default_dispense' => (bool) $pkg->is_default_dispense,
                    ];
                }
            }

            $dayEntries = [];
            $rowTotalQty = 0.0;
            $rowTotalPayable = 0.0;
            if (isset($signedByItemDate[$key])) {
                foreach ($signedByItemDate[$key] as $dateStr => $cell) {
                    if ($dayKeys->has($dateStr) || true) {
                        $dayEntries[$dateStr] = [
                            'qty' => round($cell['qty'], 2),
                            'display_qty' => round($cell['display_qty'], 2),
                            'payable' => round($cell['payable'], 2),
                            'claims' => round($cell['claims'], 2),
                            'entries' => $cell['entries'],
                        ];
                        $rowTotalQty += $cell['qty'];
                        $rowTotalPayable += $cell['payable'];
                    }
                }
            }

            $itemsOut[] = [
                'key' => $key,
                'sheet_item_id' => $row['sheet_item_id'],
                'item_type' => $row['item_type'],
                'product_type' => $isService ? null : ($entity->product_type ?: 'consumable'),
                'item_id' => $entity->id,
                'name' => $isService ? $entity->service_name : $entity->product_name,
                'code' => $isService ? ($entity->service_code ?? '') : ($entity->product_code ?? ''),
                'category' => optional($entity->category)->category_name ?? ($isService ? 'Service' : 'Consumable'),
                'group_label' => $row['group_label'],
                'default_qty' => $row['default_qty'],
                'is_pinned' => (bool) $row['is_pinned'],
                'source' => $row['source'],
                'unit_price' => round($unitPrice, 2),
                'payable_unit' => round($payableUnit, 2),
                'claims_unit' => round($claimsUnit, 2),
                'store_unit_price' => round($isService ? $globalPrice : $storeUnitPrice, 2),
                'global_sale_price' => round($globalPrice, 2),
                'has_store_price' => $hasStorePrice,
                'tariff_payable_unit' => round($tariffPayable, 2),
                'tariff_claims_unit' => round($tariffClaims, 2),
                'tariff_coverage_mode' => $tariff?->coverage_mode,
                'coverage_mode' => $coverageMode,
                'available_stock' => $isService ? null : ($storeId ? ($stockMap[$entity->id] ?? 0) : null),
                'base_unit_name' => $isService ? 'service' : ($entity->base_unit_name ?? 'Piece'),
                'allow_decimal_qty' => $isService ? false : (bool) $entity->allow_decimal_qty,
                'packagings' => $packagings,
                'default_packaging_id' => $defaultPkgId,
                'total_signed_qty' => round($rowTotalQty, 2),
                'total_signed_payable' => round($rowTotalPayable, 2),
                'day_entries' => (object) $dayEntries,
            ];
        }

        return $itemsOut;
    }

    private function initials(string $name): string
    {
        $parts = preg_split('/\s+/', trim($name));
        $letters = '';
        foreach (array_slice($parts, 0, 2) as $p) {
            if ($p !== '') {
                $letters .= strtoupper(substr($p, 0, 1));
            }
        }

        return $letters ?: 'RN';
    }
}
