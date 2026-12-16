<?php

namespace App\Services;

use App\Interoperability\Models\SdkClient;
use App\Interoperability\Models\SdkTokenAudit;
use App\Models\ApplicationStatu;
use App\Models\ServiceCategory;
use App\Models\User;
use App\Services\Demo\DemoMode;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Log;

class HospitalConfigService
{
    public const CATEGORIES = [
        'branding' => 'Hospital & Branding',
        'clinical' => 'Clinical & Admissions',
        'billing' => 'Billing, Orders & Walk-In',
        'diagnostics_pharmacy' => 'Lab, Imaging & Pharmacy',
        'printing_locale' => 'Printing & Localization',
        'comms' => 'Email & Notifications',
        'ai' => 'AI & LLM Gateway',
        'integrations' => 'Integrations & SDK',
        'system' => 'System & Backups',
    ];

    /**
     * Emergency intake role toggles (dynamic per role).
     */
    public const EMERGENCY_INTAKE_FLAGS = [
        'enable_ei_reception' => 'Receptionist / Front Desk',
        'enable_ei_doctor' => 'Doctor / Physician',
        'enable_ei_nursing' => 'Nurse / Midwife',
        'enable_ei_lab' => 'Laboratory',
        'enable_ei_imaging' => 'Imaging / Radiology',
        'enable_ei_pharmacy' => 'Pharmacy',
        'enable_ei_billing' => 'Billing / Cashier',
        'enable_ei_hmo' => 'HMO / Insurance',
    ];

    public static function isValidCategory(string $category): bool
    {
        return array_key_exists($category, self::CATEGORIES);
    }

