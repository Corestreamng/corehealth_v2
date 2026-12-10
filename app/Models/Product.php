<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use OwenIt\Auditing\Contracts\Auditable;

class Product extends Model implements Auditable
{
    use HasFactory;
    use \OwenIt\Auditing\Auditable;

    /**
     * The "booted" method of the model.
     *
     * @return void
     */
    protected static function booted()
    {
        static::addGlobalScope('active', function ($builder) {
            $builder->where('products.status', 1);
        });
    }

    protected $fillable = [
        'user_id',
        'category_id',
        'department_id',
        'product_name',
        'product_code',
        'reorder_alert',
        'has_have',
        'has_piece',
        'howmany_to',
        'status',
        'current_quantity',
        'promotion',
        'product_type',
        'base_unit_name',
        'allow_decimal_qty',
    ];

    protected $casts = [
        'allow_decimal_qty' => 'boolean',
    ];

    // public function stoke_other()
    // {
    //     return $this->hasMany('App\StokeOther');
    // }

    public function stock()
    {
        return $this->hasOne(Stock::class);
    }

    public function price()
    {
        return $this->hasOne(Price::class);
    }

    public function storePrices()
    {
        return $this->hasMany(StoreProductPrice::class, 'product_id', 'id');
    }

    /**
     * Return the active store-specific selling price override for a given store, if present.
     */
    public function storePriceFor(int $storeId): ?StoreProductPrice
    {
        if ($this->relationLoaded('storePrices')) {
            return $this->storePrices
                ->first(fn (StoreProductPrice $row) => (int) $row->store_id === $storeId && (bool) $row->is_active);
        }

        return $this->storePrices()
            ->where('store_id', $storeId)
            ->where('is_active', true)
            ->first();
    }

    /**
     * Resolve the effective selling price (per base unit) for a store,
     * falling back to the product's global current_sale_price when no active override exists.
     */
    public function resolveSalePrice(?int $storeId = null): float
    {
        if ($storeId) {
            $override = $this->storePriceFor($storeId);
            if ($override) {
                return (float) $override->sale_price;
            }
        }

        return (float) (optional($this->price)->current_sale_price ?? 0);
    }

    /**
     * Return the effective selling price plus metadata indicating store override vs global fallback.
     *
     * @return array{sale_price: float, global_price: float, has_store_price: bool, store_id: int|null}
     */
    public function resolvePriceDetails(?int $storeId = null): array
    {
        $globalPrice = (float) (optional($this->price)->current_sale_price ?? 0);
        $override = $storeId ? $this->storePriceFor($storeId) : null;

        return [
            'sale_price' => $override ? (float) $override->sale_price : $globalPrice,
            'global_price' => $globalPrice,
            'has_store_price' => $override !== null,
            'store_id' => $storeId,
            'base_unit_name' => $this->base_unit_name ?? 'Piece',
            'packagings' => $this->packagings
                ->sortBy('level')
                ->values()
                ->map(fn ($p) => [
                    'id' => $p->id,
                    'name' => $p->name,
                    'level' => $p->level,
                    'base_unit_qty' => (float) $p->base_unit_qty,
                    'is_default_dispense' => (bool) $p->is_default_dispense,
                ])
                ->all(),
        ];
    }

