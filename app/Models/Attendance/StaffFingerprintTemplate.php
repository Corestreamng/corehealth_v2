<?php

namespace App\Models\Attendance;

use App\Models\Staff;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Attendance Clocking Module — encrypted staff fingerprint template.
 *
 * See docs_archive/ATTENDANCE_CLOCKING_MODULE_PLAN.md §9.4.
 */
class StaffFingerprintTemplate extends Model
{
    protected $fillable = [
        'staff_id',
        'template_data',
        'sdk_version',
        'enrolled_by',
        'enrolled_at',
    ];

    protected $casts = [
        'enrolled_at' => 'datetime',
    ];

    protected $hidden = [
        'template_data',
    ];

    public function staff()
    {
        return $this->belongsTo(Staff::class);
    }

    public function enrolledBy()
    {
        return $this->belongsTo(User::class, 'enrolled_by');
    }
}
