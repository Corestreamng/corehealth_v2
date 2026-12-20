<?php

namespace App\Services;

use App\Helpers\HmoHelper;
use App\Models\ImagingServiceRequest;
use App\Models\LabServiceRequest;
use App\Models\Patient;
use App\Models\Product;
use App\Models\ProductOrServiceRequest;
use App\Models\ProductPackaging;
use App\Models\ProductRequest;
use App\Models\Service;
use Illuminate\Support\Facades\Log;

/**
 * One place that turns a clinical order (lab, imaging, prescription) into a bill.
 *
 * Used by the Lab, Imaging and Pharmacy billing actions, and by ClinicalOrdersTrait when
 * Hospital Config switches "requires billing" off for a department: the order is then
 * billed the moment it is placed and skips the billing queue (lab → Sample Collection,
 * imaging → Results, pharmacy → Dispense). The payment / HMO-validation gate
 * (HmoHelper::canDeliverService) still applies before the service is delivered.
 */
class ClinicalOrderBillingService
{
    public const SETTING_LAB = 'lab_requires_billing';
    public const SETTING_IMAGING = 'imaging_requires_billing';
    public const SETTING_PHARMACY = 'pharmacy_requires_billing';

    /** Does this department bill orders manually (true, the default) or automatically at ordering? */
    public static function requiresBilling(string $kind): bool
    {
        $key = match ($kind) {
            'lab' => self::SETTING_LAB,
            'imaging' => self::SETTING_IMAGING,
            'pharmacy', 'prescription' => self::SETTING_PHARMACY,
            default => null,
        };
        if (!$key) {
            return true;
        }
        $value = appsettings($key);

        return $value === null || $value === '' ? true : (bool) $value;
    }

    /**
     * Bill a lab or imaging request (status 1 → 2). Reuses a bill created at reception or by a combo.
     * Free-form requests are moved on without a bill.
     */
    public function billServiceRequest(LabServiceRequest|ImagingServiceRequest $order, ?int $actorId = null): ?ProductOrServiceRequest
    {
        $billReq = null;
        if (!$order->is_free_form) {
            if (!empty($order->service_request_id)) {
                $billReq = ProductOrServiceRequest::find($order->service_request_id);
            }
            if (!$billReq) {
                $billReq = new ProductOrServiceRequest();
                $billReq->user_id = $order->patient->user_id;
                $billReq->staff_user_id = $actorId;
                $billReq->service_id = $order->service_id;
                $this->priceService($billReq, $order->patient_id, $order->service_id);
                $billReq->save();
            }
        }

        $order->update(array_filter([
            'status' => 2,
            'billed_by' => $actorId,
            'billed_date' => now(),
            'self_perform_intent' => true,
            'service_request_id' => $billReq?->id,
        ], fn ($v) => $v !== null));

        return $billReq;
    }

    /**
     * Bill a prescription (status 1 → 2). Free-form prescriptions are not billed.
     */
    public function billPrescription(ProductRequest $presc, ?int $actorId = null): ?ProductOrServiceRequest
    {
        if ($presc->is_free_form) {
            return null;
        }

        $billReq = null;
        if (!empty($presc->product_request_id)) {
            $billReq = ProductOrServiceRequest::find($presc->product_request_id);
        }
        if (!$billReq) {
            $patient = $presc->patient ?? Patient::find($presc->patient_id);
            $resolved = self::resolvePackQuantityOrSingle(
                $presc->product_id,
                !empty($presc->packaging_breakdown) && is_array($presc->packaging_breakdown) ? $presc->packaging_breakdown : null,
                $presc->packaging_id ?: null,
                (float) ($presc->qty ?: 1)
            );
            $qty = $resolved['qty'];
            $billReq = new ProductOrServiceRequest();
            $billReq->user_id = $patient->user_id;
            $billReq->staff_user_id = $actorId;
            $billReq->product_id = $presc->product_id;
            $billReq->qty = $qty;
            if ($presc->packaging_id) {
                $billReq->packaging_id = $presc->packaging_id;
                $billReq->packaging_qty = $presc->packaging_qty;
            }
            $this->priceProduct($billReq, $patient, $presc->product_id, $presc->product, $qty, $presc->price_override);
            $billReq->save();
        }

        $presc->update([
            'status' => 2,
            'billed_by' => $actorId,
            'billed_date' => now(),
            'product_request_id' => $billReq->id,
        ]);

        return $billReq;
    }

    /**
     * Normalise a quantity respecting the product's allow_decimal_qty flag.
     * When allow_decimal_qty is true, the qty is returned as-is (preserving fractions).
     * Otherwise, it is rounded up to at least 1 (the legacy behaviour).
     */
    protected static function normalizeQty(float $qty, ?Product $product): float
    {
        if ($product && $product->allow_decimal_qty) {
            return $qty;
        }

        return max(1, (int) ceil($qty));
    }

