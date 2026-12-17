@extends('admin.layouts.app')

@section('title', 'Attendance Terminal')
@section('page_name', 'Attendance')
@section('subpage_name', 'Terminal')

@section('style')
<link rel="stylesheet" href="{{ versioned_asset('css/attendance.css') }}">
@endsection

@section('content')
<div class="container-fluid py-3">
    {{-- Header + WebUSB Device Detection & Status Bar --}}
    <div class="att-card mb-3">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
            <div>
                <h4 class="fw-bold mb-0"><i class="mdi mdi-fingerprint mr-1"></i>Attendance Terminal</h4>
                <small class="text-muted" id="term-facility-meta">Loading terminal settings…</small>
            </div>
            <div class="d-flex flex-wrap align-items-center gap-2">
                @canany(['attendance.workbench.access', 'attendance.view-all'])
                <a href="{{ route('hr.attendance.index') }}" class="btn btn-outline-secondary btn-sm">
                    <i class="mdi mdi-view-dashboard-outline mr-1"></i>HR Dashboard
                </a>
                @endcanany
                @can('attendance.fingerprint.enroll')
                <a href="{{ route('hr.attendance.biometrics') }}" class="btn btn-outline-primary btn-sm">
                    <i class="mdi mdi-account-key-outline mr-1"></i>Enroll Fingerprints
                </a>
                @endcan
                <select class="form-select form-select-sm" id="term-terminal-select" style="min-width: 190px;">
                    <option value="">Web Terminal (Auto)</option>
                </select>
                <span class="badge bg-dark text-white fs-6 px-3 py-2" id="term-live-clock" style="background:#0f172a;color:#ffffff;">--:--:--</span>
            </div>
        </div>

        <div class="att-scanner-bar">
            <span class="att-scanner-dot" id="term-usb-dot"></span>
            <div class="flex-grow-1" style="min-width: 200px;">
                <div class="fw-semibold small" id="term-usb-status-title">Checking USB fingerprint scanner…</div>
                <div class="text-muted" style="font-size: 0.78rem;" id="term-usb-status-detail">Connect any ZKTeco USB scanner and click Detect USB Scanner.</div>
            </div>
            <select class="form-select form-select-sm d-none" id="term-usb-device-select" style="max-width: 240px;"></select>
            <button type="button" class="btn btn-outline-primary btn-sm" id="term-usb-detect">
                <i class="mdi mdi-usb mr-1"></i>Detect USB Scanner
            </button>
            <button type="button" class="btn btn-success btn-sm d-none" id="term-usb-connect">Connect</button>
            <button type="button" class="btn btn-outline-secondary btn-sm d-none" id="term-usb-disconnect">Disconnect</button>
        </div>
    </div>

    <div class="att-terminal-grid mb-3">
        {{-- Left: Fingerprint Scan (1:N Identify or 1:1 Verify) --}}
        <div class="att-card">
            <div class="d-flex justify-content-between align-items-center mb-2">
                <div class="fw-bold"><i class="mdi mdi-fingerprint mr-1"></i>Biometric Scan</div>
                <div class="form-check form-switch mb-0">
                    <input class="form-check-input" type="checkbox" id="term-auto-scan">
                    <label class="form-check-label small" for="term-auto-scan">Continuous Kiosk Scan</label>
                </div>
            </div>

            <div class="att-fp-stage mb-3" id="term-fp-stage">
                <canvas class="att-fp-canvas mb-2" id="term-fp-canvas" width="300" height="375"></canvas>
                <div class="w-100" style="max-width: 260px;">
                    <div class="d-flex justify-content-between small text-muted mb-1">
                        <span>Scan quality</span>
                        <span id="term-fp-quality-label">0%</span>
                    </div>
                    <div class="progress" style="height: 6px;">
                        <div class="progress-bar bg-primary" id="term-fp-quality-bar" style="width: 0%;"></div>
                    </div>
                </div>
            </div>

            <div class="alert alert-info py-2 px-3 small mb-3" id="term-scan-feedback">
                Connect a ZKTeco scanner above, then press <strong>Scan Fingerprint</strong> (or select a staff member on the right for 1:1 / Employee ID fallback).
            </div>

            <div class="d-flex flex-wrap gap-2">
                <button type="button" class="btn btn-primary" id="term-scan-btn" disabled>
                    <i class="mdi mdi-fingerprint mr-1"></i>Scan Fingerprint
                </button>
                <button type="button" class="btn btn-outline-secondary d-none" id="term-scan-cancel">Cancel Scan</button>
            </div>
        </div>

        {{-- Right: Staff Lookup & Manual Clock In / Out --}}
        <div class="att-card d-flex flex-column justify-content-between">
            <div>
                <div class="fw-bold mb-2"><i class="mdi mdi-account-search-outline mr-1"></i>Staff Lookup / Employee ID</div>
                <div class="input-group mb-3">
                    <input type="text" class="form-control" id="term-staff-search" placeholder="Search by name, employee ID, or email…" autocomplete="off">
                    <button class="btn btn-outline-secondary" type="button" id="term-staff-clear">Clear</button>
                </div>

                <div id="term-search-results" class="list-group mb-3 d-none"></div>

                <div id="term-selected-staff" class="border rounded p-3 bg-light d-none mb-3">
                    <div class="d-flex justify-content-between align-items-start gap-2">
                        <div>
                            <div class="fw-bold fs-6" id="term-staff-name">—</div>
                            <div class="text-muted small" id="term-staff-meta">—</div>
                        </div>
                        <span class="badge bg-secondary" id="term-staff-status">—</span>
                    </div>
                    <div class="mt-2 small" id="term-staff-bio-note"></div>
                    <div class="d-flex flex-wrap gap-2 mt-3">
                        <button type="button" class="btn btn-primary att-btn-clock d-none" id="term-verify-btn">
                            <i class="mdi mdi-fingerprint mr-1"></i>Verify Finger &amp; Punch
                        </button>
                        <button type="button" class="btn btn-success att-btn-clock" id="term-clock-in-btn">
                            <i class="mdi mdi-login mr-1"></i>Clock In
                        </button>
                        <button type="button" class="btn btn-danger att-btn-clock" id="term-clock-out-btn">
                            <i class="mdi mdi-logout mr-1"></i>Clock Out
                        </button>
                    </div>
                </div>
            </div>

            <div id="term-punch-banner" class="alert d-none mb-0" role="alert"></div>
        </div>
    </div>

    {{-- Recent Punches Feed --}}
    <div class="att-card">
        <div class="d-flex justify-content-between align-items-center mb-2">
            <div class="fw-bold"><i class="mdi mdi-history mr-1"></i>Today’s Terminal Activity</div>
            <button type="button" class="btn btn-outline-secondary btn-sm" id="term-refresh-btn">Refresh</button>
        </div>
        <div class="table-responsive">
            <table class="table table-sm att-table mb-0">
                <thead>
                    <tr>
                        <th>Time</th>
                        <th>Staff</th>
                        <th>Employee ID</th>
                        <th>Action</th>
                        <th>Verification</th>
                        <th>Terminal</th>
                    </tr>
                </thead>
                <tbody id="term-recent-body">
                    <tr><td colspan="6" class="att-empty">Loading…</td></tr>
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection

@section('scripts')
<script>
    window.ATTENDANCE_TERMINAL_CONFIG = {
        infoUrl: @json(route('hr.attendance.terminal.info')),
        lookupUrl: @json(route('hr.attendance.terminal.staff-lookup')),
        verifyUrl: @json(route('hr.attendance.terminal.verify')),
        identifyUrl: @json(route('hr.attendance.terminal.identify')),
        clockInUrl: @json(route('hr.attendance.terminal.clock-in')),
        clockOutUrl: @json(route('hr.attendance.terminal.clock-out'))
    };
</script>
<script src="{{ versioned_asset('js/webusb-zkteco.js') }}"></script>
<script src="{{ versioned_asset('js/attendance-terminal.js') }}"></script>
@endsection