    /**
     * Validation rules per category.
     */
    public function rulesForCategory(string $category): array
    {
        return match ($category) {
            'branding' => [
                'site_name' => 'required|string|max:255',
                'site_abbreviation' => 'nullable|string|max:10',
                'version' => 'nullable|string|max:50',
                'dashboard_mode' => 'nullable|string|in:cockpit,classic',
                'notification_sound' => 'nullable',
                'description' => 'nullable|string',
                'header_text' => 'nullable|string',
                'footer_text' => 'nullable|string',
                'contact_address' => 'nullable|string',
                'contact_phones' => 'nullable|string',
                'contact_emails' => 'nullable|string',
                'social_links' => 'nullable|string',
                'hos_color' => 'nullable|string|max:7',
                'show_branded_homepage' => 'boolean',
                'seo_indexable' => 'boolean',
                'seo_facility_website' => 'nullable|url|max:255',
                'seo_google_verification' => 'nullable|string|max:191',
                'seo_bing_verification' => 'nullable|string|max:191',
            ],
            'clinical' => [
                'goonline' => 'boolean',
                'enable_treatment_plans_in_consult' => 'boolean',
                'require_treatment_plan_in_consult' => 'boolean',
                'requirediagnosis' => 'boolean',
                'doctor_full_admission' => 'boolean',
                'doctor_full_discharge' => 'boolean',
                'nurse_can_admit' => 'boolean',
                'nurse_can_discharge' => 'boolean',
                'allow_doctor_set_procedure_price' => 'boolean',
                'consultation_cycle_duration' => 'nullable|integer|min:1',
                'strict_encounter_navigation' => 'nullable|boolean',
                'note_edit_window' => 'nullable|integer|min:1',
                'result_edit_duration' => 'nullable|integer|min:1',
                'enable_ei_reception' => 'boolean',
                'enable_ei_imaging' => 'boolean',
                'enable_ei_hmo' => 'boolean',
                'enable_ei_pharmacy' => 'boolean',
                'enable_ei_nursing' => 'boolean',
                'enable_ei_billing' => 'boolean',
                'enable_ei_lab' => 'boolean',
                'enable_ei_doctor' => 'boolean',
                'consent_template' => 'nullable|string',
            ],
            'billing' => [
                'lab_requires_billing' => 'boolean',
                'imaging_requires_billing' => 'boolean',
                'pharmacy_requires_billing' => 'boolean',
                'nursing_billing_mode' => 'nullable|in:sheet,tabbed',
                'auto_bed_billing_enabled' => 'boolean',
                'credit_bills_require_audit' => 'boolean',
                'walkin_biller_enabled' => 'nullable|boolean',
                'walkin_reception_enabled' => 'nullable|boolean',
                'walkin_lab_enabled' => 'nullable|boolean',
                'walkin_imaging_enabled' => 'nullable|boolean',
                'walkin_products_enabled' => 'nullable|boolean',
                'walkin_procedures_enabled' => 'nullable|boolean',
                'walkin_free_form_enabled' => 'nullable|boolean',
                'bed_service_category_id' => 'nullable|integer|min:1',
                'investigation_category_id' => 'nullable|integer|min:1',
                'consultation_category_id' => 'nullable|integer|min:1',
                'nursing_service_category' => 'nullable|integer|min:1',
                'misc_service_category_id' => 'nullable|integer',
                'imaging_category_id' => 'nullable|integer',
                'morgue_category_id' => 'nullable|integer',
                'registration_category_id' => 'nullable|exists:service_categories,id',
                'procedure_category_id' => 'nullable|integer|exists:service_categories,id',
            ],
            'diagnostics_pharmacy' => [
                'lab_results_require_approval' => 'boolean',
                'imaging_results_require_approval' => 'boolean',
                'enable_nhmis_results_tracking' => 'boolean',
                'doctor_can_enter_lab_result' => 'boolean',
                'nurse_can_enter_lab_result' => 'boolean',
                'doctor_can_enter_imaging_result' => 'boolean',
                'nurse_can_enter_imaging_result' => 'boolean',
                'doctor_self_approve_lab_result' => 'boolean',
                'nurse_self_approve_lab_result' => 'boolean',
                'doctor_self_approve_imaging_result' => 'boolean',
                'nurse_self_approve_imaging_result' => 'boolean',
                'enable_structured_dose' => 'boolean',
                'default_dose_mode' => 'nullable|in:simple,structured',
                'pharmacy_default_qty_to_one' => 'boolean',
                'allow_piece_sale' => 'boolean',
                'allow_halve_sale' => 'boolean',
            ],
            'printing_locale' => [
                'language' => 'nullable|string|in:en,fr,nl,es,pt,ar,zh',
                'currency_symbol' => 'nullable|string|max:10',
                'timezone' => 'nullable|string|max:50',
                'thermal_printer_width' => 'nullable|string|in:xp58,w58,w76,w80,w112',
                'show_prescription_dose_on_receipt' => 'boolean',
            ],
            'comms' => [
                'smtp_host' => 'nullable|string|max:255',
                'smtp_port' => 'nullable|integer|min:1|max:65535',
                'smtp_username' => 'nullable|string|max:255',
                'smtp_password' => 'nullable|string|max:255',
                'smtp_encryption' => 'nullable|in:tls,ssl',
                'smtp_from_address' => 'nullable|email|max:255',
                'smtp_from_name' => 'nullable|string|max:255',
                'send_appointment_email_to_doctors' => 'boolean',
                'send_appointment_email_to_patients' => 'boolean',
                'chat_enabled' => 'boolean',
                'group_chat_enabled' => 'boolean',
                'enable_twakto' => 'boolean',
            ],
            'ai' => [
                'llm_config' => 'nullable|array',
            ],
            'integrations' => [
                'wecare_enabled' => 'nullable|boolean',
                'wecare_url' => 'nullable|string|max:255',
                'wecare_facility_id' => 'nullable|string|max:64',
                'wecare_api_key' => 'nullable|string|max:255',
                'wecare_auto_sync_encounters' => 'nullable|boolean',
                'wecare_auto_sync_labs' => 'nullable|boolean',
                'wecare_allow_patient_lookup' => 'nullable|boolean',
                'client_id' => 'nullable|string',
                'client_secret' => 'nullable|string',
                'dhis_api_url' => 'nullable|string',
                'dhis_org_unit' => 'nullable|string',
                'dhis_tracked_entity_program' => 'nullable|string',
                'dhis_tracked_entity_program_stage1' => 'nullable|string',
                'dhis_tracked_entity_program_stage2' => 'nullable|string',
                'dhis_tracked_entity_program_event_dataelement' => 'nullable|string',
                'dhis_username' => 'nullable|string',
                'dhis_pass' => 'nullable|string',
                'dhis_tracked_entity_type' => 'nullable|string',
                'dhis_tracked_entity_attr_fname' => 'nullable|string',
                'dhis_tracked_entity_attr_lname' => 'nullable|string',
                'dhis_tracked_entity_attr_gender' => 'nullable|string',
                'dhis_tracked_entity_attr_dob' => 'nullable|string',
                'dhis_tracked_entity_attr_city' => 'nullable|string',
                'corehms_superadmin_url' => 'nullable|string',
                'corehms_superadmin_username' => 'nullable|string',
                'corehms_superadmin_pass' => 'nullable|string',
            ],
            'system' => [
                'active' => 'boolean',
                'debug_mode' => 'boolean',
                'backup_compression' => 'boolean',
                'auto_backup_enabled' => 'boolean',
                'backup_retention_days' => 'nullable|integer|min:0|max:3650',
                'backup_auto_prune' => 'boolean',
                'backup_replicate_external' => 'boolean',
            ],
            default => [],
        };
    }

