<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\Store;
use App\Models\StoreProductPrice;
use App\Services\StoreContextResolver;
use Illuminate\Http\Request;

class StoreProductPriceController extends Controller
{
    public function __construct(protected StoreContextResolver $resolver)
    {
    }

    /**
     * Authorize store-price changes:
     * - From My Stock (`$isMyStock`): ONLY unit heads or department heads (with store access).
     * - Elsewhere (Tally Card, Product Price Edit, Requisition Fulfillment): admins/store/accounts,
     *   requisition fulfillers, pricing editors, or unit/dept heads assigned to the store.
     */
    protected function authorizeStorePriceAccess(int $storeId, bool $isMyStock = false): array
    {
        $user = auth()->user();
        if (!$user) {
            return [false, 'Unauthenticated.'];
        }

        $hasStoreScope = $user->hasAnyRole(['SUPERADMIN', 'ADMIN', 'super-admin', 'STORE', 'ACCOUNTS'])
            || $user->can('requisitions.fulfill')
            || $user->can('prices.edit')
            || $user->hasPermissionTo('stores.candidate-all')
            || $this->resolver->candidateStores($user)->contains('id', $storeId);

        if ($isMyStock) {
            if (!$user->isUnitOrDeptHead()) {
                return [false, 'Only Unit Heads or Department Heads can edit selling prices from My Stock.'];
            }

            return $hasStoreScope
                ? [true, null]
                : [false, 'You are not authorized to set selling prices for this store.'];
        }

        if (
            $user->hasAnyRole(['SUPERADMIN', 'ADMIN', 'super-admin', 'STORE', 'ACCOUNTS'])
            || $user->can('requisitions.fulfill')
            || $user->can('prices.edit')
            || $user->hasPermissionTo('stores.candidate-all')
        ) {
            return [true, null];
        }

        if ($user->isUnitOrDeptHead() && $this->resolver->candidateStores($user)->contains('id', $storeId)) {
            return [true, null];
        }

        return [false, 'You are not authorized to set selling prices for this store.'];
    }

    /**
     * List active stores with their effective selling price for a given product.
     */
    public function indexForProduct(int $productId)
    {
        $product = Product::withoutGlobalScope('active')->with(['price', 'packagings', 'storePrices'])->findOrFail($productId);
        $globalPrice = (float) ($product->price?->current_sale_price ?? 0);
        $overrides = $product->storePrices
            ->where('is_active', true)
            ->keyBy('store_id');

        $stores = Store::active()->orderBy('store_name')->get()->map(function (Store $store) use ($overrides, $globalPrice) {
            /** @var StoreProductPrice|null $ov */
            $ov = $overrides->get($store->id);

            return [
                'store_id' => $store->id,
                'store_name' => $store->store_name,
                'store_type' => $store->store_type,
                'distribution_role' => $store->distribution_role,
                'sale_price' => $ov ? (float) $ov->sale_price : $globalPrice,
                'override_price' => $ov ? (float) $ov->sale_price : null,
                'has_override' => $ov !== null,
                'max_discount' => $ov && $ov->max_discount !== null ? (float) $ov->max_discount : null,
                'notes' => $ov?->notes,
            ];
        })->values();

        return response()->json([
            'success' => true,
            'product_id' => $product->id,
            'product_name' => $product->product_name,
            'base_unit_name' => $product->base_unit_name ?? 'Piece',
            'global_sale_price' => round($globalPrice, 2),
            'packagings' => $product->packagings->sortBy('level')->values()->map(fn ($p) => [
                'id' => $p->id,
                'name' => $p->name,
                'base_unit_qty' => (float) $p->base_unit_qty,
                'is_default_dispense' => (bool) $p->is_default_dispense,
                'is_default_purchase' => (bool) $p->is_default_purchase,
            ]),
            'stores' => $stores,
        ]);
    }

    /**
     * Set, update, or reset (clear) a per-store selling price override for a product.
     */
    public function upsert(Request $request)
    {
        $validated = $request->validate([
            'product_id' => 'required|integer|exists:products,id',
            'store_id' => 'required|integer|exists:stores,id',
            'sale_price' => 'nullable|numeric|min:0',
            'max_discount' => 'nullable|numeric|min:0',
            'notes' => 'nullable|string|max:255',
            'reset_to_global' => 'nullable|boolean',
            'source' => 'nullable|string|max:40',
        ]);

        $storeId = (int) $validated['store_id'];
        $productId = (int) $validated['product_id'];
        $isMyStock = ($validated['source'] ?? null) === 'my_stock'
            || str_contains($request->path(), 'mobile/stock/store-product-prices');

        [$authorized, $denyMessage] = $this->authorizeStorePriceAccess($storeId, $isMyStock);
        if (!$authorized) {
            return response()->json([
                'success' => false,
                'message' => $denyMessage ?: 'You are not authorized to set selling prices for this store.',
            ], 403);
        }

        $product = Product::withoutGlobalScope('active')->with(['price', 'storePrices'])->findOrFail($productId);
        $globalPrice = (float) ($product->price?->current_sale_price ?? 0);
        $reset = $request->boolean('reset_to_global') || $validated['sale_price'] === null || $validated['sale_price'] === '';

        if ($reset) {
            StoreProductPrice::clearOverride($productId, $storeId);
            $product->unsetRelation('storePrices');

            return response()->json([
                'success' => true,
                'message' => 'Store price reset to product global sale price.',
                'product_id' => $productId,
                'store_id' => $storeId,
                'effective_sale_price' => round($globalPrice, 2),
                'global_sale_price' => round($globalPrice, 2),
                'has_store_price' => false,
            ]);
        }

        $salePrice = round((float) $validated['sale_price'], 2);
        $maxDiscount = isset($validated['max_discount']) && $validated['max_discount'] !== ''
            ? round((float) $validated['max_discount'], 2)
            : null;

        StoreProductPrice::upsertOverride(
            $productId,
            $storeId,
            $salePrice,
            $maxDiscount,
            $validated['notes'] ?? null,
            auth()->id()
        );

        return response()->json([
            'success' => true,
            'message' => 'Store selling price updated.',
            'product_id' => $productId,
            'store_id' => $storeId,
            'effective_sale_price' => $salePrice,
            'global_sale_price' => round($globalPrice, 2),
            'has_store_price' => true,
        ]);
    }
}
