<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use OwenIt\Auditing\Contracts\Auditable;

class Hmo extends Model implements Auditable
{
    use HasFactory;
    use \OwenIt\Auditing\Auditable;

    protected $fillable = [
            'name',
            'desc',
            'status',
            'discount',
            'hmo_scheme_id',
        ];

    public function scheme()
    {
        return $this->belongsTo(HmoScheme::class, 'hmo_scheme_id');
    }

    /**
     * HMOs that actually insure patients: everything except the Self/Private
     * scheme. Self-pay patients never get tariffs, so tariff generation and
     * tariff management iterate over this scope only.
     */
    public function scopeInsured($query)
    {
        return $query->where(function ($q) {
            $q->whereNull('hmo_scheme_id')
                ->orWhereDoesntHave('scheme', fn ($s) => $s->where('code', \App\Helpers\HmoHelper::SELF_PAY_SCHEME_CODE));
        });
    }

    /** True for the Self/Private scheme (patients pay the standard price). */
    public function isSelfPay(): bool
    {
        return \App\Helpers\HmoHelper::isPrivateHmo($this->id);
    }

    public function patients()
    {
        return $this->hasMany(Patient::class, 'hmo_id', 'id');
    }
}
