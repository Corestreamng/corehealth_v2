<?php

namespace App\Models;

use App\Traits\IsAuditable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class StaffBill extends Model
{
    use IsAuditable;

    use HasFactory;

    protected $table = 'staff_bills';

    /**
     * Status of a new bill charged to a staff member or organisation. Hospital Config
     * "credit_bills_require_audit" on (default): it waits for Ops Audit ("pending_audit");
     * off: it is a receivable at once ("pending").
     */
    public static function initialStatus(): string
    {
        $value = appsettings('credit_bills_require_audit');

        return ($value === null || $value === '' || (bool) $value) ? 'pending_audit' : 'pending';
    }

    protected $fillable = [
        'patient_id',
        'staff_user_id',
        'payment_id',
        'total_amount',
        'discount_amount',
        'outstanding_amount',
        'status',
        'settlement_payment_id',
        'settled_at',
    ];

    protected $casts = [
        'settled_at' => 'datetime',
        'total_amount' => 'decimal:2',
        'discount_amount' => 'decimal:2',
        'outstanding_amount' => 'decimal:2',
    ];

    /**
     * Get the patient receiving care.
     */
    public function patient()
    {
        return $this->belongsTo(Patient::class, 'patient_id');
    }

    /**
     * Get the staff user responsible for the bill.
     */
    public function staffUser()
    {
        return $this->belongsTo(User::class, 'staff_user_id');
    }

    /**
     * Get the checkout payment record.
     */
    public function checkoutPayment()
    {
        return $this->belongsTo(Payment::class, 'payment_id');
    }

    /**
     * Get the settlement payment record.
     */
    public function settlementPayment()
    {
        return $this->belongsTo(Payment::class, 'settlement_payment_id');
    }

    /**
     * Get all settlement payments associated with the staff bill.
     */
    public function payments()
    {
        return $this->belongsToMany(Payment::class, 'staff_bill_payment_allocations', 'staff_bill_id', 'payment_id')
            ->withPivot('amount_allocated', 'discount_allocated')
            ->withTimestamps();
    }

    /** Release on audit; name who carries the bill in the payment's journal narration (the payment is saved first). */
    protected static function booted(): void
    {
        // Ops Audit releases a credit bill: once audited (by any stamp path) it becomes an approved receivable
        static::saving(function (self $bill) {
            if ($bill->is_audited && $bill->status === 'pending_audit') {
                $bill->status = 'pending';
            }
        });
        static::created(function (self $bill) {
            \App\Support\Accounting\Narration::appendToPaymentJournal($bill->payment_id, 'Billed to Staff: ' . \App\Support\Accounting\Narration::staff($bill->staffUser, $bill->staff_user_id));
        });
    }
}
