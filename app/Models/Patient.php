<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use OwenIt\Auditing\Contracts\Auditable;

class Patient extends Model implements Auditable
{
    use HasFactory;
    use \OwenIt\Auditing\Auditable;

    protected $fillable = [
        'user_id',
        'file_no',
        'insurance_scheme',
        'hmo_id',
        'hmo_no',
        'is_deceased',
        'date_of_death',
        'gender',
        'dob',
        'blood_group',
        'genotype',
        'disability',
        'address',
        'phone_no',
        'nationality',
        'ethnicity',
        'occupation',
        'misc',
        'allergies',
        'medical_history',
        'next_of_kin_name',
        'next_of_kin_relationship',
        'next_of_kin_phone',
        'next_of_kin_address',
        'dhis_consult_tracker_id',
        'dhis_consult_enrollment_id',
        'is_family_principal',
        'principal_id',
        'default_billing_mode',
        'default_billing_id',
        'role',
        'is_hmo_principal',
        'hmo_principal_id',
        'hmo_dependent_role',
        'registration_workbench',
        'registered_by',
        'referred_from',
    ];

    protected $appends = [
        'registration_workbench_label',
        'registered_on',
        'registered_by_name',
        'can_edit',
    ];

    protected $casts = [
        'allergies' => 'array',
        'dob' => 'date',
        'is_deceased' => 'boolean',
        'date_of_death' => 'date',
    ];

    public function deathRecord()
    {
        return $this->hasOne(DeathRecord::class);
    }

    public function maternityEnrollments()
    {
        return $this->hasMany(MaternityEnrollment::class);
    }

    public function morgueAdmissions()
    {
        return $this->hasMany(MorgueAdmission::class);
    }

    public function hmoPrincipal()
    {
        return $this->belongsTo(Patient::class, 'hmo_principal_id');
    }

    public function hmoDependents()
    {
        return $this->hasMany(Patient::class, 'hmo_principal_id');
    }

