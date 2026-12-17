<?php

namespace App\Models\Attendance;

use Illuminate\Database\Eloquent\Model;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * Attendance Clocking Module — facility attendance policy.
 *
 * See docs_archive/ATTENDANCE_CLOCKING_MODULE_PLAN.md §3.2, §4.2 and §4.3.
 */
class AttendancePolicy extends Model implements Auditable
{
    use \OwenIt\Auditing\Auditable;

    protected $fillable = [
        'name',
        'expected_in_time',
        'expected_out_time',
        'grace_period_minutes',
        'min_half_day_minutes',
        'is_default',
    ];

    protected $casts = [
        'grace_period_minutes' => 'integer',
        'min_half_day_minutes' => 'integer',
        'is_default' => 'boolean',
    ];

    public function scopeDefault($query)
    {
        return $query->where('is_default', true);
    }

    /**
     * The facility policy, created on first use with sensible defaults.
     */
    public static function current(): self
    {
        return static::default()->first()
            ?? static::firstOrCreate(['is_default' => true], ['name' => 'Default Policy']);
    }
}
