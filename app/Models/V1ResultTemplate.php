<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;
use OwenIt\Auditing\Contracts\Auditable;

class V1ResultTemplate extends Model implements Auditable
{
    use HasFactory;
    use \OwenIt\Auditing\Auditable;

    protected $table = 'v1_result_templates';

    protected static function booted()
    {
        static::saved(function (V1ResultTemplate $template) {
            $template->syncLinkedServices();
        });

        static::deleting(function (V1ResultTemplate $template) {
            if (!Schema::hasColumn('services', 'v1_result_template_id')) {
                return;
            }

            Service::withoutGlobalScope('active')
                ->where('v1_result_template_id', $template->id)
                ->get()
                ->each(function (Service $service) {
                    $service->v1_result_template_id = null;
                    $service->template = null;
                    $service->save();
                });
        });
    }

    protected $fillable = [
        'name',
        'description',
        'content',
        'category',
        'template_type',
        'sort_order',
        'is_active',
        'created_by',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'sort_order' => 'integer',
    ];

    /**
     * Scope: only active templates
     */
    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    /**
     * Get the user who created this template.
     */
    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Services whose V1 template is linked to this shared template.
     */
    public function services()
    {
        return $this->hasMany(Service::class, 'v1_result_template_id', 'id');
    }

    /**
     * Propagate this template's active HTML content to every linked Service row.
     */
    public function syncLinkedServices(): int
    {
        if (!Schema::hasColumn('services', 'v1_result_template_id')) {
            return 0;
        }

        $services = Service::withoutGlobalScope('active')
            ->where('v1_result_template_id', $this->id)
            ->get();

        $syncedContent = $this->is_active ? $this->content : null;

        foreach ($services as $service) {
            $service->template = $syncedContent;
            $service->saveQuietly();
        }

        return $services->count();
    }
}
