<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;
use OwenIt\Auditing\Contracts\Auditable;

class Service extends Model implements Auditable
{
    use HasFactory;
    use \OwenIt\Auditing\Auditable;

    /**
     * The "booted" method of the model.
     *
     * @return void
     */
    protected static function booted()
    {
        static::addGlobalScope('active', function ($builder) {
            $builder->where('status', 1);
        });

        // Enforce /v1-result-templates/manage as the single source of truth for V1 templates.
        // Row-level services.template always mirrors the linked V1ResultTemplate and cannot be edited directly.
        static::saving(function (Service $service) {
            if (!Schema::hasColumn('services', 'v1_result_template_id')) {
                return;
            }

            if ($service->v1_result_template_id) {
                $linked = V1ResultTemplate::find($service->v1_result_template_id);
                $service->template = ($linked && $linked->is_active) ? $linked->content : null;
            } elseif ($service->exists && $service->isDirty('v1_result_template_id')) {
                // Unlinked on purpose: no V1 template any more.
                $service->template = null;
            } elseif ($service->isDirty('template')) {
                // Not linked: the stored HTML cannot be edited directly (it is kept, unused, so
                // `templates:sync-service-links` can still match it to a shared template later).
                $service->template = $service->exists ? $service->getOriginal('template') : null;
            }
        });
    }

    protected $fillable = [
        'user_id',
        'category_id',
        'department_id',
        'service_name',
        'service_code',
        'price_assign',
        'status',
        'v1_result_template_id',
        'result_template_v2',
        'is_combo',
        'consult_cycle_duration',
    ];

    protected $casts = [
        'result_template_v2' => 'array',
    ];

    public function requests()
    {
        return $this->hasMany(ProductOrServiceRequest::class, 'product_id', 'id');
    }

    public function price()
    {
        return $this->hasOne(ServicePrice::class, 'service_id', 'id');
    }

    public function category()
    {
        return $this->belongsTo(ServiceCategory::class, 'category_id', 'id');
    }

    public function department()
    {
        return $this->belongsTo(Department::class, 'department_id', 'id');
    }

    /**
     * Shared V1 result template linked to this service (when not using custom inline HTML).
     */
    public function v1ResultTemplate()
    {
        return $this->belongsTo(V1ResultTemplate::class, 'v1_result_template_id', 'id');
    }

    /**
     * Resolve effective V1 HTML: live linked V1ResultTemplate content when linked, else inline services.template.
     */
    public function resolveV1TemplateHtml(): string
    {
        if ($this->v1_result_template_id) {
            $linked = $this->relationLoaded('v1ResultTemplate')
                ? $this->v1ResultTemplate
                : $this->v1ResultTemplate()->first();

            return ($linked && $linked->is_active) ? (string) $linked->content : '';
        }

        if (!Schema::hasColumn('services', 'v1_result_template_id') && is_string($this->template)) {
            return $this->template;
        }

        return '';
    }

    /**
     * Check whether this service has a V1 WYSIWYG HTML result template.
     */
    public function hasV1Template(): bool
    {
        return trim($this->resolveV1TemplateHtml()) !== '';
    }

    /**
     * Check whether this service has a structured V2 result template.
     */
    public function hasV2Template(): bool
    {
        return is_array($this->result_template_v2) && !empty($this->result_template_v2['parameters']);
    }

    /**
     * Build the result template payload used by Lab and Imaging result entry windows.
     */
    public function resolveResultTemplateConfig(): array
    {
        $v1Html = $this->resolveV1TemplateHtml();
        $hasV1 = trim($v1Html) !== '';
        $hasV2 = $this->hasV2Template();
        $v2Structure = $hasV2 ? $this->result_template_v2 : null;

        $defaultVersion = $hasV2 ? (int) ($v2Structure['default_version'] ?? 2) : 1;
        if ($defaultVersion === 1 && !$hasV1 && $hasV2) {
            $defaultVersion = 2;
        }
        if ($defaultVersion !== 1 && $defaultVersion !== 2) {
            $defaultVersion = $hasV2 ? 2 : 1;
        }

        return [
            'id' => $this->id,
            'name' => $this->service_name,
            'template_version' => $defaultVersion,
            'template_body' => $hasV1 ? $v1Html : '',
            'template_structure' => $v2Structure,
            'has_v1_template' => $hasV1,
            'has_v2_template' => $hasV2,
            'v1_result_template_id' => $this->v1_result_template_id,
        ];
    }

    /**
     * Get the effective department ID: explicit service override first, fallback to category default.
     */
    public function getEffectiveDepartmentId(): ?int
    {
        if ($this->department_id) {
            return (int) $this->department_id;
        }

        return $this->category && $this->category->department_id ? (int) $this->category->department_id : null;
    }

    /**
     * Get the effective department model.
     */
    public function getEffectiveDepartment(): ?Department
    {
        if ($this->department) {
            return $this->department;
        }

        return $this->category?->department;
    }

    /**
     * Get the effective department name with fallback.
     */
    public function getEffectiveDepartmentName(string $fallback = 'General'): string
    {
        return $this->getEffectiveDepartment()?->name ?? $fallback;
    }

    /**
     * Get the prices that owns the service
     *
     */
    public function prices()
    {
        return $this->belongsTo(price_list::class, 'price_list_id', 'id');
    }

    /**
     * Get the procedure definition (if this service is a procedure).
     * Only services with category_id = procedure_category_id will have this.
     */
    public function procedureDefinition()
    {
        return $this->hasOne(ProcedureDefinition::class, 'service_id', 'id');
    }

    /**
     * Check if this service is a lab (investigation) service.
     */
    public function isLab(): bool
    {
        return (int) $this->category_id === (int) appsettings('investigation_category_id', 2);
    }

    /**
     * Check if this service is an imaging service.
     */
    public function isImaging(): bool
    {
        return (int) $this->category_id === (int) appsettings('imaging_category_id', 6);
    }

    /**
     * Check if this service is a procedure.
     */
    public function isProcedure()
    {
        return $this->procedureDefinition()->exists();
    }

    /**
     * Check if this service is surgical.
     */
    public function getIsSurgicalAttribute(): bool
    {
        return (bool) ($this->procedureDefinition?->is_surgical ?? false);
    }

    /**
     * Get the items that make up this combo service.
     */
    public function bundleItems()
    {
        return $this->hasMany(ServiceBundleItem::class, 'parent_service_id', 'id')->orderBy('sort_order');
    }
}
