<?php

namespace App\Models\Attendance;

use App\Models\Staff;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * Attendance Clocking Module — HR adjustment audit record.
 *
 * Stores who corrected a day's attendance, why, and the summary before/after.
 * See docs_archive/ATTENDANCE_CLOCKING_MODULE_PLAN.md §3.5.
 */
class AttendanceAdjustment extends Model implements Auditable
{
    use \OwenIt\Auditing\Auditable;

    protected $fillable = [
        'staff_id',
        'work_date',
        'adjusted_by',
        'reason',
        'before_summary',
        'after_summary',
    ];

    protected $casts = [
        'work_date' => 'date',
        'before_summary' => 'array',
        'after_summary' => 'array',
    ];

    public function staff()
    {
        return $this->belongsTo(Staff::class);
    }

    public function adjustedBy()
    {
        return $this->belongsTo(User::class, 'adjusted_by');
    }
}