    /**
     * Checkbox boolean fields per category.
     */
    public function checkboxesForCategory(string $category): array
    {
        return match ($category) {
            'branding' => [
                'notification_sound',
                'show_branded_homepage',
                'seo_indexable',
            ],
            'clinical' => [
                'goonline',
                'enable_treatment_plans_in_consult',
                'require_treatment_plan_in_consult',
                'requirediagnosis',
                'doctor_full_admission',
                'doctor_full_discharge',
                'nurse_can_admit',
                'nurse_can_discharge',
                'allow_doctor_set_procedure_price',
                'strict_encounter_navigation',
                'enable_ei_reception',
                'enable_ei_imaging',
                'enable_ei_hmo',
                'enable_ei_pharmacy',
                'enable_ei_nursing',
                'enable_ei_billing',
                'enable_ei_lab',
                'enable_ei_doctor',
            ],
            'billing' => [
                'lab_requires_billing',
                'imaging_requires_billing',
                'pharmacy_requires_billing',
                'auto_bed_billing_enabled',
                'credit_bills_require_audit',
                'walkin_biller_enabled',
                'walkin_reception_enabled',
                'walkin_lab_enabled',
                'walkin_imaging_enabled',
                'walkin_products_enabled',
                'walkin_procedures_enabled',
                'walkin_free_form_enabled',
            ],
            'diagnostics_pharmacy' => [
                'lab_results_require_approval',
                'imaging_results_require_approval',
                'enable_nhmis_results_tracking',
                'doctor_can_enter_lab_result',
                'nurse_can_enter_lab_result',
                'doctor_can_enter_imaging_result',
                'nurse_can_enter_imaging_result',
                'doctor_self_approve_lab_result',
                'nurse_self_approve_lab_result',
                'doctor_self_approve_imaging_result',
                'nurse_self_approve_imaging_result',
                'enable_structured_dose',
                'pharmacy_default_qty_to_one',
                'allow_piece_sale',
                'allow_halve_sale',
            ],
            'printing_locale' => [
                'show_prescription_dose_on_receipt',
            ],
            'comms' => [
                'send_appointment_email_to_doctors',
                'send_appointment_email_to_patients',
                'chat_enabled',
                'group_chat_enabled',
                'enable_twakto',
            ],
            'integrations' => [
                'wecare_enabled',
                'wecare_auto_sync_encounters',
                'wecare_auto_sync_labs',
                'wecare_allow_patient_lookup',
            ],
            'system' => [
                'backup_compression',
                'auto_backup_enabled',
                'backup_auto_prune',
                'backup_replicate_external',
            ],
            default => [],
        };
    }