    /**
     * Resolve quantity from either a multi-level `packaging_breakdown` payload OR a legacy single
     * `packaging_id` + `qty` pair (used uniformly by Pharmacy, Consumables, and Medication Chart).
     * For products with allow_decimal_qty=true, qty may be fractional; otherwise, it is an integer >= 1.
     */
    public static function resolvePackQuantityOrSingle(?int $productId, ?array $breakdown, ?int $packagingId = null, float $qty = 1.0): array
    {
        if (!empty($breakdown) && $productId) {
            $resolved = self::resolvePackQuantity($productId, $breakdown);
            if ($resolved) {
                $resolved['label'] = self::formatPackBreakdownLabel($resolved['breakdown']);

                return $resolved;
            }
        }

        $product = $productId ? Product::withoutGlobalScope('active')->with('packagings')->find($productId) : null;
        $packaging = ($packagingId && $product) ? $product->packagings->firstWhere('id', $packagingId) : null;
        $baseQty = self::normalizeQty($packaging ? $packaging->toBaseUnits($qty) : $qty, $product);
        $rows = [];
        if ($packaging) {
            $rows[] = [
                'packaging_id' => $packaging->id,
                'name' => $packaging->name,
                'count' => $qty,
                'base_unit_qty' => max(1, (float) $packaging->base_unit_qty),
            ];
        }

        return [
            'qty' => $baseQty,
            'packaging_id' => $packaging?->id,
            'packaging_qty' => $packaging ? $qty : null,
            'breakdown' => $rows,
            'label' => self::formatPackBreakdownLabel($rows, $packaging, $qty),
        ];
    }

    /**
     * Turn a pack breakdown into a base-unit quantity.
     *
     * $breakdown: [['packaging_id' => int|null, 'count' => number], ...]; packaging_id null = base unit.
     * Returns ['qty' => float base units, 'packaging_id' => largest level used|null,
     *          'packaging_qty' => count at that level|null, 'breakdown' => normalised rows] or null when empty.
     * The server always recomputes the total; a client-sent total is never trusted.
     * Note: For products with allow_decimal_qty=true, qty may be fractional; otherwise, it is an integer >= 1.
     */
    public static function resolvePackQuantity($productId, ?array $breakdown): ?array
    {
        if (empty($breakdown) || !$productId) {
            return null;
        }
        $product = Product::withoutGlobalScope('active')->with('packagings')->find($productId);
        if (!$product) {
            return null;
        }
        $levels = $product->packagings->keyBy('id');

        $total = 0.0;
        $rows = [];
        $largest = null;
        foreach ($breakdown as $row) {
            $count = (float) ($row['count'] ?? 0);
            if ($count <= 0) {
                continue;
            }
            $pkgId = !empty($row['packaging_id']) ? (int) $row['packaging_id'] : null;
            if ($pkgId !== null && !$levels->has($pkgId)) {
                continue; // a level that does not belong to this product
            }
            $pkg = $pkgId ? $levels->get($pkgId) : null;
            $perUnit = $pkg ? max(1, (float) $pkg->base_unit_qty) : 1.0;
            $total += $count * $perUnit;
            $rows[] = [
                'packaging_id' => $pkgId,
                'name' => $pkg ? $pkg->name : ($product->base_unit_name ?: 'unit'),
                'count' => $count,
                'base_unit_qty' => $perUnit,
            ];
            if ($pkg && (!$largest || $perUnit > $largest['base_unit_qty'])) {
                $largest = ['packaging_id' => $pkgId, 'count' => $count, 'base_unit_qty' => $perUnit];
            }
        }
        if ($total <= 0) {
            return null;
        }

        return [
            'qty' => self::normalizeQty($total, $product),
            'packaging_id' => $largest['packaging_id'] ?? null,
            'packaging_qty' => $largest['count'] ?? null,
            'breakdown' => $rows,
        ];
    }

