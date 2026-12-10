{{-- Unified Bed Assignment, Transfer, Admit & Release/Discharge Modal (Nursing & Maternity) --}}
<div class="modal fade" id="unifiedBedFlowModal" tabindex="-1" aria-labelledby="unifiedBedFlowTitle" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header text-white" id="ubf-header" style="background: var(--hospital-primary, #011b33);">
                <div>
                    <h5 class="modal-title mb-0" id="unifiedBedFlowTitle">
                        <i class="mdi mdi-bed" id="ubf-icon"></i> <span id="ubf-title-text">Bed &amp; Admission Workflow</span>
                    </h5>
                    <small id="ubf-patient-subtitle" style="opacity: 0.88;"></small>
                </div>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>

            <div class="modal-body p-3">
                <div id="ubf-alert-slot"></div>

                {{-- MODE: ADMIT --}}
                <div id="ubf-admit-pane" style="display:none;">
                    <div class="row g-3">
                        <div class="col-md-5">
                            <div class="card border h-100">
                                <div class="card-header bg-light py-2">
                                    <strong><i class="mdi mdi-clipboard-text-outline"></i> Admission Details</strong>
                                </div>
                                <div class="card-body py-2">
                                    <div class="mb-2">
                                        <label class="form-label fw-bold small mb-1" for="ubf-admit-reason">Admission Reason <span class="text-danger">*</span></label>
                                        <select class="form-control form-control-sm" id="ubf-admit-reason">
                                            <option value="">-- Select Reason --</option>
                                            <option value="Acute illness or injury">Acute Illness or Injury</option>
                                            <option value="Maternal / obstetric care">Maternal / Obstetric Care</option>
                                            <option value="Post-surgical care">Post-Surgical Care</option>
                                            <option value="Observation">Observation</option>
                                            <option value="Chronic condition management">Chronic Condition Management</option>
                                            <option value="Diagnostic workup">Diagnostic Workup</option>
                                            <option value="Neonatal care">Neonatal Care</option>
                                            <option value="Other">Other</option>
                                        </select>
                                    </div>
                                    <div class="mb-2">
                                        <label class="form-label fw-bold small mb-1" for="ubf-admit-priority">Priority</label>
                                        <select class="form-control form-control-sm" id="ubf-admit-priority">
                                            <option value="routine">Routine</option>
                                            <option value="urgent">Urgent</option>
                                            <option value="emergency">Emergency</option>
                                        </select>
                                    </div>
                                    <div class="mb-2">
                                        <label class="form-label fw-bold small mb-1" for="ubf-admit-note">Clinical / Nursing Note</label>
                                        <textarea class="form-control form-control-sm" id="ubf-admit-note" rows="3" placeholder="Indication, observations, or ward instructions..."></textarea>
                                    </div>
                                    <div class="form-check mt-2">
                                        <input class="form-check-input" type="checkbox" id="ubf-admit-complete-checklist" checked>
                                        <label class="form-check-label small fw-bold" for="ubf-admit-complete-checklist">
                                            Mark standard admission checklist items complete now
                                        </label>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-7">
                            <div class="card border h-100">
                                <div class="card-header bg-light py-2 d-flex justify-content-between align-items-center">
                                    <strong><i class="mdi mdi-bed-empty"></i> Pick a Bed Now (Optional)</strong>
                                    <span class="small text-muted" id="ubf-admit-bed-picked">No bed selected (queues for ward)</span>
                                </div>
                                <div class="card-body py-2">
                                    <div class="d-flex gap-2 mb-2">
                                        <select class="form-control form-control-sm" id="ubf-admit-ward-filter"></select>
                                        <button type="button" class="btn btn-sm btn-outline-secondary" id="ubf-admit-clear-bed">Clear Bed</button>
                                    </div>
                                    <div class="row g-2" id="ubf-admit-beds-grid" style="max-height: 290px; overflow-y: auto;"></div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                {{-- MODE: ASSIGN OR TRANSFER BED --}}
                <div id="ubf-bed-pane" style="display:none;">
                    <div class="row g-3">
                        <div class="col-md-5" id="ubf-bed-left-col">
                            <div class="card border h-100">
                                <div class="card-header bg-light py-2 d-flex justify-content-between align-items-center">
                                    <strong><i class="mdi mdi-checkbox-marked-outline"></i> <span id="ubf-bed-left-title">Admission Checklist</span></strong>
                                    <button type="button" class="btn btn-xs btn-outline-success" id="ubf-check-all-admit-btn" style="display:none;">
                                        <i class="mdi mdi-check-all"></i> Check All
                                    </button>
                                </div>
                                <div class="card-body py-2">
                                    <div id="ubf-transfer-reason-wrap" style="display:none;" class="mb-3">
                                        <label class="form-label fw-bold small mb-1" for="ubf-transfer-reason">Reason for Bed Transfer</label>
                                        <input type="text" class="form-control form-control-sm" id="ubf-transfer-reason" placeholder="e.g. Step-down care, Isolation, Private room upgrade">
                                        <div class="d-flex flex-wrap gap-1 mt-2">
                                            <button type="button" class="btn btn-xs btn-outline-secondary ubf-transfer-preset" data-val="Step-down care">Step-down care</button>
                                            <button type="button" class="btn btn-xs btn-outline-secondary ubf-transfer-preset" data-val="Clinical monitoring / ICU">Clinical monitoring</button>
                                            <button type="button" class="btn btn-xs btn-outline-secondary ubf-transfer-preset" data-val="Patient / family preference">Patient request</button>
                                        </div>
                                    </div>
                                    <div id="ubf-admit-checklist-wrap">
                                        <div class="d-flex align-items-center gap-2 mb-2">
                                            <div class="progress flex-grow-1" style="height: 8px;">
                                                <div class="progress-bar bg-success" id="ubf-admit-cl-bar" style="width:0%"></div>
                                            </div>
                                            <small class="fw-bold" id="ubf-admit-cl-pct">0%</small>
                                        </div>
                                        <div id="ubf-admit-cl-items" style="max-height: 270px; overflow-y: auto;"></div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-7">
                            <div class="card border h-100">
                                <div class="card-header bg-light py-2 d-flex justify-content-between align-items-center">
                                    <strong><i class="mdi mdi-bed"></i> Available Ward Beds</strong>
                                    <span class="small fw-bold text-primary" id="ubf-bed-picked-summary">Select a bed below</span>
                                </div>
                                <div class="card-body py-2">
                                    <div class="d-flex gap-2 mb-2">
                                        <select class="form-control form-control-sm" id="ubf-bed-ward-filter"></select>
                                    </div>
                                    <div class="row g-2" id="ubf-beds-grid" style="max-height: 300px; overflow-y: auto;"></div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                {{-- MODE: RELEASE BED & DISCHARGE --}}
                <div id="ubf-discharge-pane" style="display:none;">
                    <div class="row g-3">
                        <div class="col-md-5">
                            <div class="card border mb-2" id="ubf-clearance-card">
                                <div class="card-header bg-light py-2">
                                    <strong><i class="mdi mdi-shield-check-outline"></i> Pre-Flight Bed Release Clearance</strong>
                                </div>
                                <div class="card-body py-2 small" id="ubf-clearance-body">
                                    Checking unpaid bed bills &amp; HMO validations...
                                </div>
                                <div class="card-body border-top bg-warning-subtle py-2 px-3 small" id="ubf-signoff-box" style="display:none; background:#fffbeb;">
                                    <div class="form-check mb-2">
                                        <input class="form-check-input" type="checkbox" id="ubf-signoff-check">
                                        <label class="form-check-label fw-bold text-dark" for="ubf-signoff-check">
                                            Sign off &amp; release bed with pending bills (bills stay queued for Cashier)
                                        </label>
                                    </div>
                                    <div class="d-flex flex-wrap gap-1 mb-2">
                                        <button type="button" class="btn btn-xs btn-outline-secondary ubf-signoff-preset" data-val="Family settling bill at Cashier">Family settling at Cashier</button>
                                        <button type="button" class="btn btn-xs btn-outline-secondary ubf-signoff-preset" data-val="HMO / Corporate claim settlement pending">HMO / Corporate pending</button>
                                        <button type="button" class="btn btn-xs btn-outline-secondary ubf-signoff-preset" data-val="Clinician / Admin approved credit release">Approved credit release</button>
                                    </div>
                                    <input type="text" class="form-control form-control-sm" id="ubf-signoff-reason" maxlength="500" placeholder="Required sign-off reason (min 3 chars)..." disabled>
                                </div>
                            </div>
                            <div class="card border">
                                <div class="card-header bg-light py-2">
                                    <strong><i class="mdi mdi-exit-to-app"></i> Discharge Notes</strong>
                                </div>
                                <div class="card-body py-2">
                                    <div class="mb-2">
                                        <label class="form-label fw-bold small mb-1" for="ubf-disch-reason">Discharge Reason</label>
                                        <select class="form-control form-control-sm" id="ubf-disch-reason">
                                            <option value="Discharged to home">Discharged to Home (Recovered)</option>
                                            <option value="Discharged improved">Discharged Improved</option>
                                            <option value="Discharged against medical advice">Against Medical Advice (AMA)</option>
                                            <option value="Transfer to another facility">Transfer to Another Facility</option>
                                            <option value="Deceased">Deceased</option>
                                            <option value="Other">Other</option>
                                        </select>
                                    </div>
                                    <div class="mb-2">
                                        <label class="form-label fw-bold small mb-1" for="ubf-disch-note">Summary / Notes</label>
                                        <textarea class="form-control form-control-sm" id="ubf-disch-note" rows="2" placeholder="Discharge condition & summary..."></textarea>
                                    </div>
                                    <div class="mb-0">
                                        <label class="form-label fw-bold small mb-1" for="ubf-disch-followup">Follow-up Instructions</label>
                                        <textarea class="form-control form-control-sm" id="ubf-disch-followup" rows="2" placeholder="Clinic follow-up, warning signs..."></textarea>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-7">
                            <div class="card border h-100">
                                <div class="card-header bg-light py-2 d-flex justify-content-between align-items-center">
                                    <strong><i class="mdi mdi-checkbox-marked-outline"></i> Discharge Checklist</strong>
                                    <button type="button" class="btn btn-xs btn-outline-success" id="ubf-check-all-disch-btn">
                                        <i class="mdi mdi-check-all"></i> Check All Remaining
                                    </button>
                                </div>
                                <div class="card-body py-2">
                                    <div class="d-flex align-items-center gap-2 mb-2">
                                        <div class="progress flex-grow-1" style="height: 8px;">
                                            <div class="progress-bar bg-warning" id="ubf-disch-cl-bar" style="width:0%"></div>
                                        </div>
                                        <small class="fw-bold" id="ubf-disch-cl-pct">0%</small>
                                    </div>
                                    <div id="ubf-disch-cl-items" style="max-height: 310px; overflow-y: auto;"></div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            {{-- FIXED FOOTER — NEVER PUSHED OFF-SCREEN --}}
            <div class="modal-footer bg-light d-flex justify-content-between align-items-center">
                <span class="small text-muted" id="ubf-footer-hint"></span>
                <div class="d-flex gap-2">
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                    <button type="button" class="btn btn-primary btn-sm fw-bold" id="ubf-submit-btn">
                        <i class="mdi mdi-check"></i> <span id="ubf-submit-label">Confirm</span>
                    </button>
                </div>
            </div>
        </div>
    </div>
</div>
