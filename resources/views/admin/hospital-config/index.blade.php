@extends('admin.layouts.app')

@section('content')
<div class="container-fluid">
    <div class="row">
        <div class="col-md-12">
            <!-- Page Header -->
            <div class="d-flex justify-content-between align-items-center mb-4">
                <div>
                    <h3 class="mb-1" style="font-weight: 700; color: var(--primary-color);">Hospital Configuration</h3>
                    <p class="text-muted mb-0">Manage your hospital's system settings and branding</p>
                </div>
            </div>

            @if(session('success'))
                <div class="alert alert-success alert-dismissible fade show" role="alert" style="border-radius: 8px; border-left: 4px solid #28a745;">
                    <i class="mdi mdi-check-circle mr-2"></i>{{ session('success') }}
                    <button type="button" class="close" data-dismiss="alert" aria-label="Close">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>
            @endif

            <form action="{{ route('hospital-config.update') }}" method="POST" enctype="multipart/form-data">
                @csrf
                @method('PUT')

                <div class="row">
                    <!-- General Settings Card -->
                    <div class="col-lg-8">
                        <!-- Nav tabs -->
                        <ul class="nav nav-pills mb-4 p-2 bg-white rounded shadow-sm" id="configTabs" role="tablist" style="border: 1px solid #e9ecef; display: flex; gap: 8px;">
                            <li class="nav-item" style="flex: 1; text-align: center; list-style: none;">
                                <a class="nav-link active" id="general-tab" data-toggle="tab" href="#general-settings" role="tab" style="font-weight: 600; border-radius: 8px; padding: 10px 15px; display: block; text-decoration: none; transition: all 0.2s;">
                                    <i class="mdi mdi-cog-outline mr-1"></i> System Configuration
                                </a>
                            </li>
                            <li class="nav-item" style="flex: 1; text-align: center; list-style: none;">
                                <a class="nav-link" id="consent-tab" data-toggle="tab" href="#consent-template" role="tab" style="font-weight: 600; border-radius: 8px; padding: 10px 15px; display: block; text-decoration: none; transition: all 0.2s;">
                                    <i class="mdi mdi-clipboard-text-outline mr-1"></i> Procedure Consent Template
                                </a>
                            </li>
                            <li class="nav-item" style="flex: 1; text-align: center; list-style: none;">
                                <a class="nav-link" id="llm-tab" data-toggle="tab" href="#llm-settings" role="tab" style="font-weight: 600; border-radius: 8px; padding: 10px 15px; display: block; text-decoration: none; transition: all 0.2s;">
                                    <i class="mdi mdi-robot-outline mr-1"></i> AI & LLM Integration
                                </a>
                            </li>
                            <li class="nav-item" style="flex: 1; text-align: center; list-style: none;">
                                <a class="nav-link" id="wecare-tab" data-toggle="tab" href="#wecare-settings" role="tab" style="font-weight: 600; border-radius: 8px; padding: 10px 15px; display: block; text-decoration: none; transition: all 0.2s;">
                                    <i class="mdi mdi-cellphone-link mr-1"></i> WeCare247
                                </a>
                            </li>
                            <li class="nav-item" style="flex: 1; text-align: center; list-style: none;">
                                <a class="nav-link" id="sdk-tab" data-toggle="tab" href="#sdk-settings" role="tab" style="font-weight: 600; border-radius: 8px; padding: 10px 15px; display: block; text-decoration: none; transition: all 0.2s;">
                                    <i class="mdi mdi-code-tags mr-1"></i> AI Scribe & SDK
                                </a>
                            </li>
                        </ul>

                        <!-- Tab content -->
                        <div class="tab-content" id="configTabsContent">
                            <!-- General Configuration Tab -->
                            <div class="tab-pane fade show active" id="general-settings" role="tabpanel" aria-labelledby="general-tab">
                                <div class="card-modern mb-4" style="border-radius: 12px; border: none; box-shadow: 0 1px 3px rgba(0,0,0,0.05);">
                            <div class="card-header bg-white" style="border-bottom: 1px solid #e9ecef; border-radius: 12px 12px 0 0;">
                                <h5 class="mb-0" style="font-weight: 600; color: #1a1a1a;">
                                    <i class="mdi mdi-cog-outline mr-2" style="color: var(--primary-color);"></i>
                                    General Settings
                                </h5>
                            </div>
                            <div class="card-body" style="padding: 2rem;">
                                <div class="row">
                                    <div class="col-md-6 mb-3">
                                        <label class="form-label" style="font-weight: 600; color: #495057;">Site Name *</label>
                                        <input type="text" class="form-control @error('site_name') is-invalid @enderror"
                                               name="site_name" value="{{ old('site_name', $config->site_name) }}"
                                               required style="border-radius: 8px; padding: 0.75rem;">
                                        @error('site_name')
                                            <div class="invalid-feedback">{{ $message }}</div>
                                        @enderror
                                    </div>

                                    <div class="col-md-6 mb-3">
                                        <label class="form-label" style="font-weight: 600; color: #495057;">Site Abbreviation</label>
                                        <input type="text" class="form-control" name="site_abbreviation"
                                               value="{{ old('site_abbreviation', $config->site_abbreviation) }}"
                                               placeholder="e.g. CH" maxlength="10"
                                               style="border-radius: 8px; padding: 0.75rem;">
                                        <small class="text-muted">Used in sidebar when no logo is set.</small>
                                    </div>

                                    <div class="col-md-6 mb-3">
                                        <label class="form-label" style="font-weight: 600; color: #495057;">Version</label>
                                        <input type="text" class="form-control" name="version"
                                               value="{{ old('version', $config->version) }}"
                                               style="border-radius: 8px; padding: 0.75rem;">
                                    </div>

                                    <div class="col-md-6 mb-3">
                                        <label class="form-label" style="font-weight: 600; color: #495057;">Default Dashboard Experience</label>
                                        <select class="form-control" name="dashboard_mode" style="border-radius: 8px; padding: 0.75rem;">
                                            <option value="cockpit" {{ old('dashboard_mode', $config->dashboard_mode ?? 'cockpit') === 'cockpit' ? 'selected' : '' }}>
                                                Operational Cockpit (Condensed Zero-Scroll Tri-Column)
                                            </option>
                                            <option value="classic" {{ old('dashboard_mode', $config->dashboard_mode ?? 'cockpit') === 'classic' ? 'selected' : '' }}>
                                                Classic Operations Dashboard (Multi-Role Tabs & Detailed Charts)
                                            </option>
                                        </select>
                                        <small class="text-muted">Choose the default landing dashboard layout for staff and clinical administrators.</small>
                                    </div>

                                    <div class="col-md-6 mb-3">
                                        <label class="form-label" style="font-weight: 600; color: #495057;">Notification Sound</label>
                                        <div class="custom-control custom-switch mt-2">
                                            <input type="checkbox" class="custom-control-input" id="notificationSoundSwitch" name="notification_sound" value="1" {{ $config->notification_sound ? 'checked' : '' }}>
                                            <label class="custom-control-label" for="notificationSoundSwitch">Enable chat notification sounds</label>
                                        </div>
                                    </div>

                                    <div class="col-md-12 mb-3">
                                        <label class="form-label" style="font-weight: 600; color: #495057;">Description</label>
                                        <textarea class="form-control" name="description" rows="3"
                                                  style="border-radius: 8px; padding: 0.75rem;">{{ old('description', $config->description) }}</textarea>
                                    </div>

                                    <div class="col-md-12 mb-3">
                                        <label class="form-label" style="font-weight: 600; color: #495057;">Header Text</label>
                                        <input type="text" class="form-control" name="header_text"
                                               value="{{ old('header_text', $config->header_text) }}"
                                               style="border-radius: 8px; padding: 0.75rem;">
                                    </div>

                                    <div class="col-md-12 mb-3">
                                        <label class="form-label" style="font-weight: 600; color: #495057;">Footer Text</label>
                                        <input type="text" class="form-control" name="footer_text"
                                               value="{{ old('footer_text', $config->footer_text) }}"
                                               style="border-radius: 8px; padding: 0.75rem;">
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Contact Information Card -->
                        <div class="card-modern mb-4" style="border-radius: 12px; border: none; box-shadow: 0 1px 3px rgba(0,0,0,0.05);">
                            <div class="card-header bg-white" style="border-bottom: 1px solid #e9ecef;">
                                <h5 class="mb-0" style="font-weight: 600; color: #1a1a1a;">
                                    <i class="mdi mdi-card-account-phone-outline mr-2" style="color: var(--primary-color);"></i>
                                    Contact Information
                                </h5>
                            </div>
                            <div class="card-body" style="padding: 2rem;">
                                <div class="row">
                                    <div class="col-md-12 mb-3">
                                        <label class="form-label" style="font-weight: 600; color: #495057;">Contact Address</label>
                                        <textarea class="form-control" name="contact_address" rows="2"
                                                  style="border-radius: 8px; padding: 0.75rem;">{{ old('contact_address', $config->contact_address) }}</textarea>
                                    </div>
                                    <div class="col-md-6 mb-3">
                                        <label class="form-label" style="font-weight: 600; color: #495057;">Contact Phones</label>
                                        <input type="text" class="form-control" name="contact_phones"
                                               value="{{ old('contact_phones', $config->contact_phones) }}"
                                               placeholder="+234 800 000 0000"
                                               style="border-radius: 8px; padding: 0.75rem;">
                                    </div>
                                    <div class="col-md-6 mb-3">
                                        <label class="form-label" style="font-weight: 600; color: #495057;">Contact Emails</label>
                                        <input type="text" class="form-control" name="contact_emails"
                                               value="{{ old('contact_emails', $config->contact_emails) }}"
                                               placeholder="info@hospital.com"
                                               style="border-radius: 8px; padding: 0.75rem;">
                                    </div>
                                    <div class="col-md-12 mb-3">
                                        <label class="form-label" style="font-weight: 600; color: #495057;">Social Links</label>
                                        <input type="text" class="form-control" name="social_links"
                                               value="{{ old('social_links', $config->social_links) }}"
                                               placeholder="Twitter, Facebook, etc."
                                               style="border-radius: 8px; padding: 0.75rem;">
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Service Categories Card -->
                        <div class="card-modern mb-4" style="border-radius: 12px; border: none; box-shadow: 0 1px 3px rgba(0,0,0,0.05);">
                            <div class="card-header bg-white" style="border-bottom: 1px solid #e9ecef;">
                                <h5 class="mb-0" style="font-weight: 600; color: #1a1a1a;">
                                    <i class="mdi mdi-shape-outline mr-2" style="color: var(--primary-color);"></i>
                                    Service Categories
                                </h5>
                            </div>
                            <div class="card-body" style="padding: 2rem;">
                                <p class="text-muted mb-3" style="font-size: 0.9rem;">
                                    <i class="mdi mdi-information-outline"></i> Configure the category IDs for different service types in your system.
                                </p>
                                <div class="row">
                                    <div class="col-md-6 mb-3">
                                        <label class="form-label" style="font-weight: 600; color: #495057;">Bed Service Category ID</label>
                                        <input type="number" class="form-control" name="bed_service_category_id"
                                               value="{{ old('bed_service_category_id', $config->bed_service_category_id ?? 3) }}"
                                               min="1" style="border-radius: 8px; padding: 0.75rem;">
                                    </div>

                                    <div class="col-md-6 mb-3">
                                        <label class="form-label" style="font-weight: 600; color: #495057;">Investigation Category ID</label>
                                        <input type="number" class="form-control" name="investigation_category_id"
                                               value="{{ old('investigation_category_id', $config->investigation_category_id ?? 2) }}"
                                               min="1" style="border-radius: 8px; padding: 0.75rem;">
                                    </div>

                                    <div class="col-md-6 mb-3">
                                        <label class="form-label" style="font-weight: 600; color: #495057;">Consultation Category ID</label>
                                        <input type="number" class="form-control" name="consultation_category_id"
                                               value="{{ old('consultation_category_id', $config->consultation_category_id ?? 1) }}"
                                               min="1" style="border-radius: 8px; padding: 0.75rem;">
                                    </div>

                                    <div class="col-md-6 mb-3">
                                        <label class="form-label" style="font-weight: 600; color: #495057;">Nursing Service Category</label>
                                        <input type="number" class="form-control" name="nursing_service_category"
                                               value="{{ old('nursing_service_category', $config->nursing_service_category ?? 4) }}"
                                               min="1" style="border-radius: 8px; padding: 0.75rem;">
                                    </div>

                                    <div class="col-md-6 mb-3">
                                        <label class="form-label" style="font-weight: 600; color: #495057;">Misc Service Category ID</label>
                                        <input type="number" class="form-control" name="misc_service_category_id"
                                               value="{{ old('misc_service_category_id', $config->misc_service_category_id ?? 5) }}"
                                               min="1" style="border-radius: 8px; padding: 0.75rem;">
                                    </div>

                                    <div class="col-md-6 mb-3">
                                        <label class="form-label" style="font-weight: 600; color: #495057;">Imaging Category ID</label>
                                        <input type="number" class="form-control" name="imaging_category_id"
                                               value="{{ old('imaging_category_id', $config->imaging_category_id ?? 6) }}"
                                               min="1" style="border-radius: 8px; padding: 0.75rem;">
                                    </div>

                                    <div class="col-md-6 mb-3">
                                        <label class="form-label" style="font-weight: 600; color: #495057;">Morgue Category ID</label>
                                        <input type="number" class="form-control" name="morgue_category_id"
                                               value="{{ old('morgue_category_id', $config->morgue_category_id ?? 9) }}"
                                               min="1" style="border-radius: 8px; padding: 0.75rem;">
                                    </div>

                                    <div class="col-md-6 mb-3">
                                        <label class="form-label" style="font-weight: 600; color: #495057;">
                                            Registration Category
                                            <small class="text-muted">(for registration fees)</small>
                                        </label>
                                        <select class="form-control" name="registration_category_id" style="border-radius: 8px; padding: 0.75rem;">
                                            <option value="">-- Select Category --</option>
                                            @foreach($serviceCategories as $category)
                                                <option value="{{ $category->id }}"
                                                    {{ old('registration_category_id', $config->registration_category_id) == $category->id ? 'selected' : '' }}>
                                                    {{ $category->category_name }} (ID: {{ $category->id }})
                                                </option>
                                            @endforeach
                                        </select>
                                        <small class="text-muted">Services in this category can be auto-billed at patient registration</small>
                                    </div>

                                    <div class="col-md-6 mb-3">
                                        <label class="form-label" style="font-weight: 600; color: #495057;">
                                            Procedure Category
                                            <small class="text-muted">(for surgical/medical procedures)</small>
                                        </label>
                                        <select class="form-control" name="procedure_category_id" style="border-radius: 8px; padding: 0.75rem;">
                                            <option value="">-- Select Category --</option>
                                            @foreach($serviceCategories as $category)
                                                <option value="{{ $category->id }}"
                                                    {{ old('procedure_category_id', $config->procedure_category_id) == $category->id ? 'selected' : '' }}>
                                                    {{ $category->category_name }} (ID: {{ $category->id }})
                                                </option>
                                            @endforeach
                                        </select>
                                        <small class="text-muted">Services in this category will show procedure-specific fields (surgical type, team, notes)</small>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Time Windows Card -->
                        <div class="card-modern mb-4" style="border-radius: 12px; border: none; box-shadow: 0 1px 3px rgba(0,0,0,0.05);">
                            <div class="card-header bg-white" style="border-bottom: 1px solid #e9ecef;">
                                <h5 class="mb-0" style="font-weight: 600; color: #1a1a1a;">
                                    <i class="mdi mdi-clock-outline mr-2" style="color: var(--primary-color);"></i>
                                    Time Windows
                                </h5>
                            </div>
                            <div class="card-body" style="padding: 2rem;">
                                <p class="text-muted mb-3" style="font-size: 0.9rem;">
                                    <i class="mdi mdi-information-outline"></i> Configure time limits for various operations.
                                </p>
                                <div class="row">
                                    <div class="col-md-4 mb-3">
                                        <label class="form-label" style="font-weight: 600; color: #495057;">Consultation Cycle Duration</label>
                                        <div class="input-group">
                                            <input type="number" class="form-control" name="consultation_cycle_duration"
                                                   value="{{ old('consultation_cycle_duration', $config->consultation_cycle_duration ?? 24) }}"
                                                   min="1" style="border-radius: 8px 0 0 8px; padding: 0.75rem;">
                                            <div class="input-group-append">
                                                <span class="input-group-text" style="border-radius: 0 8px 8px 0;">hours</span>
                                            </div>
                                        </div>
                                        <small class="text-muted">Time before consultation expires</small>
                                    </div>
                                    
                                    <div class="col-md-4 mb-3">
                                        <label class="form-label" style="font-weight: 600; color: #495057;">Strict Encounter Navigation</label>
                                        <div class="custom-control custom-switch mt-2">
                                            <input type="checkbox" class="custom-control-input" id="strict_encounter_navigation" name="strict_encounter_navigation" value="1" {{ ($config->strict_encounter_navigation) ? 'checked' : '' }}>
                                            <label class="custom-control-label" for="strict_encounter_navigation" style="font-weight: normal;">Enable Strict Policy</label>
                                        </div>
                                        <small class="text-muted">Prevents access to new_encounter without active booking or admission</small>
                                    </div>

                                    <div class="col-md-4 mb-3">
                                        <label class="form-label" style="font-weight: 600; color: #495057;">Note Edit Window</label>
                                        <div class="input-group">
                                            <input type="number" class="form-control" name="note_edit_window"
                                                   value="{{ old('note_edit_window', $config->note_edit_window ?? 30) }}"
                                                   min="1" style="border-radius: 8px 0 0 8px; padding: 0.75rem;">
                                            <div class="input-group-append">
                                                <span class="input-group-text" style="border-radius: 0 8px 8px 0;">minutes</span>
                                            </div>
                                        </div>
                                        <small class="text-muted">Time to allow note editing</small>
                                    </div>

                                    <div class="col-md-4 mb-3">
                                        <label class="form-label" style="font-weight: 600; color: #495057;">Result Edit Duration</label>
                                        <div class="input-group">
                                            <input type="number" class="form-control" name="result_edit_duration"
                                                   value="{{ old('result_edit_duration', $config->result_edit_duration ?? 60) }}"
                                                   min="1" style="border-radius: 8px 0 0 8px; padding: 0.75rem;">
                                            <div class="input-group-append">
                                                <span class="input-group-text" style="border-radius: 0 8px 8px 0;">minutes</span>
                                            </div>
                                        </div>
                                        <small class="text-muted">Time to allow result editing</small>
                                    </div>


                                </div>
                            </div>
                        </div>

                        <!-- Localization Settings Card -->
                        <div class="card-modern mb-4" style="border-radius: 12px; border: none; box-shadow: 0 1px 3px rgba(0,0,0,0.05);">
                            <div class="card-header bg-white" style="border-bottom: 1px solid #e9ecef;">
                                <h5 class="mb-0" style="font-weight: 600; color: #1a1a1a;">
                                    <i class="mdi mdi-earth mr-2" style="color: var(--primary-color);"></i>
                                    Localization Settings
                                </h5>
                            </div>
                            <div class="card-body" style="padding: 2rem;">
                                <p class="text-muted mb-3" style="font-size: 0.9rem;">
                                    <i class="mdi mdi-information-outline"></i> Configure global localization preferences for language, currency, and timezone.
                                </p>
                                <div class="row">
                                    <div class="col-md-4 mb-3">
                                        <label class="form-label" style="font-weight: 600; color: #495057;">Language</label>
                                        <select class="form-control" name="language" style="border-radius: 8px; padding: 0.75rem;">
                                            @php
                                                $languages = [
                                                    'en' => 'English',
                                                    'fr' => 'French (Français)',
                                                    'nl' => 'Dutch (Nederlands)',
                                                    'es' => 'Spanish (Español)',
                                                    'pt' => 'Portuguese (Português)',
                                                    'ar' => 'Arabic (العربية)',
                                                    'zh' => 'Chinese (中文)'
                                                ];
                                                $currentLanguage = old('language', $config->language ?? 'en');
                                            @endphp
                                            @foreach($languages as $code => $label)
                                                <option value="{{ $code }}" {{ $currentLanguage == $code ? 'selected' : '' }}>{{ $label }}</option>
                                            @endforeach
                                        </select>
                                        <small class="text-muted">System display language</small>
                                    </div>

                                    <div class="col-md-4 mb-3">
                                        <label class="form-label" style="font-weight: 600; color: #495057;">Currency Symbol</label>
                                        <input type="text" class="form-control" name="currency_symbol"
                                               value="{{ old('currency_symbol', $config->currency_symbol ?? '₦') }}"
                                               style="border-radius: 8px; padding: 0.75rem;">
                                        <small class="text-muted">Global currency symbol (e.g., ₦, $, €, £)</small>
                                    </div>

                                    <div class="col-md-4 mb-3">
                                        <label class="form-label" style="font-weight: 600; color: #495057;">System Timezone</label>
                                        <select class="form-control" name="timezone" style="border-radius: 8px; padding: 0.75rem;">
                                            @php
                                                $timezones = [
                                                    'Africa/Lagos' => 'Africa/Lagos (WAT)',
                                                    'Africa/Accra' => 'Africa/Accra (GMT)',
                                                    'Africa/Johannesburg' => 'Africa/Johannesburg (SAST)',
                                                    'Africa/Nairobi' => 'Africa/Nairobi (EAT)',
                                                    'Africa/Cairo' => 'Africa/Cairo (EET)',
                                                    'UTC' => 'UTC',
                                                    'Europe/London' => 'Europe/London (GMT/BST)',
                                                    'Europe/Paris' => 'Europe/Paris (CET)',
                                                    'America/New_York' => 'America/New_York (EST)',
                                                    'America/Los_Angeles' => 'America/Los_Angeles (PST)',
                                                    'Asia/Dubai' => 'Asia/Dubai (GST)',
                                                    'Asia/Kolkata' => 'Asia/Kolkata (IST)',
                                                ];
                                                $currentTimezone = old('timezone', $config->timezone ?? 'Africa/Lagos');
                                            @endphp
                                            @foreach($timezones as $tz => $label)
                                                <option value="{{ $tz }}" {{ $currentTimezone == $tz ? 'selected' : '' }}>{{ $label }}</option>
                                            @endforeach
                                        </select>
                                        <small class="text-muted">Timezone for schedules & timestamps</small>
                                    </div>
                                </div>
                            </div>
                        </div>

                        {{-- ===== Printing Settings Card ===== --}}
                        <div class="card-modern mb-4" style="border-radius: 12px; border: none; box-shadow: 0 1px 3px rgba(0,0,0,0.05);">
                            <div class="card-header bg-white" style="border-bottom: 1px solid #e9ecef;">
                                <h5 class="mb-0" style="font-weight: 600; color: #1a1a1a;">
                                    <i class="mdi mdi-printer-pos mr-2" style="color: var(--primary-color);"></i>
                                    Printing Settings
                                </h5>
                            </div>
                            <div class="card-body" style="padding: 2rem;">
                                <p class="text-muted mb-3" style="font-size: 0.9rem;">
                                    <i class="mdi mdi-information-outline"></i>
                                    Select the paper roll width of your thermal receipt printer. This setting applies to all
                                    thermal receipts, invoices, account statements, admission bills, and service summaries
                                    printed system-wide. <strong>Check the label on your paper roll or printer manual for the roll width.</strong>
                                </p>
                                <div class="row">
                                    <div class="col-md-7 mb-3">
                                        <label class="form-label" style="font-weight: 600; color: #495057;">
                                            Thermal Printer Paper Width
                                        </label>
                                        <select class="form-control" name="thermal_printer_width" id="thermal_printer_width"
                                                style="border-radius: 8px; padding: 0.75rem; font-size: 0.9rem;">
                                            <optgroup label="─── 2-inch rolls (57.5 mm) ───">
                                                <option value="xp58" {{ ($config->thermal_printer_width ?? 'w80') === 'xp58' ? 'selected' : '' }}>
                                                    XP-58 / 48 mm effective print width
                                                    — Xprinter XP-58IIL, XP-58IIN · Rongta RPP02N · HPRT TP805 · POS-5805DD
                                                    (narrow 2-inch, common in cafeterias)
                                                </option>
                                                <option value="w58" {{ ($config->thermal_printer_width ?? 'w80') === 'w58' ? 'selected' : '' }}>
                                                    58 mm / 54 mm effective print width
                                                    — Generic 58 mm: ZJ-5890K · Sewoo LK-T210 · Approx APPPOS58MU
                                                    (standard 2-inch roll with wider printable area)
                                                </option>
                                            </optgroup>
                                            <optgroup label="─── 3-inch rolls (76 mm) ───">
                                                <option value="w76" {{ ($config->thermal_printer_width ?? 'w80') === 'w76' ? 'selected' : '' }}>
                                                    76 mm / 72 mm effective print width
                                                    — Epson TM-U220 · Star SP200/SP700 · Bixolon SRP-270
                                                    (3-inch impact/dot-matrix hybrid, common in labs &amp; kitchens)
                                                </option>
                                            </optgroup>
                                            <optgroup label="─── 3-inch rolls (80 mm) — MOST COMMON ───">
                                                <option value="w80" {{ ($config->thermal_printer_width ?? 'w80') === 'w80' ? 'selected' : '' }}>
                                                    ★ 80 mm / 78 mm effective print width  [DEFAULT]
                                                    — Epson TM-T20III · TM-T88VI · TM-T82III · Bixolon SRP-350III
                                                    · Star TSP143IV · HPRT TP808 · Xprinter XP-N160II · Sewoo LK-T320
                                                    (worldwide standard hospital POS printer)
                                                </option>
                                            </optgroup>
                                            <optgroup label="─── 4-inch rolls (112 mm) ───">
                                                <option value="w112" {{ ($config->thermal_printer_width ?? 'w80') === 'w112' ? 'selected' : '' }}>
                                                    112 mm / 104 mm effective print width
                                                    — Epson TM-T70 · Rongta RP850 · Wide-carriage thermal printers
                                                    (used in high-volume or wide-format billing stations)
                                                </option>
                                            </optgroup>
                                        </select>
                                        <small class="text-muted mt-1 d-block">
                                            <i class="mdi mdi-lightbulb-outline text-warning"></i>
                                            <strong>80 mm</strong> is correct for the vast majority of hospital reception and billing POS thermal printers.
                                            If receipts are being cut off, switch to a narrower setting (e.g. XP-58 / 48 mm).
                                        </small>
                                    </div>
                                    <div class="col-md-5 mb-3 d-flex align-items-center">
                                        <div id="thermal-width-preview" style="border: 2px dashed #adb5bd; border-radius: 12px; padding: 1.25rem; width: 100%; text-align: center; background: #f8f9fa;">
                                            <i class="mdi mdi-printer-pos mdi-36px d-block mb-2" style="color: var(--primary-color);"></i>
                                            <div id="thermal-preview-roll" style="font-size: 1.1rem; font-weight: 700; color: #1a1a1a; margin-bottom: 4px;">80 mm roll</div>
                                            <div id="thermal-preview-print" style="font-size: 0.9rem; color: #6c757d;">78 mm printable width</div>
                                            <div id="thermal-preview-models" style="font-size: 0.75rem; color: #adb5bd; margin-top: 6px; line-height: 1.4;">
                                                Epson TM-T20III / TM-T88VI<br>Bixolon SRP-350 · Star TSP143
                                            </div>
                                            <span class="badge badge-success mt-2" id="thermal-preview-badge">Default</span>
                                        </div>
                                    </div>
                                </div>
                                <div class="row pt-3 mt-2" style="border-top: 1px solid #e9ecef;">
                                    <div class="col-md-12">
                                        <label class="form-label" style="font-weight: 600; color: #495057;">
                                            Prescription Dosage on Receipts
                                        </label>
                                        <div class="custom-control custom-switch mt-1">
                                            <input type="checkbox" class="custom-control-input" id="showPrescriptionDoseSwitch" name="show_prescription_dose_on_receipt" value="1" {{ ($config->show_prescription_dose_on_receipt ?? true) ? 'checked' : '' }}>
                                            <label class="custom-control-label" for="showPrescriptionDoseSwitch" style="font-weight: 500;">
                                                Show Dose, Frequency &amp; Duration on Product/Pharmacy Receipts
                                            </label>
                                        </div>
                                        <small class="text-muted mt-1 d-block">
                                            <i class="mdi mdi-information-outline"></i>
                                            When enabled, printed A4 and Thermal payment receipts will display the prescribed dosage, frequency, and duration instructions under each pharmacy/medication line item where available.
                                        </small>
                                    </div>
                                </div>
                            </div>
                        </div>
                        {{-- ===== / Printing Settings Card ===== --}}

                        <!-- Integration Settings Card -->

                        <div class="card-modern mb-4" style="border-radius: 12px; border: none; box-shadow: 0 1px 3px rgba(0,0,0,0.05);">
                            <div class="card-header bg-white" style="border-bottom: 1px solid #e9ecef;">
                                <h5 class="mb-0" style="font-weight: 600; color: #1a1a1a;">
                                    <i class="mdi mdi-api mr-2" style="color: var(--primary-color);"></i>
                                    Integration Settings
                                </h5>
                            </div>
                            <div class="card-body" style="padding: 2rem;">
                                <div class="row">
                                    <div class="col-md-6 mb-3">
                                        <label class="form-label" style="font-weight: 600; color: #495057;">Client ID</label>
                                        <input type="text" class="form-control" name="client_id"
                                               value="{{ old('client_id', $config->client_id) }}"
                                               style="border-radius: 8px; padding: 0.75rem;">
                                    </div>

                                    <div class="col-md-6 mb-3">
                                        <label class="form-label" style="font-weight: 600; color: #495057;">Client Secret</label>
                                        <input type="password" class="form-control" name="client_secret"
                                               value="{{ old('client_secret', $config->client_secret) }}"
                                               style="border-radius: 8px; padding: 0.75rem;">
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- DHIS2 Settings Card -->
                        <div class="card-modern mb-4" style="border-radius: 12px; border: none; box-shadow: 0 1px 3px rgba(0,0,0,0.05);">
                            <div class="card-header bg-white" style="border-bottom: 1px solid #e9ecef;">
                                <h5 class="mb-0" style="font-weight: 600; color: #1a1a1a;">
                                    <i class="mdi mdi-server-network mr-2" style="color: var(--primary-color);"></i>
                                    DHIS2 Integration
                                </h5>
                            </div>
                            <div class="card-body" style="padding: 2rem;">
                                <p class="text-muted mb-3" style="font-size: 0.9rem;">
                                    <i class="mdi mdi-information-outline"></i> Configure DHIS2 health information system integration.
                                </p>
                                <div class="row">
                                    <div class="col-md-12 mb-3">
                                        <label class="form-label" style="font-weight: 600; color: #495057;">DHIS2 API URL</label>
                                        <input type="text" class="form-control" name="dhis_api_url"
                                               value="{{ old('dhis_api_url', $config->dhis_api_url) }}"
                                               placeholder="http://localhost:8080/api"
                                               style="border-radius: 8px; padding: 0.75rem;">
                                        <small class="text-muted">No trailing slash</small>
                                    </div>

                                    <div class="col-md-6 mb-3">
                                        <label class="form-label" style="font-weight: 600; color: #495057;">Username</label>
                                        <input type="text" class="form-control" name="dhis_username"
                                               value="{{ old('dhis_username', $config->dhis_username) }}"
                                               style="border-radius: 8px; padding: 0.75rem;">
                                    </div>

                                    <div class="col-md-6 mb-3">
                                        <label class="form-label" style="font-weight: 600; color: #495057;">Password</label>
                                        <input type="password" class="form-control" name="dhis_pass"
                                               value="{{ old('dhis_pass', $config->dhis_pass) }}"
                                               style="border-radius: 8px; padding: 0.75rem;">
                                    </div>

                                    <div class="col-md-6 mb-3">
                                        <label class="form-label" style="font-weight: 600; color: #495057;">Organization Unit</label>
                                        <input type="text" class="form-control" name="dhis_org_unit"
                                               value="{{ old('dhis_org_unit', $config->dhis_org_unit) }}"
                                               style="border-radius: 8px; padding: 0.75rem;">
                                    </div>

                                    <div class="col-md-6 mb-3">
                                        <label class="form-label" style="font-weight: 600; color: #495057;">Tracked Entity Type</label>
                                        <input type="text" class="form-control" name="dhis_tracked_entity_type"
                                               value="{{ old('dhis_tracked_entity_type', $config->dhis_tracked_entity_type) }}"
                                               style="border-radius: 8px; padding: 0.75rem;">
                                    </div>

                                    <div class="col-md-12 mb-3">
                                        <label class="form-label" style="font-weight: 600; color: #495057;">Tracked Entity Program</label>
                                        <input type="text" class="form-control" name="dhis_tracked_entity_program"
                                               value="{{ old('dhis_tracked_entity_program', $config->dhis_tracked_entity_program) }}"
                                               style="border-radius: 8px; padding: 0.75rem;">
                                    </div>

                                    <div class="col-md-6 mb-3">
                                        <label class="form-label" style="font-weight: 600; color: #495057;">Program Stage 1 (First Visit)</label>
                                        <input type="text" class="form-control" name="dhis_tracked_entity_program_stage1"
                                               value="{{ old('dhis_tracked_entity_program_stage1', $config->dhis_tracked_entity_program_stage1) }}"
                                               style="border-radius: 8px; padding: 0.75rem;">
                                    </div>

                                    <div class="col-md-6 mb-3">
                                        <label class="form-label" style="font-weight: 600; color: #495057;">Program Stage 2 (Follow Up)</label>
                                        <input type="text" class="form-control" name="dhis_tracked_entity_program_stage2"
                                               value="{{ old('dhis_tracked_entity_program_stage2', $config->dhis_tracked_entity_program_stage2) }}"
                                               style="border-radius: 8px; padding: 0.75rem;">
                                    </div>

                                    <div class="col-md-12 mb-3">
                                        <label class="form-label" style="font-weight: 600; color: #495057;">Event Data Element</label>
                                        <input type="text" class="form-control" name="dhis_tracked_entity_program_event_dataelement"
                                               value="{{ old('dhis_tracked_entity_program_event_dataelement', $config->dhis_tracked_entity_program_event_dataelement) }}"
                                               style="border-radius: 8px; padding: 0.75rem;">
                                        <small class="text-muted">Data element for event (reason for encounter)</small>
                                    </div>

                                    <!-- Tracked Entity Attributes -->
                                    <div class="col-md-12 mt-2 mb-2">
                                        <h6 style="font-weight: 600; color: #495057;">Tracked Entity Attributes</h6>
                                        <hr>
                                    </div>

                                    <div class="col-md-6 mb-3">
                                        <label class="form-label" style="font-weight: 600; color: #495057;">First Name Attribute</label>
                                        <input type="text" class="form-control" name="dhis_tracked_entity_attr_fname"
                                               value="{{ old('dhis_tracked_entity_attr_fname', $config->dhis_tracked_entity_attr_fname) }}"
                                               style="border-radius: 8px; padding: 0.75rem;">
                                    </div>

                                    <div class="col-md-6 mb-3">
                                        <label class="form-label" style="font-weight: 600; color: #495057;">Last Name Attribute</label>
                                        <input type="text" class="form-control" name="dhis_tracked_entity_attr_lname"
                                               value="{{ old('dhis_tracked_entity_attr_lname', $config->dhis_tracked_entity_attr_lname) }}"
                                               style="border-radius: 8px; padding: 0.75rem;">
                                    </div>

                                    <div class="col-md-4 mb-3">
                                        <label class="form-label" style="font-weight: 600; color: #495057;">Gender Attribute</label>
                                        <input type="text" class="form-control" name="dhis_tracked_entity_attr_gender"
                                               value="{{ old('dhis_tracked_entity_attr_gender', $config->dhis_tracked_entity_attr_gender) }}"
                                               style="border-radius: 8px; padding: 0.75rem;">
                                    </div>

                                    <div class="col-md-4 mb-3">
                                        <label class="form-label" style="font-weight: 600; color: #495057;">Date of Birth Attribute</label>
                                        <input type="text" class="form-control" name="dhis_tracked_entity_attr_dob"
                                               value="{{ old('dhis_tracked_entity_attr_dob', $config->dhis_tracked_entity_attr_dob) }}"
                                               style="border-radius: 8px; padding: 0.75rem;">
                                    </div>

                                    <div class="col-md-4 mb-3">
                                        <label class="form-label" style="font-weight: 600; color: #495057;">City Attribute</label>
                                        <input type="text" class="form-control" name="dhis_tracked_entity_attr_city"
                                               value="{{ old('dhis_tracked_entity_attr_city', $config->dhis_tracked_entity_attr_city) }}"
                                               style="border-radius: 8px; padding: 0.75rem;">
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- CoreHMS SuperAdmin Card -->
                        <div class="card-modern mb-4" style="border-radius: 12px; border: none; box-shadow: 0 1px 3px rgba(0,0,0,0.05);">
                            <div class="card-header bg-white" style="border-bottom: 1px solid #e9ecef;">
                                <h5 class="mb-0" style="font-weight: 600; color: #1a1a1a;">
                                    <i class="mdi mdi-account-supervisor mr-2" style="color: var(--primary-color);"></i>
                                    CoreHMS SuperAdmin Integration
                                </h5>
                            </div>
                            <div class="card-body" style="padding: 2rem;">
                                <div class="row">
                                    <div class="col-md-12 mb-3">
                                        <label class="form-label" style="font-weight: 600; color: #495057;">SuperAdmin URL</label>
                                        <input type="text" class="form-control" name="corehms_superadmin_url"
                                               value="{{ old('corehms_superadmin_url', $config->corehms_superadmin_url) }}"
                                               placeholder="https://corehms.com/api"
                                               style="border-radius: 8px; padding: 0.75rem;">
                                    </div>

                                    <div class="col-md-6 mb-3">
                                        <label class="form-label" style="font-weight: 600; color: #495057;">SuperAdmin Username</label>
                                        <input type="text" class="form-control" name="corehms_superadmin_username"
                                               value="{{ old('corehms_superadmin_username', $config->corehms_superadmin_username) }}"
                                               style="border-radius: 8px; padding: 0.75rem;">
                                    </div>

                                    <div class="col-md-6 mb-3">
                                        <label class="form-label" style="font-weight: 600; color: #495057;">SuperAdmin Password</label>
                                        <input type="password" class="form-control" name="corehms_superadmin_pass"
                                               value="{{ old('corehms_superadmin_pass', $config->corehms_superadmin_pass) }}"
                                               style="border-radius: 8px; padding: 0.75rem;">
                                    </div>
                                </div>
                            </div>
                        </div>
                            </div> {{-- End of #general-settings --}}

                            <!-- Procedure Consent Template Tab -->
                            <div class="tab-pane fade" id="consent-template" role="tabpanel" aria-labelledby="consent-tab">
                                <div class="card-modern mb-4" style="border-radius: 12px; border: none; box-shadow: 0 1px 3px rgba(0,0,0,0.05);">
                                    <div class="card-header bg-white" style="border-bottom: 1px solid #e9ecef;">
                                        <h5 class="mb-0" style="font-weight: 600; color: #1a1a1a;">
                                            <i class="mdi mdi-clipboard-text-outline mr-2" style="color: var(--primary-color);"></i>
                                            Procedure Consent Template
                                        </h5>
                                    </div>
                                    <div class="card-body" style="padding: 2rem;">
                                        <p class="text-muted mb-3" style="font-size: 0.9rem;">
                                            <i class="mdi mdi-information-outline text-info mr-1"></i> Design the default clinical/surgical consent template below. Placeholders will be filled dynamically with real patient and procedure details when signing.
                                        </p>
                                        
                                        <div class="alert alert-info border-0 mb-4" style="border-radius: 8px; font-size: 0.85rem; line-height: 1.5; background: #e8f4fd; color: #1d68a7; padding: 1.25rem;">
                                            <strong class="d-block mb-1"><i class="mdi mdi-help-circle-outline"></i> Available Placeholders:</strong>
                                            <ul class="mb-0 pl-3">
                                                <li><code>{patient_name}</code> - Full name of the patient</li>
                                                <li><code>{procedure_name}</code> - Name of the procedure service</li>
                                                <li><code>{hospital_name}</code> - Hospital config name</li>
                                                <li><code>{doctor_name}</code> - Chief surgeon or doctor in charge</li>
                                                <li><code>{date}</code> - Form execution/signing date</li>
                                            </ul>
                                        </div>

                                        <div class="form-group">
                                            <label class="form-label" style="font-weight: 600; color: #495057;">HTML Consent Template</label>
                                            <textarea class="form-control" name="consent_template" id="consent_template_editor" rows="18" style="border-radius: 8px; font-family: monospace; font-size: 0.9rem; line-height: 1.6; padding: 1rem;">{{ old('consent_template', $config->consent_template) }}</textarea>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            
                            <!-- LLM / AI Configuration Tab -->
                            <div class="tab-pane fade" id="llm-settings" role="tabpanel" aria-labelledby="llm-tab">
                                <div class="card-modern mb-4" style="border-radius: 12px; border: none; box-shadow: 0 1px 3px rgba(0,0,0,0.05);">
                                    <div class="card-header bg-white" style="border-bottom: 1px solid #e9ecef;">
                                        <div class="d-flex justify-content-between align-items-center">
                                            <h5 class="mb-0" style="font-weight: 600; color: #1a1a1a;">
                                                <i class="mdi mdi-robot-outline mr-2" style="color: var(--primary-color);"></i>
                                                LLM Gateway Configuration
                                            </h5>
                                            <span class="badge bg-success rounded-pill px-3 py-2">Gateway Active</span>
                                        </div>
                                    </div>
                                    <div class="card-body" style="padding: 2rem;">
                                        <p class="text-muted mb-4" style="font-size: 0.95rem;">
                                            <i class="mdi mdi-information-outline text-info mr-1"></i> Configure your AI providers for clinical summaries and note polishing. These settings are securely stored in the <code>application_status</code> table.
                                        </p>
                                        
                                        @php
                                            $llmConfig = is_string($config->llm_config) ? json_decode($config->llm_config, true) : (is_array($config->llm_config) ? $config->llm_config : []);
                                            $activeProvider = $llmConfig['active_provider'] ?? 'gemini';
                                            $providers = $llmConfig['providers'] ?? [];
                                        @endphp
                                        
                                        <div class="row mb-4">
                                            <div class="col-md-6">
                                                <label class="form-label" style="font-weight: 600; color: #495057;">Active LLM Provider</label>
                                                <select class="form-control" name="llm_config[active_provider]" style="border-radius: 8px; padding: 0.75rem;">
                                                    <option value="gemini" {{ $activeProvider == 'gemini' ? 'selected' : '' }}>Google Gemini (Recommended)</option>
                                                    <option value="anthropic" {{ $activeProvider == 'anthropic' ? 'selected' : '' }}>Anthropic Claude</option>
                                                    <option value="openai" {{ $activeProvider == 'openai' ? 'selected' : '' }}>OpenAI GPT</option>
                                                    <option value="ollama" {{ $activeProvider == 'ollama' ? 'selected' : '' }}>Ollama (Local / Offline)</option>
                                                    <option value="huggingface" {{ $activeProvider == 'huggingface' ? 'selected' : '' }}>Hugging Face</option>
                                                </select>
                                                <small class="text-muted d-block mt-1">This provider will be used for all AI features across the system.</small>
                                            </div>
                                            <div class="col-md-6">
                                                <label class="form-label" style="font-weight: 600; color: #495057;">Global Features</label>
                                                <div class="custom-control custom-switch mt-2">
                                                    <input type="checkbox" class="custom-control-input" id="llmEnabledSwitch" name="llm_config[enabled]" value="1" {{ ($llmConfig['enabled'] ?? true) ? 'checked' : '' }}>
                                                    <label class="custom-control-label" for="llmEnabledSwitch">Enable AI Assistant globally</label>
                                                </div>
                                                <small class="text-muted d-block mt-2">Master switch. If disabled, all AI features below will be completely hidden.</small>
                                            </div>
                                        </div>

                                        <hr class="my-4">
                                        
                                        <h6 class="font-weight-bold mb-3" style="color: var(--primary-color);">Provider API Keys</h6>
                                        <div class="row">
                                            <!-- Gemini -->
                                            <div class="col-md-6 mb-3">
                                                <label class="form-label" style="font-weight: 600;">Google Gemini API Key</label>
                                                <input type="password" class="form-control mb-2" name="llm_config[providers][gemini][api_key]" 
                                                       value="" 
                                                       placeholder="{{ !empty($providers['gemini']['api_key']) ? '******** (Key stored. Leave blank to keep)' : 'Enter API Key...' }}" style="border-radius: 8px;">
                                                <select class="form-control form-control-sm" name="llm_config[providers][gemini][default_model]" style="border-radius: 8px;">
                                                    @if(!empty($providerModels['gemini']))
                                                        @foreach($providerModels['gemini'] as $model)
                                                            <option value="{{ $model['id'] }}" {{ ($providers['gemini']['default_model'] ?? '') == $model['id'] ? 'selected' : '' }}>{{ $model['name'] }}</option>
                                                        @endforeach
                                                    @else
                                                        <option value="gemini-1.5-pro" {{ ($providers['gemini']['default_model'] ?? '') == 'gemini-1.5-pro' ? 'selected' : '' }}>Gemini 1.5 Pro</option>
                                                        <option value="gemini-2.5-pro" {{ ($providers['gemini']['default_model'] ?? '') == 'gemini-2.5-pro' ? 'selected' : '' }}>Gemini 2.5 Pro</option>
                                                        <option value="gemini-2.0-flash" {{ ($providers['gemini']['default_model'] ?? '') == 'gemini-2.0-flash' ? 'selected' : '' }}>Gemini 2.0 Flash</option>
                                                    @endif
                                                </select>
                                                <small class="text-muted d-block mt-1">Requires an active Google AI Studio account.</small>
                                            </div>
                                            
                                            <!-- Anthropic -->
                                            <div class="col-md-6 mb-3">
                                                <label class="form-label" style="font-weight: 600;">Anthropic API Key</label>
                                                <input type="password" class="form-control mb-2" name="llm_config[providers][anthropic][api_key]" 
                                                       value="" 
                                                       placeholder="{{ !empty($providers['anthropic']['api_key']) ? '******** (Key stored. Leave blank to keep)' : 'sk-ant-...' }}" style="border-radius: 8px;">
                                                <select class="form-control form-control-sm" name="llm_config[providers][anthropic][default_model]" style="border-radius: 8px;">
                                                    @if(!empty($providerModels['anthropic']))
                                                        @foreach($providerModels['anthropic'] as $model)
                                                            <option value="{{ $model['id'] }}" {{ ($providers['anthropic']['default_model'] ?? '') == $model['id'] ? 'selected' : '' }}>{{ $model['name'] }}</option>
                                                        @endforeach
                                                    @else
                                                        <option value="claude-3-5-sonnet-20240620" {{ ($providers['anthropic']['default_model'] ?? '') == 'claude-3-5-sonnet-20240620' ? 'selected' : '' }}>Claude 3.5 Sonnet</option>
                                                        <option value="claude-3-opus-20240229" {{ ($providers['anthropic']['default_model'] ?? '') == 'claude-3-opus-20240229' ? 'selected' : '' }}>Claude 3 Opus</option>
                                                    @endif
                                                </select>
                                                <small class="text-muted d-block mt-1">Requires Anthropic Console access.</small>
                                            </div>
                                            
                                            <!-- OpenAI -->
                                            <div class="col-md-6 mb-3">
                                                <label class="form-label" style="font-weight: 600;">OpenAI API Key</label>
                                                <input type="password" class="form-control mb-2" name="llm_config[providers][openai][api_key]" 
                                                       value="" 
                                                       placeholder="{{ !empty($providers['openai']['api_key']) ? '******** (Key stored. Leave blank to keep)' : 'sk-proj-...' }}" style="border-radius: 8px;">
                                                <select class="form-control form-control-sm" name="llm_config[providers][openai][default_model]" style="border-radius: 8px;">
                                                    @if(!empty($providerModels['openai']))
                                                        @foreach($providerModels['openai'] as $model)
                                                            <option value="{{ $model['id'] }}" {{ ($providers['openai']['default_model'] ?? '') == $model['id'] ? 'selected' : '' }}>{{ $model['name'] }}</option>
                                                        @endforeach
                                                    @else
                                                        <option value="gpt-4o" {{ ($providers['openai']['default_model'] ?? '') == 'gpt-4o' ? 'selected' : '' }}>GPT-4o</option>
                                                        <option value="gpt-4-turbo" {{ ($providers['openai']['default_model'] ?? '') == 'gpt-4-turbo' ? 'selected' : '' }}>GPT-4 Turbo</option>
                                                    @endif
                                                </select>
                                                <small class="text-muted d-block mt-1">Requires OpenAI API subscription.</small>
                                            </div>
                                            
                                            <!-- Ollama -->
                                            <div class="col-md-6 mb-3">
                                                <label class="form-label" style="font-weight: 600;">Ollama Base URL (Local)</label>
                                                <input type="text" class="form-control mb-2" name="llm_config[providers][ollama][base_url]" 
                                                       value="{{ $providers['ollama']['base_url'] ?? 'http://127.0.0.1:11434/api' }}" 
                                                       placeholder="http://localhost:11434/api" style="border-radius: 8px;">
                                                <select class="form-control form-control-sm" name="llm_config[providers][ollama][default_model]" style="border-radius: 8px;">
                                                    @if(!empty($providerModels['ollama']))
                                                        @foreach($providerModels['ollama'] as $model)
                                                            <option value="{{ $model['id'] }}" {{ ($providers['ollama']['default_model'] ?? '') == $model['id'] ? 'selected' : '' }}>{{ $model['name'] }}</option>
                                                        @endforeach
                                                    @else
                                                        <option value="llama3" {{ ($providers['ollama']['default_model'] ?? '') == 'llama3' ? 'selected' : '' }}>Llama 3</option>
                                                        <option value="mistral" {{ ($providers['ollama']['default_model'] ?? '') == 'mistral' ? 'selected' : '' }}>Mistral</option>
                                                    @endif
                                                </select>
                                                <small class="text-muted d-block mt-1">URL to your local Ollama instance (requires no API key).</small>
                                            </div>

                                            <!-- Hugging Face -->
                                            <div class="col-md-6 mb-3">
                                                <label class="form-label" style="font-weight: 600;">Hugging Face API Key</label>
                                                <input type="password" class="form-control mb-2" name="llm_config[providers][huggingface][api_key]" 
                                                       value="" 
                                                       placeholder="{{ !empty($providers['huggingface']['api_key']) ? '******** (Key stored. Leave blank to keep)' : 'hf_...' }}" style="border-radius: 8px;">
                                                <select class="form-control form-control-sm" name="llm_config[providers][huggingface][default_model]" style="border-radius: 8px;">
                                                    @if(!empty($providerModels['huggingface']))
                                                        @foreach($providerModels['huggingface'] as $model)
                                                            <option value="{{ $model['id'] }}" {{ ($providers['huggingface']['default_model'] ?? '') == $model['id'] ? 'selected' : '' }}>{{ $model['name'] }}</option>
                                                        @endforeach
                                                    @else
                                                        <option value="mistralai/Mistral-7B-Instruct-v0.3" {{ ($providers['huggingface']['default_model'] ?? '') == 'mistralai/Mistral-7B-Instruct-v0.3' ? 'selected' : '' }}>Mistral-7B-Instruct-v0.3</option>
                                                        <option value="meta-llama/Meta-Llama-3-8B-Instruct" {{ ($providers['huggingface']['default_model'] ?? '') == 'meta-llama/Meta-Llama-3-8B-Instruct' ? 'selected' : '' }}>Meta-Llama-3-8B-Instruct</option>
                                                    @endif
                                                </select>
                                                <small class="text-muted d-block mt-1">Requires a Hugging Face Hub inference token.</small>
                                            </div>
                                        </div>

                                        <hr class="my-4">
                                        
                                        <h6 class="font-weight-bold mb-3" style="color: var(--primary-color);">Patient Summary & AI Settings</h6>
                                        <div class="row">
                                            <div class="col-md-6 mb-3">
                                                <label class="form-label" style="font-weight: 600;">Data Scope Limiter (Months)</label>
                                                <input type="number" class="form-control" name="llm_config[summary_scope_months]" 
                                                       value="{{ $llmConfig['summary_scope_months'] ?? 3 }}" min="1" max="12" style="border-radius: 8px;">
                                                <small class="text-muted d-block mt-1">Months of history to fetch for RAG context (Max 12).</small>
                                            </div>
                                            <div class="col-md-6 mb-3">
                                                <label class="form-label" style="font-weight: 600;">Data Entry Limit</label>
                                                <input type="number" class="form-control" name="llm_config[summary_scope_max_entries]" 
                                                       value="{{ $llmConfig['summary_scope_max_entries'] ?? 50 }}" min="10" max="100" style="border-radius: 8px;">
                                                <small class="text-muted d-block mt-1">Maximum entries per clinical type to prevent token overflow.</small>
                                            </div>
                                            
                                            <div class="col-md-6 mb-4">
                                                <div class="custom-control custom-switch mt-2">
                                                    <input type="checkbox" class="custom-control-input" id="wandEnabledSwitch" name="llm_config[wand_enabled]" value="1" {{ ($llmConfig['wand_enabled'] ?? true) ? 'checked' : '' }}>
                                                    <label class="custom-control-label font-weight-bold" for="wandEnabledSwitch">Enable Floating AI Wand</label>
                                                </div>
                                                <small class="text-muted d-block mt-1 pl-4" style="margin-left: 0.5rem;">Shows the magic wand button on the bottom right of workbenches for quick patient summaries.</small>
                                            </div>
                                            <div class="col-md-6 mb-4">
                                                <div class="custom-control custom-switch mt-2">
                                                    <input type="checkbox" class="custom-control-input" id="dictationEnabledSwitch" name="llm_config[dictation_enabled]" value="1" {{ ($llmConfig['dictation_enabled'] ?? true) ? 'checked' : '' }}>
                                                    <label class="custom-control-label font-weight-bold" for="dictationEnabledSwitch">Enable Speech Dictation Button</label>
                                                </div>
                                                <small class="text-muted d-block mt-1 pl-4" style="margin-left: 0.5rem;">Allows doctors to use voice-to-text natively inside clinical notes and forms.</small>
                                            </div>
                                            <div class="col-md-6 mb-4">
                                                <div class="custom-control custom-switch mt-2">
                                                    <input type="checkbox" class="custom-control-input" id="summaryBtnEnabledSwitch" name="llm_config[summary_button_enabled]" value="1" {{ ($llmConfig['summary_button_enabled'] ?? true) ? 'checked' : '' }}>
                                                    <label class="custom-control-label font-weight-bold" for="summaryBtnEnabledSwitch">Enable AI Summary Button (Widget)</label>
                                                </div>
                                                <small class="text-muted d-block mt-1 pl-4" style="margin-left: 0.5rem;">Shows the "AI Summary" button inline inside the dictation toolbar.</small>
                                            </div>
                                            <div class="col-md-6 mb-4">
                                                <div class="custom-control custom-switch mt-2">
                                                    <input type="checkbox" class="custom-control-input" id="polishNoteEnabledSwitch" name="llm_config[polish_note_enabled]" value="1" {{ ($llmConfig['polish_note_enabled'] ?? true) ? 'checked' : '' }}>
                                                    <label class="custom-control-label font-weight-bold" for="polishNoteEnabledSwitch">Enable Note Polishing</label>
                                                </div>
                                                <small class="text-muted d-block mt-1 pl-4" style="margin-left: 0.5rem;">Enables the "Magic Wand" offline NLP formatting tool in the dictation toolbar.</small>
                                            </div>
                                            <div class="col-md-6 mb-4">
                                                <div class="custom-control custom-switch mt-2">
                                                    <input type="checkbox" class="custom-control-input" id="summaryAutoOpenSwitch" name="llm_config[summary_auto_open]" value="1" {{ ($llmConfig['summary_auto_open'] ?? true) ? 'checked' : '' }}>
                                                    <label class="custom-control-label font-weight-bold" for="summaryAutoOpenSwitch">Auto-Open Patient Summary</label>
                                                </div>
                                                <small class="text-muted d-block mt-1 pl-4" style="margin-left: 0.5rem;">Automatically opens the AI Patient Briefing overlay when a consultation begins.</small>
                                            </div>
                                            <div class="col-md-6 mb-4">
                                                <div class="custom-control custom-switch mt-2">
                                                    <input type="checkbox" class="custom-control-input" id="voiceEnabledSwitch" name="llm_config[summary_voice_enabled]" value="1" {{ ($llmConfig['summary_voice_enabled'] ?? true) ? 'checked' : '' }}>
                                                    <label class="custom-control-label font-weight-bold" for="voiceEnabledSwitch">Enable Web Speech Narration</label>
                                                </div>
                                                <small class="text-muted d-block mt-1 pl-4" style="margin-left: 0.5rem;">Allows the browser to read the clinical summary aloud using Text-to-Speech.</small>
                                            </div>
                                            
                                            <div class="col-md-6 mb-3">
                                                <label class="form-label" style="font-weight: 600;">Voice Narration Speed</label>
                                                <select class="form-control" name="llm_config[summary_voice_rate]" style="border-radius: 8px;">
                                                    <option value="0.8" {{ ($llmConfig['summary_voice_rate'] ?? 1.0) == 0.8 ? 'selected' : '' }}>0.8x</option>
                                                    <option value="1.0" {{ ($llmConfig['summary_voice_rate'] ?? 1.0) == 1.0 ? 'selected' : '' }}>1.0x (Normal)</option>
                                                    <option value="1.2" {{ ($llmConfig['summary_voice_rate'] ?? 1.0) == 1.2 ? 'selected' : '' }}>1.2x</option>
                                                    <option value="1.5" {{ ($llmConfig['summary_voice_rate'] ?? 1.0) == 1.5 ? 'selected' : '' }}>1.5x</option>
                                                </select>
                                            </div>
                                        </div>

                                        <hr class="my-4">
                                        
                                        <h6 class="font-weight-bold mb-3" style="color: var(--primary-color);">RAG (Retrieval-Augmented Generation) Settings</h6>
                                        @php
                                            $ragSettings = $llmConfig['rag_settings'] ?? [];
                                        @endphp
                                        <div class="row">
                                            <div class="col-md-4 mb-3">
                                                <label class="form-label" style="font-weight: 600;">Chunk Size (Tokens)</label>
                                                <input type="number" class="form-control" name="llm_config[rag_settings][chunk_size]" 
                                                       value="{{ $ragSettings['chunk_size'] ?? 512 }}" min="128" max="2048" style="border-radius: 8px;">
                                                <small class="text-muted d-block mt-1">Tokens per chunk.</small>
                                            </div>
                                            <div class="col-md-4 mb-3">
                                                <label class="form-label" style="font-weight: 600;">Chunk Overlap</label>
                                                <input type="number" class="form-control" name="llm_config[rag_settings][chunk_overlap]" 
                                                       value="{{ $ragSettings['chunk_overlap'] ?? 50 }}" min="0" max="200" style="border-radius: 8px;">
                                                <small class="text-muted d-block mt-1">Overlap between chunks.</small>
                                            </div>
                                            <div class="col-md-4 mb-3">
                                                <label class="form-label" style="font-weight: 600;">Top K Results</label>
                                                <input type="number" class="form-control" name="llm_config[rag_settings][top_k_results]" 
                                                       value="{{ $ragSettings['top_k_results'] ?? 10 }}" min="1" max="50" style="border-radius: 8px;">
                                                <small class="text-muted d-block mt-1">Max context chunks to retrieve.</small>
                                            </div>
                                            <div class="col-md-4 mb-3">
                                                <label class="form-label" style="font-weight: 600;">Similarity Threshold</label>
                                                <input type="number" step="0.05" class="form-control" name="llm_config[rag_settings][similarity_threshold]" 
                                                       value="{{ $ragSettings['similarity_threshold'] ?? 0.7 }}" min="0.1" max="1.0" style="border-radius: 8px;">
                                                <small class="text-muted d-block mt-1">Minimum score for inclusion (0.0 to 1.0).</small>
                                            </div>
                                            <div class="col-md-4 mb-3">
                                                <label class="form-label" style="font-weight: 600;">Cache TTL (Hours)</label>
                                                <input type="number" class="form-control" name="llm_config[rag_settings][cache_ttl_hours]" 
                                                       value="{{ $ragSettings['cache_ttl_hours'] ?? 24 }}" min="1" max="168" style="border-radius: 8px;">
                                                <small class="text-muted d-block mt-1">Time-to-live for cached vector embeddings.</small>
                                            </div>
                                        </div>

                                        <hr class="my-4">
                                        
                                        <h6 class="font-weight-bold mb-3" style="color: var(--primary-color);">System Prompts</h6>
                                        <div class="row mb-4">
                                            <div class="col-md-12 mb-3">
                                                <label class="form-label" style="font-weight: 600;">Patient Summary Prompt</label>
                                                <textarea class="form-control" name="llm_config[system_prompts][patient_summary]" rows="4" style="border-radius: 8px;" placeholder="System instructions for generating patient summaries...">{{ $llmConfig['system_prompts']['patient_summary'] ?? config('llm.prompts.patient_summary') }}</textarea>
                                                <small class="text-muted d-block mt-1">This prompt instructs the LLM on how to analyze the RAG context and format the patient's clinical summary.</small>
                                            </div>
                                            <div class="col-md-12 mb-3">
                                                <label class="form-label" style="font-weight: 600;">Note Polishing System Prompt</label>
                                                <textarea class="form-control" name="llm_config[system_prompts][polish_note]" rows="8" style="border-radius: 8px;" placeholder="System instructions for clinical note polishing...">{{ $llmConfig['system_prompts']['polish_note'] ?? config('llm.prompts.polish_note') }}</textarea>
                                                <small class="text-muted d-block mt-1">This prompt instructs the LLM on how to polish and format doctor-patient conversations, chaotic nurse dictations, and physician memos with zero clinical context loss.</small>
                                            </div>
                                            <div class="col-md-12 mb-3">
                                                <label class="form-label" style="font-weight: 600;">Clinical Scribe Studio System Prompt</label>
                                                <textarea class="form-control" name="llm_config[system_prompts][clinical_scribe]" rows="10" style="border-radius: 8px;" placeholder="System instructions for ambient clinical scribe, taxonomy structuring, and order extraction...">{{ $llmConfig['system_prompts']['clinical_scribe'] ?? config('llm.prompts.clinical_scribe') }}</textarea>
                                                <small class="text-muted d-block mt-1">This prompt instructs the LLM on how to parse live ambient audio dictations, merge existing chart notes, adapt to physician/nurse/maternity taxonomies, and extract catalog-grounded orders.</small>
                                            </div>
                                            <div class="col-md-12 mb-3">
                                                <label class="form-label" style="font-weight: 600;">Taxonomy Translation System Prompt</label>
                                                <textarea class="form-control" name="llm_config[system_prompts][convert_taxonomy]" rows="6" style="border-radius: 8px;" placeholder="System instructions for lossless note format translation...">{{ $llmConfig['system_prompts']['convert_taxonomy'] ?? config('llm.prompts.convert_taxonomy') }}</textarea>
                                                <small class="text-muted d-block mt-1">This prompt instructs the LLM on lossless translation between clinical note taxonomies (SOAP, Traditional Nigerian Clerking, POMR, Focus DAR, SBAR, SOAPIE).</small>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- WeCare247 Telehealth & Remote Care Tab -->
                            <div class="tab-pane fade" id="wecare-settings" role="tabpanel" aria-labelledby="wecare-tab">
                                <div class="card-modern mb-4" style="border-radius: 12px; border: none; box-shadow: 0 1px 3px rgba(0,0,0,0.05);">
                                    <div class="card-header bg-white" style="border-bottom: 1px solid #e9ecef;">
                                        <div class="d-flex justify-content-between align-items-center">
                                            <h5 class="mb-0" style="font-weight: 600; color: #1a1a1a;">
                                                <i class="mdi mdi-cellphone-link mr-2" style="color: var(--primary-color);"></i>
                                                WeCare247 Telehealth Integration
                                            </h5>
                                            <span class="badge {{ $config->wecare_enabled ? 'badge-success' : 'badge-secondary' }} px-3 py-2" id="wecare-header-badge" style="font-size: 0.85rem; border-radius: 20px;">
                                                <i class="mdi {{ $config->wecare_enabled ? 'mdi-check-circle' : 'mdi-power-standby' }} mr-1"></i>
                                                {{ $config->wecare_enabled ? 'Integration Active' : 'Integration Turned Off' }}
                                            </span>
                                        </div>
                                    </div>
                                    <div class="card-body" style="padding: 2rem;">
                                        <p class="text-muted mb-4" style="font-size: 0.95rem;">
                                            <i class="mdi mdi-information-outline text-info mr-1"></i>
                                            Connect this CoreHealth hospital instance to the <strong>WeCare247 Telehealth Platform</strong>. 
                                            Enables bidirectional synchronization of patient accounts, tele-consultation encounters into longitudinal hospital records, and verified laboratory reports.
                                        </p>

                                        <!-- Master Switch Toggle (Option to turn it off) -->
                                        <div class="p-3 mb-4 rounded" style="background: {{ $config->wecare_enabled ? '#f0fdf4; border: 1px solid #bbf7d0;' : '#f8f9fa; border: 1px solid #e9ecef;' }}" id="wecare-master-switch-box">
                                            <div class="d-flex justify-content-between align-items-center">
                                                <div>
                                                    <h6 class="mb-1" style="font-weight: 700; color: #1f2937;">
                                                        <i class="mdi mdi-power mr-1 text-primary"></i> Master WeCare247 Sync Toggle
                                                    </h6>
                                                    <small class="text-muted d-block">
                                                        Turn on or off all inbound and outbound data synchronization with WeCare247. When turned off, all integration endpoints reject requests immediately.
                                                    </small>
                                                </div>
                                                <div class="custom-control custom-switch custom-switch-lg">
                                                    <input type="checkbox" class="custom-control-input" id="wecare_enabled" name="wecare_enabled" value="1" {{ $config->wecare_enabled ? 'checked' : '' }} onchange="toggleWeCareActiveBadge(this.checked)">
                                                    <label class="custom-control-label" for="wecare_enabled" style="font-weight: 600; cursor: pointer;">Enable WeCare247</label>
                                                </div>
                                            </div>
                                        </div>

                                        <!-- CoreHealth Credentials Card (Inbound) -->
                                        <div class="card mb-4" style="border: 1px solid #e2e8f0; border-radius: 8px; background: #f8fafc;">
                                            <div class="card-body p-3">
                                                <h6 class="text-dark font-weight-bold mb-2">
                                                    <i class="mdi mdi-key-variant text-warning mr-1"></i> CoreHealth Inbound Credentials
                                                </h6>
                                                <p class="text-muted small mb-3">
                                                    Copy these credentials into your <strong>WeCare247 Facility Admin &gt; Settings &gt; CoreHealth Sync</strong> tab so WeCare can authenticate with this hospital instance.
                                                </p>
                                                <div class="row">
                                                    <div class="col-md-6 mb-2">
                                                        <label class="text-xs text-muted font-weight-bold text-uppercase">CoreHealth Base URL</label>
                                                        <div class="input-group input-group-sm">
                                                            <input type="text" class="form-control bg-white" readonly value="{{ url('/api') }}" id="wecare_ch_base_url">
                                                            <div class="input-group-append">
                                                                <button class="btn btn-outline-secondary" type="button" onclick="copyWeCareCredential('{{ url('/api') }}', 'Base URL')">
                                                                    <i class="mdi mdi-content-copy"></i>
                                                                </button>
                                                            </div>
                                                        </div>
                                                    </div>
                                                    <div class="col-md-3 mb-2">
                                                        <label class="text-xs text-muted font-weight-bold text-uppercase">Facility ID</label>
                                                        <input type="text" class="form-control form-control-sm bg-white" readonly value="{{ $config->id ?? 1 }}">
                                                    </div>
                                                    <div class="col-md-3 mb-2">
                                                        <label class="text-xs text-muted font-weight-bold text-uppercase">Client ID</label>
                                                        <input type="text" class="form-control form-control-sm bg-white" readonly value="{{ $config->client_id ?? '123' }}">
                                                    </div>
                                                </div>
                                            </div>
                                        </div>

                                        <!-- Outbound WeCare247 Platform Configuration -->
                                        <h6 class="font-weight-bold text-dark mb-3">
                                            <i class="mdi mdi-cloud-sync-outline mr-1 text-primary"></i> Outbound WeCare247 Configuration
                                        </h6>
                                        <div class="row mb-3">
                                            <div class="col-md-6 mb-3">
                                                <label class="form-label" style="font-weight: 600;">WeCare247 Platform URL</label>
                                                <input type="url" class="form-control" name="wecare_url" id="wecare_url_input" value="{{ $config->wecare_url }}" placeholder="https://app.wecare247.com or http://localhost:3000" style="border-radius: 8px;">
                                                <small class="text-muted d-block mt-1">The base URL of the remote WeCare247 platform instance.</small>
                                            </div>
                                            <div class="col-md-6 mb-3">
                                                <label class="form-label" style="font-weight: 600;">WeCare Facility Identifier / Code</label>
                                                <input type="text" class="form-control" name="wecare_facility_id" value="{{ $config->wecare_facility_id }}" placeholder="e.g. 67092b3a987654321..." style="border-radius: 8px;">
                                                <small class="text-muted d-block mt-1">Facility MongoDB ObjectId assigned in WeCare247.</small>
                                            </div>
                                            <div class="col-md-12 mb-3">
                                                <label class="form-label" style="font-weight: 600;">WeCare Shared API Key / Webhook Secret</label>
                                                <div class="input-group">
                                                    <input type="password" class="form-control" name="wecare_api_key" id="wecare_api_key_input" value="{{ $config->wecare_api_key }}" placeholder="Shared secret for signing outbound payloads" style="border-radius: 8px 0 0 8px;">
                                                    <div class="input-group-append">
                                                        <button class="btn btn-outline-secondary" type="button" onclick="var el = document.getElementById('wecare_api_key_input'); el.type = el.type === 'password' ? 'text' : 'password';">
                                                            <i class="mdi mdi-eye-outline"></i>
                                                        </button>
                                                    </div>
                                                </div>
                                                <small class="text-muted d-block mt-1">Secret key used to authenticate lab result webhooks sent to WeCare247.</small>
                                            </div>
                                        </div>

                                        <!-- Synchronization Policies -->
                                        <h6 class="font-weight-bold text-dark mb-3">
                                            <i class="mdi mdi-tune mr-1 text-primary"></i> Synchronization Rules & Policies
                                        </h6>
                                        <div class="row mb-4">
                                            <div class="col-md-12">
                                                <div class="feature-toggle-row d-flex justify-content-between align-items-center py-2 border-bottom">
                                                    <div>
                                                        <label class="form-label mb-0" style="font-weight: 600;">Ingest Tele-Consultation Encounters</label>
                                                        <small class="text-muted d-block">Automatically create encounter records in the hospital EHR when a teleconsultation is completed in WeCare.</small>
                                                    </div>
                                                    <div class="custom-control custom-switch">
                                                        <input type="checkbox" class="custom-control-input" id="wecare_auto_sync_encounters" name="wecare_auto_sync_encounters" value="1" {{ $config->wecare_auto_sync_encounters ? 'checked' : '' }}>
                                                        <label class="custom-control-label" for="wecare_auto_sync_encounters"></label>
                                                    </div>
                                                </div>
                                                <div class="feature-toggle-row d-flex justify-content-between align-items-center py-2 border-bottom">
                                                    <div>
                                                        <label class="form-label mb-0" style="font-weight: 600;">Push Verified Lab & Investigation Results</label>
                                                        <small class="text-muted d-block">Dispatch verified laboratory reports to WeCare247 patient portal as soon as they are approved in CoreHealth.</small>
                                                    </div>
                                                    <div class="custom-control custom-switch">
                                                        <input type="checkbox" class="custom-control-input" id="wecare_auto_sync_labs" name="wecare_auto_sync_labs" value="1" {{ $config->wecare_auto_sync_labs ? 'checked' : '' }}>
                                                        <label class="custom-control-label" for="wecare_auto_sync_labs"></label>
                                                    </div>
                                                </div>
                                                <div class="feature-toggle-row d-flex justify-content-between align-items-center py-2">
                                                    <div>
                                                        <label class="form-label mb-0" style="font-weight: 600;">Allow Demographic Lookups</label>
                                                        <small class="text-muted d-block">Allow WeCare247 Facility Admin to query hospital MRN or phone number to auto-populate patient invitations.</small>
                                                    </div>
                                                    <div class="custom-control custom-switch">
                                                        <input type="checkbox" class="custom-control-input" id="wecare_allow_patient_lookup" name="wecare_allow_patient_lookup" value="1" {{ $config->wecare_allow_patient_lookup ? 'checked' : '' }}>
                                                        <label class="custom-control-label" for="wecare_allow_patient_lookup"></label>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>

                                        <!-- Connectivity Probe Section -->
                                        <div class="p-3 rounded bg-light border d-flex justify-content-between align-items-center">
                                            <div>
                                                <h6 class="mb-1 font-weight-bold text-dark"><i class="mdi mdi-lan-connect mr-1 text-info"></i> Test Connectivity</h6>
                                                <small class="text-muted d-block">Probe the remote WeCare247 instance to verify network reachability and measure round-trip latency.</small>
                                            </div>
                                            <button type="button" class="btn btn-outline-primary btn-sm" id="btn-test-wecare-probe" onclick="runWeCareProbe()">
                                                <i class="mdi mdi-refresh mr-1"></i> Test Connection
                                            </button>
                                        </div>
                                        <div id="wecare-probe-result" class="mt-2" style="display: none;"></div>
                                    </div>
                                </div>
                            </div>

                            <!-- AI Scribe & Partner EMR SDK Tab -->
                            <div class="tab-pane fade" id="sdk-settings" role="tabpanel" aria-labelledby="sdk-tab">
                                @if(session('new_client_secret'))
                                    <div class="alert alert-warning border-left-warning shadow-sm mb-4" role="alert" style="border-radius: 8px; border-left: 4px solid #f6c23e; background-color: #fffdf5;">
                                        <div class="d-flex justify-content-between align-items-start">
                                            <div>
                                                <h5 class="alert-heading text-dark font-weight-bold mb-1">
                                                    <i class="mdi mdi-key-alert mr-1 text-warning"></i> New Client Secret Generated!
                                                </h5>
                                                <p class="mb-2 text-muted" style="font-size: 0.9rem;">
                                                    Client ID: <strong class="text-dark">{{ session('new_client_id') }}</strong>. 
                                                    Copy this secret key immediately. For security, it is stored as a bcrypt hash and will <strong>never</strong> be displayed again.
                                                </p>
                                                <div class="input-group input-group-sm" style="max-width: 550px;">
                                                    <input type="text" id="flash-new-secret-input" class="form-control font-monospace bg-white" readonly value="{{ session('new_client_secret') }}">
                                                    <div class="input-group-append">
                                                        <button type="button" class="btn btn-warning text-dark font-weight-bold" onclick="copySecretToClipboard('flash-new-secret-input')">
                                                            <i class="mdi mdi-content-copy mr-1"></i> Copy Secret
                                                        </button>
                                                    </div>
                                                </div>
                                            </div>
                                            <button type="button" class="close" data-dismiss="alert" aria-label="Close">
                                                <span aria-hidden="true">&times;</span>
                                            </button>
                                        </div>
                                    </div>
                                @endif

                                <div class="card-modern mb-4" style="border-radius: 12px; border: none; box-shadow: 0 1px 3px rgba(0,0,0,0.05);">
                                    <div class="card-header bg-white" style="border-bottom: 1px solid #e9ecef; border-radius: 12px 12px 0 0;">
                                        <div class="d-flex justify-content-between align-items-center">
                                            <h5 class="mb-0" style="font-weight: 600; color: #1a1a1a;">
                                                <i class="mdi mdi-code-tags mr-2" style="color: var(--primary-color);"></i>
                                                Partner EMR SDK & AI Scribe Management
                                            </h5>
                                            <span class="badge badge-primary px-3 py-2" style="font-size: 0.85rem; border-radius: 20px;">
                                                <i class="mdi mdi-shield-check mr-1"></i> OAuth2 / HMAC Token Broker
                                            </span>
                                        </div>
                                    </div>
                                    <div class="card-body" style="padding: 1.5rem;">
                                        <!-- KPI Metrics -->
                                        <div class="row mb-4">
                                            <div class="col-md-2 col-6 mb-2">
                                                <div class="p-3 rounded text-center" style="background: #f8fafc; border: 1px solid #e2e8f0;">
                                                    <div class="text-xs text-uppercase font-weight-bold text-muted">Registered Clients</div>
                                                    <div class="h4 mb-0 font-weight-bold text-dark">{{ $totalClients ?? count($sdkClients) }}</div>
                                                    <small class="text-success font-weight-bold">{{ $activeClients ?? 0 }} Active</small>
                                                </div>
                                            </div>
                                            <div class="col-md-2 col-6 mb-2">
                                                <div class="p-3 rounded text-center" style="background: #f8fafc; border: 1px solid #e2e8f0;">
                                                    <div class="text-xs text-uppercase font-weight-bold text-muted">Active Sessions</div>
                                                    <div class="h4 mb-0 font-weight-bold text-primary">{{ $activeTokens ?? 0 }}</div>
                                                    <small class="text-muted">Live Bearers</small>
                                                </div>
                                            </div>
                                            <div class="col-md-2 col-6 mb-2">
                                                <div class="p-3 rounded text-center" style="background: #f8fafc; border: 1px solid #e2e8f0;">
                                                    <div class="text-xs text-uppercase font-weight-bold text-muted">Tokens Minted</div>
                                                    <div class="h4 mb-0 font-weight-bold text-dark">{{ $totalTokensIssued ?? 0 }}</div>
                                                    <small class="text-muted">OAuth Sessions</small>
                                                </div>
                                            </div>
                                            <div class="col-md-3 col-6 mb-2">
                                                <div class="p-3 rounded text-center" style="background: #f8fafc; border: 1px solid #e2e8f0;">
                                                    <div class="text-xs text-uppercase font-weight-bold text-muted">LLM Tokens Consumed</div>
                                                    <div class="h4 mb-0 font-weight-bold text-info">{{ number_format($totalTokensConsumed ?? 0) }}</div>
                                                    <small class="text-muted">{{ number_format($localScribeTokens ?? 0) }} Local &bull; {{ number_format($apiScribeTokens ?? 0) }} API</small>
                                                </div>
                                            </div>
                                            <div class="col-md-3 col-6 mb-2">
                                                <div class="p-3 rounded text-center" style="background: #f8fafc; border: 1px solid #e2e8f0;">
                                                    <div class="text-xs text-uppercase font-weight-bold text-muted">Scribe Sign-offs</div>
                                                    <div class="h4 mb-0 font-weight-bold text-success">{{ $totalScribeSigned ?? 0 }}</div>
                                                    <small class="text-muted">Clinical Notes</small>
                                                </div>
                                            </div>
                                        </div>

                                        <!-- Section 1: Partner EMR API Clients -->
                                        <div class="d-flex justify-content-between align-items-center mb-3">
                                            <div>
                                                <h6 class="font-weight-bold text-dark mb-0">
                                                    <i class="mdi mdi-key-variant text-warning mr-1"></i> Partner EMR API Clients
                                                </h6>
                                                <small class="text-muted">Registered external EMR integrations authorized to mint scoped session tokens.</small>
                                            </div>
                                            <button type="button" class="btn btn-primary btn-sm font-weight-bold" data-toggle="modal" data-target="#registerSdkClientModal">
                                                <i class="mdi mdi-plus-circle mr-1"></i> Register Client
                                            </button>
                                        </div>

                                        <div class="table-responsive mb-4">
                                            <table class="table table-hover table-bordered mb-0" style="font-size: 0.88rem;">
                                                <thead class="thead-light">
                                                    <tr>
                                                        <th>Client ID & Name</th>
                                                        <th>Organization</th>
                                                        <th>Allowed Scopes</th>
                                                        <th>LLM Tokens</th>
                                                        <th>Rate Limit</th>
                                                        <th>Status</th>
                                                        <th class="text-center" style="width: 190px;">Actions</th>
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    @forelse($sdkClients as $client)
                                                        <tr>
                                                            <td>
                                                                <div class="font-weight-bold text-dark font-monospace">{{ $client->client_id }}</div>
                                                                <small class="text-muted">{{ $client->name }}</small>
                                                            </td>
                                                            <td>
                                                                <span class="text-dark">{{ $client->organization ?? '—' }}</span>
                                                            </td>
                                                            <td>
                                                                @if(in_array('*', $client->allowed_scopes ?? []))
                                                                    <span class="badge badge-success">Full Access (*)</span>
                                                                @else
                                                                    @foreach($client->allowed_scopes ?? [] as $scope)
                                                                        <span class="badge badge-secondary mr-1 mb-1">{{ $scope }}</span>
                                                                    @endforeach
                                                                @endif
                                                            </td>
                                                            <td>
                                                                <span class="badge badge-light border text-primary font-weight-bold font-monospace">
                                                                    <i class="mdi mdi-chart-bubble mr-1"></i>{{ number_format($clientTokensMap[$client->client_id] ?? 0) }}
                                                                </span>
                                                            </td>
                                                            <td>
                                                                <span class="badge badge-light border text-dark">{{ $client->rate_limit_rpm }} rpm</span>
                                                            </td>
                                                            <td>
                                                                @if($client->is_active)
                                                                    <span class="badge badge-success px-2 py-1"><i class="mdi mdi-check-circle mr-1"></i>Active</span>
                                                                @else
                                                                    <span class="badge badge-secondary px-2 py-1"><i class="mdi mdi-cancel mr-1"></i>Disabled</span>
                                                                @endif
                                                            </td>
                                                            <td class="text-center">
                                                                <div class="btn-group btn-group-sm" role="group">
                                                                    <button type="button" class="btn btn-outline-info" title="View / Copy .env Snippet"
                                                                        onclick="openEnvSnippetModal('{{ $client->client_id }}', '{{ addslashes($client->name) }}', '{{ url('/') }}')">
                                                                        <i class="mdi mdi-file-code-outline"></i> .env
                                                                    </button>
                                                                    <button type="button" class="btn btn-outline-warning" title="Rotate Secret Key"
                                                                        onclick="confirmRotateSdkSecret('{{ $client->client_id }}', '{{ route('hospital-config.sdk-clients.rotate', $client->id) }}')">
                                                                        <i class="mdi mdi-key-refresh"></i>
                                                                    </button>
                                                                    <button type="button" class="btn {{ $client->is_active ? 'btn-outline-secondary' : 'btn-outline-success' }}" 
                                                                        title="{{ $client->is_active ? 'Deactivate Client' : 'Activate Client' }}"
                                                                        onclick="toggleSdkClientStatus('{{ $client->client_id }}', '{{ route('hospital-config.sdk-clients.toggle', $client->id) }}', {{ $client->is_active ? 'true' : 'false' }})">
                                                                        <i class="mdi {{ $client->is_active ? 'mdi-pause-circle-outline' : 'mdi-play-circle-outline' }}"></i>
                                                                    </button>
                                                                    <button type="button" class="btn btn-outline-danger" title="Delete Client"
                                                                        onclick="confirmDeleteSdkClient('{{ $client->client_id }}', '{{ route('hospital-config.sdk-clients.destroy', $client->id) }}')">
                                                                        <i class="mdi mdi-trash-can-outline"></i>
                                                                    </button>
                                                                </div>
                                                            </td>
                                                        </tr>
                                                    @empty
                                                        <tr>
                                                            <td colspan="7" class="text-center py-4 text-muted">
                                                                <i class="mdi mdi-shield-off-outline mdi-24px d-block mb-1"></i>
                                                                No Partner EMR SDK Clients registered yet.
                                                            </td>
                                                        </tr>
                                                    @endforelse
                                                </tbody>
                                            </table>
                                        </div>

                                        <!-- Section 2: Live SDK Session Tokens -->
                                        <div class="d-flex justify-content-between align-items-center mb-2 mt-4">
                                            <div>
                                                <h6 class="font-weight-bold text-dark mb-0">
                                                    <i class="mdi mdi-history text-primary mr-1"></i> Recent SDK Session Tokens & Bearers
                                                </h6>
                                                <small class="text-muted">Live audit trail of issued single-encounter bearer tokens (last 15).</small>
                                            </div>
                                        </div>

                                        <div class="table-responsive mb-4">
                                            <table class="table table-sm table-hover table-bordered mb-0" style="font-size: 0.85rem;">
                                                <thead class="thead-light">
                                                    <tr>
                                                        <th>Client</th>
                                                        <th>Patient / Enc</th>
                                                        <th>Token JTI</th>
                                                        <th>Client IP</th>
                                                        <th>Issued</th>
                                                        <th>Status</th>
                                                        <th class="text-center">Action</th>
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    @forelse($recentTokenAudits as $audit)
                                                        @php
                                                            $isRevoked = !is_null($audit->revoked_at);
                                                            $isExpired = $audit->expires_at && $audit->expires_at->isPast();
                                                        @endphp
                                                        <tr>
                                                            <td><span class="font-weight-bold font-monospace">{{ $audit->client_id }}</span></td>
                                                            <td>
                                                                <span class="badge badge-light border">Pt #{{ $audit->patient_id ?? 'N/A' }}</span>
                                                                <span class="badge badge-light border">Enc #{{ $audit->encounter_id ?? 'N/A' }}</span>
                                                            </td>
                                                            <td>
                                                                <span class="font-monospace text-muted" title="{{ $audit->token_jti }}">
                                                                    {{ Str::limit($audit->token_jti, 18, '...') }}
                                                                </span>
                                                            </td>
                                                            <td>{{ $audit->ip_address ?? '127.0.0.1' }}</td>
                                                            <td>{{ $audit->issued_at ? $audit->issued_at->diffForHumans() : '—' }}</td>
                                                            <td>
                                                                @if($isRevoked)
                                                                    <span class="badge badge-danger">Revoked</span>
                                                                @elseif($isExpired)
                                                                    <span class="badge badge-secondary">Expired</span>
                                                                @else
                                                                    <span class="badge badge-success">Active</span>
                                                                @endif
                                                            </td>
                                                            <td class="text-center">
                                                                @if(!$isRevoked && !$isExpired)
                                                                    <button type="button" class="btn btn-outline-danger btn-xs py-0 px-2"
                                                                        onclick="confirmRevokeSdkToken('{{ $audit->token_jti }}', '{{ route('hospital-config.sdk-tokens.revoke', $audit->token_jti) }}')">
                                                                        Revoke
                                                                    </button>
                                                                @else
                                                                    <span class="text-muted text-xs">—</span>
                                                                @endif
                                                            </td>
                                                        </tr>
                                                    @empty
                                                        <tr>
                                                            <td colspan="7" class="text-center py-3 text-muted">No SDK session tokens issued yet.</td>
                                                        </tr>
                                                    @endforelse
                                                </tbody>
                                            </table>
                                        </div>

                                        <!-- Section 3: AI Scribe Clinical Processing Audits -->
                                        <div class="d-flex justify-content-between align-items-center mb-2 mt-4">
                                            <div>
                                                <h6 class="font-weight-bold text-dark mb-0">
                                                    <i class="mdi mdi-robot-outline text-success mr-1"></i> AI Scribe Activity & Clinical Sign-offs
                                                </h6>
                                                <small class="text-muted">Recent AI ambient clinical notes structured, validated, and signed into EMR (last 15).</small>
                                            </div>
                                        </div>

                                        <div class="table-responsive">
                                            <table class="table table-sm table-hover table-bordered mb-0" style="font-size: 0.85rem;">
                                                <thead class="thead-light">
                                                    <tr>
                                                        <th>Date / Time</th>
                                                        <th>Clinician</th>
                                                        <th>Patient</th>
                                                        <th>Taxonomy</th>
                                                        <th>Model</th>
                                                        <th>Orders</th>
                                                        <th>Status</th>
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    @forelse($recentScribeAudits as $scribe)
                                                        @php
                                                            $clinicianUser = $scribe->user;
                                                            $patientUser = optional($scribe->patient)->user;
                                                            $dispatchedCount = is_array($scribe->orders_dispatched_json) ? count($scribe->orders_dispatched_json) : 0;
                                                        @endphp
                                                        <tr>
                                                            <td>
                                                                {{ $scribe->created_at ? $scribe->created_at->format('M d, H:i') : '—' }}
                                                                <small class="text-muted d-block">{{ $scribe->created_at ? $scribe->created_at->diffForHumans() : '' }}</small>
                                                            </td>
                                                            <td>
                                                                @if($clinicianUser)
                                                                    <span class="font-weight-bold text-dark">{{ $clinicianUser->surname . ' ' . $clinicianUser->firstname . ($clinicianUser->othername ? ' ' . $clinicianUser->othername : '') }}</span>
                                                                    <small class="text-muted d-block text-capitalize">{{ $scribe->role ?? 'Doctor' }}</small>
                                                                @else
                                                                    <span class="text-muted">System / Unknown</span>
                                                                @endif
                                                            </td>
                                                            <td>
                                                                @if($patientUser)
                                                                    <span class="text-dark">{{ $patientUser->surname . ' ' . $patientUser->firstname . ($patientUser->othername ? ' ' . $patientUser->othername : '') }}</span>
                                                                    <small class="text-muted d-block">File: {{ optional($scribe->patient)->file_no ?? 'N/A' }}</small>
                                                                @else
                                                                    <span class="text-muted">Pt #{{ $scribe->patient_id ?? 'N/A' }}</span>
                                                                @endif
                                                            </td>
                                                            <td>
                                                                <span class="badge badge-info text-uppercase">{{ $scribe->taxonomy_type ?? 'SOAP' }}</span>
                                                            </td>
                                                            <td>
                                                                <span class="badge badge-light border text-dark font-monospace">{{ $scribe->model_used ?? 'gemini-2.5-flash' }}</span>
                                                            </td>
                                                            <td>
                                                                @if($dispatchedCount > 0)
                                                                    <span class="badge badge-success">{{ $dispatchedCount }} dispatched</span>
                                                                @else
                                                                    <span class="badge badge-light border text-muted">0 orders</span>
                                                                @endif
                                                            </td>
                                                            <td>
                                                                @if($scribe->signed_at)
                                                                    <span class="badge badge-success px-2 py-1"><i class="mdi mdi-check-all mr-1"></i>Signed</span>
                                                                @else
                                                                    <span class="badge badge-warning px-2 py-1">Draft</span>
                                                                @endif
                                                            </td>
                                                        </tr>
                                                    @empty
                                                        <tr>
                                                            <td colspan="7" class="text-center py-3 text-muted">No AI scribe processing sessions recorded yet.</td>
                                                        </tr>
                                                    @endforelse
                                                </tbody>
                                            </table>
                                        </div>
                                        <!-- Section 4: Real-Time LLM Token Usage & Telemetry -->
                                        <div class="d-flex justify-content-between align-items-center mb-2 mt-4">
                                            <div>
                                                <h6 class="font-weight-bold text-dark mb-0">
                                                    <i class="mdi mdi-chart-timeline-variant-shimmer text-info mr-1"></i> Real-Time LLM Token Usage Telemetry
                                                </h6>
                                                <small class="text-muted">Live audit stream of prompt and candidate tokens consumed across Local and API Scribe callers (last 15).</small>
                                            </div>
                                            <span class="badge badge-light border text-dark font-monospace">
                                                Total: {{ number_format($totalTokensConsumed ?? 0) }} tokens
                                            </span>
                                        </div>

                                        <div class="table-responsive">
                                            <table class="table table-sm table-hover table-bordered mb-0" style="font-size: 0.85rem;">
                                                <thead class="thead-light">
                                                    <tr>
                                                        <th>Timestamp</th>
                                                        <th>Source / Caller</th>
                                                        <th>Provider &amp; Model</th>
                                                        <th>Prompt</th>
                                                        <th>Completion</th>
                                                        <th>Total Tokens</th>
                                                        <th>Latency</th>
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    @forelse($recentLlmAudits as $tokenAudit)
                                                        @php
                                                            $callerUser = $tokenAudit->user;
                                                            $clientApp = $tokenAudit->client;
                                                        @endphp
                                                        <tr>
                                                            <td>
                                                                {{ $tokenAudit->created_at ? $tokenAudit->created_at->format('M d, H:i:s') : '—' }}
                                                                <small class="text-muted d-block">{{ $tokenAudit->created_at ? $tokenAudit->created_at->diffForHumans() : '' }}</small>
                                                            </td>
                                                            <td>
                                                                @if($tokenAudit->source === 'api_scribe')
                                                                    <span class="badge badge-primary px-2 py-1"><i class="mdi mdi-api mr-1"></i>API SCRIBE</span>
                                                                    <small class="font-monospace text-dark d-block mt-1 font-weight-bold">{{ $tokenAudit->client_id ?? 'Unknown Client' }}</small>
                                                                @else
                                                                    <span class="badge badge-info px-2 py-1"><i class="mdi mdi-stethoscope mr-1"></i>LOCAL SCRIBE</span>
                                                                    @if($callerUser)
                                                                        <small class="text-muted d-block mt-1 font-weight-bold">{{ $callerUser->surname . ' ' . $callerUser->firstname }}</small>
                                                                    @endif
                                                                @endif
                                                            </td>
                                                            <td>
                                                                <span class="text-uppercase font-weight-bold text-secondary text-xs">{{ $tokenAudit->provider ?? 'gemini' }}</span>
                                                                <div class="font-monospace text-dark text-xs">{{ $tokenAudit->model ?? 'gemini-2.5-flash' }}</div>
                                                            </td>
                                                            <td>
                                                                <span class="font-monospace text-muted">{{ number_format($tokenAudit->prompt_tokens ?? 0) }}</span>
                                                            </td>
                                                            <td>
                                                                <span class="font-monospace text-muted">{{ number_format($tokenAudit->completion_tokens ?? 0) }}</span>
                                                            </td>
                                                            <td>
                                                                <span class="badge badge-light border text-primary font-weight-bold font-monospace">
                                                                    {{ number_format($tokenAudit->total_tokens ?? 0) }}
                                                                </span>
                                                                @if($tokenAudit->is_estimated)
                                                                    <small class="badge badge-warning text-dark ml-1" title="Tokens estimated from character count">est</small>
                                                                @endif
                                                            </td>
                                                            <td>
                                                                @if($tokenAudit->latency_ms)
                                                                    <span class="badge badge-light border text-dark">{{ number_format($tokenAudit->latency_ms) }} ms</span>
                                                                @else
                                                                    <span class="text-muted">—</span>
                                                                @endif
                                                            </td>
                                                        </tr>
                                                    @empty
                                                        <tr>
                                                            <td colspan="7" class="text-center py-3 text-muted">No LLM token consumption records logged yet.</td>
                                                        </tr>
                                                    @endforelse
                                                </tbody>
                                            </table>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div> {{-- End of #configTabsContent --}}
                    </div> <!-- End col-lg-8 -->
                    <!-- Branding & System Settings -->
                    <div class="col-lg-4">
                        <!-- Branding Card -->
                        <div class="card-modern mb-4" style="border-radius: 12px; border: none; box-shadow: 0 1px 3px rgba(0,0,0,0.05);">
                            <div class="card-header bg-white" style="border-bottom: 1px solid #e9ecef; border-radius: 12px 12px 0 0;">
                                <h5 class="mb-0" style="font-weight: 600; color: #1a1a1a;">
                                    <i class="mdi mdi-palette-outline mr-2" style="color: var(--primary-color);"></i>
                                    Branding
                                </h5>
                            </div>
                            <div class="card-body" style="padding: 2rem;">
                                <div class="mb-4">
                                    <label class="form-label" style="font-weight: 600; color: #495057;">Logo</label>
                                    @if($config->logo)
                                        <div class="text-center mb-3 p-3" style="background: #f8f9fa; border-radius: 8px;">
                                            <img src="data:image/jpeg;base64,{{ $config->logo }}" alt="Logo"
                                                 style="max-width: 150px; max-height: 100px; border-radius: 8px;">
                                        </div>
                                    @endif
                                    <input type="file" class="form-control" name="logo" accept="image/*"
                                           style="border-radius: 8px; padding: 0.75rem;">
                                    <small class="text-muted">Recommended: PNG or JPG, max 2MB</small>
                                </div>

                                <div class="mb-4">
                                    <label class="form-label" style="font-weight: 600; color: #495057;">Favicon</label>
                                    @if($config->favicon)
                                        <div class="text-center mb-3 p-3" style="background: #f8f9fa; border-radius: 8px;">
                                            <img src="data:image/png;base64,{{ $config->favicon }}" alt="Favicon"
                                                 style="max-width: 32px; max-height: 32px;">
                                        </div>
                                    @endif
                                    <input type="file" class="form-control" name="favicon" accept="image/*"
                                           style="border-radius: 8px; padding: 0.75rem;">
                                    <small class="text-muted">Recommended: 32x32px PNG</small>
                                </div>

                                <div class="mb-3">
                                    <label class="form-label" style="font-weight: 600; color: #495057;">Primary Color</label>
                                    <div class="input-group">
                                        <input type="color" class="form-control form-control-color" name="hos_color"
                                               value="{{ old('hos_color', $config->hos_color ?? '#011b33') }}"
                                               style="border-radius: 8px 0 0 8px; height: 48px; width: 60px;">
                                        <input type="text" class="form-control"
                                               value="{{ old('hos_color', $config->hos_color ?? '#011b33') }}"
                                               readonly style="border-radius: 0 8px 8px 0; padding: 0.75rem;">
                                    </div>
                                    <small class="text-muted">Used for sidebar, buttons, and accents</small>
                                </div>

                                <div class="mb-3 pt-3 border-top">
                                    <div class="feature-toggle-row">
                                        <div>
                                            <label for="show_branded_homepage" class="mb-0" style="font-weight: 600; cursor: pointer;">
                                                Show Branded Homepage
                                            </label>
                                            <small class="text-muted d-block">When enabled, welcome page (route /) displays hospital branding, logo, and colors. When disabled, displays clean unbranded CoreHealth demo page.</small>
                                        </div>
                                        <label class="toggle-switch">
                                            <input type="checkbox" name="show_branded_homepage" id="show_branded_homepage" value="1" {{ ($config->show_branded_homepage ?? true) ? 'checked' : '' }}>
                                            <span class="toggle-slider"></span>
                                        </label>
                                    </div>
                                </div>

                                <div class="mb-3 pt-3 border-top" id="seo-settings">
                                    <h6 style="font-weight: 600;">Search Engines &amp; AI</h6>
                                    <div class="feature-toggle-row mb-3">
                                        <div>
                                            <label for="seo_indexable" class="mb-0" style="font-weight: 600; cursor: pointer;">
                                                Let search engines and AI assistants list this site
                                            </label>
                                            <small class="text-muted d-block">Google, Bing and AI assistants can list the welcome page (and, on the CoreHealth demo, the documentation). Staff and patient pages are never listed. Turn off on test and training copies.</small>
                                        </div>
                                        <label class="toggle-switch">
                                            <input type="checkbox" name="seo_indexable" id="seo_indexable" value="1" {{ ($config->seo_indexable ?? true) ? 'checked' : '' }}>
                                            <span class="toggle-slider"></span>
                                        </label>
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label" for="seo_facility_website" style="font-weight: 600; color: #495057;">Facility Website</label>
                                        <input type="url" class="form-control" name="seo_facility_website" id="seo_facility_website" placeholder="https://www.yourhospital.com"
                                               value="{{ old('seo_facility_website', $config->seo_facility_website ?? '') }}" style="border-radius: 8px; padding: 0.75rem;">
                                        <small class="text-muted">Only if the facility has its own website besides CoreHealth. Search engines then treat that website as the facility's main page.</small>
                                    </div>
                                    <div class="row">
                                        <div class="col-md-6 mb-3">
                                            <label class="form-label" for="seo_google_verification" style="font-weight: 600; color: #495057;">Google Search Console Code</label>
                                            <input type="text" class="form-control" name="seo_google_verification" id="seo_google_verification" placeholder="Paste the code or the whole meta tag"
                                                   value="{{ old('seo_google_verification', $config->seo_google_verification ?? '') }}" style="border-radius: 8px; padding: 0.75rem;">
                                        </div>
                                        <div class="col-md-6 mb-3">
                                            <label class="form-label" for="seo_bing_verification" style="font-weight: 600; color: #495057;">Bing Webmaster Code</label>
                                            <input type="text" class="form-control" name="seo_bing_verification" id="seo_bing_verification" placeholder="Paste the code or the whole meta tag"
                                                   value="{{ old('seo_bing_verification', $config->seo_bing_verification ?? '') }}" style="border-radius: 8px; padding: 0.75rem;">
                                        </div>
                                    </div>
                                    <small class="text-muted d-block">Public files for this site: <code>{{ url('/robots.txt') }}</code>, <code>{{ url('/sitemap.xml') }}</code>, <code>{{ url('/llms.txt') }}</code>.</small>
                                </div>
                            </div>
                        </div>

                        <!-- System Settings Card -->
                        <div class="card-modern mb-4" style="border-radius: 12px; border: none; box-shadow: 0 1px 3px rgba(0,0,0,0.05);">
                            <div class="card-header bg-white" style="border-bottom: 1px solid #e9ecef;">
                                <h5 class="mb-0" style="font-weight: 600; color: #1a1a1a;">
                                    <i class="mdi mdi-cogs mr-2" style="color: var(--primary-color);"></i>
                                    System Settings
                                </h5>
                            </div>
                            <div class="card-body" style="padding: 2rem;">
                                <div class="mb-3">
                                    <div class="feature-toggle-row">
                                        <div>
                                            <label for="chat_enabled" class="mb-0" style="font-weight: 600; cursor: pointer;">
                                                Chat Enabled
                                            </label>
                                            <small class="text-muted d-block">Enable the system-wide chat widget and messenger</small>
                                        </div>
                                        <label class="toggle-switch">
                                            <input type="checkbox" name="chat_enabled" value="1" {{ $config->chat_enabled ?? true ? 'checked' : '' }}>
                                            <span class="toggle-slider"></span>
                                        </label>
                                    </div>
                                </div>

                                <div class="mb-3">
                                    <div class="feature-toggle-row">
                                        <div>
                                            <label for="group_chat_enabled" class="mb-0" style="font-weight: 600; cursor: pointer;">
                                                Group Chat Enabled
                                            </label>
                                            <small class="text-muted d-block">Allow group conversations (disable to reduce database load)</small>
                                        </div>
                                        <label class="toggle-switch">
                                            <input type="checkbox" name="group_chat_enabled" value="1" {{ $config->group_chat_enabled ?? true ? 'checked' : '' }}>
                                            <span class="toggle-slider"></span>
                                        </label>
                                    </div>
                                </div>

                                <div class="mb-3">
                                    <div class="custom-control custom-switch">
                                        <input type="hidden" name="active" value="0">
                                        <input type="checkbox" class="custom-control-input" id="active"
                                               name="active" value="1" {{ $config->active ? 'checked' : '' }}>
                                        <label class="custom-control-label" for="active" style="font-weight: 600;">
                                            System Active
                                        </label>
                                    </div>
                                    <small class="text-muted d-block mt-1">Enable/disable the entire system</small>
                                </div>

                                <div class="mb-3">
                                    <div class="custom-control custom-switch">
                                        <input type="hidden" name="debug_mode" value="0">
                                        <input type="checkbox" class="custom-control-input" id="debug_mode"
                                               name="debug_mode" value="1" {{ $config->debug_mode ? 'checked' : '' }}>
                                        <label class="custom-control-label" for="debug_mode" style="font-weight: 600;">
                                            Debug Mode
                                        </label>
                                    </div>
                                    <small class="text-muted d-block mt-1">Show detailed error messages</small>
                                </div>
                            </div>
                        </div>

                        
                        <!-- Emergency Intake Settings Card -->
                        <div class="card-modern mb-4" style="border-radius: 12px; border: none; box-shadow: 0 1px 3px rgba(0,0,0,0.05);">
                            <div class="card-header bg-white" style="border-bottom: 1px solid #e9ecef;">
                                <h5 class="mb-0" style="font-weight: 600; color: #1a1a1a;">
                                    <i class="mdi mdi-ambulance mr-2" style="color: var(--primary-color);"></i>
                                    Emergency Intake Access
                                </h5>
                            </div>
                            <div class="card-body" style="padding: 2rem;">
                                @php
                                    $ei_toggles = [
                                        'enable_ei_reception' => 'Reception',
                                        'enable_ei_nursing' => 'Nursing',
                                        'enable_ei_doctor' => 'Doctors',
                                        'enable_ei_pharmacy' => 'Pharmacy',
                                        'enable_ei_lab' => 'Laboratory',
                                        'enable_ei_imaging' => 'Imaging',
                                        'enable_ei_billing' => 'Billing',
                                        'enable_ei_hmo' => 'HMO / Insurance'
                                    ];
                                @endphp
                                
                                @foreach($ei_toggles as $key => $label)
                                <div class="mb-3">
                                    <div class="feature-toggle-row" style="display: flex; justify-content: space-between; align-items: center;">
                                        <div>
                                            <strong>{{ $label }}</strong>
                                            <div class="text-muted small">Enable emergency intake in {{ $label }}</div>
                                        </div>
                                        <div class="custom-control custom-switch custom-switch-primary">
                                            <input type="checkbox" class="custom-control-input" id="{{ $key }}" name="{{ $key }}" value="1" {{ $config->$key ? 'checked' : '' }}>
                                            <label class="custom-control-label" for="{{ $key }}"></label>
                                        </div>
                                    </div>
                                </div>
                                @endforeach
                            </div>
                        </div>

                        <!-- Walk-In Sales Configuration Card -->
                        <div class="card-modern mb-4" style="border-radius: 12px; border: none; box-shadow: 0 1px 3px rgba(0,0,0,0.05);">
                            <div class="card-header bg-white" style="border-bottom: 1px solid #e9ecef;">
                                <h5 class="mb-0" style="font-weight: 600; color: #1a1a1a;">
                                    <i class="mdi mdi-walk mr-2" style="color: var(--primary-color);"></i>
                                    Walk-In Sales Configuration
                                </h5>
                            </div>
                            <div class="card-body" style="padding: 2rem;">
                                <div class="mb-4">
                                    <h6 class="text-uppercase text-muted" style="font-size: 11px; font-weight: 700; letter-spacing: 0.5px;">Role Access Control</h6>
                                    <div class="mb-3">
                                        <div class="feature-toggle-row" style="display: flex; justify-content: space-between; align-items: center;">
                                            <div>
                                                <strong>Billers / Cashiers Can Perform Walk-In Sales</strong>
                                                <div class="text-muted small">Enables Walk-In Sales booking tab directly inside Billing Workbench</div>
                                            </div>
                                            <div class="custom-control custom-switch custom-switch-primary">
                                                <input type="checkbox" class="custom-control-input" id="walkin_biller_enabled" name="walkin_biller_enabled" value="1" {{ ($config->walkin_biller_enabled ?? true) ? 'checked' : '' }}>
                                                <label class="custom-control-label" for="walkin_biller_enabled"></label>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="mb-3">
                                        <div class="feature-toggle-row" style="display: flex; justify-content: space-between; align-items: center;">
                                            <div>
                                                <strong>Receptionists Can Perform Walk-In Sales</strong>
                                                <div class="text-muted small">Enables Walk-In Sales booking tab inside Reception Workbench</div>
                                            </div>
                                            <div class="custom-control custom-switch custom-switch-primary">
                                                <input type="checkbox" class="custom-control-input" id="walkin_reception_enabled" name="walkin_reception_enabled" value="1" {{ ($config->walkin_reception_enabled ?? true) ? 'checked' : '' }}>
                                                <label class="custom-control-label" for="walkin_reception_enabled"></label>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <div class="mb-3">
                                    <h6 class="text-uppercase text-muted" style="font-size: 11px; font-weight: 700; letter-spacing: 0.5px;">Granular Departmental Controls</h6>
                                    @php
                                        $walkin_dept_toggles = [
                                            'walkin_lab_enabled' => ['Lab Investigations', 'Allow booking walk-in laboratory tests'],
                                            'walkin_imaging_enabled' => ['Imaging & Radiology', 'Allow booking walk-in X-ray, Ultrasound & scans'],
                                            'walkin_products_enabled' => ['Pharmacy Products', 'Allow OTC / walk-in drug sales'],
                                            'walkin_procedures_enabled' => ['Minor & Major Procedures', 'Allow booking walk-in procedures & dressings'],
                                            'walkin_free_form_enabled' => ['Free-Form & Custom Items', 'Allow booking unlisted / custom items with ad-hoc pricing'],
                                        ];
                                    @endphp
                                    @foreach($walkin_dept_toggles as $key => $info)
                                    <div class="mb-3">
                                        <div class="feature-toggle-row" style="display: flex; justify-content: space-between; align-items: center;">
                                            <div>
                                                <strong>{{ $info[0] }}</strong>
                                                <div class="text-muted small">{{ $info[1] }}</div>
                                            </div>
                                            <div class="custom-control custom-switch custom-switch-primary">
                                                <input type="checkbox" class="custom-control-input" id="{{ $key }}" name="{{ $key }}" value="1" {{ ($config->$key ?? true) ? 'checked' : '' }}>
                                                <label class="custom-control-label" for="{{ $key }}"></label>
                                            </div>
                                        </div>
                                    </div>
                                    @endforeach
                                </div>
                            </div>
                        </div>

                        <!-- Inventory Settings Card -->
                        <div class="card-modern mb-4" style="border-radius: 12px; border: none; box-shadow: 0 1px 3px rgba(0,0,0,0.05);">
                            <div class="card-header bg-white" style="border-bottom: 1px solid #e9ecef;">
                                <h5 class="mb-0" style="font-weight: 600; color: #1a1a1a;">
                                    <i class="mdi mdi-store mr-2" style="color: var(--primary-color);"></i>
                                    Inventory & Pharmacy Settings
                                </h5>
                            </div>
                            <div class="card-body" style="padding: 2rem;">
                                <div class="mb-3">
                                    <div class="feature-toggle-row">
                                        <div>
                                            <label for="allow_piece_sale" class="mb-0" style="font-weight: 600; cursor: pointer;">
                                                <i class="mdi mdi-pill text-primary mr-1"></i>Allow Piece Sale
                                            </label>
                                            <small class="text-muted d-block">Allow selling items by individual pieces instead of full packs</small>
                                        </div>
                                        <label class="toggle-switch">
                                            <input type="checkbox" name="allow_piece_sale" value="1" {{ $config->allow_piece_sale ? 'checked' : '' }}>
                                            <span class="toggle-slider"></span>
                                        </label>
                                    </div>
                                </div>

                                <div class="mb-3">
                                    <div class="feature-toggle-row">
                                        <div>
                                            <label for="allow_halve_sale" class="mb-0" style="font-weight: 600; cursor: pointer;">
                                                <i class="mdi mdi-content-cut text-warning mr-1"></i>Allow Halve Sale
                                            </label>
                                            <small class="text-muted d-block">Allow selling half portions of inventory items</small>
                                        </div>
                                        <label class="toggle-switch">
                                            <input type="checkbox" name="allow_halve_sale" value="1" {{ $config->allow_halve_sale ? 'checked' : '' }}>
                                            <span class="toggle-slider"></span>
                                        </label>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- SMTP / Email Configuration Card -->
                        <div class="card-modern mb-4" style="border-radius: 12px; border: none; box-shadow: 0 1px 3px rgba(0,0,0,0.05);">
                            <div class="card-header bg-white" style="border-bottom: 1px solid #e9ecef;">
                                <h5 class="mb-0" style="font-weight: 600; color: #1a1a1a;">
                                    <i class="mdi mdi-email-send-outline mr-2" style="color: var(--primary-color);"></i>
                                    Email / SMTP Configuration
                                </h5>
                            </div>
                            <div class="card-body" style="padding: 2rem;">
                                <p class="text-muted mb-3" style="font-size: 0.9rem;">
                                    <i class="mdi mdi-information-outline"></i> Configure SMTP credentials for sending appointment notification emails. If SMTP is not configured, the system will fall back to PHP's built-in <code>mail()</code> function.
                                </p>

                                <div class="row">
                                    <div class="col-md-8 mb-3">
                                        <label class="form-label" style="font-weight: 600; color: #495057;">SMTP Host</label>
                                        <input type="text" class="form-control" name="smtp_host"
                                               value="{{ old('smtp_host', $config->smtp_host) }}"
                                               placeholder="e.g. smtp.gmail.com, smtp.office365.com"
                                               style="border-radius: 8px; padding: 0.75rem;">
                                    </div>
                                    <div class="col-md-4 mb-3">
                                        <label class="form-label" style="font-weight: 600; color: #495057;">SMTP Port</label>
                                        <input type="number" class="form-control" name="smtp_port"
                                               value="{{ old('smtp_port', $config->smtp_port) }}"
                                               placeholder="587"
                                               style="border-radius: 8px; padding: 0.75rem;">
                                    </div>
                                </div>

                                <div class="row">
                                    <div class="col-md-6 mb-3">
                                        <label class="form-label" style="font-weight: 600; color: #495057;">SMTP Username</label>
                                        <input type="text" class="form-control" name="smtp_username"
                                               value="{{ old('smtp_username', $config->smtp_username) }}"
                                               placeholder="your-email@hospital.com"
                                               style="border-radius: 8px; padding: 0.75rem;">
                                    </div>
                                    <div class="col-md-6 mb-3">
                                        <label class="form-label" style="font-weight: 600; color: #495057;">SMTP Password</label>
                                        <input type="password" class="form-control" name="smtp_password"
                                               value="{{ old('smtp_password', $config->smtp_password) }}"
                                               placeholder="••••••••"
                                               style="border-radius: 8px; padding: 0.75rem;">
                                    </div>
                                </div>

                                <div class="row">
                                    <div class="col-md-4 mb-3">
                                        <label class="form-label" style="font-weight: 600; color: #495057;">Encryption</label>
                                        <select class="form-control" name="smtp_encryption" style="border-radius: 8px; padding: 0.75rem;">
                                            <option value="">None</option>
                                            <option value="tls" {{ old('smtp_encryption', $config->smtp_encryption) === 'tls' ? 'selected' : '' }}>TLS</option>
                                            <option value="ssl" {{ old('smtp_encryption', $config->smtp_encryption) === 'ssl' ? 'selected' : '' }}>SSL</option>
                                        </select>
                                    </div>
                                    <div class="col-md-4 mb-3">
                                        <label class="form-label" style="font-weight: 600; color: #495057;">From Address</label>
                                        <input type="email" class="form-control" name="smtp_from_address"
                                               value="{{ old('smtp_from_address', $config->smtp_from_address) }}"
                                               placeholder="noreply@hospital.com"
                                               style="border-radius: 8px; padding: 0.75rem;">
                                    </div>
                                    <div class="col-md-4 mb-3">
                                        <label class="form-label" style="font-weight: 600; color: #495057;">From Name</label>
                                        <input type="text" class="form-control" name="smtp_from_name"
                                               value="{{ old('smtp_from_name', $config->smtp_from_name) }}"
                                               placeholder="{{ $config->site_name ?? 'Hospital' }}"
                                               style="border-radius: 8px; padding: 0.75rem;">
                                    </div>
                                </div>

                                <hr class="my-3">
                                <h6 class="text-muted mb-3" style="font-weight: 600;">
                                    <i class="mdi mdi-calendar-clock mr-1"></i> Appointment Email Notifications
                                </h6>

                                <div class="mb-3">
                                    <div class="feature-toggle-row">
                                        <div>
                                            <label class="mb-0" style="font-weight: 600; cursor: pointer;">
                                                <i class="mdi mdi-doctor text-primary mr-1"></i>Send Appointment Emails to Doctors
                                            </label>
                                            <small class="text-muted d-block">Notify doctors via email when appointments are booked, rescheduled, or cancelled for their clinic</small>
                                        </div>
                                        <label class="toggle-switch">
                                            <input type="checkbox" name="send_appointment_email_to_doctors" value="1" {{ $config->send_appointment_email_to_doctors ? 'checked' : '' }}>
                                            <span class="toggle-slider"></span>
                                        </label>
                                    </div>
                                </div>

                                <div class="mb-3">
                                    <div class="feature-toggle-row">
                                        <div>
                                            <label class="mb-0" style="font-weight: 600; cursor: pointer;">
                                                <i class="mdi mdi-account-outline text-success mr-1"></i>Send Appointment Emails to Patients
                                            </label>
                                            <small class="text-muted d-block">Notify patients via email when their appointments are booked, rescheduled, or cancelled</small>
                                        </div>
                                        <label class="toggle-switch">
                                            <input type="checkbox" name="send_appointment_email_to_patients" value="1" {{ $config->send_appointment_email_to_patients ? 'checked' : '' }}>
                                            <span class="toggle-slider"></span>
                                        </label>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Feature Flags Card -->
                        <div class="card-modern mb-4" style="border-radius: 12px; border: none; box-shadow: 0 1px 3px rgba(0,0,0,0.05);">
                            <div class="card-header bg-white" style="border-bottom: 1px solid #e9ecef;">
                                <h5 class="mb-0" style="font-weight: 600; color: #1a1a1a;">
                                    <i class="mdi mdi-flag-variant mr-2" style="color: var(--primary-color);"></i>
                                    Feature Flags
                                </h5>
                            </div>
                            <div class="card-body" style="padding: 2rem;">
                                <div class="mb-3">
                                    <div class="feature-toggle-row">
                                        <div>
                                            <label for="goonline" class="mb-0" style="font-weight: 600; cursor: pointer;">
                                                Go Online
                                            </label>
                                            <small class="text-muted d-block">Enable DHIS2 & SuperAdmin sync</small>
                                        </div>
                                        <label class="toggle-switch">
                                            <input type="checkbox" name="goonline" value="1" {{ $config->goonline ? 'checked' : '' }}>
                                            <span class="toggle-slider"></span>
                                        </label>
                                    </div>
                                </div>

                                <div class="mb-3">
                                    <div class="feature-toggle-row">
                                        <div>
                                            <label for="enable_treatment_plans_in_consult" class="mb-0" style="font-weight: 600; cursor: pointer;">
                                                Enable Treatment Plans
                                            </label>
                                            <small class="text-muted d-block">Show Treatment Plans tab in consultations</small>
                                        </div>
                                        <label class="toggle-switch">
                                            <input type="checkbox" name="enable_treatment_plans_in_consult" value="1" {{ $config->enable_treatment_plans_in_consult ? 'checked' : '' }}>
                                            <span class="toggle-slider"></span>
                                        </label>
                                    </div>
                                </div>

                                <div class="mb-3">
                                    <div class="feature-toggle-row">
                                        <div>
                                            <label for="require_treatment_plan_in_consult" class="mb-0" style="font-weight: 600; cursor: pointer;">
                                                Require Treatment Plan
                                            </label>
                                            <small class="text-muted d-block">Block consultation until a plan is active</small>
                                        </div>
                                        <label class="toggle-switch">
                                            <input type="checkbox" name="require_treatment_plan_in_consult" value="1" {{ $config->require_treatment_plan_in_consult ? 'checked' : '' }}>
                                            <span class="toggle-slider"></span>
                                        </label>
                                    </div>
                                </div>
                                <div class="mb-3">
                                    <div class="feature-toggle-row">
                                        <div>
                                            <label for="requirediagnosis" class="mb-0" style="font-weight: 600; cursor: pointer;">
                                                Require Diagnosis
                                            </label>
                                            <small class="text-muted d-block">Require diagnosis during consultation</small>
                                        </div>
                                        <label class="toggle-switch">
                                            <input type="checkbox" name="requirediagnosis" value="1" {{ $config->requirediagnosis ? 'checked' : '' }}>
                                            <span class="toggle-slider"></span>
                                        </label>
                                    </div>
                                </div>

                                <div class="mb-3">
                                    <div class="feature-toggle-row">
                                        <div>
                                            <label for="enable_twakto" class="mb-0" style="font-weight: 600; cursor: pointer;">
                                                Enable Tawk.to
                                            </label>
                                            <small class="text-muted d-block">Enable Tawk.to chat support widget</small>
                                        </div>
                                        <label class="toggle-switch">
                                            <input type="checkbox" name="enable_twakto" value="1" {{ $config->enable_twakto ? 'checked' : '' }}>
                                            <span class="toggle-slider"></span>
                                        </label>
                                    </div>
                                </div>

                                <hr class="my-3">
                                <h6 class="text-muted mb-3" style="font-weight: 600;"><i class="mdi mdi-hospital-building mr-1"></i> Clinical Workflows</h6>

                                <div class="mb-3">
                                    <div class="feature-toggle-row">
                                        <div>
                                            <label for="doctor_full_admission" class="mb-0" style="font-weight: 600; cursor: pointer;">
                                                Doctor Does Full Admission
                                            </label>
                                            <small class="text-muted d-block">When enabled, doctors can complete the admission checklist and assign beds directly from the admit modal without handing over to nurses.</small>
                                        </div>
                                        <label class="toggle-switch">
                                            <input type="checkbox" id="doctor_full_admission" name="doctor_full_admission" value="1" {{ ($config->doctor_full_admission ?? 0) ? 'checked' : '' }}>
                                            <span class="toggle-slider"></span>
                                        </label>
                                    </div>
                                </div>

                                <div class="mb-3">
                                    <div class="feature-toggle-row">
                                        <div>
                                            <label for="doctor_full_discharge" class="mb-0" style="font-weight: 600; cursor: pointer;">
                                                Doctor Does Full Discharge
                                            </label>
                                            <small class="text-muted d-block">When enabled, doctors can complete the discharge checklist and release beds directly from the discharge modal without handing over to nurses.</small>
                                        </div>
                                        <label class="toggle-switch">
                                            <input type="checkbox" id="doctor_full_discharge" name="doctor_full_discharge" value="1" {{ ($config->doctor_full_discharge ?? 0) ? 'checked' : '' }}>
                                            <span class="toggle-slider"></span>
                                        </label>
                                    </div>
                                </div>

                                <div class="mb-3">
                                    <div class="feature-toggle-row">
                                        <div>
                                            <label for="allow_doctor_set_procedure_price" class="mb-0" style="font-weight: 600; cursor: pointer;">
                                                Allow Doctors/Surgeons to Set Procedure Price &amp; Defer Billing
                                            </label>
                                            <small class="text-muted d-block">When enabled, procedure base fee billing is optional at booking. Doctors/surgeons can set custom procedure fees and coverage modes during booking or later from the Procedure Workbench with HMO/Catalog tariff guide benchmarks.</small>
                                        </div>
                                        <label class="toggle-switch">
                                            <input type="checkbox" id="allow_doctor_set_procedure_price" name="allow_doctor_set_procedure_price" value="1" {{ ($config->allow_doctor_set_procedure_price ?? 0) ? 'checked' : '' }}>
                                            <span class="toggle-slider"></span>
                                        </label>
                                    </div>
                                </div>

                                <hr class="my-3">
                                <h6 class="text-muted mb-3" style="font-weight: 600;"><i class="mdi mdi-cash-register mr-1"></i> Order Billing</h6>

                                <div class="mb-3">
                                    <div class="feature-toggle-row">
                                        <div>
                                            <label for="lab_requires_billing" class="mb-0" style="font-weight: 600; cursor: pointer;">Lab Requests Require Billing</label>
                                            <small class="text-muted d-block">When on, new lab requests wait in the Lab Billing queue. When off, each request is billed the moment it is ordered and goes straight to Sample Collection. Payment and HMO validation must still clear before the sample is taken.</small>
                                        </div>
                                        <label class="toggle-switch">
                                            <input type="checkbox" id="lab_requires_billing" name="lab_requires_billing" value="1" {{ ($config->lab_requires_billing ?? 1) ? 'checked' : '' }}>
                                            <span class="toggle-slider"></span>
                                        </label>
                                    </div>
                                </div>

                                <div class="mb-3">
                                    <div class="feature-toggle-row">
                                        <div>
                                            <label for="imaging_requires_billing" class="mb-0" style="font-weight: 600; cursor: pointer;">Imaging Requests Require Billing</label>
                                            <small class="text-muted d-block">When on, new imaging requests wait in the Imaging Billing queue. When off, each request is billed the moment it is ordered and goes straight to Results. Payment and HMO validation must still clear before the scan.</small>
                                        </div>
                                        <label class="toggle-switch">
                                            <input type="checkbox" id="imaging_requires_billing" name="imaging_requires_billing" value="1" {{ ($config->imaging_requires_billing ?? 1) ? 'checked' : '' }}>
                                            <span class="toggle-slider"></span>
                                        </label>
                                    </div>
                                </div>

                                <div class="mb-3">
                                    <div class="feature-toggle-row">
                                        <div>
                                            <label for="pharmacy_requires_billing" class="mb-0" style="font-weight: 600; cursor: pointer;">Prescriptions Require Billing</label>
                                            <small class="text-muted d-block">When on, the pharmacist sets the quantity and bills each prescription. When off, the prescriber sets the quantity in packs, the prescription is billed when ordered and goes straight to Dispense. Payment and HMO validation must still clear before dispensing.</small>
                                        </div>
                                        <label class="toggle-switch">
                                            <input type="checkbox" id="pharmacy_requires_billing" name="pharmacy_requires_billing" value="1" {{ ($config->pharmacy_requires_billing ?? 1) ? 'checked' : '' }}>
                                            <span class="toggle-slider"></span>
                                        </label>
                                    </div>
                                </div>

                                <div class="mb-3">
                                    <div class="feature-toggle-row">
                                        <div>
                                            <label for="credit_bills_require_audit" class="mb-0" style="font-weight: 600; cursor: pointer;">Audit Staff &amp; Organisation Bills Before They Become Receivables</label>
                                            <small class="text-muted d-block">When on, a bill charged to a staff member or an organisation waits in Ops Audit until it is marked audited; only then can payroll deduct it from the staff member's salary. When off, it is a receivable the moment it is billed.</small>
                                        </div>
                                        <label class="toggle-switch">
                                            <input type="checkbox" id="credit_bills_require_audit" name="credit_bills_require_audit" value="1" {{ ($config->credit_bills_require_audit ?? 1) ? 'checked' : '' }}>
                                            <span class="toggle-slider"></span>
                                        </label>
                                    </div>
                                </div>

                                <hr class="my-3">
                                <h6 class="text-muted mb-3" style="font-weight: 600;"><i class="mdi mdi-pill mr-1"></i> Prescription / Dosage Settings</h6>

                                <div class="mb-3">
                                    <div class="feature-toggle-row">
                                        <div>
                                            <label for="enable_structured_dose" class="mb-0" style="font-weight: 600; cursor: pointer;">
                                                Enable Structured Dose Entry
                                            </label>
                                            <small class="text-muted d-block">When enabled, doctors can enter dosage in dedicated Amount / Unit / Route / Frequency / Duration / Qty fields. When disabled, only free-text (Simple Note) is available.</small>
                                        </div>
                                        <label class="toggle-switch">
                                            <input type="checkbox" id="enable_structured_dose" name="enable_structured_dose" value="1" {{ ($config->enable_structured_dose ?? 1) ? 'checked' : '' }}>
                                            <span class="toggle-slider"></span>
                                        </label>
                                    </div>
                                </div>

                                <div class="mb-3" id="default_dose_mode_row">
                                    <div class="feature-toggle-row">
                                        <div>
                                            <label class="mb-0" style="font-weight: 600; cursor: default;">
                                                Default Dose Entry Mode
                                            </label>
                                            <small class="text-muted d-block">Which mode is pre-selected when a doctor opens a prescription. Doctors can still switch manually during the consultation.</small>
                                        </div>
                                        <div class="btn-group btn-group-sm" role="group" aria-label="Default dose mode">
                                            <input type="radio" class="btn-check" name="default_dose_mode" id="dose_mode_simple" value="simple" autocomplete="off"
                                                {{ (($config->default_dose_mode ?? 'structured') === 'simple') ? 'checked' : '' }}>
                                            <label class="btn btn-outline-secondary" for="dose_mode_simple">
                                                <i class="fa fa-pen mr-1"></i> Simple Note
                                            </label>

                                            <input type="radio" class="btn-check" name="default_dose_mode" id="dose_mode_structured" value="structured" autocomplete="off"
                                                {{ (($config->default_dose_mode ?? 'structured') === 'structured') ? 'checked' : '' }}>
                                            <label class="btn btn-outline-primary" for="dose_mode_structured">
                                                <i class="fa fa-th-list mr-1"></i> Structured
                                            </label>
                                        </div>
                                    </div>
                                </div>

                                <hr class="my-3">
                                <h6 class="text-muted mb-3" style="font-weight: 600;"><i class="mdi mdi-clipboard-check-outline mr-1"></i> Result Approval Workflow</h6>


                                <div class="mb-3">
                                    <div class="feature-toggle-row">
                                        <div>
                                            <label for="lab_results_require_approval" class="mb-0" style="font-weight: 600; cursor: pointer;">
                                                <i class="mdi mdi-flask-outline text-info mr-1"></i>Lab Results Require Approval
                                            </label>
                                            <small class="text-muted d-block">Lab results must be approved by a Unit/Dept Head before becoming visible to doctors</small>
                                        </div>
                                        <label class="toggle-switch">
                                            <input type="checkbox" name="lab_results_require_approval" value="1" {{ $config->lab_results_require_approval ? 'checked' : '' }}>
                                            <span class="toggle-slider"></span>
                                        </label>
                                    </div>
                                </div>

                                <div class="mb-3">
                                    <div class="feature-toggle-row">
                                        <div>
                                            <label for="imaging_results_require_approval" class="mb-0" style="font-weight: 600; cursor: pointer;">
                                                <i class="mdi mdi-radiology-box-outline text-warning mr-1"></i>Imaging Results Require Approval
                                            </label>
                                            <small class="text-muted d-block">Imaging results must be approved by a Unit/Dept Head before becoming visible to doctors</small>
                                        </div>
                                        <label class="toggle-switch">
                                            <input type="checkbox" name="imaging_results_require_approval" value="1" {{ $config->imaging_results_require_approval ? 'checked' : '' }}>
                                            <span class="toggle-slider"></span>
                                        </label>
                                    </div>
                                </div>

                                <div class="mb-3">
                                    <div class="feature-toggle-row">
                                        <div>
                                            <label for="enable_nhmis_results_tracking" class="mb-0" style="font-weight: 600; cursor: pointer;">
                                                <i class="mdi mdi-database-check-outline text-success mr-1"></i>NHMIS Results Outcome Tracking
                                            </label>
                                            <small class="text-muted d-block">When enabled, lab/imaging result entry requires selecting an NHMIS clinical outcome for mapped services. Disable to bypass NHMIS outcome capture globally.</small>
                                        </div>
                                        <label class="toggle-switch">
                                            <input type="checkbox" name="enable_nhmis_results_tracking" id="enable_nhmis_results_tracking" value="1" {{ ($config->enable_nhmis_results_tracking ?? true) ? 'checked' : '' }}>
                                            <span class="toggle-slider"></span>
                                        </label>
                                    </div>
                                </div>

                                <hr class="my-3">
                                <h6 class="text-muted mb-3" style="font-weight: 600;"><i class="mdi mdi-clipboard-edit-outline mr-1"></i> Result Entry Permissions</h6>

                                <div class="mb-3">
                                    <div class="feature-toggle-row">
                                        <div>
                                            <label for="doctor_can_enter_lab_result" class="mb-0" style="font-weight: 600; cursor: pointer;">
                                                <i class="mdi mdi-doctor text-primary mr-1"></i>Doctor Can Enter Lab Results
                                            </label>
                                            <small class="text-muted d-block">Allow doctors to enter lab results for investigations they requested</small>
                                        </div>
                                        <label class="toggle-switch">
                                            <input type="checkbox" name="doctor_can_enter_lab_result" value="1" {{ $config->doctor_can_enter_lab_result ? 'checked' : '' }}>
                                            <span class="toggle-slider"></span>
                                        </label>
                                    </div>
                                </div>

                                <div class="mb-3">
                                    <div class="feature-toggle-row">
                                        <div>
                                            <label for="nurse_can_enter_lab_result" class="mb-0" style="font-weight: 600; cursor: pointer;">
                                                <i class="mdi mdi-nurse text-success mr-1"></i>Nurse Can Enter Lab Results
                                            </label>
                                            <small class="text-muted d-block">Allow nurses to enter lab results for investigations they requested</small>
                                        </div>
                                        <label class="toggle-switch">
                                            <input type="checkbox" name="nurse_can_enter_lab_result" value="1" {{ $config->nurse_can_enter_lab_result ? 'checked' : '' }}>
                                            <span class="toggle-slider"></span>
                                        </label>
                                    </div>
                                </div>

                                <div class="mb-3">
                                    <div class="feature-toggle-row">
                                        <div>
                                            <label for="doctor_can_enter_imaging_result" class="mb-0" style="font-weight: 600; cursor: pointer;">
                                                <i class="mdi mdi-doctor text-primary mr-1"></i>Doctor Can Enter Imaging Results
                                            </label>
                                            <small class="text-muted d-block">Allow doctors to enter imaging results for requests they made</small>
                                        </div>
                                        <label class="toggle-switch">
                                            <input type="checkbox" name="doctor_can_enter_imaging_result" value="1" {{ $config->doctor_can_enter_imaging_result ? 'checked' : '' }}>
                                            <span class="toggle-slider"></span>
                                        </label>
                                    </div>
                                </div>

                                <div class="mb-3">
                                    <div class="feature-toggle-row">
                                        <div>
                                            <label for="nurse_can_enter_imaging_result" class="mb-0" style="font-weight: 600; cursor: pointer;">
                                                <i class="mdi mdi-nurse text-success mr-1"></i>Nurse Can Enter Imaging Results
                                            </label>
                                            <small class="text-muted d-block">Allow nurses to enter imaging results for requests they made</small>
                                        </div>
                                        <label class="toggle-switch">
                                            <input type="checkbox" name="nurse_can_enter_imaging_result" value="1" {{ $config->nurse_can_enter_imaging_result ? 'checked' : '' }}>
                                            <span class="toggle-slider"></span>
                                        </label>
                                    </div>
                                </div>

                                <hr class="my-3">
                                <h6 class="text-muted mb-3" style="font-weight: 600;">
                                    <i class="mdi mdi-shield-check-outline mr-1"></i> Self-Approval Permissions
                                    <small class="text-muted d-block fw-normal" style="font-size: .8rem; font-weight: 400 !important;">
                                        Only applies when Results Require Approval is enabled. Allows the requesting clinician to bypass the approval queue for their own results.
                                    </small>
                                </h6>

                                <div class="mb-3">
                                    <div class="feature-toggle-row">
                                        <div>
                                            <label for="doctor_self_approve_lab_result" class="mb-0" style="font-weight: 600; cursor: pointer;">
                                                <i class="mdi mdi-doctor text-primary mr-1"></i>Doctor Can Self-Approve Lab Results
                                            </label>
                                            <small class="text-muted d-block">Doctor can approve their own lab results without going to the approval queue</small>
                                        </div>
                                        <label class="toggle-switch">
                                            <input type="checkbox" name="doctor_self_approve_lab_result" value="1" {{ $config->doctor_self_approve_lab_result ? 'checked' : '' }}>
                                            <span class="toggle-slider"></span>
                                        </label>
                                    </div>
                                </div>

                                <div class="mb-3">
                                    <div class="feature-toggle-row">
                                        <div>
                                            <label for="nurse_self_approve_lab_result" class="mb-0" style="font-weight: 600; cursor: pointer;">
                                                <i class="mdi mdi-nurse text-success mr-1"></i>Nurse Can Self-Approve Lab Results
                                            </label>
                                            <small class="text-muted d-block">Nurse can approve their own lab results without going to the approval queue</small>
                                        </div>
                                        <label class="toggle-switch">
                                            <input type="checkbox" name="nurse_self_approve_lab_result" value="1" {{ $config->nurse_self_approve_lab_result ? 'checked' : '' }}>
                                            <span class="toggle-slider"></span>
                                        </label>
                                    </div>
                                </div>

                                <div class="mb-3">
                                    <div class="feature-toggle-row">
                                        <div>
                                            <label for="doctor_self_approve_imaging_result" class="mb-0" style="font-weight: 600; cursor: pointer;">
                                                <i class="mdi mdi-doctor text-primary mr-1"></i>Doctor Can Self-Approve Imaging Results
                                            </label>
                                            <small class="text-muted d-block">Doctor can approve their own imaging results without going to the approval queue</small>
                                        </div>
                                        <label class="toggle-switch">
                                            <input type="checkbox" name="doctor_self_approve_imaging_result" value="1" {{ $config->doctor_self_approve_imaging_result ? 'checked' : '' }}>
                                            <span class="toggle-slider"></span>
                                        </label>
                                    </div>
                                </div>

                                <div class="mb-3">
                                    <div class="feature-toggle-row">
                                        <div>
                                            <label for="nurse_self_approve_imaging_result" class="mb-0" style="font-weight: 600; cursor: pointer;">
                                                <i class="mdi mdi-nurse text-success mr-1"></i>Nurse Can Self-Approve Imaging Results
                                            </label>
                                            <small class="text-muted d-block">Nurse can approve their own imaging results without going to the approval queue</small>
                                        </div>
                                        <label class="toggle-switch">
                                            <input type="checkbox" name="nurse_self_approve_imaging_result" value="1" {{ $config->nurse_self_approve_imaging_result ? 'checked' : '' }}>
                                            <span class="toggle-slider"></span>
                                        </label>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Backup Settings Card -->
                        <div class="card-modern mb-4" style="border-radius: 12px; border: none; box-shadow: 0 1px 3px rgba(0,0,0,0.05);">
                            <div class="card-header bg-white" style="border-bottom: 1px solid #e9ecef;">
                                <h5 class="mb-0" style="font-weight: 600; color: #1a1a1a;">
                                    <i class="mdi mdi-database-lock mr-2" style="color: var(--primary-color);"></i>
                                    Backup Settings
                                </h5>
                            </div>
                            <div class="card-body" style="padding: 2rem;">
                                <div class="mb-3">
                                    <div class="feature-toggle-row">
                                        <div>
                                            <label for="backup_compression" class="mb-0" style="font-weight: 600; cursor: pointer;">
                                                <i class="mdi mdi-zip-box-outline text-info mr-1"></i>Enable Backup Compression
                                            </label>
                                            <small class="text-muted d-block">Compress database backups (.sql.gz) to save disk space. Requires gzip on server.</small>
                                        </div>
                                        <label class="toggle-switch">
                                             <input type="checkbox" name="backup_compression" value="1" {{ $config->backup_compression ? 'checked' : '' }}>
                                             <span class="toggle-slider"></span>
                                         </label>
                                     </div>
                                 </div>
                             </div>
                         </div>

                        <!-- Save Button -->
                        <button type="submit" class="btn btn-block" style="background: var(--primary-color); color: white; border: none; border-radius: 8px; padding: 0.875rem; font-weight: 600; transition: all 0.2s;">
                            <i class="mdi mdi-content-save mr-2"></i>Save Configuration
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>
</div>
</div>

<!-- Modal: Register Partner EMR SDK Client -->
<div class="modal fade" id="registerSdkClientModal" tabindex="-1" role="dialog" aria-labelledby="registerSdkClientModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg" role="document">
        <div class="modal-content" style="border-radius: 12px; border: none; box-shadow: 0 10px 25px rgba(0,0,0,0.15);">
            <div class="modal-header bg-white" style="border-bottom: 1px solid #e9ecef; border-radius: 12px 12px 0 0;">
                <h5 class="modal-title font-weight-bold text-dark" id="registerSdkClientModalLabel">
                    <i class="mdi mdi-key-plus text-primary mr-1"></i> Register Partner EMR API Client
                </h5>
                <button type="button" class="close btn-close" data-dismiss="modal" data-bs-dismiss="modal" aria-label="Close" style="background: transparent; border: 0; font-size: 1.5rem; line-height: 1; cursor: pointer; color: #6c757d; padding: 0.25rem 0.5rem;"><span aria-hidden="true">&times;</span></button>
            </div>
            <form action="{{ route('hospital-config.sdk-clients.store') }}" method="POST">
                @csrf
                <div class="modal-body p-4">
                    <p class="text-muted small mb-4">
                        Provision credentials for external EMR instances, telemetry microservices, or partner web applications that need to mint single-encounter session tokens or consume clinical notes.
                    </p>

                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label font-weight-bold">Client Name <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" name="name" required placeholder="e.g. eHealth Africa Clinic EMR" style="border-radius: 8px;">
                            <small class="text-muted">Human-readable name for this partner application.</small>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label font-weight-bold">Organization</label>
                            <input type="text" class="form-control" name="organization" placeholder="e.g. eHealth Africa Global" style="border-radius: 8px;">
                            <small class="text-muted">Partner institution or hospital network.</small>
                        </div>
                    </div>

                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label font-weight-bold">Custom Client ID <span class="text-muted font-weight-normal">(Optional)</span></label>
                            <input type="text" class="form-control font-monospace" name="client_id" placeholder="e.g. partner-emr-clinic-1" style="border-radius: 8px;">
                            <small class="text-muted">Leave blank to auto-generate a slug identifier.</small>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label font-weight-bold">Initial Secret <span class="text-muted font-weight-normal">(Optional)</span></label>
                            <input type="text" class="form-control font-monospace" name="client_secret" placeholder="Leave blank for secure 40-char string" style="border-radius: 8px;">
                            <small class="text-muted">Leave blank to auto-generate a cryptographic secret.</small>
                        </div>
                    </div>

                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label font-weight-bold">Rate Limit (Requests / Min)</label>
                            <input type="number" class="form-control" name="rate_limit_rpm" value="120" min="10" max="3600" style="border-radius: 8px;">
                            <small class="text-muted">Default: 120 RPM. Protects LLM inference against floods.</small>
                        </div>
                    </div>

                    <div class="mb-3 pt-2 border-top">
                        <label class="form-label font-weight-bold mb-2">Authorized Scopes</label>
                        <div class="row">
                            <div class="col-md-6">
                                <div class="custom-control custom-checkbox mb-2">
                                    <input type="checkbox" class="custom-control-input" id="scope_all" name="allowed_scopes[]" value="*" checked>
                                    <label class="custom-control-label font-weight-bold" for="scope_all">Full Access (*)</label>
                                    <small class="text-muted d-block pl-4">Grants all Scribe and Interop privileges</small>
                                </div>
                                <div class="custom-control custom-checkbox mb-2">
                                    <input type="checkbox" class="custom-control-input" id="scope_session" name="allowed_scopes[]" value="scribe:session">
                                    <label class="custom-control-label" for="scope_session">scribe:session</label>
                                    <small class="text-muted d-block pl-4">Mint scoped single-encounter tokens</small>
                                </div>
                                <div class="custom-control custom-checkbox mb-2">
                                    <input type="checkbox" class="custom-control-input" id="scope_process" name="allowed_scopes[]" value="scribe:process">
                                    <label class="custom-control-label" for="scope_process">scribe:process</label>
                                    <small class="text-muted d-block pl-4">Transcribe audio & run Gemini note structuring</small>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="custom-control custom-checkbox mb-2">
                                    <input type="checkbox" class="custom-control-input" id="scope_sign" name="allowed_scopes[]" value="scribe:sign">
                                    <label class="custom-control-label" for="scope_sign">scribe:sign</label>
                                    <small class="text-muted d-block pl-4">Sign notes & dispatch clinical orders</small>
                                </div>
                                <div class="custom-control custom-checkbox mb-2">
                                    <input type="checkbox" class="custom-control-input" id="scope_orders" name="allowed_scopes[]" value="orders:dispatch">
                                    <label class="custom-control-label" for="scope_orders">orders:dispatch</label>
                                    <small class="text-muted d-block pl-4">Dispatch lab & pharmacy order lines</small>
                                </div>
                                <div class="custom-control custom-checkbox mb-2">
                                    <input type="checkbox" class="custom-control-input" id="scope_compositions" name="allowed_scopes[]" value="interop:compositions">
                                    <label class="custom-control-label" for="scope_compositions">interop:compositions</label>
                                    <small class="text-muted d-block pl-4">Query openEHR & FHIR standard compositions</small>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer bg-light" style="border-top: 1px solid #e9ecef; border-radius: 0 0 12px 12px;">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal" data-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary font-weight-bold">
                        <i class="mdi mdi-check mr-1"></i> Register Client
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Modal: View .env Configuration Snippet -->
<div class="modal fade" id="envSnippetModal" tabindex="-1" role="dialog" aria-labelledby="envSnippetModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg" role="document">
        <div class="modal-content" style="border-radius: 12px; border: none; box-shadow: 0 10px 25px rgba(0,0,0,0.15);">
            <div class="modal-header bg-white" style="border-bottom: 1px solid #e9ecef; border-radius: 12px 12px 0 0;">
                <h5 class="modal-title font-weight-bold text-dark" id="envSnippetModalLabel">
                    <i class="mdi mdi-file-code-outline text-info mr-1"></i> Partner EMR Environment Configuration
                </h5>
                <button type="button" class="close btn-close" data-dismiss="modal" data-bs-dismiss="modal" aria-label="Close" style="background: transparent; border: 0; font-size: 1.5rem; line-height: 1; cursor: pointer; color: #6c757d; padding: 0.25rem 0.5rem;"><span aria-hidden="true">&times;</span></button>
            </div>
            <div class="modal-body p-4">
                <p class="text-muted small mb-3">
                    Paste these environment variables directly into your Node.js Express (<code>sdks/js-scribe-sdk</code>) or Python FastAPI (<code>sdks/python-scribe-sdk</code>) backend <code>.env</code> file:
                </p>

                <div class="position-relative">
                    <pre class="bg-dark text-light p-3 rounded font-monospace" id="envSnippetContent" style="font-size: 0.88rem; line-height: 1.6; user-select: all;"></pre>
                </div>
                <small class="text-muted d-block mt-2">
                    <i class="mdi mdi-information-outline text-info mr-1"></i>
                    Note: For security, if you don't know the client secret, use the <strong>Rotate Secret</strong> button on the client table to mint a fresh secret key.
                </small>
            </div>
            <div class="modal-footer bg-light" style="border-top: 1px solid #e9ecef; border-radius: 0 0 12px 12px;">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal" data-dismiss="modal">Close</button>
                <button type="button" class="btn btn-primary font-weight-bold" onclick="copySnippetToClipboard()">
                    <i class="mdi mdi-content-copy mr-1"></i> Copy .env Snippet
                </button>
            </div>
        </div>
    </div>
</div>

<!-- Hidden Action Forms for SDK Operations -->
<form id="rotateSdkClientForm" method="POST" style="display:none;">
    @csrf
</form>
<form id="toggleSdkClientForm" method="POST" style="display:none;">
    @csrf
</form>
<form id="deleteSdkClientForm" method="POST" style="display:none;">
    @csrf
    @method('DELETE')
</form>
<form id="revokeSdkTokenForm" method="POST" style="display:none;">
    @csrf
</form>

<style>
    /* Custom Toggle Switch Styles */
    .toggle-switch {
        position: relative;
        display: inline-block;
        width: 52px;
        height: 28px;
        margin: 0;
        cursor: pointer;
    }

    .toggle-switch input {
        opacity: 0;
        width: 0;
        height: 0;
    }

    .toggle-slider {
        position: absolute;
        cursor: pointer;
        top: 0;
        left: 0;
        right: 0;
        bottom: 0;
        background-color: #ccc;
        transition: 0.3s;
        border-radius: 28px;
    }

    .toggle-slider:before {
        position: absolute;
        content: "";
        height: 22px;
        width: 22px;
        left: 3px;
        bottom: 3px;
        background-color: white;
        transition: 0.3s;
        border-radius: 50%;
        box-shadow: 0 2px 4px rgba(0,0,0,0.2);
    }

    .toggle-switch input:checked + .toggle-slider {
        background-color: var(--primary-color);
    }

    .toggle-switch input:checked + .toggle-slider:before {
        transform: translateX(24px);
    }

    .toggle-switch input:focus + .toggle-slider {
        box-shadow: 0 0 0 3px rgba(var(--primary-color), 0.2);
    }

    .feature-toggle-row {
        padding: 0.75rem 0;
        border-bottom: 1px solid #f0f0f0;
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 1rem;
    }

    /* Text side: can shrink and wrap freely */
    .feature-toggle-row > div:first-child {
        flex: 1 1 0;
        min-width: 0;
    }

    /* Control side (toggle-switch or btn-group): never shrinks, never wraps */
    .feature-toggle-row > .toggle-switch,
    .feature-toggle-row > .btn-group {
        flex: 0 0 auto;
        align-self: flex-start;
        margin-top: 2px;
    }

    .feature-toggle-row:last-child {
        border-bottom: none;
    }

    .custom-control-input:checked ~ .custom-control-label::before {
        background-color: var(--primary-color);
        border-color: var(--primary-color);
    }

    .btn:hover {
        transform: translateY(-2px);
        box-shadow: 0 4px 12px rgba(0,0,0,0.15);
    }

    /* Custom Config Tabs */
    #configTabs .nav-link {
        color: #495057;
        background-color: #f8f9fa;
        border: 1px solid transparent;
    }
    #configTabs .nav-link.active {
        color: #fff !important;
        background-color: var(--primary-color) !important;
        box-shadow: 0 4px 6px rgba(0,0,0,0.08);
    }
    #configTabs .nav-link:hover:not(.active) {
        background-color: #e9ecef;
        color: #1a1a1a;
    }
</style>
@endsection

@push('scripts')
<script src="{{ asset('plugins/ckeditor/ckeditor5/ckeditor.js') }}"></script>
<script>
    $(document).ready(function() {
        if (typeof ClassicEditor !== 'undefined') {
            ClassicEditor.create(document.querySelector('#consent_template_editor'), {
                toolbar: {
                    items: [
                        'undo', 'redo',
                        '|', 'heading',
                        '|', 'bold', 'italic',
                        '|', 'link', 'insertTable',
                        '|', 'bulletedList', 'numberedList', 'outdent', 'indent',
                        '|', 'blockQuote'
                    ]
                }
            }).catch(function(err) {
                console.error('Consent template editor init failed:', err);
            });
        }
    });

    // Dose settings: hide the default mode selector when structured dose is disabled
    function syncDoseModeRow() {
        var enabled = $('#enable_structured_dose').is(':checked');
        $('#default_dose_mode_row').toggle(enabled);
        if (!enabled) {
            // Force simple when structured is disabled
            $('#dose_mode_simple').prop('checked', true);
        }
    }
    $('#enable_structured_dose').on('change', syncDoseModeRow);
    syncDoseModeRow(); // run on load
</script>
<script src="{{ asset('js/wecare-config.js') }}"></script>
<script>
    window.WECARE_PROBE_URL = "{{ route('hospital-config.test-wecare') }}";
</script>
<script src="{{ asset('js/hospital-config-sdk.js') }}"></script>
<script>
    initSdkConfigTab({{ session('new_client_secret') ? 'true' : 'false' }});
</script>
<style>
    #consent-template .ck-editor__editable_inline {
        min-height: 450px !important;
        font-family: 'Georgia', serif;
        font-size: 1.05rem;
        line-height: 1.7;
        padding: 1.5rem !important;
        border-radius: 0 0 8px 8px !important;
    }
</style>
@endpush
