@extends('admin.layouts.app')

@section('title', 'Attendance — Staff Monthly')
@section('page_name', 'Human Resources')
@section('subpage_name', 'Attendance')

@section('style')
<link rel="stylesheet" href="{{ versioned_asset('css/attendance.css') }}">
@endsection

@section('content')
<div class="container-fluid" id="attendance-staff-monthly">
    @include('admin.hr.partials.hr-subnav')

    <div class="att-header">
        <div>
            <h3 class="mb-1"><i class="mdi mdi-calendar-month-outline mr-2"></i>Staff Monthly Attendance</h3>
            <p class="text-muted mb-0">Month-to-date totals for every active staff member.</p>
        </div>
        <a href="{{ route('hr.attendance.index') }}" class="btn btn-outline-secondary btn-sm"><i class="mdi mdi-arrow-left mr-1"></i>Dashboard</a>
    </div>

    <div id="att-message" class="alert d-none" role="alert"></div>

    <div class="att-card mb-4">
        <div class="att-toolbar mb-0">
            <div>
                <label for="att-month">Month</label>
                <input type="month" class="form-control form-control-sm" id="att-month" value="{{ $month }}">
            </div>
            <div>
                <label for="att-status">Status focus</label>
                <select class="form-select form-select-sm" id="att-status">
                    <option value="">All staff</option>
                    <option value="late">Has late days</option>
                    <option value="absent">Has absent days</option>
                    <option value="incomplete">Has incomplete days</option>
                    <option value="on_leave">Has leave days</option>
                </select>
            </div>
            <div>
                <label for="att-unit">Unit</label>
                <select class="form-select form-select-sm" id="att-unit">
                    <option value="">All units</option>
                    @foreach($units as $unit)
                        <option value="{{ $unit->id }}">{{ $unit->name }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="att-cadre">Cadre</label>
                <select class="form-select form-select-sm" id="att-cadre">
                    <option value="">All cadres</option>
                    @foreach($cadres as $cadre)
                        <option value="{{ $cadre->id }}">{{ $cadre->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="ms-md-auto d-flex gap-2">
                <button type="button" class="btn btn-primary btn-sm att-btn-clock" id="att-monthly-load"><i class="mdi mdi-refresh mr-1"></i>Apply</button>
                <a href="{{ route('hr.attendance.staff-monthly.export', ['month' => $month]) }}" class="btn btn-outline-success btn-sm att-btn-clock" id="att-monthly-export"><i class="mdi mdi-download mr-1"></i>Export CSV</a>
            </div>
        </div>
    </div>

    <div class="att-card">
        <div class="d-flex justify-content-between align-items-center mb-3">
            <h5 class="mb-0 fw-semibold"><i class="mdi mdi-account-multiple-outline mr-1"></i>Monthly totals</h5>
            <span class="badge bg-secondary" id="att-monthly-count">0</span>
        </div>
        <div class="table-responsive">
            <table class="att-table">
                <thead>
                    <tr>
                        <th>Employee ID</th><th>Name</th><th>Unit</th><th>Present</th><th>Late</th>
                        <th>Half Day</th><th>Incomplete</th><th>Absent</th><th>On Leave</th>
                        <th>Total Minutes</th><th>Total Hours</th><th>Action</th>
                    </tr>
                </thead>
                <tbody id="att-monthly-body">
                    <tr><td colspan="12" class="att-empty">Loading…</td></tr>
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
        month: @json($month),
        date: @json(now()->toDateString()),
        overviewUrl: @json(route('hr.attendance.overview')),
        exceptionsUrl: @json(route('hr.attendance.exceptions')),
        staffMonthlyData: @json(route('hr.attendance.staff-monthly.data')),
        staffMonthlyExport: @json(route('hr.attendance.staff-monthly.export')),
        staffEventsUrl: @json(route('hr.attendance.staff-events', ['staff' => '__ID__'])),
        adjustUrl: @json(route('hr.attendance.adjust'))
    };
</script>
<script src="{{ versioned_asset('js/attendance-workbench.js') }}"></script>
@endsection
