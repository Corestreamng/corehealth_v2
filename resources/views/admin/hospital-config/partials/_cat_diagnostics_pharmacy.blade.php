<div class="hc-cat-panel" id="cat-diagnostics_pharmacy" data-category="diagnostics_pharmacy">
    <form class="hc-cat-form" action="{{ route('hospital-config.update-category', 'diagnostics_pharmacy') }}" method="POST">
        @csrf
        @method('PUT')

        <div class="hc-cat-banner">
            <div>
                <h4><i class="mdi mdi-flask-outline mr-2"></i>Lab, Imaging &amp; Pharmacy</h4>
                <small class="text-muted">Result approval &amp; entry permissions, NHMIS outcome tracking, structured dosage, and piece/halve dispensing</small>
            </div>
            <span class="hc-dirty-pill"><i class="mdi mdi-circle-medium"></i> Unsaved changes</span>
        </div>

        <!-- Result Approval Workflow -->
        <div class="hc-card" data-keywords="lab imaging results approval workflow nhmis outcome tracking">
            <div class="hc-card-header">
                <h5><i class="mdi mdi-clipboard-check-outline mr-2"></i>Result Approval Workflow</h5>
            </div>
            <div class="hc-card-body">
                <div class="hc-searchable-row" data-keywords="lab results require approval head">
                    <div class="feature-toggle-row">
                        <div>
                            <label for="lab_results_require_approval" class="mb-0 font-weight-bold" style="cursor: pointer;">
                                <i class="mdi mdi-flask-outline text-info mr-1"></i>Lab Results Require Approval
                            </label>
                            <small class="text-muted d-block">Lab results must be approved by a Unit/Dept Head before becoming visible to doctors</small>
                        </div>
                        <label class="toggle-switch">
                            <input type="checkbox" id="lab_results_require_approval" name="lab_results_require_approval" value="1" {{ $config->lab_results_require_approval ? 'checked' : '' }}>
                            <span class="toggle-slider"></span>
                        </label>
                    </div>
                </div>

                <div class="hc-searchable-row" data-keywords="imaging results require approval radiology head">
                    <div class="feature-toggle-row">
                        <div>
                            <label for="imaging_results_require_approval" class="mb-0 font-weight-bold" style="cursor: pointer;">
                                <i class="mdi mdi-radiology-box-outline text-warning mr-1"></i>Imaging Results Require Approval
                            </label>
                            <small class="text-muted d-block">Imaging results must be approved by a Unit/Dept Head before becoming visible to doctors</small>
                        </div>
                        <label class="toggle-switch">
                            <input type="checkbox" id="imaging_results_require_approval" name="imaging_results_require_approval" value="1" {{ $config->imaging_results_require_approval ? 'checked' : '' }}>
                            <span class="toggle-slider"></span>
                        </label>
                    </div>
                </div>

                <div class="hc-searchable-row" data-keywords="nhmis results outcome tracking">
                    <div class="feature-toggle-row">
                        <div>
                            <label for="enable_nhmis_results_tracking" class="mb-0 font-weight-bold" style="cursor: pointer;">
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
            </div>
        </div>

        <!-- Result Entry & Self-Approval Permissions -->
        <div class="hc-card" data-keywords="doctor nurse enter lab imaging result self approve">
            <div class="hc-card-header">
                <h5><i class="mdi mdi-clipboard-edit-outline mr-2"></i>Result Entry &amp; Self-Approval Permissions</h5>
            </div>
            <div class="hc-card-body">
                <h6 class="text-muted font-weight-bold mb-2">Result Entry Permissions</h6>
                <div class="hc-searchable-row" data-keywords="doctor enter lab results">
                    <div class="feature-toggle-row">
                        <div>
                            <label for="doctor_can_enter_lab_result" class="mb-0 font-weight-bold" style="cursor: pointer;">
                                <i class="mdi mdi-doctor text-primary mr-1"></i>Doctor Can Enter Lab Results
                            </label>
                            <small class="text-muted d-block">Allow doctors to enter lab results for investigations they requested</small>
                        </div>
                        <label class="toggle-switch">
                            <input type="checkbox" id="doctor_can_enter_lab_result" name="doctor_can_enter_lab_result" value="1" {{ $config->doctor_can_enter_lab_result ? 'checked' : '' }}>
                            <span class="toggle-slider"></span>
                        </label>
                    </div>
                </div>

                <div class="hc-searchable-row" data-keywords="nurse enter lab results">
                    <div class="feature-toggle-row">
                        <div>
                            <label for="nurse_can_enter_lab_result" class="mb-0 font-weight-bold" style="cursor: pointer;">
                                <i class="mdi mdi-nurse text-success mr-1"></i>Nurse Can Enter Lab Results
                            </label>
                            <small class="text-muted d-block">Allow nurses to enter lab results for investigations they requested</small>
                        </div>
                        <label class="toggle-switch">
                            <input type="checkbox" id="nurse_can_enter_lab_result" name="nurse_can_enter_lab_result" value="1" {{ $config->nurse_can_enter_lab_result ? 'checked' : '' }}>
                            <span class="toggle-slider"></span>
                        </label>
                    </div>
                </div>

                <div class="hc-searchable-row" data-keywords="doctor enter imaging results">
                    <div class="feature-toggle-row">
                        <div>
                            <label for="doctor_can_enter_imaging_result" class="mb-0 font-weight-bold" style="cursor: pointer;">
                                <i class="mdi mdi-doctor text-primary mr-1"></i>Doctor Can Enter Imaging Results
                            </label>
                            <small class="text-muted d-block">Allow doctors to enter imaging results for requests they made</small>
                        </div>
                        <label class="toggle-switch">
                            <input type="checkbox" id="doctor_can_enter_imaging_result" name="doctor_can_enter_imaging_result" value="1" {{ $config->doctor_can_enter_imaging_result ? 'checked' : '' }}>
                            <span class="toggle-slider"></span>
                        </label>
                    </div>
                </div>

                <div class="hc-searchable-row mb-3" data-keywords="nurse enter imaging results">
                    <div class="feature-toggle-row">
                        <div>
                            <label for="nurse_can_enter_imaging_result" class="mb-0 font-weight-bold" style="cursor: pointer;">
                                <i class="mdi mdi-nurse text-success mr-1"></i>Nurse Can Enter Imaging Results
                            </label>
                            <small class="text-muted d-block">Allow nurses to enter imaging results for requests they made</small>
                        </div>
                        <label class="toggle-switch">
                            <input type="checkbox" id="nurse_can_enter_imaging_result" name="nurse_can_enter_imaging_result" value="1" {{ $config->nurse_can_enter_imaging_result ? 'checked' : '' }}>
                            <span class="toggle-slider"></span>
                        </label>
                    </div>
                </div>

                <hr class="my-3">
                <h6 class="text-muted font-weight-bold mb-1"><i class="mdi mdi-shield-check-outline mr-1"></i>Self-Approval Permissions</h6>
                <small class="text-muted d-block mb-2">Only applies when Results Require Approval is enabled. Allows the requesting clinician to bypass the approval queue for their own results.</small>

                <div class="hc-searchable-row" data-keywords="doctor self approve lab result">
                    <div class="feature-toggle-row">
                        <div>
                            <label for="doctor_self_approve_lab_result" class="mb-0 font-weight-bold" style="cursor: pointer;">
                                <i class="mdi mdi-doctor text-primary mr-1"></i>Doctor Can Self-Approve Lab Results
                            </label>
                            <small class="text-muted d-block">Doctor can approve their own lab results without going to the approval queue</small>
                        </div>
                        <label class="toggle-switch">
                            <input type="checkbox" id="doctor_self_approve_lab_result" name="doctor_self_approve_lab_result" value="1" {{ $config->doctor_self_approve_lab_result ? 'checked' : '' }}>
                            <span class="toggle-slider"></span>
                        </label>
                    </div>
                </div>

                <div class="hc-searchable-row" data-keywords="nurse self approve lab result">
                    <div class="feature-toggle-row">
                        <div>
                            <label for="nurse_self_approve_lab_result" class="mb-0 font-weight-bold" style="cursor: pointer;">
                                <i class="mdi mdi-nurse text-success mr-1"></i>Nurse Can Self-Approve Lab Results
                            </label>
                            <small class="text-muted d-block">Nurse can approve their own lab results without going to the approval queue</small>
                        </div>
                        <label class="toggle-switch">
                            <input type="checkbox" id="nurse_self_approve_lab_result" name="nurse_self_approve_lab_result" value="1" {{ $config->nurse_self_approve_lab_result ? 'checked' : '' }}>
                            <span class="toggle-slider"></span>
                        </label>
                    </div>
                </div>

                <div class="hc-searchable-row" data-keywords="doctor self approve imaging result">
                    <div class="feature-toggle-row">
                        <div>
                            <label for="doctor_self_approve_imaging_result" class="mb-0 font-weight-bold" style="cursor: pointer;">
                                <i class="mdi mdi-doctor text-primary mr-1"></i>Doctor Can Self-Approve Imaging Results
                            </label>
                            <small class="text-muted d-block">Doctor can approve their own imaging results without going to the approval queue</small>
                        </div>
                        <label class="toggle-switch">
                            <input type="checkbox" id="doctor_self_approve_imaging_result" name="doctor_self_approve_imaging_result" value="1" {{ $config->doctor_self_approve_imaging_result ? 'checked' : '' }}>
                            <span class="toggle-slider"></span>
                        </label>
                    </div>
                </div>

                <div class="hc-searchable-row" data-keywords="nurse self approve imaging result">
                    <div class="feature-toggle-row">
                        <div>
                            <label for="nurse_self_approve_imaging_result" class="mb-0 font-weight-bold" style="cursor: pointer;">
                                <i class="mdi mdi-nurse text-success mr-1"></i>Nurse Can Self-Approve Imaging Results
                            </label>
                            <small class="text-muted d-block">Nurse can approve their own imaging results without going to the approval queue</small>
                        </div>
                        <label class="toggle-switch">
                            <input type="checkbox" id="nurse_self_approve_imaging_result" name="nurse_self_approve_imaging_result" value="1" {{ $config->nurse_self_approve_imaging_result ? 'checked' : '' }}>
                            <span class="toggle-slider"></span>
                        </label>
                    </div>
                </div>
            </div>
        </div>

        <!-- Prescription / Dosage & Inventory Settings -->
        <div class="hc-card" data-keywords="prescription dosage structured dose simple mode pharmacy piece halve sale">
            <div class="hc-card-header">
                <h5><i class="mdi mdi-pill mr-2"></i>Prescription Dosage &amp; Pharmacy Dispensing</h5>
            </div>
            <div class="hc-card-body">
                <div class="hc-searchable-row" data-keywords="structured dose entry prescription">
                    <div class="feature-toggle-row">
                        <div>
                            <label for="enable_structured_dose" class="mb-0 font-weight-bold" style="cursor: pointer;">Enable Structured Dose Entry</label>
                            <small class="text-muted d-block">When enabled, doctors can enter dosage in dedicated Amount / Unit / Route / Frequency / Duration / Qty fields. When disabled, only free-text (Simple Note) is available.</small>
                        </div>
                        <label class="toggle-switch">
                            <input type="checkbox" id="enable_structured_dose" name="enable_structured_dose" value="1" {{ ($config->enable_structured_dose ?? 1) ? 'checked' : '' }}>
                            <span class="toggle-slider"></span>
                        </label>
                    </div>
                </div>

                <div class="hc-searchable-row" id="default_dose_mode_row" data-keywords="default dose entry mode simple structured">
                    <div class="feature-toggle-row">
                        <div>
                            <label class="mb-0 font-weight-bold" style="cursor: default;">Default Dose Entry Mode</label>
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

                <div class="hc-searchable-row" data-keywords="pharmacy default quantity 1 real qty dose string">
                    <div class="feature-toggle-row">
                        <div>
                            <label for="pharmacy_default_qty_to_one" class="mb-0 font-weight-bold" style="cursor: pointer;">
                                <i class="mdi mdi-numeric-1-box-outline text-info mr-1"></i>Default Pharmacy Quantity to 1
                            </label>
                            <small class="text-muted d-block">Keep the real prescription quantity at 1 by default in Pharmacy regardless of any quantity calculated inside the dosage string (unless packs/quantity are explicitly set).</small>
                        </div>
                        <label class="toggle-switch">
                            <input type="checkbox" id="pharmacy_default_qty_to_one" name="pharmacy_default_qty_to_one" value="1" {{ ($config->pharmacy_default_qty_to_one ?? 1) ? 'checked' : '' }}>
                            <span class="toggle-slider"></span>
                        </label>
                    </div>
                </div>

                <div class="hc-searchable-row" data-keywords="allow piece sale pharmacy individual">
                    <div class="feature-toggle-row">
                        <div>
                            <label for="allow_piece_sale" class="mb-0 font-weight-bold" style="cursor: pointer;">
                                <i class="mdi mdi-pill text-primary mr-1"></i>Allow Piece Sale
                            </label>
                            <small class="text-muted d-block">Allow selling items by individual pieces instead of full packs</small>
                        </div>
                        <label class="toggle-switch">
                            <input type="checkbox" id="allow_piece_sale" name="allow_piece_sale" value="1" {{ $config->allow_piece_sale ? 'checked' : '' }}>
                            <span class="toggle-slider"></span>
                        </label>
                    </div>
                </div>

                <div class="hc-searchable-row" data-keywords="allow halve sale pharmacy half portions">
                    <div class="feature-toggle-row">
                        <div>
                            <label for="allow_halve_sale" class="mb-0 font-weight-bold" style="cursor: pointer;">
                                <i class="mdi mdi-content-cut text-warning mr-1"></i>Allow Halve Sale
                            </label>
                            <small class="text-muted d-block">Allow selling half portions of inventory items</small>
                        </div>
                        <label class="toggle-switch">
                            <input type="checkbox" id="allow_halve_sale" name="allow_halve_sale" value="1" {{ $config->allow_halve_sale ? 'checked' : '' }}>
                            <span class="toggle-slider"></span>
                        </label>
                    </div>
                </div>
            </div>
        </div>

        <div class="hc-save-bar">
            <span class="text-muted small"><i class="mdi mdi-shield-check-outline mr-1"></i>Saves only <strong>Lab, Imaging &amp; Pharmacy</strong> settings</span>
            <button type="submit" class="btn hc-save-btn">
                <i class="mdi mdi-content-save mr-1"></i> Save Lab, Imaging &amp; Pharmacy
            </button>
        </div>
    </form>
</div>
