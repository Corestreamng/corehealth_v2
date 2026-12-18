<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use OwenIt\Auditing\Contracts\Auditable;

class ApplicationStatu extends Model implements Auditable
{
    use HasFactory;
    use \OwenIt\Auditing\Auditable;

    protected $fillable = [
        'site_name',
        'show_branded_homepage',
        'seo_indexable',
        'seo_facility_website',
        'seo_google_verification',
        'seo_bing_verification',
        'dashboard_mode',
        'header_text',
        'footer_text',
        'logo',
        'favicon',
        'hos_color',
        'contact_address',
        'contact_phones',
        'contact_emails',
        'social_links',
        'description',
        'version',
        'active',
        'enable_treatment_plans_in_consult',
        'require_treatment_plan_in_consult',
        'debug_mode',
        'notification_sound',
        'bed_service_category_id',
        'investigation_category_id',
        'consultation_category_id',
        'nursing_service_category',
        'misc_service_category_id',
        'imaging_category_id',
        'consultation_cycle_duration',
        'strict_encounter_navigation',
        'note_edit_window',
        'result_edit_duration',
        'timezone',
        'language',
        'currency_symbol',
        'thermal_printer_width',
        'goonline',
        'chat_enabled',
        'group_chat_enabled',
        'requirediagnosis',
        'enable_twakto',
        'dhis_api_url',
        'dhis_org_unit',
        'dhis_tracked_entity_program',
        'dhis_tracked_entity_program_stage1',
        'dhis_tracked_entity_program_stage2',
        'dhis_tracked_entity_program_event_dataelement',
        'dhis_username',
        'dhis_pass',
        'dhis_tracked_entity_type',
        'dhis_tracked_entity_attr_fname',
        'dhis_tracked_entity_attr_lname',
        'dhis_tracked_entity_attr_gender',
        'dhis_tracked_entity_attr_dob',
        'dhis_tracked_entity_attr_city',
        'client_id',
        'client_secret',
        'corehms_superadmin_url',
        'corehms_superadmin_username',
        'corehms_superadmin_pass',
        'registration_category_id',
        'procedure_category_id',
        'lab_results_require_approval',
        'imaging_results_require_approval',
        'doctor_can_enter_lab_result',
        'nurse_can_enter_lab_result',
        'doctor_can_enter_imaging_result',
        'nurse_can_enter_imaging_result',
        'doctor_self_approve_lab_result',
        'nurse_self_approve_lab_result',
        'doctor_self_approve_imaging_result',
        'nurse_self_approve_imaging_result',
        'enable_nhmis_results_tracking',

        // SMTP Configuration
        'smtp_host',
        'smtp_port',
        'smtp_username',
        'smtp_password',
        'smtp_encryption',
        'smtp_from_address',
        'smtp_from_name',

        // Appointment Email Notification Flags
        'send_appointment_email_to_doctors',
        'send_appointment_email_to_patients',

        // Backup Settings
        'backup_compression',
        'morgue_category_id',
        'slow_query_log_path',
        'slow_query_log_offset',
        'last_slow_query_check',
        'consent_template',
        'llm_config',
        'enable_structured_dose',
        'default_dose_mode',
        'pharmacy_default_qty_to_one',
        'allow_piece_sale',
        'allow_halve_sale',
        'thermal_printer_width',
        'doctor_full_admission',
        'doctor_full_discharge',
        'nurse_can_admit',
        'nurse_can_discharge',
        'enable_ei_reception',
        'enable_ei_imaging',
        'enable_ei_hmo',
        'enable_ei_pharmacy',
        'enable_ei_nursing',
        'enable_ei_billing',
        'enable_ei_lab',
        'enable_ei_doctor',
        'show_prescription_dose_on_receipt',
        'allow_doctor_set_procedure_price',
        'lab_requires_billing',
        'imaging_requires_billing',
        'pharmacy_requires_billing',
        'nursing_billing_mode',
        'auto_bed_billing_enabled',
        'last_bed_billing_date',
        'last_bed_billing_at',
        'credit_bills_require_audit',

        // WeCare247 Integration
        'wecare_enabled',
        'wecare_url',
        'wecare_facility_id',
        'wecare_api_key',
        'wecare_auto_sync_encounters',
        'wecare_auto_sync_labs',
        'wecare_allow_patient_lookup',

        // Walk-In Sales Configuration
        'walkin_biller_enabled',
        'walkin_reception_enabled',
        'walkin_lab_enabled',
        'walkin_imaging_enabled',
        'walkin_products_enabled',
        'walkin_free_form_enabled',
        'walkin_procedures_enabled',

        // Automated Backup Settings
        'auto_backup_enabled',
        'backup_retention_days',
        'backup_auto_prune',
        'backup_replicate_external',
        'last_database_backup_date',
    ];

    protected $casts = [
        'enable_nhmis_results_tracking' => 'boolean',
        'llm_config' => 'array',
        'show_branded_homepage' => 'boolean',
        'seo_indexable' => 'boolean',
        'show_prescription_dose_on_receipt' => 'boolean',
        'allow_doctor_set_procedure_price' => 'boolean',
        'lab_requires_billing' => 'boolean',
        'imaging_requires_billing' => 'boolean',
        'pharmacy_requires_billing' => 'boolean',
        'pharmacy_default_qty_to_one' => 'boolean',
        'allow_piece_sale' => 'boolean',
        'allow_halve_sale' => 'boolean',
        'auto_bed_billing_enabled' => 'boolean',
        'nurse_can_admit' => 'boolean',
        'nurse_can_discharge' => 'boolean',
        'last_bed_billing_at' => 'datetime',
        'credit_bills_require_audit' => 'boolean',
        'wecare_enabled' => 'boolean',
        'wecare_auto_sync_encounters' => 'boolean',
        'wecare_auto_sync_labs' => 'boolean',
        'wecare_allow_patient_lookup' => 'boolean',
        'walkin_biller_enabled' => 'boolean',
        'walkin_reception_enabled' => 'boolean',
        'walkin_lab_enabled' => 'boolean',
        'walkin_imaging_enabled' => 'boolean',
        'walkin_products_enabled' => 'boolean',
        'walkin_free_form_enabled' => 'boolean',
        'walkin_procedures_enabled' => 'boolean',
        'auto_backup_enabled' => 'boolean',
        'backup_retention_days' => 'integer',
        'backup_auto_prune' => 'boolean',
        'backup_replicate_external' => 'boolean',
    ];

    /**
     * Get the registration service category.
     */
    public function registrationCategory()
    {
        return $this->belongsTo(ServiceCategory::class, 'registration_category_id', 'id');
    }

    /**
     * Get the procedure service category.
     */
    public function procedureCategory()
    {
        return $this->belongsTo(ServiceCategory::class, 'procedure_category_id', 'id');
    }
}
