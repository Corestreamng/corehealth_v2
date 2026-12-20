<?php

namespace App\Models;

use App\Traits\IsAuditable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use OwenIt\Auditing\Contracts\Auditable;

class ProductOrServiceRequest extends Model implements Auditable
{
    use IsAuditable;

    use HasFactory;
    use \OwenIt\Auditing\Auditable;

    protected $fillable = [
        'type',
        'invoice_id',
        'user_id',
        'encounter_id',
        'admission_request_id',
        'staff_user_id',
        'created_by',
        'order_date',
        'dispensed_from_store_id',
        'product_id',
        'payment_id',
        'qty',
        'amount',
        'service_id',
        'department_id',
        'discount',
        'payable_amount',
        'claims_amount',
        'coverage_mode',
        'hmo_id',
        'validation_status',
        'auth_code',
        'validated_by',
        'validated_at',
        'validation_notes',
        'hmo_remittance_id',
        'submitted_to_hmo_at',
        'hmo_submission_batch',
        'packaging_id',
        'packaging_qty',
        'packaging_breakdown',
        'reception_validated',
        'reception_validated_by',
        'reception_validated_at',
        'reception_validation_notes',
        'parent_id',
        'is_bundle_item',
        'audited_at',
        'audited_by',
        'audit_notes',
        'removed_by',
        'removed_at',
        'is_free_form',
        'free_form_name',
        'free_form_description',
        'is_billable',
    ];

    protected $casts = [
        'packaging_breakdown' => 'array',
        'qty' => 'decimal:4',
    ];

    public function receptionValidator()
    {
        return $this->belongsTo(User::class, 'reception_validated_by');
    }

    /**
     * What the patient owes for this line. A NULL payable_amount means "standard price, no tariff"
     * (how Billing charges it), so fall back to the current sale price × qty.
     */
    public function effectivePayable(): float
    {
        if ($this->payable_amount !== null) {
            return (float) $this->payable_amount;
        }
        $unit = $this->product_id
            ? optional(optional($this->product)->price)->current_sale_price
            : optional(optional($this->service)->price)->sale_price;

        return (float) ($unit ?? 0) * (float) ($this->qty ?? 1);
    }

    public function product()
    {
        return $this->belongsTo(Product::class, 'product_id', 'id');
    }

    public function service()
    {
        return $this->belongsTo(Service::class, 'service_id', 'id');
    }

    public function invoice()
    {
        return $this->belongsTo(invoice::class, 'invoice_id', 'id');
    }

    public function payment()
    {
        return $this->belongsTo(Payment::class, 'payment_id', 'id');
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function patient()
    {
        return $this->belongsTo(Patient::class, 'user_id', 'user_id');
    }

    public function staff()
    {
        return $this->belongsTo(User::class, 'staff_user_id', 'id');
    }

    public function sale()
    {
        return $this->hasOne(Sale::class, 'product_or_service_requests_id', 'id');
    }

    public function doctor_queue_entry()
    {
        return $this->hasOne(DoctorQueue::class, 'request_entry_id', 'id');
    }

    public function validator()
    {
        return $this->belongsTo(User::class, 'validated_by');
    }

    // Add this relationship to get the doctor's order (dose/freq)
    public function productRequest()
    {
        return $this->hasOne(ProductRequest::class, 'product_request_id', 'id');
    }

    public function labRequest()
    {
        return $this->hasOne(LabServiceRequest::class, 'service_request_id', 'id');
    }

    public function imagingRequest()
    {
        return $this->hasOne(ImagingServiceRequest::class, 'service_request_id', 'id');
    }

    public function department()
    {
        return $this->belongsTo(Department::class, 'department_id', 'id');
    }

    /**
     * Get the effective department model.
     */
    public function getEffectiveDepartment(): ?Department
    {
        if ($this->department) {
            return $this->department;
        }

        if ($this->service_id && $this->service) {
            return $this->service->getEffectiveDepartment();
        }

        if ($this->product_id && $this->product) {
            return $this->product->getEffectiveDepartment();
        }

        return null;
    }

    /**
     * Get the effective department ID.
     */
    public function getEffectiveDepartmentId(): ?int
    {
        return $this->getEffectiveDepartment()?->id ?? $this->department_id;
    }

    /**
     * Get the effective department name with fallback.
     */
    public function getEffectiveDepartmentName(string $fallback = 'General'): string
    {
        return $this->getEffectiveDepartment()?->name ?? $fallback;
    }

    /**
     * Get the HMO remittance associated with this request.
     */
    public function remittance()
    {
        return $this->belongsTo(HmoRemittance::class, 'hmo_remittance_id');
    }

    /**
     * Get the store from which this item was dispensed.
     */
    public function dispensedFromStore()
    {
        return $this->belongsTo(Store::class, 'dispensed_from_store_id');
    }

    /**
     * Get the packaging used for this billing line.
     */
    public function packaging()
    {
        return $this->belongsTo(ProductPackaging::class, 'packaging_id');
    }

    /**
     * Get the procedure associated with this billing entry.
     */
    public function procedure()
    {
        return $this->hasOne(Procedure::class, 'product_or_service_request_id', 'id');
    }

    public function encounter()
    {
        return $this->belongsTo(Encounter::class, 'encounter_id');
    }

    public function admissionRequest()
    {
        return $this->belongsTo(AdmissionRequest::class, 'admission_request_id');
    }

    /**
     * Get the HMO associated with this request.
     */
    public function hmo()
    {
        return $this->belongsTo(Hmo::class, 'hmo_id');
    }

    /**
     * Get the parent combo request.
     */
    public function parent()
    {
        return $this->belongsTo(ProductOrServiceRequest::class, 'parent_id');
    }

    /**
     * Get the child items in this combo.
     */
    public function children()
    {
        return $this->hasMany(ProductOrServiceRequest::class, 'parent_id');
    }

    /**
     * Get the user who audited this item.
     */
    public function auditor()
    {
        return $this->belongsTo(User::class, 'audited_by');
    }

    /**
     * Get the user who audited this item.
     */
    public function requestedBy()
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function validatedBy()
    {
        return $this->belongsTo(User::class, 'validated_by');
    }
}
