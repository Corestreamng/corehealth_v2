<div class="modal fade" id="staff-biometric-modal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title"><i class="mdi mdi-fingerprint mr-1"></i><span id="bio-modal-title">Enroll Fingerprint — {{ $defaultName ?? 'Staff Member' }}</span></h5>
                <button type="button" class="close btn-close" data-dismiss="modal" data-bs-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button>
            </div>
            <form id="staff-biometric-form">
                <div class="modal-body">
                    {{-- 1. Device Detection, Selection & Status Bar --}}
                    <div class="att-scanner-bar mb-3">
                        <span class="att-scanner-dot" id="bio-usb-dot"></span>
                        <div class="flex-grow-1" style="min-width: 180px;">
                            <div class="fw-semibold small" id="bio-usb-status-title">Checking USB scanners…</div>
                            <div class="text-muted" style="font-size: 0.78rem;" id="bio-usb-status-detail">Connect a ZKTeco scanner via USB and click Detect USB Scanner.</div>
                        </div>
                        <select class="form-select form-select-sm d-none" id="bio-usb-device-select" style="max-width: 240px;"></select>
                        <button type="button" class="btn btn-outline-primary btn-sm" id="bio-usb-detect">
                            <i class="mdi mdi-usb mr-1"></i>Detect USB Scanner
                        </button>
                        <button type="button" class="btn btn-success btn-sm d-none" id="bio-usb-connect">Connect</button>
                        <button type="button" class="btn btn-outline-secondary btn-sm d-none" id="bio-usb-disconnect">Disconnect</button>
                    </div>

                    {{-- 2. Guided 3-Press Enrollment Workspace --}}
                    <div class="row g-3 align-items-stretch">
                        <div class="col-md-5">
                            <div class="att-fp-stage" id="bio-fp-stage">
                                <canvas class="att-fp-canvas mb-2" id="bio-fp-canvas" width="300" height="375"></canvas>
                                <div class="w-100 mt-1">
                                    <div class="d-flex justify-content-between small text-muted mb-1">
                                        <span>Capture quality</span>
                                        <span id="bio-fp-quality-label">0%</span>
                                    </div>
                                    <div class="progress" style="height: 6px;">
                                        <div class="progress-bar bg-primary" id="bio-fp-quality-bar" role="progressbar" style="width: 0%;"></div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-7 d-flex flex-column justify-content-between">
                            <div>
                                <div class="att-step-pills mb-3">
                                    <div class="att-step-pill" id="bio-step-1">1. First Scan</div>
                                    <div class="att-step-pill" id="bio-step-2">2. Second Scan</div>
                                    <div class="att-step-pill" id="bio-step-3">3. Third Scan</div>
                                </div>
                                <div class="alert alert-info py-2 px-3 small mb-3" id="bio-enroll-guidance">
                                    Connect a ZKTeco scanner above, then click <strong>Start 3-Step Capture</strong>. Staff will press the same finger 3 times.
                                </div>
                                <div class="d-flex flex-wrap gap-2 mb-3">
                                    <button type="button" class="btn btn-primary btn-sm" id="bio-start-capture" disabled>
                                        <i class="mdi mdi-fingerprint mr-1"></i>Start 3-Step Capture
                                    </button>
                                    <button type="button" class="btn btn-outline-secondary btn-sm d-none" id="bio-cancel-capture">
                                        Cancel Scan
                                    </button>
                                    <button type="button" class="btn btn-outline-warning btn-sm d-none" id="bio-reset-capture">
                                        Reset
                                    </button>
                                </div>
                            </div>

                            <details class="border rounded p-2 bg-light">
                                <summary class="small fw-semibold text-muted" style="cursor: pointer;">Manual / Pre-extracted Template Fallback</summary>
                                <div class="mt-2">
                                    <div class="mb-2">
                                        <label class="form-label small fw-semibold mb-1" for="staff-biometric-template">Fingerprint template data (base64)</label>
                                        <textarea class="form-control form-control-sm font-monospace" id="staff-biometric-template" name="template" rows="3" placeholder="Populated automatically after 3-step WebUSB scan, or paste SDK template"></textarea>
                                    </div>
                                    <div class="mb-0">
                                        <label class="form-label small fw-semibold mb-1" for="staff-biometric-sdk">SDK version</label>
                                        <input type="text" class="form-control form-control-sm" id="staff-biometric-sdk" name="sdk_version" value="{{ config('attendance.fingerprint.sdk_version', '10.0') }}" maxlength="20">
                                    </div>
                                </div>
                            </details>
                        </div>
                    </div>

                    <div id="staff-biometric-message" class="alert d-none mt-3 mb-0" role="alert"></div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light" data-dismiss="modal" data-bs-dismiss="modal">Close</button>
                    <button type="submit" class="btn btn-success" id="staff-biometric-submit">
                        <i class="mdi mdi-content-save mr-1"></i>Save Enrolled Template
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
