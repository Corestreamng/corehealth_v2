<?php

namespace App\Http\Controllers;

use App\Interoperability\Models\SdkClient;
use App\Interoperability\Models\SdkTokenAudit;
use App\Models\AiScribeAudit;
use App\Models\ApplicationStatu;
use App\Models\LlmTokenAudit;
use App\Models\ServiceCategory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class HospitalConfigController extends Controller
{
    public function index()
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

        // Get service categories for dropdowns
        $serviceCategories = ServiceCategory::orderBy('category_name')->get();

        // Fetch dynamic models for LLM config
        $llmConfig = is_string($config->llm_config) ? json_decode($config->llm_config, true) : (is_array($config->llm_config) ? $config->llm_config : []);
        $providers = $llmConfig['providers'] ?? [];

        $providerModels = [];
        $gateway = app(\App\Services\LlmGatewayService::class);
        foreach (['gemini', 'anthropic', 'openai', 'ollama', 'huggingface'] as $prov) {
            if (!empty($providers[$prov]['api_key']) || $prov === 'ollama') {
                try {
                    $providerModels[$prov] = Cache::remember("llm_models_{$prov}", 3600, function () use ($gateway, $prov) {
                        return $gateway->listModels($prov);
                    });
                } catch (\Exception $e) {
                    $providerModels[$prov] = [];
                }
            } else {
                $providerModels[$prov] = [];
            }
        }

        // Query Partner EMR SDK Clients and Monitoring Data
        $sdkClients = SdkClient::orderBy('id', 'desc')->get();
        $recentTokenAudits = SdkTokenAudit::orderBy('id', 'desc')->limit(15)->get();
        $recentScribeAudits = AiScribeAudit::with(['patient.user', 'user'])->orderBy('id', 'desc')->limit(15)->get();

        $totalClients = SdkClient::count();
        $activeClients = SdkClient::where('is_active', true)->count();
        $activeTokens = SdkTokenAudit::whereNull('revoked_at')
            ->where('expires_at', '>', now())
            ->count();
        $totalTokensIssued = SdkTokenAudit::count();
        $totalScribeSigned = AiScribeAudit::count();

        // LLM Token Consumption Metrics & Audits
        $totalTokensConsumed = (int) LlmTokenAudit::sum('total_tokens');
        $localScribeTokens = (int) LlmTokenAudit::where('source', 'local_scribe')->sum('total_tokens');
        $apiScribeTokens = (int) LlmTokenAudit::where('source', 'api_scribe')->sum('total_tokens');
        $clientTokensMap = LlmTokenAudit::whereNotNull('client_id')
            ->groupBy('client_id')
            ->selectRaw('client_id, sum(total_tokens) as tokens')
            ->pluck('tokens', 'client_id')
            ->toArray();
        $recentLlmAudits = LlmTokenAudit::with(['client', 'user', 'patient.user'])
            ->orderBy('id', 'desc')
            ->limit(15)
            ->get();

        return view('admin.hospital-config.index', compact(
            'config',
            'serviceCategories',
            'providerModels',
            'sdkClients',
            'recentTokenAudits',
            'recentScribeAudits',
            'totalClients',
            'activeClients',
            'activeTokens',
            'totalTokensIssued',
            'totalScribeSigned',
            'totalTokensConsumed',
            'localScribeTokens',
            'apiScribeTokens',
            'clientTokensMap',
            'recentLlmAudits'
        ));
    }

    public function update(Request $request)
    {
        $validated = $request->validate([
            'site_name' => 'required|string|max:255',
            'site_abbreviation' => 'nullable|string|max:10',
            'header_text' => 'nullable|string',
            'footer_text' => 'nullable|string',
            'hos_color' => 'nullable|string|max:7',
            'contact_address' => 'nullable|string',
            'contact_phones' => 'nullable|string',
            'contact_emails' => 'nullable|string',
            'social_links' => 'nullable|string',
            'description' => 'nullable|string',
            'version' => 'nullable|string|max:50',
            'active' => 'boolean',
            'enable_treatment_plans_in_consult' => 'boolean',
            'require_treatment_plan_in_consult' => 'boolean',
            'debug_mode' => 'boolean',
            'notification_sound' => 'nullable',

            // Service Categories
            'bed_service_category_id' => 'nullable|integer|min:1',
            'investigation_category_id' => 'nullable|integer|min:1',
            'consultation_category_id' => 'nullable|integer|min:1',
            'nursing_service_category' => 'nullable|integer|min:1',
            'misc_service_category_id' => 'nullable|integer',
            'imaging_category_id' => 'nullable|integer',
            'morgue_category_id' => 'nullable|integer',
            'registration_category_id' => 'nullable|exists:service_categories,id',
            'procedure_category_id' => 'nullable|integer|exists:service_categories,id',

            // Time Windows
            'consultation_cycle_duration' => 'nullable|integer|min:1',
            'strict_encounter_navigation' => 'nullable|boolean',
            'note_edit_window' => 'nullable|integer|min:1',
            'result_edit_duration' => 'nullable|integer|min:1',
            'timezone' => 'nullable|string|max:50',
            'language' => 'nullable|string|in:en,fr,nl,es,pt,ar,zh',
            'currency_symbol' => 'nullable|string|max:10',
            'thermal_printer_width' => 'nullable|string|in:xp58,w58,w76,w80,w112',
            'dashboard_mode' => 'nullable|string|in:cockpit,classic',

            // Integration Settings
            'client_id' => 'nullable|string',
            'client_secret' => 'nullable|string',

            // DHIS2 Settings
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

            // CoreHMS SuperAdmin Settings
            'corehms_superadmin_url' => 'nullable|string',
            'corehms_superadmin_username' => 'nullable|string',
            'corehms_superadmin_pass' => 'nullable|string',

            // SMTP Configuration
            'smtp_host' => 'nullable|string|max:255',
            'smtp_port' => 'nullable|integer|min:1|max:65535',
            'smtp_username' => 'nullable|string|max:255',
            'smtp_password' => 'nullable|string|max:255',
            'smtp_encryption' => 'nullable|in:tls,ssl',
            'smtp_from_address' => 'nullable|email|max:255',
            'smtp_from_name' => 'nullable|string|max:255',

            // Appointment Email Notifications
            'send_appointment_email_to_doctors' => 'boolean',
            'send_appointment_email_to_patients' => 'boolean',

            // Backup Settings
            'backup_compression' => 'boolean',

            // Feature Flags
            'goonline' => 'boolean',
            'chat_enabled' => 'boolean',
            'group_chat_enabled' => 'boolean',
            'requirediagnosis' => 'boolean',
            'enable_twakto' => 'boolean',
            'lab_results_require_approval' => 'boolean',
            'imaging_results_require_approval' => 'boolean',
            'doctor_can_enter_lab_result' => 'boolean',
            'nurse_can_enter_lab_result' => 'boolean',
            'doctor_can_enter_imaging_result' => 'boolean',
            'nurse_can_enter_imaging_result' => 'boolean',
            'doctor_self_approve_lab_result' => 'boolean',
            'nurse_self_approve_lab_result' => 'boolean',
            'doctor_self_approve_imaging_result' => 'boolean',
            'nurse_self_approve_imaging_result' => 'boolean',
            'allow_piece_sale' => 'boolean',
            'allow_halve_sale' => 'boolean',
            'consent_template' => 'nullable|string',
            'llm_config' => 'nullable|array',
            // Dose Settings
            'enable_structured_dose' => 'boolean',
            'default_dose_mode' => 'nullable|in:simple,structured',
            // Doctor Full Admission/Discharge
            'doctor_full_admission' => 'boolean',
            'doctor_full_discharge' => 'boolean',

            'show_prescription_dose_on_receipt' => 'boolean',
            'show_branded_homepage' => 'boolean',
            'seo_facility_website' => 'nullable|url|max:255',
            'seo_google_verification' => 'nullable|string|max:191',
            'seo_bing_verification' => 'nullable|string|max:191',
            'allow_doctor_set_procedure_price' => 'boolean',
            'lab_requires_billing' => 'boolean',
            'imaging_requires_billing' => 'boolean',
            'pharmacy_requires_billing' => 'boolean',
            'credit_bills_require_audit' => 'boolean',

            // Emergency Intake Toggles
            'enable_ei_reception' => 'boolean',
            'enable_ei_imaging' => 'boolean',
            'enable_ei_hmo' => 'boolean',
            'enable_ei_pharmacy' => 'boolean',
            'enable_ei_nursing' => 'boolean',
            'enable_ei_billing' => 'boolean',
            'enable_ei_lab' => 'boolean',
            'enable_ei_doctor' => 'boolean',
            'enable_nhmis_results_tracking' => 'boolean',

            // WeCare247 Integration
            'wecare_enabled' => 'nullable|boolean',
            'wecare_url' => 'nullable|string|max:255',
            'wecare_facility_id' => 'nullable|string|max:64',
            'wecare_api_key' => 'nullable|string|max:255',
            'wecare_auto_sync_encounters' => 'nullable|boolean',
            'wecare_auto_sync_labs' => 'nullable|boolean',
            'wecare_allow_patient_lookup' => 'nullable|boolean',

            // Walk-In Sales Settings
            'walkin_biller_enabled' => 'nullable|boolean',
            'walkin_reception_enabled' => 'nullable|boolean',
            'walkin_lab_enabled' => 'nullable|boolean',
            'walkin_imaging_enabled' => 'nullable|boolean',
            'walkin_products_enabled' => 'nullable|boolean',
            'walkin_procedures_enabled' => 'nullable|boolean',
            'walkin_free_form_enabled' => 'nullable|boolean',
        ]);

        $config = ApplicationStatu::first();

        if (!$config) {
            $config = new ApplicationStatu();
        }

        // Handle Checkboxes
        $validated['notification_sound'] = $request->has('notification_sound');
        $validated['enable_treatment_plans_in_consult'] = $request->has('enable_treatment_plans_in_consult');
        $validated['require_treatment_plan_in_consult'] = $request->has('require_treatment_plan_in_consult');
        $validated['goonline'] = $request->has('goonline');
        $validated['chat_enabled'] = $request->has('chat_enabled');
        $validated['group_chat_enabled'] = $request->has('group_chat_enabled');
        $validated['requirediagnosis'] = $request->has('requirediagnosis');
        $validated['enable_twakto'] = $request->has('enable_twakto');
        $validated['lab_results_require_approval'] = $request->has('lab_results_require_approval');
        $validated['imaging_results_require_approval'] = $request->has('imaging_results_require_approval');
        $validated['doctor_can_enter_lab_result'] = $request->has('doctor_can_enter_lab_result');
        $validated['nurse_can_enter_lab_result'] = $request->has('nurse_can_enter_lab_result');
        $validated['doctor_can_enter_imaging_result'] = $request->has('doctor_can_enter_imaging_result');
        $validated['nurse_can_enter_imaging_result'] = $request->has('nurse_can_enter_imaging_result');
        $validated['doctor_self_approve_lab_result'] = $request->has('doctor_self_approve_lab_result');
        $validated['nurse_self_approve_lab_result'] = $request->has('nurse_self_approve_lab_result');
        $validated['doctor_self_approve_imaging_result'] = $request->has('doctor_self_approve_imaging_result');
        $validated['nurse_self_approve_imaging_result'] = $request->has('nurse_self_approve_imaging_result');
        $validated['send_appointment_email_to_doctors'] = $request->has('send_appointment_email_to_doctors');
        $validated['send_appointment_email_to_patients'] = $request->has('send_appointment_email_to_patients');
        $validated['backup_compression'] = $request->has('backup_compression');
        $validated['allow_piece_sale'] = $request->has('allow_piece_sale');
        $validated['allow_halve_sale'] = $request->has('allow_halve_sale');
        $validated['enable_structured_dose'] = $request->has('enable_structured_dose');
        $validated['default_dose_mode'] = $request->input('default_dose_mode', 'structured');
        $validated['doctor_full_admission'] = $request->has('doctor_full_admission');
        $validated['doctor_full_discharge'] = $request->has('doctor_full_discharge');
        $validated['strict_encounter_navigation'] = $request->has('strict_encounter_navigation');
        $validated['show_prescription_dose_on_receipt'] = $request->has('show_prescription_dose_on_receipt');
        $validated['show_branded_homepage'] = $request->has('show_branded_homepage');
        $validated['seo_indexable'] = $request->has('seo_indexable');

        // Demo accounts may explore Hospital Config but cannot take the install out of demo mode
        // (which would switch off the PII masking) or change how it is listed.
        if (\App\Services\Demo\DemoMode::isDemoUser(auth()->user())) {
            foreach (['show_branded_homepage', 'seo_indexable', 'seo_facility_website', 'seo_google_verification', 'seo_bing_verification'] as $locked) {
                unset($validated[$locked]);
            }
        }
        $validated['allow_doctor_set_procedure_price'] = $request->has('allow_doctor_set_procedure_price');
        $validated['lab_requires_billing'] = $request->has('lab_requires_billing');
        $validated['imaging_requires_billing'] = $request->has('imaging_requires_billing');
        $validated['pharmacy_requires_billing'] = $request->has('pharmacy_requires_billing');
        $validated['credit_bills_require_audit'] = $request->has('credit_bills_require_audit');
        $validated['enable_ei_reception'] = $request->has('enable_ei_reception');
        $validated['enable_ei_imaging'] = $request->has('enable_ei_imaging');
        $validated['enable_ei_hmo'] = $request->has('enable_ei_hmo');
        $validated['enable_ei_pharmacy'] = $request->has('enable_ei_pharmacy');
        $validated['enable_ei_nursing'] = $request->has('enable_ei_nursing');
        $validated['enable_ei_billing'] = $request->has('enable_ei_billing');
        $validated['enable_ei_lab'] = $request->has('enable_ei_lab');
        $validated['enable_ei_doctor'] = $request->has('enable_ei_doctor');
        $validated['enable_nhmis_results_tracking'] = $request->has('enable_nhmis_results_tracking');

        // WeCare247 Checkboxes
        $validated['wecare_enabled'] = $request->has('wecare_enabled');
        $validated['wecare_auto_sync_encounters'] = $request->has('wecare_auto_sync_encounters');
        $validated['wecare_auto_sync_labs'] = $request->has('wecare_auto_sync_labs');
        $validated['wecare_allow_patient_lookup'] = $request->has('wecare_allow_patient_lookup');

        // Walk-In Sales Checkboxes
        $validated['walkin_biller_enabled'] = $request->has('walkin_biller_enabled');
        $validated['walkin_reception_enabled'] = $request->has('walkin_reception_enabled');
        $validated['walkin_lab_enabled'] = $request->has('walkin_lab_enabled');
        $validated['walkin_imaging_enabled'] = $request->has('walkin_imaging_enabled');
        $validated['walkin_products_enabled'] = $request->has('walkin_products_enabled');
        $validated['walkin_procedures_enabled'] = $request->has('walkin_procedures_enabled');
        $validated['walkin_free_form_enabled'] = $request->has('walkin_free_form_enabled');
        $validated['dashboard_mode'] = $request->input('dashboard_mode', 'cockpit') ?: 'cockpit';

        // Handle LLM Config Checkboxes and processing
        if ($request->has('llm_config')) {
            $llmConfig = $request->input('llm_config');

            $existingLlmConfig = is_string($config->llm_config) ? json_decode($config->llm_config, true) : (is_array($config->llm_config) ? $config->llm_config : []);

            $llmConfig['enabled'] = isset($llmConfig['enabled']);
            $llmConfig['summary_voice_enabled'] = isset($llmConfig['summary_voice_enabled']);
            $llmConfig['summary_auto_open'] = isset($llmConfig['summary_auto_open']);
            $llmConfig['polish_note_enabled'] = isset($llmConfig['polish_note_enabled']);
            $llmConfig['wand_enabled'] = isset($llmConfig['wand_enabled']);
            $llmConfig['dictation_enabled'] = isset($llmConfig['dictation_enabled']);
            $llmConfig['summary_button_enabled'] = isset($llmConfig['summary_button_enabled']);

            // Ensure numbers are cast correctly if needed
            $llmConfig['summary_scope_months'] = (int) ($llmConfig['summary_scope_months'] ?? 3);
            $llmConfig['summary_scope_max_entries'] = (int) ($llmConfig['summary_scope_max_entries'] ?? 50);
            $llmConfig['summary_voice_rate'] = (float) ($llmConfig['summary_voice_rate'] ?? 1.0);

            // Merge providers securely
            if (isset($llmConfig['providers']) && is_array($llmConfig['providers'])) {
                foreach ($llmConfig['providers'] as $provider => $providerData) {
                    if (empty($providerData['api_key'])) {
                        // Restore old api key if new one is empty
                        $llmConfig['providers'][$provider]['api_key'] = $existingLlmConfig['providers'][$provider]['api_key'] ?? '';
                    } else {
                        // Encrypt new API key
                        try {
                            $llmConfig['providers'][$provider]['api_key'] = \Illuminate\Support\Facades\Crypt::encryptString($providerData['api_key']);
                        } catch (\Exception $e) {
                            \Illuminate\Support\Facades\Log::error('Failed to encrypt API key for ' . $provider);
                            $llmConfig['providers'][$provider]['api_key'] = $existingLlmConfig['providers'][$provider]['api_key'] ?? '';
                        }
                    }
                }
            }

            // The UI now submits system_prompts. Merge any missing ones from existing config.
            if (isset($llmConfig['system_prompts']) && is_array($llmConfig['system_prompts'])) {
                $llmConfig['system_prompts'] = array_merge($existingLlmConfig['system_prompts'] ?? [], $llmConfig['system_prompts']);
            } else {
                $llmConfig['system_prompts'] = $existingLlmConfig['system_prompts'] ?? [];
            }

            // Process RAG settings if provided
            if (isset($llmConfig['rag_settings']) && is_array($llmConfig['rag_settings'])) {
                $llmConfig['rag_settings']['chunk_size'] = (int) ($llmConfig['rag_settings']['chunk_size'] ?? 512);
                $llmConfig['rag_settings']['chunk_overlap'] = (int) ($llmConfig['rag_settings']['chunk_overlap'] ?? 50);
                $llmConfig['rag_settings']['top_k_results'] = (int) ($llmConfig['rag_settings']['top_k_results'] ?? 10);
                $llmConfig['rag_settings']['cache_ttl_hours'] = (int) ($llmConfig['rag_settings']['cache_ttl_hours'] ?? 24);
                $llmConfig['rag_settings']['similarity_threshold'] = (float) ($llmConfig['rag_settings']['similarity_threshold'] ?? 0.7);
            } else {
                $llmConfig['rag_settings'] = $existingLlmConfig['rag_settings'] ?? [];
            }

            $validated['llm_config'] = $llmConfig;
        }

        // Handle logo upload
        if ($request->hasFile('logo')) {
            $logoFile = $request->file('logo');
            $logoBase64 = base64_encode(file_get_contents($logoFile->getRealPath()));
            $validated['logo'] = $logoBase64;
        }

        // Handle favicon upload
        if ($request->hasFile('favicon')) {
            $faviconFile = $request->file('favicon');
            $faviconBase64 = base64_encode(file_get_contents($faviconFile->getRealPath()));
            $validated['favicon'] = $faviconBase64;
        }

        $config->fill($validated);
        $config->save();

        // Clear cache to ensure new settings are loaded immediately
        clearAppSettingsCache();

        return redirect()->route('hospital-config.index')
            ->with('success', 'Hospital configuration updated successfully!');
    }

    /**
     * AJAX probe to test connectivity to WeCare247 instance.
     */
    public function testWeCare(Request $request)
    {
        $config = ApplicationStatu::first();
        $targetUrl = rtrim($request->input('wecare_url') ?: ($config->wecare_url ?? 'http://localhost:3000'), '/');

        if (empty($targetUrl)) {
            return response()->json([
                'status' => false,
                'message' => 'Please provide a WeCare247 platform URL.',
            ], 422);
        }

        $start = microtime(true);

        try {
            $response = \Illuminate\Support\Facades\Http::timeout(5)->get("{$targetUrl}/api/ping");
            $latency = round((microtime(true) - $start) * 1000, 2);

            if ($response->successful()) {
                return response()->json([
                    'status' => true,
                    'message' => 'Successfully connected to WeCare247 platform.',
                    'latency_ms' => $latency,
                    'data' => $response->json(),
                ]);
            }

            return response()->json([
                'status' => false,
                'message' => "WeCare returned HTTP status {$response->status()}",
                'latency_ms' => $latency,
            ], 400);
        } catch (\Throwable $e) {
            $latency = round((microtime(true) - $start) * 1000, 2);

            return response()->json([
                'status' => false,
                'message' => 'Connection probe failed: ' . $e->getMessage(),
                'latency_ms' => $latency,
            ], 500);
        }
    }

    /**
     * Register a new Partner EMR SDK Client.
     */
    public function storeSdkClient(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'organization' => 'nullable|string|max:255',
            'client_id' => 'nullable|string|max:100|unique:sdk_clients,client_id',
            'client_secret' => 'nullable|string|min:16',
            'allowed_scopes' => 'nullable|array',
            'allowed_scopes.*' => 'string',
            'rate_limit_rpm' => 'nullable|integer|min:10|max:3600',
        ]);

        $clientId = !empty($validated['client_id'])
            ? Str::slug($validated['client_id'])
            : 'partner-' . Str::lower(Str::random(12));

        $rawSecret = !empty($validated['client_secret'])
            ? $validated['client_secret']
            : 'sec_' . Str::random(40);

        $scopes = !empty($validated['allowed_scopes']) ? array_values($validated['allowed_scopes']) : ['*'];

        $client = SdkClient::create([
            'client_id' => $clientId,
            'client_secret' => $rawSecret, // SdkClient model mutator hashes with bcrypt
            'name' => $validated['name'],
            'organization' => $validated['organization'] ?? 'Partner Healthcare Network',
            'allowed_scopes' => $scopes,
            'rate_limit_rpm' => (int) ($validated['rate_limit_rpm'] ?? 120),
            'is_active' => true,
        ]);

        return redirect()->to(route('hospital-config.index') . '#sdk-settings')
            ->with('success', "Partner SDK Client '{$client->name}' registered successfully.")
            ->with('new_client_secret', $rawSecret)
            ->with('new_client_id', $client->client_id);
    }

    /**
     * Toggle an SDK client's active status.
     */
    public function toggleSdkClient(Request $request, $id)
    {
        $client = SdkClient::findOrFail($id);
        $client->is_active = !$client->is_active;
        $client->save();

        $statusStr = $client->is_active ? 'activated' : 'deactivated';

        return redirect()->to(route('hospital-config.index') . '#sdk-settings')
            ->with('success', "SDK Client '{$client->client_id}' {$statusStr} successfully.");
    }

    /**
     * Rotate an SDK client's secret key.
     */
    public function rotateSdkClientSecret(Request $request, $id)
    {
        $client = SdkClient::findOrFail($id);

        $rawSecret = 'sec_' . Str::random(40);
        $client->client_secret = $rawSecret;
        $client->save();

        return redirect()->to(route('hospital-config.index') . '#sdk-settings')
            ->with('success', "Secret key for SDK Client '{$client->client_id}' rotated successfully. Please copy the new key now.")
            ->with('new_client_secret', $rawSecret)
            ->with('new_client_id', $client->client_id);
    }

    /**
     * Delete an SDK client.
     */
    public function deleteSdkClient(Request $request, $id)
    {
        $client = SdkClient::findOrFail($id);
        $clientId = $client->client_id;
        $client->delete();

        return redirect()->to(route('hospital-config.index') . '#sdk-settings')
            ->with('success', "SDK Client '{$clientId}' deleted successfully.");
    }

    /**
     * Revoke an active SDK token session by its JTI.
     */
    public function revokeSdkToken(Request $request, string $jti)
    {
        $tokenAudit = SdkTokenAudit::where('token_jti', $jti)->firstOrFail();
        $tokenAudit->revoked_at = now();
        $tokenAudit->save();

        return redirect()->to(route('hospital-config.index') . '#sdk-settings')
            ->with('success', "SDK Token session '{$jti}' revoked immediately.");
    }
}
