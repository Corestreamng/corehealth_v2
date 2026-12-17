<?php

namespace App\Models\Attendance;

use App\Models\Staff;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Attendance Clocking Module — ESS correction request.
 *
 * A staff member asks HR to correct a day; a supervisor or HR reviews it.
 * See docs_archive/ATTENDANCE_CLOCKING_MODULE_PLAN.md §7.2.
 */
class AttendanceCorrection extends Model
{
    protected $fillable = [
        'staff_id',
        'work_date',
        'requested_by',
        'correction_type',
        'proposed_value',
        'reason',
        'status',
        'reviewed_by',
        'reviewed_at',
        'review_notes',
    ];

    protected $casts = [
        'work_date' => 'date',
        'reviewed_at' => 'datetime',
    ];

    public const STATUS_PENDING = 'pending';
    public const STATUS_APPROVED = 'approved';
    public const STATUS_REJECTED = 'rejected';

    public static function types(): array
    {
        return [
            'clock_in' => 'Missing / wrong clock-in',
            'clock_out' => 'Missing / wrong clock-out',
            'work_date' => 'Wrong date',
            'other' => 'Other',
        ];
    }

    public function staff()
    {
        return $this->belongsTo(Staff::class);
    }

    public function requestedBy()
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function reviewedBy()
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function scopePending($query)
    {
        return $query->where('status', self::STATUS_PENDING);
    }

    public function getStatusBadgeAttribute(): string
    {
        return match ($this->status) {
            self::STATUS_PENDING => 'warning',
            self::STATUS_APPROVED => 'success',
            self::STATUS_REJECTED => 'danger',
            default => 'secondary',
        };
    }
}
