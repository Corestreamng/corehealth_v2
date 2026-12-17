<?php

namespace App\Models\Attendance;

use App\Models\Staff;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Attendance Clocking Module — raw punch event (source of truth).
 *
 * Never deleted; a correction voids the event and records who and why.
 * See docs_archive/ATTENDANCE_CLOCKING_MODULE_PLAN.md §3.3.
 */
class AttendanceEvent extends Model
{
    protected $fillable = [
        'staff_id',
        'event_type',
        'event_at',
        'source',
        'terminal_id',
        'verification_method',
        'verification_passed',
        'ip_address',
        'notes',
        'idempotency_key',
        'is_voided',
        'voided_by',
        'voided_at',
        'void_reason',
    ];

    protected $casts = [
        'event_at' => 'datetime',
        'verification_passed' => 'boolean',
        'is_voided' => 'boolean',
        'voided_at' => 'datetime',
    ];

    public const TYPE_CLOCK_IN = 'clock_in';
    public const TYPE_CLOCK_OUT = 'clock_out';

    public const SOURCE_TERMINAL = 'terminal';
    public const SOURCE_ESS = 'ess';
    public const SOURCE_MOBILE = 'mobile';
    public const SOURCE_ADMIN = 'admin_manual';

    public const METHOD_FINGERPRINT = 'fingerprint';
    public const METHOD_PASSWORD = 'password';
    public const METHOD_ADMIN = 'admin_override';

    public function staff()
    {
        return $this->belongsTo(Staff::class);
    }

    public function terminal()
    {
        return $this->belongsTo(AttendanceTerminal::class, 'terminal_id');
    }

    public function voidedBy()
    {
        return $this->belongsTo(User::class, 'voided_by');
    }

    public function scopeActive($query)
    {
        return $query->where('is_voided', false);
    }

    public function scopeForStaff($query, $staffId)
    {
        return $query->where('staff_id', $staffId);
    }

    public function scopeForDate($query, $date)
    {
        return $query->whereDate('event_at', $date);
    }

    public function isClockIn(): bool
    {
        return $this->event_type === self::TYPE_CLOCK_IN;
    }

    public function isClockOut(): bool
    {
        return $this->event_type === self::TYPE_CLOCK_OUT;
    }
}