    /**
     * Human-readable summary like "1 Box + 2 Tablet" for multi-level packs.
     */
    public static function formatPackBreakdownLabel(?array $breakdown, ?ProductPackaging $packaging = null, ?float $packagingQty = null): ?string
    {
        if (!empty($breakdown)) {
            $parts = [];
            foreach ($breakdown as $row) {
                $cnt = (float) ($row['count'] ?? 0);
                if ($cnt <= 0) {
                    continue;
                }
                $cntLabel = fmod($cnt, 1.0) === 0.0 ? (string) (int) $cnt : rtrim(rtrim(number_format($cnt, 2, '.', ''), '0'), '.');
                $name = trim((string) ($row['name'] ?? 'unit'));
                $parts[] = $cntLabel . ' ' . $name;
            }
            if (!empty($parts)) {
                return implode(' + ', $parts);
            }
        }
        if ($packaging && $packagingQty !== null && $packagingQty > 0) {
            $cntLabel = fmod($packagingQty, 1.0) === 0.0 ? (string) (int) $packagingQty : rtrim(rtrim(number_format($packagingQty, 2, '.', ''), '0'), '.');

            return $cntLabel . ' ' . $packaging->name;
        }

        return null;
    }

    /**
     * After an order is saved: when its department does not require billing, bill it now so it
     * skips the billing queue. Never breaks the clinical save; on failure the order stays unbilled.
     */
    public function autoBillIfBillingOff(LabServiceRequest|ImagingServiceRequest|ProductRequest $order, ?int $actorId = null, bool $qtyFromPrescriber = false): bool
    {
        $kind = $order instanceof LabServiceRequest ? 'lab' : ($order instanceof ImagingServiceRequest ? 'imaging' : 'pharmacy');
        if (self::requiresBilling($kind) || (int) ($order->status ?? 1) !== 1) {
            return false;
        }
        // Free-form items keep their own queue in each workbench and are never billed.
        if ($order->is_free_form) {
            return false;
        }
        // A prescription is billed only with a quantity from the prescriber; without one it stays
        // with the pharmacist (shown as "Needs quantity").
        if ($order instanceof ProductRequest && !$qtyFromPrescriber) {
            return false;
        }

        try {
            if ($order instanceof ProductRequest) {
                $this->billPrescription($order, $actorId);
            } else {
                $this->billServiceRequest($order, $actorId);
            }

            return true;
        } catch (\Throwable $e) {
            Log::error('Auto-billing at ordering failed; order left in the billing queue', [
                'kind' => $kind,
                'order_id' => $order->id,
                'error' => $e->getMessage(),
            ]);

            return false;
        }
    }

    /**
     * The prescriber changed the quantity of a billed, not yet dispensed prescription: re-price its
     * bill while it is still unpaid. A paid bill is left alone (the pharmacist adjusts it at the till).
     */
    /** Can the prescriber still change this prescription's quantity? (unbilled, or billed and unpaid) */
    public function quantityEditable(ProductRequest $presc): bool
    {
        $status = (int) ($presc->status ?? 1);
        if ($status === 1) {
            return true;
        }
        if ($status !== 2 || !$presc->product_request_id) {
            return false;
        }
        $bill = ProductOrServiceRequest::find($presc->product_request_id);

        return $bill && !$bill->payment_id && !$bill->hmo_remittance_id && !$bill->submitted_to_hmo_at;
    }

    public function repriceUnpaidPrescription(ProductRequest $presc): bool
    {
        if ((int) $presc->status !== 2 || !$this->quantityEditable($presc)) {
            return false;
        }
        $bill = ProductOrServiceRequest::find($presc->product_request_id);
        $resolved = self::resolvePackQuantityOrSingle(
            $presc->product_id,
            !empty($presc->packaging_breakdown) && is_array($presc->packaging_breakdown) ? $presc->packaging_breakdown : null,
            $presc->packaging_id ?: null,
            (float) $presc->qty
        );
        $qty = $resolved['qty'];
        $patient = $presc->patient ?? Patient::find($presc->patient_id);
        $bill->qty = $qty;
        $bill->packaging_id = $presc->packaging_id;
        $bill->packaging_qty = $presc->packaging_qty;
        $this->priceProduct($bill, $patient, $presc->product_id, $presc->product, $qty, $presc->price_override);
        $bill->save();

        return true;
    }

    /** Price a service bill: HMO tariff for insured patients, standard price otherwise. */
    public function priceService(ProductOrServiceRequest $billReq, int $patientId, $serviceId): void
    {
        try {
            $hmoData = HmoHelper::applyHmoTariff($patientId, null, $serviceId);
            if ($hmoData) {
                $billReq->payable_amount = $hmoData['payable_amount'];
                $billReq->claims_amount = $hmoData['claims_amount'];
                $billReq->coverage_mode = $hmoData['coverage_mode'];
                $billReq->validation_status = $hmoData['validation_status'];

                return;
            }
        } catch (\Exception $e) {
            Log::warning('HMO tariff not found for service, falling back to standard price', [
                'patient_id' => $patientId,
                'service_id' => $serviceId,
                'error' => $e->getMessage(),
            ]);
        }

        $service = Service::with('price')->find($serviceId);
        $billReq->payable_amount = $service->price->sale_price ?? 0;
        $billReq->claims_amount = 0;
        $billReq->coverage_mode = null;
    }

