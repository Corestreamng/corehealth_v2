<?php

namespace App\Models\Attendance;

use Illuminate\Database\Eloquent\Model;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * Attendance Clocking Module — physical kiosk or web clock point.
 *
 * Terminals authenticate with a bearer token issued once at registration; only its
 * bcrypt hash is stored (token_hash). See §3.1 and §5.3 of the module plan.
 */
class AttendanceTerminal extends Model implements Auditable
{
    use \OwenIt\Auditing\Auditable;

    protected $fillable = [
        'name',
        'terminal_code',
        'platform',
        'token_hash',
        'token_last_used',
        'location_note',
        'is_active',
        'registered_by',
        'last_seen_at',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'token_last_used' => 'datetime',
        'last_seen_at' => 'datetime',
    ];

    protected $hidden = [
        'token_hash',
    ];

    public const PLATFORM_ANDROID = 'android';
    public const PLATFORM_WINDOWS = 'windows';
    public const PLATFORM_WEB = 'web';
    public const PLATFORM_UNKNOWN = 'unknown';

    public static function platforms(): array
    {
        return [
            self::PLATFORM_ANDROID => 'Android',
            self::PLATFORM_WINDOWS => 'Windows',
            self::PLATFORM_WEB => 'Web',
            self::PLATFORM_UNKNOWN => 'Unknown',
        ];
    }

    public function registeredBy()
    {
        return $this->belongsTo(\App\Models\User::class, 'registered_by');
    }

    public function events()
    {
        return $this->hasMany(AttendanceEvent::class, 'terminal_id');
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }
}
