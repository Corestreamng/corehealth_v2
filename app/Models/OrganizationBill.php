<?php

namespace App\Models;

use App\Traits\IsAuditable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class OrganizationBill extends Model
{
    use IsAuditable;

    use HasFactory;

    protected $table = 'organization_bills';

    protected $fillable = [
        'patient_id',
        'organization_id',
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
     * Get the organization responsible for the bill.
     */
    public function organization()
    {
        return $this->belongsTo(Organization::class, 'organization_id');
    }

    public function payment()
    {
        return $this->belongsTo(Payment::class, 'payment_id');
    }

    /**
     * Get the checkout payment record (original billing event).
     */
    public function checkoutPayment()
    {
        return $this->belongsTo(Payment::class, 'payment_id');
    }

    /**
     * Get the settlement payment record (legacy single-settlement FK).
     */
    public function settlementPayment()
    {
        return $this->belongsTo(Payment::class, 'settlement_payment_id');
    }

    /**
     * Get all settlement payments via the allocations pivot table.
     */
    public function payments()
    {
        return $this->belongsToMany(Payment::class, 'org_bill_pay_allocs', 'organization_bill_id', 'payment_id')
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
            \App\Support\Accounting\Narration::appendToPaymentJournal($bill->payment_id, 'Billed to Organisation: ' . ($bill->organization?->name ?? ('Organisation #' . $bill->organization_id)));
        });
    }
}
