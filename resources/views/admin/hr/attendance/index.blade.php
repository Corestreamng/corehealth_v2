@extends('admin.layouts.app')

@section('title', 'Attendance Dashboard')
@section('page_name', 'Human Resources')
@section('subpage_name', 'Attendance')

@section('style')
<link rel="stylesheet" href="{{ versioned_asset('css/attendance.css') }}">
@endsection

@section('content')
<div class="container-fluid" id="attendance-dashboard">
    @include('admin.hr.partials.hr-subnav')

    <div class="att-header">
        <div>
            <h3 class="mb-1"><i class="mdi mdi-fingerprint mr-2"></i>Attendance Dashboard</h3>
            <p class="text-muted mb-0">Today's presence, exceptions and raw punch verification.</p>
        </div>
        <div class="att-toolbar mb-0">
            <div>
                <label for="att-date">Date</label>
                <input type="date" class="form-control form-control-sm" id="att-date" value="{{ $date }}">
            </div>
            <button type="button" class="btn btn-primary btn-sm att-btn-clock" id="att-refresh"><i class="mdi mdi-refresh mr-1"></i>Refresh</button>
            @can('attendance.fingerprint.enroll')
            <a href="{{ route('hr.attendance.biometrics') }}" class="btn btn-outline-primary btn-sm att-btn-clock"><i class="mdi mdi-fingerprint mr-1"></i>Enroll Fingerprints</a>
            @endcan
            @hasanyrole('ATTENDANCE|HR MANAGER|ADMIN|SUPERADMIN')
            <a href="{{ route('hr.attendance.terminal') }}" class="btn btn-outline-dark btn-sm att-btn-clock"><i class="mdi mdi-monitor-dashboard mr-1"></i>Open Terminal</a>
            @endhasanyrole
            @can('attendance.terminal.manage')
            <a href="{{ route('hr.attendance.terminals') }}" class="btn btn-outline-secondary btn-sm att-btn-clock"><i class="mdi mdi-devices mr-1"></i>Terminals</a>
            @endcan
            @can('attendance.policy.manage')
            <a href="{{ route('hr.attendance.policies') }}" class="btn btn-outline-secondary btn-sm att-btn-clock"><i class="mdi mdi-clock-cog mr-1"></i>Policy</a>
            @endcan
        </div>
    </div>

    <div id="att-message" class="alert d-none" role="alert"></div>

    <div class="row g-3 mb-4">
        <div class="col-6 col-md-4 col-xl-2">
            <div class="att-card att-card-accent">
                <div class="d-flex justify-content-between align-items-start">
                    <div><div class="att-card-label">Present</div><div class="att-card-value" data-att-overview="present">{{ $overview['present'] ?? 0 }}</div></div>
                    <div class="att-card-icon"><i class="mdi mdi-account-check"></i></div>
                </div>
            </div>
        </div>
        <div class="col-6 col-md-4 col-xl-2">
            <div class="att-card">
                <div class="d-flex justify-content-between align-items-start">
                    <div><div class="att-card-label">Late</div><div class="att-card-value" data-att-overview="late">{{ $overview['late'] ?? 0 }}</div></div>
                    <div class="att-card-icon text-warning"><i class="mdi mdi-clock-alert"></i></div>
                </div>
            </div>
        </div>
        <div class="col-6 col-md-4 col-xl-2">
            <div class="att-card">
                <div class="d-flex justify-content-between align-items-start">
                    <div><div class="att-card-label">Absent</div><div class="att-card-value" data-att-overview="absent">{{ $overview['absent'] ?? 0 }}</div></div>
                    <div class="att-card-icon text-danger"><i class="mdi mdi-account-off"></i></div>
                </div>
            </div>
        </div>
        <div class="col-6 col-md-4 col-xl-2">
            <div class="att-card">
                <div class="d-flex justify-content-between align-items-start">
                    <div><div class="att-card-label">Incomplete</div><div class="att-card-value" data-att-overview="incomplete">{{ $overview['incomplete'] ?? 0 }}</div></div>
                    <div class="att-card-icon text-info"><i class="mdi mdi-timer-sand"></i></div>
                </div>
            </div>
        </div>
        <div class="col-6 col-md-4 col-xl-2">
            <div class="att-card">
                <div class="d-flex justify-content-between align-items-start">
                    <div><div class="att-card-label">On leave</div><div class="att-card-value" data-att-overview="on_leave">{{ $overview['on_leave'] ?? 0 }}</div></div>
                    <div class="att-card-icon text-primary"><i class="mdi mdi-beach"></i></div>
                </div>
            </div>
        </div>
        <div class="col-6 col-md-4 col-xl-2">
            <div class="att-card">
                <div class="d-flex justify-content-between align-items-start">
                    <div><div class="att-card-label">Total staff</div><div class="att-card-value" data-att-overview="total_staff">{{ $overview['total_staff'] ?? 0 }}</div></div>
                    <div class="att-card-icon"><i class="mdi mdi-account-group"></i></div>
                </div>
            </div>
        </div>
    </div>

    <div class="att-card">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
            <div>
                <h5 class="mb-0 fw-semibold"><i class="mdi mdi-alert-circle-outline mr-1"></i>Exceptions</h5>
                <small class="text-muted">Late, incomplete, half-day, absent and on-leave staff for the selected date.</small>
            </div>
            <div class="d-flex align-items-center gap-2">
                <span class="badge bg-secondary" id="att-exceptions-count">0</span>
                @can('attendance.adjust')
                <a href="{{ route('hr.attendance.corrections') }}" class="btn btn-sm btn-outline-primary">
                    <i class="mdi mdi-clipboard-check-outline mr-1"></i>Corrections
                    <span class="badge bg-danger ms-1" data-att-pending-corrections>{{ $pendingCorrections }}</span>
                </a>
                @endcan
            </div>
        </div>
        <div class="table-responsive">
            <table class="att-table">
                <thead>
                    <tr>
                        <th>Staff Name</th><th>Employee ID</th><th>Unit</th><th>Status</th>
                        <th>First In</th><th>Last Out</th><th>Late (mins)</th><th>Action</th>
                    </tr>
                </thead>
                <tbody id="att-exceptions-body">
                    <tr><td colspan="8" class="att-empty">Loading…</td></tr>
                </tbody>
            </table>
        </div>
    </div>

    @include('admin.hr.attendance.partials._detail-modal')
</div>
@endsection

@section('scripts')
<script>
    window.ATTENDANCE_CONFIG = {
        date: @json($date),
        overviewUrl: @json(route('hr.attendance.overview')),
        exceptionsUrl: @json(route('hr.attendance.exceptions')),
        staffEventsUrl: @json(route('hr.attendance.staff-events', ['staff' => '__ID__'])),
        adjustUrl: @json(route('hr.attendance.adjust'))
    };
</script>
<script src="{{ versioned_asset('js/attendance-workbench.js') }}"></script>
@endsection
