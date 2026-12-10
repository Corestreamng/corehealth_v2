<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use OwenIt\Auditing\Contracts\Auditable;

class StoreProductPrice extends Model implements Auditable
{
    use HasFactory;
    use \OwenIt\Auditing\Auditable;

    protected $fillable = [
        'product_id',
        'store_id',
        'sale_price',
        'max_discount',
        'is_active',
        'notes',
        'updated_by',
    ];

    protected $casts = [
        'product_id' => 'integer',
        'store_id' => 'integer',
        'sale_price' => 'decimal:2',
        'max_discount' => 'decimal:2',
        'is_active' => 'boolean',
        'updated_by' => 'integer',
    ];

    public function product()
    {
        return $this->belongsTo(Product::class, 'product_id')->withoutGlobalScope('active');
    }

    public function store()
    {
        return $this->belongsTo(Store::class, 'store_id');
    }

    public function updatedBy()
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    /**
     * Batch-load active per-store selling prices keyed by product_id.
     *
     * @param int|null $storeId
     * @param array<int|string> $productIds
     * @return array<int, float>
     */
    public static function priceMapForStore(?int $storeId, array $productIds): array
    {
        if (!$storeId || empty($productIds)) {
            return [];
        }

        $ids = array_values(array_unique(array_filter(array_map('intval', $productIds))));
        if (empty($ids)) {
            return [];
        }

        return static::query()
            ->where('store_id', $storeId)
            ->where('is_active', true)
            ->whereIn('product_id', $ids)
            ->pluck('sale_price', 'product_id')
            ->map(fn ($price) => (float) $price)
            ->all();
    }

    /**
     * Batch-load active per-store override rows keyed by product_id.
     *
     * @param int|null $storeId
     * @param array<int|string> $productIds
     * @return array<int, self>
     */
    public static function rowMapForStore(?int $storeId, array $productIds): array
    {
        if (!$storeId || empty($productIds)) {
            return [];
        }

        $ids = array_values(array_unique(array_filter(array_map('intval', $productIds))));
        if (empty($ids)) {
            return [];
        }

        return static::query()
            ->where('store_id', $storeId)
            ->where('is_active', true)
            ->whereIn('product_id', $ids)
            ->get()
            ->keyBy('product_id')
            ->all();
    }

    /**
     * Create or update a per-store selling price override (per base unit).
     */
    public static function upsertOverride(
        int $productId,
        int $storeId,
        float $salePrice,
        ?float $maxDiscount = null,
        ?string $notes = null,
        ?int $updatedBy = null
    ): self {
        return static::updateOrCreate(
            ['product_id' => $productId, 'store_id' => $storeId],
            [
                'sale_price' => round($salePrice, 2),
                'max_discount' => $maxDiscount !== null ? round($maxDiscount, 2) : null,
                'is_active' => true,
                'notes' => $notes !== null && trim($notes) !== '' ? trim($notes) : null,
                'updated_by' => $updatedBy,
            ]
        );
    }

    /**
     * Remove a store price override so the product falls back to its global sale price.
     */
    public static function clearOverride(int $productId, int $storeId): int
    {
        return (int) static::where('product_id', $productId)
            ->where('store_id', $storeId)
            ->delete();
    }
}
