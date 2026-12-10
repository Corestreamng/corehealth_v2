<div class="hc-cat-panel" id="cat-clinical" data-category="clinical">
    <form class="hc-cat-form" action="{{ route('hospital-config.update-category', 'clinical') }}" method="POST">
        @csrf
        @method('PUT')

        <div class="hc-cat-banner">
            <div>
                <h4><i class="mdi mdi-stethoscope mr-2"></i>Clinical &amp; Admissions</h4>
                <small class="text-muted">Consultation rules, admission &amp; discharge permissions, time windows, emergency intake, and consent template</small>
            </div>
            <span class="hc-dirty-pill"><i class="mdi mdi-circle-medium"></i> Unsaved changes</span>
        </div>

        <!-- Clinical Workflows -->
        <div class="hc-card" data-keywords="clinical workflows consultation treatment plan diagnosis admission discharge procedure price go online">
            <div class="hc-card-header">
                <h5><i class="mdi mdi-hospital-building mr-2"></i>Clinical Workflows</h5>
            </div>
            <div class="hc-card-body">
                <div class="hc-searchable-row" data-keywords="go online dhis2 superadmin sync">
                    <div class="feature-toggle-row">
                        <div>
                            <label for="goonline" class="mb-0 font-weight-bold" style="cursor: pointer;">Go Online</label>
                            <small class="text-muted d-block">Enable DHIS2 &amp; SuperAdmin sync</small>
                        </div>
                        <label class="toggle-switch">
                            <input type="checkbox" id="goonline" name="goonline" value="1" {{ $config->goonline ? 'checked' : '' }}>
                            <span class="toggle-slider"></span>
                        </label>
                    </div>
                </div>

                <div class="hc-searchable-row" data-keywords="treatment plans consultation">
                    <div class="feature-toggle-row">
                        <div>
                            <label for="enable_treatment_plans_in_consult" class="mb-0 font-weight-bold" style="cursor: pointer;">Enable Treatment Plans</label>
                            <small class="text-muted d-block">Show Treatment Plans tab in consultations</small>
                        </div>
                        <label class="toggle-switch">
                            <input type="checkbox" id="enable_treatment_plans_in_consult" name="enable_treatment_plans_in_consult" value="1" {{ $config->enable_treatment_plans_in_consult ? 'checked' : '' }}>
                            <span class="toggle-slider"></span>
                        </label>
                    </div>
                </div>

                <div class="hc-searchable-row" data-keywords="require treatment plan block consultation">
                    <div class="feature-toggle-row">
                        <div>
                            <label for="require_treatment_plan_in_consult" class="mb-0 font-weight-bold" style="cursor: pointer;">Require Treatment Plan</label>
                            <small class="text-muted d-block">Block consultation until a plan is active</small>
                        </div>
                        <label class="toggle-switch">
                            <input type="checkbox" id="require_treatment_plan_in_consult" name="require_treatment_plan_in_consult" value="1" {{ $config->require_treatment_plan_in_consult ? 'checked' : '' }}>
                            <span class="toggle-slider"></span>
                        </label>
                    </div>
                </div>

                <div class="hc-searchable-row" data-keywords="require diagnosis icd10 consultation">
                    <div class="feature-toggle-row">
                        <div>
                            <label for="requirediagnosis" class="mb-0 font-weight-bold" style="cursor: pointer;">Require Diagnosis</label>
                            <small class="text-muted d-block">Require diagnosis during consultation</small>
                        </div>
                        <label class="toggle-switch">
                            <input type="checkbox" id="requirediagnosis" name="requirediagnosis" value="1" {{ $config->requirediagnosis ? 'checked' : '' }}>
                            <span class="toggle-slider"></span>
                        </label>
                    </div>
                </div>

                <div class="hc-searchable-row" data-keywords="doctor full admission bed assign">
                    <div class="feature-toggle-row">
                        <div>
                            <label for="doctor_full_admission" class="mb-0 font-weight-bold" style="cursor: pointer;">Doctor Does Full Admission</label>
                            <small class="text-muted d-block">When enabled, doctors can complete the admission checklist and assign beds directly from the admit modal without handing over to nurses.</small>
                        </div>
                        <label class="toggle-switch">
                            <input type="checkbox" id="doctor_full_admission" name="doctor_full_admission" value="1" {{ ($config->doctor_full_admission ?? 0) ? 'checked' : '' }}>
                            <span class="toggle-slider"></span>
                        </label>
                    </div>
                </div>

                <div class="hc-searchable-row" data-keywords="doctor full discharge release bed">
                    <div class="feature-toggle-row">
                        <div>
                            <label for="doctor_full_discharge" class="mb-0 font-weight-bold" style="cursor: pointer;">Doctor Does Full Discharge</label>
                            <small class="text-muted d-block">When enabled, doctors can complete the discharge checklist and release beds directly from the discharge modal without handing over to nurses.</small>
                        </div>
                        <label class="toggle-switch">
                            <input type="checkbox" id="doctor_full_discharge" name="doctor_full_discharge" value="1" {{ ($config->doctor_full_discharge ?? 0) ? 'checked' : '' }}>
                            <span class="toggle-slider"></span>
                        </label>
                    </div>
                </div>

                <div class="hc-searchable-row" data-keywords="nurse midwife admit patients bed">
                    <div class="feature-toggle-row">
                        <div>
                            <label for="nurse_can_admit" class="mb-0 font-weight-bold" style="cursor: pointer;">Nurse &amp; Midwife Can Admit Patients</label>
                            <small class="text-muted d-block">When enabled, nurses and midwives can admit patients directly and assign a ward bed from the Nursing &amp; Maternity patient header bars.</small>
                        </div>
                        <label class="toggle-switch">
                            <input type="checkbox" id="nurse_can_admit" name="nurse_can_admit" value="1" {{ ($config->nurse_can_admit ?? 1) ? 'checked' : '' }}>
                            <span class="toggle-slider"></span>
                        </label>
                    </div>
                </div>

                <div class="hc-searchable-row" data-keywords="nurse midwife discharge release bed">
                    <div class="feature-toggle-row">
                        <div>
                            <label for="nurse_can_discharge" class="mb-0 font-weight-bold" style="cursor: pointer;">Nurse &amp; Midwife Can Initiate Discharge &amp; Release Bed</label>
                            <small class="text-muted d-block">When enabled, nurses and midwives can initiate discharge and release beds directly from the Nursing &amp; Maternity patient header bars. When disabled, a doctor must request discharge first before nurses release the bed.</small>
                        </div>
                        <label class="toggle-switch">
                            <input type="checkbox" id="nurse_can_discharge" name="nurse_can_discharge" value="1" {{ ($config->nurse_can_discharge ?? 1) ? 'checked' : '' }}>
                            <span class="toggle-slider"></span>
                        </label>
                    </div>
                </div>

                <div class="hc-searchable-row" data-keywords="doctor surgeon procedure price defer billing">
                    <div class="feature-toggle-row">
                        <div>
                            <label for="allow_doctor_set_procedure_price" class="mb-0 font-weight-bold" style="cursor: pointer;">Allow Doctors/Surgeons to Set Procedure Price &amp; Defer Billing</label>
                            <small class="text-muted d-block">When enabled, procedure base fee billing is optional at booking. Doctors/surgeons can set custom procedure fees and coverage modes during booking or later from the Procedure Workbench with HMO/Catalog tariff guide benchmarks.</small>
                        </div>
                        <label class="toggle-switch">
                            <input type="checkbox" id="allow_doctor_set_procedure_price" name="allow_doctor_set_procedure_price" value="1" {{ ($config->allow_doctor_set_procedure_price ?? 0) ? 'checked' : '' }}>
                            <span class="toggle-slider"></span>
                        </label>
                    </div>
                </div>
            </div>
        </div>

        <!-- Time Windows -->
        <div class="hc-card" data-keywords="time windows consultation cycle duration strict encounter navigation note edit result edit">
            <div class="hc-card-header">
                <h5><i class="mdi mdi-clock-outline mr-2"></i>Time Windows &amp; Encounter Policy</h5>
            </div>
            <div class="hc-card-body">
                <div class="row">
                    <div class="col-md-4 mb-3 hc-searchable-row" data-keywords="consultation cycle duration hours">
                        <label class="form-label font-weight-bold text-secondary">Consultation Cycle Duration</label>
                        <div class="input-group">
                            <input type="number" class="form-control" name="consultation_cycle_duration"
                                   value="{{ old('consultation_cycle_duration', $config->consultation_cycle_duration ?? 24) }}" min="1">
                            <div class="input-group-append"><span class="input-group-text">hours</span></div>
                        </div>
                        <small class="text-muted">Time before consultation expires</small>
                    </div>

                    <div class="col-md-4 mb-3 hc-searchable-row" data-keywords="note edit window minutes">
                        <label class="form-label font-weight-bold text-secondary">Note Edit Window</label>
                        <div class="input-group">
                            <input type="number" class="form-control" name="note_edit_window"
                                   value="{{ old('note_edit_window', $config->note_edit_window ?? 30) }}" min="1">
                            <div class="input-group-append"><span class="input-group-text">minutes</span></div>
                        </div>
                        <small class="text-muted">Time to allow note editing</small>
                    </div>

                    <div class="col-md-4 mb-3 hc-searchable-row" data-keywords="result edit duration minutes">
                        <label class="form-label font-weight-bold text-secondary">Result Edit Duration</label>
                        <div class="input-group">
                            <input type="number" class="form-control" name="result_edit_duration"
                                   value="{{ old('result_edit_duration', $config->result_edit_duration ?? 60) }}" min="1">
                            <div class="input-group-append"><span class="input-group-text">minutes</span></div>
                        </div>
                        <small class="text-muted">Time to allow result editing</small>
                    </div>

                    <div class="col-md-12 mb-0 hc-searchable-row" data-keywords="strict encounter navigation policy">
                        <div class="feature-toggle-row">
                            <div>
                                <label class="mb-0 font-weight-bold" for="strict_encounter_navigation" style="cursor:pointer;">Strict Encounter Navigation</label>
                                <small class="text-muted d-block">Prevents access to new_encounter without active booking or admission</small>
                            </div>
                            <label class="toggle-switch">
                                <input type="checkbox" id="strict_encounter_navigation" name="strict_encounter_navigation" value="1" {{ ($config->strict_encounter_navigation) ? 'checked' : '' }}>
                                <span class="toggle-slider"></span>
                            </label>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Emergency Intake Access -->
        <div class="hc-card" data-keywords="emergency intake access reception nursing doctor pharmacy lab imaging billing hmo">
            <div class="hc-card-header">
                <h5><i class="mdi mdi-ambulance mr-2"></i>Emergency Intake Access</h5>
            </div>
            <div class="hc-card-body">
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
                <div class="row">
                    @foreach($ei_toggles as $key => $label)
                        <div class="col-md-6 hc-searchable-row" data-keywords="emergency intake {{ strtolower($label) }}">
                            <div class="feature-toggle-row">
                                <div>
                                    <label class="mb-0 font-weight-bold" for="{{ $key }}" style="cursor:pointer;">{{ $label }}</label>
                                    <small class="text-muted d-block">Enable emergency intake in {{ $label }}</small>
                                </div>
                                <label class="toggle-switch">
                                    <input type="checkbox" id="{{ $key }}" name="{{ $key }}" value="1" {{ $config->$key ? 'checked' : '' }}>
                                    <span class="toggle-slider"></span>
                                </label>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        </div>

        <!-- Procedure Consent Template -->
        <div class="hc-card hc-consent-wrap" id="consent-template" data-keywords="procedure consent template html ckeditor placeholders">
            <div class="hc-card-header">
                <h5><i class="mdi mdi-clipboard-text-outline mr-2"></i>Procedure Consent Template</h5>
            </div>
            <div class="hc-card-body">
                <p class="text-muted small mb-3">
                    <i class="mdi mdi-information-outline text-info mr-1"></i>
                    Design the default clinical/surgical consent template below. Click any placeholder chip to copy it.
                </p>

                <div class="d-flex flex-wrap gap-2 mb-3">
                    @foreach([
                        '{patient_name}' => 'Patient full name',
                        '{procedure_name}' => 'Procedure service',
                        '{hospital_name}' => 'Hospital name',
                        '{doctor_name}' => 'Chief surgeon / doctor',
                        '{date}' => 'Signing date',
                    ] as $token => $desc)
                        <button type="button" class="btn btn-sm btn-outline-primary hc-placeholder-chip" data-token="{{ $token }}" title="Click to copy {{ $desc }}">
                            <code>{{ $token }}</code> <small class="text-muted ml-1">{{ $desc }}</small>
                        </button>
                    @endforeach
                </div>

                <div class="form-group mb-0 hc-searchable-row" data-keywords="consent template html editor">
                    <label class="form-label font-weight-bold text-secondary">HTML Consent Template</label>
                    <textarea class="form-control" name="consent_template" id="consent_template_editor" rows="16">{{ old('consent_template', $config->consent_template) }}</textarea>
                </div>
            </div>
        </div>

        <div class="hc-save-bar">
            <span class="text-muted small"><i class="mdi mdi-shield-check-outline mr-1"></i>Saves only <strong>Clinical &amp; Admissions</strong> settings</span>
            <button type="submit" class="btn hc-save-btn">
                <i class="mdi mdi-content-save mr-1"></i> Save Clinical &amp; Admissions
            </button>
        </div>
    </form>
</div>
