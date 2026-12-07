<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A payment to the supplier of a stock batch received on credit without a purchase order.
 * The GL entry is posted by StockBatchPaymentObserver.
 */
class StockBatchPayment extends Model
{
    protected $fillable = [
        'stock_batch_id', 'supplier_id', 'amount', 'payment_method', 'bank_id', 'payment_date',
        'reference_number', 'notes', 'journal_entry_id', 'paid_by',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'payment_date' => 'date',
    ];

    public function batch()
    {
        return $this->belongsTo(StockBatch::class, 'stock_batch_id');
    }

    public function supplier()
    {
        return $this->belongsTo(Supplier::class);
    }

    public function bank()
    {
        return $this->belongsTo(Bank::class);
    }

    public function payer()
    {
        return $this->belongsTo(User::class, 'paid_by');
    }
}
