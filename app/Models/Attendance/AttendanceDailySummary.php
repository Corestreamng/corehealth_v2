<?php

namespace App\Models\Attendance;

use App\Models\Staff;
use Illuminate\Database\Eloquent\Model;

/**
 * Attendance Clocking Module — derived daily summary.
 *
 * Recomputed from non-voided events by AttendanceService::recomputeDay().
 * See docs_archive/ATTENDANCE_CLOCKING_MODULE_PLAN.md §3.4 and §4.2.
 */
class AttendanceDailySummary extends Model
{
    protected $fillable = [
        'staff_id',
        'work_date',
        'first_in_at',
        'last_out_at',
        'total_minutes',
        'late_minutes',
        'status',
        'computed_at',
    ];

    protected $casts = [
        'work_date' => 'date',
        'first_in_at' => 'datetime',
        'last_out_at' => 'datetime',
        'total_minutes' => 'integer',
        'late_minutes' => 'integer',
        'computed_at' => 'datetime',
    ];

    public const STATUS_PRESENT = 'present';
    public const STATUS_PRESENT_LATE = 'present_late';
    public const STATUS_HALF_DAY = 'half_day';
    public const STATUS_INCOMPLETE = 'incomplete';
    public const STATUS_ABSENT = 'absent';
    public const STATUS_ON_LEAVE = 'on_leave';
    public const STATUS_HOLIDAY = 'holiday';
    public const STATUS_WEEKEND = 'weekend';

    public static function statuses(): array
    {
        return [
            self::STATUS_PRESENT => 'Present',
            self::STATUS_PRESENT_LATE => 'Present (Late)',
            self::STATUS_HALF_DAY => 'Half Day',
            self::STATUS_INCOMPLETE => 'Incomplete',
            self::STATUS_ABSENT => 'Absent',
            self::STATUS_ON_LEAVE => 'On Leave',
            self::STATUS_HOLIDAY => 'Holiday',
            self::STATUS_WEEKEND => 'Weekend',
        ];
    }

    public function staff()
    {
        return $this->belongsTo(Staff::class);
    }

    public function scopeForDate($query, $date)
    {
        return $query->whereDate('work_date', $date);
    }

    public function scopeForMonth($query, string $month)
    {
        return $query->whereYear('work_date', substr($month, 0, 4))
            ->whereMonth('work_date', substr($month, 5, 2));
    }

    public function scopeExceptions($query)
    {
        return $query->whereIn('status', [
            self::STATUS_PRESENT_LATE,
            self::STATUS_HALF_DAY,
            self::STATUS_INCOMPLETE,
            self::STATUS_ABSENT,
            self::STATUS_ON_LEAVE,
        ]);
    }

    public function isPresent(): bool
    {
        return in_array($this->status, [self::STATUS_PRESENT, self::STATUS_PRESENT_LATE, self::STATUS_HALF_DAY, self::STATUS_INCOMPLETE]);
    }

    public function getStatusLabelAttribute(): string
    {
        return self::statuses()[$this->status] ?? ucfirst(str_replace('_', ' ', (string) $this->status));
    }

    public function getStatusBadgeAttribute(): string
    {
        return match ($this->status) {
            self::STATUS_PRESENT => 'success',
            self::STATUS_PRESENT_LATE => 'warning',
            self::STATUS_HALF_DAY => 'info',
            self::STATUS_INCOMPLETE => 'warning',
            self::STATUS_ABSENT => 'danger',
            self::STATUS_ON_LEAVE => 'primary',
            self::STATUS_HOLIDAY => 'secondary',
            self::STATUS_WEEKEND => 'light',
            default => 'secondary',
        };
    }

    public function getFormattedTotalAttribute(): string
    {
        return self::formatMinutes($this->total_minutes);
    }

    public static function formatMinutes(?int $minutes): string
    {
        $minutes = (int) ($minutes ?? 0);
        $hours = intdiv($minutes, 60);
        $mins = $minutes % 60;

        return $hours > 0 ? "{$hours}h " . str_pad((string) $mins, 2, '0', STR_PAD_LEFT) . 'm' : "{$mins}m";
    }
}
