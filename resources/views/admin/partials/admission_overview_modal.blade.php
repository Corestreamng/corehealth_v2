{{-- Admission & Stay Details Popup (accessible from compact header Admission Widget across workbenches) --}}
<div class="modal fade" id="admissionOverviewModal" tabindex="-1" aria-labelledby="admissionOverviewTitle" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header text-white" style="background: var(--hospital-primary, #011b33);">
                <div class="d-flex flex-column">
                    <h5 class="modal-title mb-0 d-flex align-items-center gap-2" id="admissionOverviewTitle">
                        <i class="mdi mdi-bed"></i>
                        <span id="aov-patient-name">Admission &amp; Stay Details</span>
                        <span class="badge bg-light text-dark small" id="aov-status-badge" style="font-size: 0.72rem;">Admitted</span>
                    </h5>
                    <small id="aov-subtitle" style="opacity: 0.85;"></small>
                </div>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>

            <div class="modal-body p-3">
                <div id="aov-loading" class="text-center py-4 text-muted">
                    <i class="mdi mdi-loading mdi-spin mdi-24px d-block mb-1"></i>
                    Loading stay details &amp; accumulated bills...
                </div>
                <div id="aov-error" class="alert alert-danger py-2 px-3 small" style="display:none;"></div>

                <div id="aov-content" style="display:none;">
                    {{-- Stay & Bed Metadata --}}
                    <div class="card border mb-3">
                        <div class="card-body py-2 px-3">
                            <div class="row g-2 small">
                                <div class="col-6 col-md-3">
                                    <div class="text-muted">Ward / Unit</div>
                                    <div class="fw-bold" id="aov-ward">—</div>
                                </div>
                                <div class="col-6 col-md-3">
                                    <div class="text-muted">Bed &amp; Rate</div>
                                    <div class="fw-bold" id="aov-bed">—</div>
                                </div>
                                <div class="col-6 col-md-3">
                                    <div class="text-muted">Admitted Since</div>
                                    <div class="fw-bold" id="aov-admit-date">—</div>
                                </div>
                                <div class="col-6 col-md-3">
                                    <div class="text-muted">Ordering Clinician</div>
                                    <div class="fw-bold" id="aov-doctor">—</div>
                                </div>
                            </div>
                            <div class="mt-2 pt-2 border-top small" id="aov-reason-row">
                                <span class="text-muted">Reason:</span> <strong id="aov-reason">—</strong>
                            </div>
                        </div>
                    </div>

                    {{-- Days Stayed & Daily Bed Auto-Billing Progress --}}
                    <div class="card border mb-3" id="aov-bed-card">
                        <div class="card-header bg-light py-2 px-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
                            <strong class="small"><i class="mdi mdi-calendar-clock"></i> Days Stayed &amp; Daily Bed Billing</strong>
                            <span class="badge bg-info text-white" id="aov-autobill-badge">Auto-Billing ON</span>
                        </div>
                        <div class="card-body py-2 px-3">
                            <div class="row g-2 text-center mb-2">
                                <div class="col-4">
                                    <div class="p-2 rounded bg-light border">
                                        <div class="text-muted" style="font-size:0.7rem;">DAYS STAYED</div>
                                        <div class="fw-bold fs-6 text-primary" id="aov-days-stayed">0</div>
                                    </div>
                                </div>
                                <div class="col-4">
                                    <div class="p-2 rounded bg-light border">
                                        <div class="text-muted" style="font-size:0.7rem;">BED DAYS BILLED</div>
                                        <div class="fw-bold fs-6" id="aov-days-billed">0 / 0</div>
                                    </div>
                                </div>
                                <div class="col-4">
                                    <div class="p-2 rounded bg-light border">
                                        <div class="text-muted" style="font-size:0.7rem;">DAILY RATE</div>
                                        <div class="fw-bold fs-6" id="aov-daily-rate">₦0.00</div>
                                    </div>
                                </div>
                            </div>
                            <div class="progress mb-2" style="height: 8px;">
                                <div class="progress-bar bg-success" id="aov-bed-progress-bar" role="progressbar" style="width: 0%;"></div>
                            </div>
                            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 small">
                                <span class="text-muted" id="aov-next-drop">—</span>
                                <div class="d-flex flex-wrap gap-1" id="aov-bed-billing-actions" style="display:none;">
                                    <button type="button" class="btn btn-xs btn-outline-warning" id="aov-toggle-pause-btn">
                                        <i class="mdi mdi-pause-circle-outline"></i> Pause Auto-Bill
                                    </button>
                                    <button type="button" class="btn btn-xs btn-outline-primary" id="aov-bill-today-btn">
                                        <i class="mdi mdi-flash"></i> Drop Today's Bill
                                    </button>
                                </div>
                            </div>
                            <div id="aov-pause-reason-box" class="mt-2 pt-2 border-top" style="display:none;">
                                <div class="d-flex flex-wrap gap-1 mb-1">
                                    <button type="button" class="btn btn-xs btn-outline-secondary aov-pause-preset" data-val="On temporary pass">On temporary pass</button>
                                    <button type="button" class="btn btn-xs btn-outline-secondary aov-pause-preset" data-val="Discharge clearance pending">Discharge pending</button>
                                    <button type="button" class="btn btn-xs btn-outline-secondary aov-pause-preset" data-val="Billing adjustment / exemption">Billing exemption</button>
                                </div>
                                <div class="input-group input-group-sm">
                                    <input type="text" class="form-control form-control-sm" id="aov-pause-reason-input" placeholder="Optional reason for pausing daily bed billing...">
                                    <button type="button" class="btn btn-warning btn-sm" id="aov-confirm-pause-btn">Confirm Pause</button>
                                    <button type="button" class="btn btn-outline-secondary btn-sm" id="aov-cancel-pause-btn">Cancel</button>
                                </div>
                            </div>
                        </div>
                    </div>

                    {{-- Pending-Bills Bed Release Sign-Off Banner (when applicable) --}}
                    <div class="alert alert-warning py-2 px-3 small mb-3" id="aov-signoff-alert" style="display:none;">
                        <div class="fw-bold"><i class="mdi mdi-file-sign"></i> Released Bed with Pending Bills (Signed Off)</div>
                        <div id="aov-signoff-meta"></div>
                    </div>

                    {{-- Bills So Far (Stay Folio Breakdown) --}}
                    <div class="card border mb-0">
                        <div class="card-header bg-light py-2 px-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
                            <strong class="small"><i class="mdi mdi-receipt"></i> Bills So Far (Current Stay Folio)</strong>
                            <span class="small text-muted" id="aov-items-count">0 items</span>
                        </div>
                        <div class="card-body py-2 px-3">
                            <div class="row g-2 text-center mb-2">
                                <div class="col-6 col-sm-3">
                                    <div class="p-2 rounded bg-light border">
                                        <div class="text-muted" style="font-size:0.68rem;">TOTAL BILLED</div>
                                        <div class="fw-bold small" id="aov-total-gross">₦0.00</div>
                                    </div>
                                </div>
                                <div class="col-6 col-sm-3">
                                    <div class="p-2 rounded bg-light border">
                                        <div class="text-muted" style="font-size:0.68rem;">HMO COVERED</div>
                                        <div class="fw-bold small text-info" id="aov-total-hmo">₦0.00</div>
                                    </div>
                                </div>
                                <div class="col-6 col-sm-3">
                                    <div class="p-2 rounded bg-light border">
                                        <div class="text-muted" style="font-size:0.68rem;">PAID</div>
                                        <div class="fw-bold small text-success" id="aov-total-paid">₦0.00</div>
                                    </div>
                                </div>
                                <div class="col-6 col-sm-3">
                                    <div class="p-2 rounded bg-light border">
                                        <div class="text-muted" style="font-size:0.68rem;">BALANCE DUE</div>
                                        <div class="fw-bold small text-danger" id="aov-balance-due">₦0.00</div>
                                    </div>
                                </div>
                            </div>
                            <div class="d-flex flex-wrap gap-2 small pt-1 mb-2">
                                <span class="badge bg-light text-dark border">Beds: <strong id="aov-cat-beds">₦0.00</strong></span>
                                <span class="badge bg-light text-dark border">Services: <strong id="aov-cat-services">₦0.00</strong></span>
                                <span class="badge bg-light text-dark border">Consumables: <strong id="aov-cat-consumables">₦0.00</strong></span>
                                <span class="badge bg-light text-dark border">Lab / Imaging / Rx: <strong id="aov-cat-orders">₦0.00</strong></span>
                                <span class="badge bg-light text-dark border" id="aov-discount-chip" style="display:none;">Discount: <strong id="aov-total-discount">₦0.00</strong></span>
                            </div>
                            <div id="aov-hmo-strip" class="p-2 rounded bg-light border small mb-2" style="display:none;"></div>
                            <div class="d-flex flex-wrap gap-2 align-items-center">
                                <button type="button" class="btn btn-xs btn-outline-secondary" id="aov-toggle-full-breakdown-btn">
                                    <i class="mdi mdi-format-list-bulleted"></i> Full Breakdown (Categories &amp; Day Timeline)
                                </button>
                                <a href="#" class="btn btn-xs btn-outline-dark" id="aov-print-bill-btn" style="display:none;">
                                    <i class="mdi mdi-printer"></i> Print A4 Bill
                                </a>
                            </div>
                            <div id="aov-full-breakdown-wrap" class="mt-2 pt-2 border-top small" style="display:none;"></div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="modal-footer d-flex flex-wrap justify-content-between align-items-center gap-2 bg-light py-2">
                <div class="d-flex flex-wrap gap-2" id="aov-left-actions">
                    <button type="button" class="btn btn-sm btn-outline-primary" id="aov-open-billing-btn" style="display:none;">
                        <i class="mdi mdi-file-document-edit-outline"></i> Open Billing Sheet
                    </button>
                </div>
                <div class="d-flex flex-wrap gap-2 ms-auto">
                    <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Close</button>
                    <button type="button" class="btn btn-sm btn-info text-white" id="aov-assign-bed-btn" style="display:none;">
                        <i class="mdi mdi-bed"></i> Assign Bed
                    </button>
                    <button type="button" class="btn btn-sm btn-primary" id="aov-transfer-bed-btn" style="display:none;">
                        <i class="mdi mdi-swap-horizontal"></i> Transfer Bed
                    </button>
                    <button type="button" class="btn btn-sm btn-warning" id="aov-discharge-btn" style="display:none;">
                        <i class="mdi mdi-exit-to-app"></i> Discharge &amp; Release Bed
                    </button>
                </div>
            </div>
        </div>
    </div>
</div>