    /**
     * Update a single category without altering fields in any other category.
     */
    public function updateCategory(string $category, Request $request, ?User $actor = null): ApplicationStatu
    {
        if (!self::isValidCategory($category)) {
            abort(404, "Unknown configuration category: {$category}");
        }

        $validated = $request->validate($this->rulesForCategory($category));
        $config = $this->getOrCreateConfig();
        $isJson = $request->expectsJson() || $request->isJson();

        foreach ($this->checkboxesForCategory($category) as $checkbox) {
            $validated[$checkbox] = $isJson
                ? $request->boolean($checkbox)
                : $request->has($checkbox);
        }

        if ($category === 'branding') {
            $validated['dashboard_mode'] = $request->input('dashboard_mode', 'cockpit') ?: 'cockpit';
            if (DemoMode::isDemoUser($actor)) {
                foreach (['show_branded_homepage', 'seo_indexable', 'seo_facility_website', 'seo_google_verification', 'seo_bing_verification'] as $locked) {
                    unset($validated[$locked]);
                }
            }
            if ($request->hasFile('logo')) {
                $validated['logo'] = base64_encode(file_get_contents($request->file('logo')->getRealPath()));
            }
            if ($request->hasFile('favicon')) {
                $validated['favicon'] = base64_encode(file_get_contents($request->file('favicon')->getRealPath()));
            }
        }

        if ($category === 'billing') {
            $validated['nursing_billing_mode'] = in_array($request->input('nursing_billing_mode'), ['sheet', 'tabbed'], true)
                ? $request->input('nursing_billing_mode')
                : 'sheet';
        }

        if ($category === 'diagnostics_pharmacy') {
            $validated['default_dose_mode'] = $request->input('default_dose_mode', 'structured') ?: 'structured';
        }

        if ($category === 'ai' && $request->has('llm_config')) {
            $validated['llm_config'] = $this->processLlmConfig($request->input('llm_config'), $config);
        }

        $config->fill($validated);
        $config->save();

        clearAppSettingsCache();

        return $config->fresh();
    }

    /**
     * Full-form update (legacy PUT /admin/hospital-config compatibility).
     */
    public function updateAll(Request $request, ?User $actor = null): ApplicationStatu
    {
        $allRules = [];
        foreach (array_keys(self::CATEGORIES) as $cat) {
            $allRules = array_merge($allRules, $this->rulesForCategory($cat));
        }

        $validated = $request->validate($allRules);
        $config = $this->getOrCreateConfig();
        $isJson = $request->expectsJson() || $request->isJson();

        foreach (array_keys(self::CATEGORIES) as $cat) {
            foreach ($this->checkboxesForCategory($cat) as $checkbox) {
                $validated[$checkbox] = $isJson
                    ? $request->boolean($checkbox)
                    : $request->has($checkbox);
            }
        }

        $validated['dashboard_mode'] = $request->input('dashboard_mode', 'cockpit') ?: 'cockpit';
        $validated['default_dose_mode'] = $request->input('default_dose_mode', 'structured') ?: 'structured';
        $validated['nursing_billing_mode'] = in_array($request->input('nursing_billing_mode'), ['sheet', 'tabbed'], true)
            ? $request->input('nursing_billing_mode')
            : 'sheet';

        if (DemoMode::isDemoUser($actor)) {
            foreach (['show_branded_homepage', 'seo_indexable', 'seo_facility_website', 'seo_google_verification', 'seo_bing_verification'] as $locked) {
                unset($validated[$locked]);
            }
        }

        if ($request->has('llm_config')) {
            $validated['llm_config'] = $this->processLlmConfig($request->input('llm_config'), $config);
        }

        if ($request->hasFile('logo')) {
            $validated['logo'] = base64_encode(file_get_contents($request->file('logo')->getRealPath()));
        }

        if ($request->hasFile('favicon')) {
            $validated['favicon'] = base64_encode(file_get_contents($request->file('favicon')->getRealPath()));
        }

        $config->fill($validated);
        $config->save();

        clearAppSettingsCache();

        return $config->fresh();
    }