    public function product()
    {
        return $this->hasMany(Promotion::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id', 'id');
    }

    // public function stock_ledge()
    // {
    //     return $this->hasMany('App\StockLedge');
    // }

    public function storeStock()
    {
        return $this->hasMany(StoreStock::class, 'product_id', 'id');
    }

    public function category()
    {
        return $this->belongsTo(ProductCategory::class, 'category_id', 'id');
    }

    public function department()
    {
        return $this->belongsTo(Department::class, 'department_id', 'id');
    }

    /**
     * Get the effective department ID: explicit product override first, fallback to category default.
     */
    public function getEffectiveDepartmentId(): ?int
    {
        if ($this->department_id) {
            return (int) $this->department_id;
        }

        return $this->category && $this->category->department_id ? (int) $this->category->department_id : null;
    }

    /**
     * Get the effective department model.
     */
    public function getEffectiveDepartment(): ?Department
    {
        if ($this->department) {
            return $this->department;
        }

        return $this->category?->department;
    }

    /**
     * Get the effective department name with fallback.
     */
    public function getEffectiveDepartmentName(string $fallback = 'Pharmacy'): string
    {
        return $this->getEffectiveDepartment()?->name ?? $fallback;
    }

    public function requests()
    {
        return $this->hasMany(ProductOrServiceRequest::class, 'product_id', 'id');
    }

    // ===== NEW INVENTORY MANAGEMENT RELATIONSHIPS =====

    /**
     * Get all stock batches for this product
     */
    public function stockBatches()
    {
        return $this->hasMany(StockBatch::class);
    }

    /**
     * Get active stock batches with available stock (FIFO order)
     */
    public function availableBatches()
    {
        return $this->hasMany(StockBatch::class)
            ->active()
            ->hasStock()
            ->fifoOrder();
    }

    /**
     * Get stock batches for a specific store
     */
    public function batchesInStore(int $storeId)
    {
        return $this->stockBatches()
            ->where('store_id', $storeId)
            ->active()
            ->hasStock()
            ->fifoOrder();
    }

    /**
     * Get purchase order items for this product
     */
    public function purchaseOrderItems()
    {
        return $this->hasMany(PurchaseOrderItem::class);
    }

    /**
     * Get requisition items for this product
     */
    public function requisitionItems()
    {
        return $this->hasMany(StoreRequisitionItem::class);
    }

    /**
     * Get total available quantity across all stores
     */
    public function getTotalAvailableQtyAttribute(): int
    {
        return $this->stockBatches()
            ->active()
            ->where('current_qty', '>', 0)
            ->sum('current_qty');
    }

    /**
     * Get available quantity in a specific store
     */
    public function getAvailableQtyInStore(int $storeId): int
    {
        return $this->stockBatches()
            ->where('store_id', $storeId)
            ->active()
            ->where('current_qty', '>', 0)
            ->sum('current_qty');
    }

    /**
     * Get batches expiring within given days
     */
    public function getExpiringBatches(int $days = 30)
    {
        return $this->stockBatches()
            ->active()
            ->hasStock()
            ->expiringSoon($days)
            ->get();
    }

    // ===== PACKAGING RELATIONSHIPS =====

    /**
     * Get all packaging levels for this product
     */
    public function packagings()
    {
        return $this->hasMany(ProductPackaging::class);
    }

    // ===== SCOPES =====

    public function scopeDrugsOnly($query)
    {
        return $query->where('product_type', 'drug');
    }

    public function scopeNonDrugs($query)
    {
        return $query->where('product_type', '!=', 'drug');
    }

    public function scopeConsumablesOnly($query)
    {
        return $query->where('product_type', 'consumable');
    }

    public function scopeUtilitiesOnly($query)
    {
        return $query->where('product_type', 'utility');
    }

    public function scopeNurseBillable($query)
    {
        return $query; // all types allowed in nurse billing
    }

    public function scopeWalkInSellable($query)
    {
        return $query; // all types sellable at walk-in/reception
    }

    // ===== PACKAGING HELPERS =====

    /**
     * Format a base-unit quantity with the product's base unit name.
     * e.g. "120 Tablets" or "5.25 ml"
     */
    public function formatQty(float $qty): string
    {
        $label = $this->base_unit_name ?? 'units';
        $formatted = $this->allow_decimal_qty
            ? rtrim(rtrim(number_format($qty, 4), '0'), '.')
            : number_format($qty, 0);

        return "{$formatted} {$label}";
    }

    /**
     * Format a quantity in its default bulk packaging, breaking it down into packs + units if necessary.
     * e.g. "12 Pack(s) & 3 Tablets"
     */
    public function formatBulkQty(float $qty): string
    {
        // Use eager loaded packagings if available to prevent N+1
        $packagings = $this->relationLoaded('packagings') ? $this->packagings : $this->packagings()->get();
        $defaultPurchasePack = $packagings->where('is_default_purchase', true)->first();

        if (!$defaultPurchasePack || $defaultPurchasePack->base_unit_qty <= 0) {
            return '';
        }

        $baseUnitQty = (float) $defaultPurchasePack->base_unit_qty;

        if ($baseUnitQty <= 1 && strtolower($defaultPurchasePack->name) === strtolower($this->base_unit_name)) {
            // Bulk unit is indistinguishable from base unit
            return '';
        }

        $packQty = floor($qty / $baseUnitQty);
        $remainder = fmod($qty, $baseUnitQty);

        $name = $defaultPurchasePack->name;
        $namePlural = str_ends_with($name, 's') ? $name : $name . 's';

        $packStr = "{$packQty} " . ($packQty == 1 ? $name : $namePlural);

        if ($remainder > 0) {
            $baseUnitStr = $this->formatQty($remainder);
            if ($packQty > 0) {
                return "{$packStr} & {$baseUnitStr}";
            } else {
                return $baseUnitStr; // Only remainder exists
            }
        }

        return $packStr;
    }

    /**
     * Return just the base unit label (e.g. "Tablets", "ml").
     */
    public function baseQtyLabel(): string
    {
        return $this->base_unit_name ?? 'units';
    }
}
