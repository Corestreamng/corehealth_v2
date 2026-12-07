<?php

namespace App\Models;

use App\Models\HR\PayrollBatch;
use App\Models\HR\PayrollItem;
use Illuminate\Database\Eloquent\Model;

/**
 * Part of a staff bill recovered through one payroll item.
 *
 * reserved: deducted on a payroll batch that is not paid yet; deducted: the batch was paid and
 * the bill settled; released: the batch was rejected or regenerated, the bill is free again.
 */
class StaffBillPayrollDeduction extends Model
{
    public const STATUS_RESERVED = 'reserved';
    public const STATUS_DEDUCTED = 'deducted';
    public const STATUS_RELEASED = 'released';

    protected $fillable = [
        'staff_bill_id', 'staff_user_id', 'amount', 'status', 'payroll_batch_id',
        'payroll_item_id', 'payment_id', 'deducted_at',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'deducted_at' => 'datetime',
    ];

    public function staffBill()
    {
        return $this->belongsTo(StaffBill::class);
    }

    public function payrollBatch()
    {
        return $this->belongsTo(PayrollBatch::class);
    }

    public function payrollItem()
    {
        return $this->belongsTo(PayrollItem::class);
    }

    public function payment()
    {
        return $this->belongsTo(Payment::class);
    }
}