    /**
     * Build structured payload for the mobile staff app (grouped by the 9 categories).
     */
    public function getStructuredPayload(?User $actor = null): array
    {
        $config = $this->getOrCreateConfig();
        $llmConfig = is_string($config->llm_config)
            ? json_decode($config->llm_config, true)
            : (is_array($config->llm_config) ? $config->llm_config : []);

        // Mask encrypted LLM API keys before sending over API
        $safeLlm = $llmConfig;
        if (!empty($safeLlm['providers']) && is_array($safeLlm['providers'])) {
            foreach ($safeLlm['providers'] as $prov => $data) {
                $hasKey = !empty($data['api_key']);
                $safeLlm['providers'][$prov]['has_api_key'] = $hasKey;
                $safeLlm['providers'][$prov]['api_key'] = '';
            }
        }

        $serviceCategories = ServiceCategory::orderBy('category_name')
            ->get(['id', 'category_name'])
            ->map(fn ($c) => ['id' => $c->id, 'name' => $c->category_name])
            ->values();

        $sdkClients = SdkClient::orderBy('id', 'desc')->get()->map(fn ($c) => [
            'id' => $c->id,
            'client_id' => $c->client_id,
            'name' => $c->name,
            'organization' => $c->organization,
            'allowed_scopes' => $c->allowed_scopes ?? ['*'],
            'rate_limit_rpm' => (int) ($c->rate_limit_rpm ?? 120),
            'is_active' => (bool) $c->is_active,
        ])->values();

        $activeTokens = SdkTokenAudit::whereNull('revoked_at')
            ->where('expires_at', '>', now())
            ->orderBy('id', 'desc')
            ->limit(15)
            ->get()
            ->map(fn ($t) => [
                'token_jti' => $t->token_jti,
                'client_id' => $t->client_id,
                'expires_at' => optional($t->expires_at)->toIso8601String(),
                'created_at' => optional($t->created_at)->toIso8601String(),
            ])->values();

        return [
            'categories' => collect(self::CATEGORIES)->map(fn ($label, $key) => [
                'key' => $key,
                'label' => $label,
            ])->values(),
            'demo_locked' => DemoMode::isDemoUser($actor),
            'values' => [
                'branding' => [
                    'site_name' => $config->site_name ?? '',
                    'site_abbreviation' => $config->site_abbreviation ?? '',
                    'version' => $config->version ?? '',
                    'dashboard_mode' => $config->dashboard_mode ?? 'cockpit',
                    'notification_sound' => (bool) $config->notification_sound,
                    'description' => $config->description ?? '',
                    'header_text' => $config->header_text ?? '',
                    'footer_text' => $config->footer_text ?? '',
                    'contact_address' => $config->contact_address ?? '',
                    'contact_phones' => $config->contact_phones ?? '',
                    'contact_emails' => $config->contact_emails ?? '',
                    'social_links' => $config->social_links ?? '',
                    'hos_color' => $config->hos_color ?? '#0066cc',
                    'has_logo' => !empty($config->logo),
                    'has_favicon' => !empty($config->favicon),
                    'show_branded_homepage' => (bool) ($config->show_branded_homepage ?? true),
                    'seo_indexable' => (bool) ($config->seo_indexable ?? true),
                    'seo_facility_website' => $config->seo_facility_website ?? '',
                    'seo_google_verification' => $config->seo_google_verification ?? '',
                    'seo_bing_verification' => $config->seo_bing_verification ?? '',
                ],
                'clinical' => [
                    'goonline' => (bool) $config->goonline,
                    'enable_treatment_plans_in_consult' => (bool) ($config->enable_treatment_plans_in_consult ?? true),
                    'require_treatment_plan_in_consult' => (bool) $config->require_treatment_plan_in_consult,
                    'requirediagnosis' => (bool) $config->requirediagnosis,
                    'doctor_full_admission' => (bool) $config->doctor_full_admission,
                    'doctor_full_discharge' => (bool) $config->doctor_full_discharge,
                    'nurse_can_admit' => (bool) $config->nurse_can_admit,
                    'nurse_can_discharge' => (bool) $config->nurse_can_discharge,
                    'allow_doctor_set_procedure_price' => (bool) $config->allow_doctor_set_procedure_price,
                    'consultation_cycle_duration' => (int) ($config->consultation_cycle_duration ?? 1),
                    'strict_encounter_navigation' => (bool) $config->strict_encounter_navigation,
                    'note_edit_window' => (int) ($config->note_edit_window ?? 30),
                    'result_edit_duration' => (int) ($config->result_edit_duration ?? 60),
                    'enable_ei_reception' => (bool) $config->enable_ei_reception,
                    'enable_ei_doctor' => (bool) $config->enable_ei_doctor,
                    'enable_ei_nursing' => (bool) $config->enable_ei_nursing,
                    'enable_ei_lab' => (bool) $config->enable_ei_lab,
                    'enable_ei_imaging' => (bool) $config->enable_ei_imaging,
                    'enable_ei_pharmacy' => (bool) $config->enable_ei_pharmacy,
                    'enable_ei_billing' => (bool) $config->enable_ei_billing,
                    'enable_ei_hmo' => (bool) $config->enable_ei_hmo,
                    'consent_template' => $config->consent_template ?? '',
                ],
                'billing' => [
                    'lab_requires_billing' => (bool) ($config->lab_requires_billing ?? true),
                    'imaging_requires_billing' => (bool) ($config->imaging_requires_billing ?? true),
                    'pharmacy_requires_billing' => (bool) ($config->pharmacy_requires_billing ?? true),
                    'nursing_billing_mode' => $config->nursing_billing_mode ?? 'sheet',
                    'auto_bed_billing_enabled' => (bool) ($config->auto_bed_billing_enabled ?? true),
                    'credit_bills_require_audit' => (bool) ($config->credit_bills_require_audit ?? true),
                    'walkin_biller_enabled' => (bool) ($config->walkin_biller_enabled ?? true),
                    'walkin_reception_enabled' => (bool) ($config->walkin_reception_enabled ?? true),
                    'walkin_lab_enabled' => (bool) ($config->walkin_lab_enabled ?? true),
                    'walkin_imaging_enabled' => (bool) ($config->walkin_imaging_enabled ?? true),
                    'walkin_products_enabled' => (bool) ($config->walkin_products_enabled ?? true),
                    'walkin_procedures_enabled' => (bool) ($config->walkin_procedures_enabled ?? true),
                    'walkin_free_form_enabled' => (bool) ($config->walkin_free_form_enabled ?? true),
                    'bed_service_category_id' => $config->bed_service_category_id,
                    'investigation_category_id' => $config->investigation_category_id,
                    'consultation_category_id' => $config->consultation_category_id,
                    'nursing_service_category' => $config->nursing_service_category,
                    'misc_service_category_id' => $config->misc_service_category_id,
                    'imaging_category_id' => $config->imaging_category_id,
                    'morgue_category_id' => $config->morgue_category_id,
                    'registration_category_id' => $config->registration_category_id,
                    'procedure_category_id' => $config->procedure_category_id,
                ],
                'diagnostics_pharmacy' => [
                    'lab_results_require_approval' => (bool) $config->lab_results_require_approval,
                    'imaging_results_require_approval' => (bool) $config->imaging_results_require_approval,
                    'enable_nhmis_results_tracking' => (bool) $config->enable_nhmis_results_tracking,
                    'doctor_can_enter_lab_result' => (bool) $config->doctor_can_enter_lab_result,
                    'nurse_can_enter_lab_result' => (bool) $config->nurse_can_enter_lab_result,
                    'doctor_can_enter_imaging_result' => (bool) $config->doctor_can_enter_imaging_result,
                    'nurse_can_enter_imaging_result' => (bool) $config->nurse_can_enter_imaging_result,
                    'doctor_self_approve_lab_result' => (bool) $config->doctor_self_approve_lab_result,
                    'nurse_self_approve_lab_result' => (bool) $config->nurse_self_approve_lab_result,
                    'doctor_self_approve_imaging_result' => (bool) $config->doctor_self_approve_imaging_result,
                    'nurse_self_approve_imaging_result' => (bool) $config->nurse_self_approve_imaging_result,
                    'enable_structured_dose' => (bool) ($config->enable_structured_dose ?? true),
                    'default_dose_mode' => $config->default_dose_mode ?? 'structured',
                    'pharmacy_default_qty_to_one' => (bool) ($config->pharmacy_default_qty_to_one ?? true),
                    'allow_piece_sale' => (bool) $config->allow_piece_sale,
                    'allow_halve_sale' => (bool) $config->allow_halve_sale,
                ],
                'printing_locale' => [
                    'language' => $config->language ?? 'en',
                    'currency_symbol' => $config->currency_symbol ?? '₦',
                    'timezone' => $config->timezone ?? 'Africa/Lagos',
                    'thermal_printer_width' => $config->thermal_printer_width ?? 'w80',
                    'show_prescription_dose_on_receipt' => (bool) $config->show_prescription_dose_on_receipt,
                ],
                'comms' => [
                    'smtp_host' => $config->smtp_host ?? '',
                    'smtp_port' => $config->smtp_port ?? 587,
                    'smtp_username' => $config->smtp_username ?? '',
                    'smtp_password' => $config->smtp_password ?? '',
                    'smtp_encryption' => $config->smtp_encryption ?? 'tls',
                    'smtp_from_address' => $config->smtp_from_address ?? '',
                    'smtp_from_name' => $config->smtp_from_name ?? '',
                    'send_appointment_email_to_doctors' => (bool) $config->send_appointment_email_to_doctors,
                    'send_appointment_email_to_patients' => (bool) $config->send_appointment_email_to_patients,
                    'chat_enabled' => (bool) ($config->chat_enabled ?? true),
                    'group_chat_enabled' => (bool) ($config->group_chat_enabled ?? true),
                    'enable_twakto' => (bool) $config->enable_twakto,
                ],
                'ai' => [
                    'llm_config' => $safeLlm,
                ],
                'integrations' => [
                    'wecare_enabled' => (bool) $config->wecare_enabled,
                    'wecare_url' => $config->wecare_url ?? '',
                    'wecare_facility_id' => $config->wecare_facility_id ?? '',
                    'wecare_api_key' => $config->wecare_api_key ?? '',
                    'wecare_auto_sync_encounters' => (bool) $config->wecare_auto_sync_encounters,
                    'wecare_auto_sync_labs' => (bool) $config->wecare_auto_sync_labs,
                    'wecare_allow_patient_lookup' => (bool) $config->wecare_allow_patient_lookup,
                    'client_id' => $config->client_id ?? '',
                    'client_secret' => $config->client_secret ?? '',
                    'dhis_api_url' => $config->dhis_api_url ?? '',
                    'dhis_username' => $config->dhis_username ?? '',
                    'dhis_pass' => $config->dhis_pass ?? '',
                    'dhis_org_unit' => $config->dhis_org_unit ?? '',
                    'dhis_tracked_entity_type' => $config->dhis_tracked_entity_type ?? '',
                    'dhis_tracked_entity_program' => $config->dhis_tracked_entity_program ?? '',
                    'dhis_tracked_entity_program_stage1' => $config->dhis_tracked_entity_program_stage1 ?? '',
                    'dhis_tracked_entity_program_stage2' => $config->dhis_tracked_entity_program_stage2 ?? '',
                    'dhis_tracked_entity_program_event_dataelement' => $config->dhis_tracked_entity_program_event_dataelement ?? '',
                    'dhis_tracked_entity_attr_fname' => $config->dhis_tracked_entity_attr_fname ?? '',
                    'dhis_tracked_entity_attr_lname' => $config->dhis_tracked_entity_attr_lname ?? '',
                    'dhis_tracked_entity_attr_gender' => $config->dhis_tracked_entity_attr_gender ?? '',
                    'dhis_tracked_entity_attr_dob' => $config->dhis_tracked_entity_attr_dob ?? '',
                    'dhis_tracked_entity_attr_city' => $config->dhis_tracked_entity_attr_city ?? '',
                    'corehms_superadmin_url' => $config->corehms_superadmin_url ?? '',
                    'corehms_superadmin_username' => $config->corehms_superadmin_username ?? '',
                    'corehms_superadmin_pass' => $config->corehms_superadmin_pass ?? '',
                ],
                'system' => [
                    'active' => (bool) $config->active,
                    'debug_mode' => (bool) $config->debug_mode,
                    'backup_compression' => (bool) $config->backup_compression,
                    'auto_backup_enabled' => (bool) ($config->auto_backup_enabled ?? true),
                    'backup_retention_days' => (int) ($config->backup_retention_days ?? 7),
                    'backup_auto_prune' => (bool) ($config->backup_auto_prune ?? true),
                    'backup_replicate_external' => (bool) ($config->backup_replicate_external ?? true),
                    'last_database_backup_date' => $config->last_database_backup_date,
                ],
            ],
            'options' => [
                'service_categories' => $serviceCategories,
                'emergency_intake_roles' => self::EMERGENCY_INTAKE_FLAGS,
            ],
            'sdk' => [
                'clients' => $sdkClients,
                'active_tokens' => $activeTokens,
            ],
        ];
    }

