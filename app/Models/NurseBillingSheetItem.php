<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Curated Services Rendered sheet entry (either a hospital service or a consumable product)
 * pinned for fast daily bedside signing on Nursing and Maternity billing sheets.
 */
class NurseBillingSheetItem extends Model
{
    protected $fillable = [
        'item_type',
        'service_id',
        'product_id',
        'scope',
        'group_label',
        'default_qty',
        'sort_order',
        'is_active',
        'created_by',
    ];

    protected $casts = [
        'default_qty' => 'integer',
        'sort_order' => 'integer',
        'is_active' => 'boolean',
    ];

    public function service()
    {
        return $this->belongsTo(Service::class, 'service_id');
    }

    public function product()
    {
        return $this->belongsTo(Product::class, 'product_id')->withoutGlobalScope('active');
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