    public function morgueAdmission()
    {
        return $this->hasOne(MorgueAdmission::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id', 'id');
    }

    public function hmo()
    {
        return $this->belongsTo(Hmo::class, 'hmo_id', 'id');
    }

    public function account()
    {
        return $this->hasOne(PatientAccount::class, 'patient_id', 'id');
    }

    public function encounters()
    {
        return $this->hasMany(Encounter::class, 'patient_id');
    }

    public function principal()
    {
        return $this->belongsTo(Patient::class, 'principal_id');
    }

    public function beneficiaries()
    {
        return $this->hasMany(Patient::class, 'principal_id');
    }

    /**
     * Get the default billing organization (if default_billing_mode is BILL_TO_ORGANIZATION).
     */
    public function defaultBillingOrganization()
    {
        return $this->belongsTo(Organization::class, 'default_billing_id');
    }

    /**
     * Get the default billing staff user (if default_billing_mode is BILL_TO_STAFF).
     */
    public function defaultBillingStaff()
    {
        return $this->belongsTo(User::class, 'default_billing_id');
    }

    /**
     * Get all staff bills for this patient.
     */
    public function staffBills()
    {
        return $this->hasMany(StaffBill::class, 'patient_id');
    }

    /**
     * Get all organization bills for this patient.
     */
    public function organizationBills()
    {
        return $this->hasMany(OrganizationBill::class, 'patient_id');
    }

    public function getFamilyPatientIdsAttribute()
    {
        $query = Patient::query();

        $query->where(function ($q) {
            if ($this->principal_id) {
                $q->where('principal_id', $this->principal_id)
                  ->orWhere('id', $this->principal_id);
            } else {
                $q->where('principal_id', $this->id)
                  ->orWhere('id', $this->id);
            }
        });

        if (!empty($this->file_no)) {
            $query->orWhere('file_no', $this->file_no);
        }

        return $query->pluck('id')->toArray();
    }

    public function getFamilyUserIdsAttribute()
    {
        $query = Patient::query();

        $query->where(function ($q) {
            if ($this->principal_id) {
                $q->where('principal_id', $this->principal_id)
                  ->orWhere('id', $this->principal_id);
            } else {
                $q->where('principal_id', $this->id)
                  ->orWhere('id', $this->id);
            }
        });

        if (!empty($this->file_no)) {
            $query->orWhere('file_no', $this->file_no);
        }

        return $query->pluck('user_id')->toArray();
    }

    public function getBillingPatientIdAttribute()
    {
        return $this->principal_id ?? $this->id;
    }

    public function scopeSearchByTerm($query, $term)
    {
        if (empty($term)) {
            return $query;
        }

        $terms = array_filter(explode(' ', trim($term)));

        return $query->where(function ($q) use ($terms, $term) {
            $q->whereHas('user', function ($u) use ($terms, $term) {
                // Ensure all parts of a spaced term match somewhere in the name
                foreach ($terms as $t) {
                    $u->where(function ($uSub) use ($t) {
                        $uSub->where('surname', 'like', "%{$t}%")
                             ->orWhere('firstname', 'like', "%{$t}%")
                             ->orWhere('othername', 'like', "%{$t}%");
                    });
                }
                // Fallbacks for full name exact match
                $u->orWhereRaw("CONCAT(firstname, ' ', surname) LIKE ?", ["%{$term}%"])
                  ->orWhereRaw("CONCAT(surname, ' ', firstname) LIKE ?", ["%{$term}%"]);
            })
            ->orWhere('file_no', 'like', "%{$term}%")
            ->orWhere('phone_no', 'like', "%{$term}%");
        })->orderByRaw("
            CASE 
                WHEN file_no LIKE ? THEN 1 
                WHEN phone_no LIKE ? THEN 3 
                ELSE 2 
            END ASC
        ", ["%{$term}%", "%{$term}%"]);
    }

    /**
     * Originating registration workbench accessor with smart fallback to file number prefix resolution.
     */
    public function getRegistrationWorkbenchAttribute($value): ?string
    {
        if (!empty($value)) {
            return $value;
        }

        return self::resolveWorkbenchFromFileNo($this->file_no) ?? 'reception';
    }

    /**
     * Get human-readable label for the originating registration workbench.
     */
    public function getRegistrationWorkbenchLabelAttribute(): string
    {
        return match($this->registration_workbench) {
            'reception' => 'Reception',
            'pharmacy' => 'Pharmacy',
            'lab' => 'Medical Lab',
            'imaging' => 'Imaging / Radiology',
            'nursing' => 'Nursing',
            'maternity' => 'Maternity',
            'hmo' => 'HMO / Insurance',
            'billing' => 'Billing',
            'emergency' => 'Emergency Intake',
            'doctor' => 'Doctor Consultation',
            'surgery' => 'Surgery / Theatre',
            'morgue' => 'Morgue / Mortuary',
            'cockpit' => 'Operational Cockpit',
            'patients_directory' => 'Patients Directory',
            'import' => 'Data Import',
            default => ucfirst($this->registration_workbench ?? 'Reception'),
        };
    }

    public function registeredBy()
    {
        return $this->belongsTo(User::class, 'registered_by');
    }

    /**
     * Compact active admission & bed summary for workbench patient header bars.
     */
    public function activeAdmissionSummary(): ?array
    {
        $adm = AdmissionRequest::with(['bed.wardRelation', 'preferredWard', 'bed.service.price'])
            ->where('patient_id', $this->id)
            ->where('discharged', 0)
            ->orderByDesc('id')
            ->first();

        if (!$adm) {
            return null;
        }

        $bed = $adm->bed;
        $wardName = $bed?->wardRelation?->name ?? ($bed?->ward ?? $adm->preferredWard?->name);
        $bedName = $bed?->name;
        $bedLabel = $bed ? trim(($wardName ? ($wardName . ' · ') : '') . ($bedName ?? 'Bed #' . $bed->id)) : null;
        $assignStart = $adm->bed_assign_date ? \Carbon\Carbon::parse($adm->bed_assign_date)->startOfDay() : null;
        $days = $assignStart ? max(1, $assignStart->diffInDays(\Carbon\Carbon::today()) + 1) : 0;

        return [
            'id' => $adm->id,
            'status' => $adm->admission_status ?: ($adm->bed_id ? 'admitted' : 'pending_checklist'),
            'ward_id' => $bed?->ward_id ?? $adm->preferred_ward_id,
            'ward_name' => $wardName,
            'bed_id' => $adm->bed_id,
            'bed_name' => $bedName,
            'bed_label' => $bedLabel,
            'bed' => $bedName ? trim(($wardName ? ($wardName . ' - ') : '') . $bedName) : 'N/A',
            'daily_rate' => $bed ? round($bed->getBillingPrice(), 2) : 0.0,
            'days_admitted' => $days,
            'admitted_date' => $adm->bed_assign_date ? \Carbon\Carbon::parse($adm->bed_assign_date)->format('d M Y') : null,
            'auto_bed_billing_paused' => (bool) ($adm->auto_bed_billing_paused ?? false),
            'reason' => $adm->admission_reason ?? $adm->note ?? 'N/A',
            'discharged' => (bool) $adm->discharged,
        ];
    }

    /**
     * Check if a given staff user can edit this patient's demographics.
     * - Reception, SuperAdmin, Admin can edit ALL patients.
     * - Departmental staff can edit patients registered by their department or by themselves.
     */
    public function canBeEditedBy($user = null): bool
    {
        $user = $user ?? auth()->user();
        if (!$user) {
            return false;
        }

        // SuperAdmin, Admin, Receptionists can edit ANY patient
        if (
            $user->hasAnyRole(['SUPERADMIN', 'ADMIN', 'super-admin', 'RECEPTIONIST', 'Receptionist'])
            || in_array($user->is_admin, [1, 2])
        ) {
            return true;
        }

        // Directly registered by this staff user
        if ($this->registered_by && (int) $this->registered_by === (int) $user->id) {
            return true;
        }

        // Workbench origin matches user's department/role
        $workbench = strtolower($this->registration_workbench ?? '');
        $roleMap = [
            'reception' => ['RECEPTIONIST', 'Receptionist'],
            'pharmacy' => ['PHARMACIST', 'Pharmacist'],
            'lab' => ['LAB SCIENTIST', 'Lab Scientist'],
            'imaging' => ['RADIOLOGIST', 'Radiologist', 'Scanning Room'],
            'nursing' => ['NURSE', 'Nurse'],
            'maternity' => ['MATERNITY', 'Maternity'],
            'hmo' => ['HMO Executive', 'HMO'],
            'billing' => ['BILLER', 'Biller'],
            'doctor' => ['DOCTOR', 'Doctor'],
            'surgery' => ['SURGEON', 'Surgeon', 'DOCTOR', 'Doctor', 'NURSE', 'Nurse'],
            'emergency' => ['NURSE', 'Nurse', 'DOCTOR', 'Doctor'],
            'morgue' => ['MORGUE', 'Morgue', 'Mortuary'],
        ];

        if (isset($roleMap[$workbench]) && $user->hasAnyRole($roleMap[$workbench])) {
            return true;
        }

        return false;
    }

    /**
     * Accessor indicating if currently authenticated staff can edit this patient.
     */
    public function getCanEditAttribute(): bool
    {
        return $this->canBeEditedBy(auth()->user());
    }

    /**
     * Human-readable registration datetime string.
     */
    public function getRegisteredOnAttribute(): string
    {
        return $this->created_at ? $this->created_at->format('M d, Y h:i A') : 'N/A';
    }

    /**
     * Human-readable name of staff member who registered this patient.
     */
    public function getRegisteredByNameAttribute(): string
    {
        if ($this->relationLoaded('registeredBy') && $this->registeredBy) {
            return trim($this->registeredBy->surname . ' ' . $this->registeredBy->firstname . ' ' . ($this->registeredBy->othername ?? ''));
        }
        if ($this->registered_by) {
            $staff = User::find($this->registered_by);
            if ($staff) {
                return trim($staff->surname . ' ' . $staff->firstname . ' ' . ($staff->othername ?? ''));
            }

            return 'Staff #' . $this->registered_by;
        }

        return 'System / Reception';
    }

    /**
     * Standardized prefix assigned to patient file numbers generated by specific workbenches.
     */
    public const WORKBENCH_PREFIXES = [
        'lab' => 'LAB-',
        'pharmacy' => 'PHARM-',
        'maternity' => 'ANC-',
        'imaging' => 'RAD-',
        'nursing' => 'NUR-',
        'emergency' => 'EMG-',
        'billing' => 'BIL-',
        'hmo' => 'HMO-',
        'surgery' => 'SURG-',
        'morgue' => 'MOR-',
        'doctor' => 'DOC-',
        'walkin' => 'EX-',
        'reception_walkin' => 'EX-',
        'reception_walk_in' => 'EX-',
    ];

    /**
     * Legacy and active file number prefixes mapped to their corresponding workbenches for backfills and auditing.
     */
    public const LEGACY_PREFIX_MAP = [
        'LAB' => 'lab',
        'PHARM' => 'pharmacy',
        'PHM' => 'pharmacy',
        'ANC' => 'maternity',
        'PANC' => 'maternity',
        'RAD' => 'imaging',
        'IMG' => 'imaging',
        'NUR' => 'nursing',
        'WRD' => 'nursing',
        'EMG' => 'emergency',
        'EX' => 'reception',
        'BIL' => 'billing',
        'HMO' => 'hmo',
        'SURG' => 'surgery',
        'TH' => 'surgery',
        'MOR' => 'morgue',
        'DOC' => 'doctor',
    ];

    /**
     * Multiple prefix options supported per clinical workbench.
     */
    public const WORKBENCH_PREFIX_OPTIONS = [
        'maternity' => ['ANC-', 'PANC-'],
    ];

    /**
     * Apply the registering department's file-number prefix to a typed or generated number.
     * A number that already starts with any of the department's allowed prefixes (e.g. ANC- or
     * PANC- for maternity) is kept as is; otherwise the main prefix is added. Departments without
     * a prefix (normal reception registration) and blank numbers are returned unchanged.
     */
    public static function applyWorkbenchPrefix(?string $fileNo, ?string $workbench): ?string
    {
        $fileNo = $fileNo === null ? null : trim($fileNo);
        $options = self::getPrefixOptionsForWorkbench($workbench);
        if ($fileNo === null || $fileNo === '' || !$options) {
            return $fileNo;
        }
        foreach ($options as $option) {
            if (str_starts_with(strtoupper($fileNo), strtoupper($option))) {
                return $fileNo;
            }
        }

        return $options[0] . ltrim($fileNo, '- ');
    }

    /**
     * Get prefix options for a given workbench.
     *
     * @return array<string>
     */
    public static function getPrefixOptionsForWorkbench(?string $workbench): array
    {
        if (!$workbench) {
            return [];
        }

        $wb = strtolower(trim($workbench));

        return self::WORKBENCH_PREFIX_OPTIONS[$wb] ?? (isset(self::WORKBENCH_PREFIXES[$wb]) ? [self::WORKBENCH_PREFIXES[$wb]] : []);
    }

    /**
     * Get the authoritative fixed prefix for a given workbench.
     */
    public static function getPrefixForWorkbench(?string $workbench): ?string
    {
        if (!$workbench) {
            return null;
        }

        return self::WORKBENCH_PREFIXES[strtolower(trim($workbench))] ?? null;
    }

    /**
     * Get all recognized prefixes used across workbenches and walk-in modalities.
     *
     * @return array<string>
     */
    public static function getAllRecognizedPrefixes(): array
    {
        $prefixes = array_values(self::WORKBENCH_PREFIXES);
        foreach (array_keys(self::LEGACY_PREFIX_MAP) as $legacyPrefix) {
            $withHyphen = $legacyPrefix . '-';
            if (!in_array($withHyphen, $prefixes, true)) {
                $prefixes[] = $withHyphen;
            }
        }

        return array_values(array_unique($prefixes));
    }

    /**
     * Resolve the originating workbench based on a patient's file number prefix.
     */
    public static function resolveWorkbenchFromFileNo(?string $fileNo): ?string
    {
        if (!$fileNo) {
            return null;
        }
        $upper = strtoupper(trim($fileNo));
        foreach (self::LEGACY_PREFIX_MAP as $prefix => $wb) {
            if (str_starts_with($upper, $prefix . '-') || str_starts_with($upper, $prefix)) {
                return $wb;
            }
        }

        return null;
    }
}