    public function getOrCreateConfig(): ApplicationStatu
    {
        $config = ApplicationStatu::first();

        if (!$config) {
            $config = ApplicationStatu::create([
                'site_name' => env('APP_NAME', 'Hospital'),
                'version' => '1.0.0',
                'active' => true,
                'debug_mode' => false,
            ]);
        }

        return $config;
    }

    private function processLlmConfig(array $llmConfig, ApplicationStatu $config): array
    {
        $existingLlmConfig = is_string($config->llm_config)
            ? json_decode($config->llm_config, true)
            : (is_array($config->llm_config) ? $config->llm_config : []);

        $llmConfig['enabled'] = !empty($llmConfig['enabled']);
        $llmConfig['summary_voice_enabled'] = !empty($llmConfig['summary_voice_enabled']);
        $llmConfig['summary_auto_open'] = !empty($llmConfig['summary_auto_open']);
        $llmConfig['polish_note_enabled'] = !empty($llmConfig['polish_note_enabled']);
        $llmConfig['wand_enabled'] = !empty($llmConfig['wand_enabled']);
        $llmConfig['dictation_enabled'] = !empty($llmConfig['dictation_enabled']);
        $llmConfig['summary_button_enabled'] = !empty($llmConfig['summary_button_enabled']);

        $llmConfig['summary_scope_months'] = (int) ($llmConfig['summary_scope_months'] ?? 3);
        $llmConfig['summary_scope_max_entries'] = (int) ($llmConfig['summary_scope_max_entries'] ?? 50);
        $llmConfig['summary_voice_rate'] = (float) ($llmConfig['summary_voice_rate'] ?? 1.0);

        if (isset($llmConfig['providers']) && is_array($llmConfig['providers'])) {
            foreach ($llmConfig['providers'] as $provider => $providerData) {
                if (empty($providerData['api_key'])) {
                    $llmConfig['providers'][$provider]['api_key'] = $existingLlmConfig['providers'][$provider]['api_key'] ?? '';
                } else {
                    try {
                        $llmConfig['providers'][$provider]['api_key'] = Crypt::encryptString($providerData['api_key']);
                    } catch (\Exception $e) {
                        Log::error('Failed to encrypt API key for ' . $provider);
                        $llmConfig['providers'][$provider]['api_key'] = $existingLlmConfig['providers'][$provider]['api_key'] ?? '';
                    }
                }
            }
        }

        if (isset($llmConfig['system_prompts']) && is_array($llmConfig['system_prompts'])) {
            $llmConfig['system_prompts'] = array_merge($existingLlmConfig['system_prompts'] ?? [], $llmConfig['system_prompts']);
        } else {
            $llmConfig['system_prompts'] = $existingLlmConfig['system_prompts'] ?? [];
        }

        if (isset($llmConfig['rag_settings']) && is_array($llmConfig['rag_settings'])) {
            $llmConfig['rag_settings']['chunk_size'] = (int) ($llmConfig['rag_settings']['chunk_size'] ?? 512);
            $llmConfig['rag_settings']['chunk_overlap'] = (int) ($llmConfig['rag_settings']['chunk_overlap'] ?? 50);
            $llmConfig['rag_settings']['top_k_results'] = (int) ($llmConfig['rag_settings']['top_k_results'] ?? 10);
            $llmConfig['rag_settings']['cache_ttl_hours'] = (int) ($llmConfig['rag_settings']['cache_ttl_hours'] ?? 24);
            $llmConfig['rag_settings']['similarity_threshold'] = (float) ($llmConfig['rag_settings']['similarity_threshold'] ?? 0.7);
        } else {
            $llmConfig['rag_settings'] = $existingLlmConfig['rag_settings'] ?? [];
        }

        return $llmConfig;
    }
}