    /**
     * Price a product bill for $qty base units, respecting a pre-billing price override,
     * store-scoped consumable pricing, and whether HMO tariff pricing applies.
     *
     * When $useHmoTariff is false (consumable billing where is_medication is unchecked),
     * HMO drug tariffs are bypassed even for drug-type products and the selected store's
     * selling price (with fallback to global current_sale_price) is charged directly.
     */
    public function priceProduct(
        ProductOrServiceRequest $billReq,
        Patient $patient,
        $productId,
        $product = null,
        $qty = 1,
        $priceOverride = null,
        ?int $storeId = null,
        bool $useHmoTariff = true
    ): void {
        $resolvedStoreId = $storeId ?? ($billReq->dispensed_from_store_id ? (int) $billReq->dispensed_from_store_id : null);

        if (!$useHmoTariff) {
            $product = $product ?: Product::withoutGlobalScope('active')->with(['price', 'storePrices'])->find($productId);
            $unitPrice = $priceOverride !== null
                ? (float) $priceOverride
                : ($product ? $product->resolveSalePrice($resolvedStoreId) : 0.0);
            $storeTotal = round($unitPrice * $qty, 2);

            if (!HmoHelper::isPrivateHmo($patient->hmo_id)) {
                try {
                    $hmoData = HmoHelper::applyHmoTariff($patient->id, $productId, null);
                    if ($hmoData) {
                        $tariffTotal = (float) ($hmoData['payable_amount'] ?? 0) + (float) ($hmoData['claims_amount'] ?? 0);
                        $claimsRatio = $tariffTotal > 0 ? ((float) $hmoData['claims_amount'] / $tariffTotal) : 0.0;
                        $claimsAmount = round($storeTotal * $claimsRatio, 2);
                        $billReq->payable_amount = round(max(0, $storeTotal - $claimsAmount), 2);
                        $billReq->claims_amount = $claimsAmount;
                        $billReq->coverage_mode = $hmoData['coverage_mode'];
                        $billReq->validation_status = $hmoData['validation_status'] ?? 'pending';

                        return;
                    }
                } catch (\Exception $e) {
                    Log::warning('HMO tariff lookup failed for consumable store price', [
                        'patient_id' => $patient->id,
                        'product_id' => $productId,
                        'error' => $e->getMessage(),
                    ]);
                }
            }

            $billReq->payable_amount = $storeTotal;
            $billReq->claims_amount = 0;
            $billReq->coverage_mode = 'none';

            return;
        }

        $insured = !HmoHelper::isPrivateHmo($patient->hmo_id);

        if ($priceOverride !== null) {
            $overrideTotal = round($priceOverride * $qty, 2);
            if ($insured) {
                try {
                    $hmoData = HmoHelper::applyHmoTariff($patient->id, $productId, null);
                    if ($hmoData) {
                        $tariffTotal = round(($hmoData['payable_amount'] + $hmoData['claims_amount']) * $qty, 2);
                        $billReq->payable_amount = $overrideTotal;
                        $billReq->claims_amount = max(0, $tariffTotal - $overrideTotal);
                        $billReq->coverage_mode = $hmoData['coverage_mode'];
                        $billReq->validation_status = $hmoData['validation_status'] ?? 'pending';

                        return;
                    }
                } catch (\Exception $e) {
                    Log::warning('HMO tariff lookup failed during price override', ['error' => $e->getMessage()]);
                }
            }
            $billReq->payable_amount = $overrideTotal;
            $billReq->claims_amount = 0;
            $billReq->coverage_mode = 'none';

            return;
        }

        if ($insured) {
            try {
                $hmoData = HmoHelper::applyHmoTariff($patient->id, $productId, null);
                if ($hmoData) {
                    $billReq->payable_amount = $hmoData['payable_amount'] * $qty;
                    $billReq->claims_amount = $hmoData['claims_amount'] * $qty;
                    $billReq->coverage_mode = $hmoData['coverage_mode'];
                    $billReq->validation_status = $hmoData['validation_status'] ?? 'pending';

                    return;
                }
            } catch (\Exception $e) {
                Log::warning('HMO tariff lookup failed', [
                    'patient_id' => $patient->id,
                    'product_id' => $productId,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        $product = $product ?: Product::with(['price', 'storePrices'])->find($productId);
        $price = $product ? $product->resolveSalePrice($resolvedStoreId) : 0.0;
        $billReq->payable_amount = round($price * $qty, 2);
        $billReq->claims_amount = 0;
        $billReq->coverage_mode = 'none';
    }
}
