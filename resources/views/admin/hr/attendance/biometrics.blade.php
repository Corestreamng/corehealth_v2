@extends('admin.layouts.app')

@section('title', 'Fingerprint Enrollment — HR Attendance')
@section('page_name', 'Human Resources')
@section('subpage_name', 'Fingerprint Enrollment')

@section('style')
<link rel="stylesheet" href="{{ versioned_asset('css/attendance.css') }}">
@endsection

@section('content')
<div class="container-fluid" id="hr-attendance-biometrics-hub">
    @include('admin.hr.partials.hr-subnav')

    <div class="att-header">
        <div>
            <h3 class="mb-1"><i class="mdi mdi-fingerprint mr-2"></i>Fingerprint Enrollment</h3>
            <p class="text-muted mb-0">Enroll, re-enroll, or remove staff biometric templates via WebUSB scanner or Native client.</p>
        </div>
        <div class="att-toolbar mb-0">
            <span class="badge bg-primary text-white px-3 py-2">{{ $enrolledCount }} / {{ $totalStaffCount }} Enrolled</span>
            @hasanyrole('ATTENDANCE|HR MANAGER|ADMIN|SUPERADMIN')
            <a href="{{ route('hr.attendance.terminal') }}" class="btn btn-outline-dark btn-sm att-btn-clock">
                <i class="mdi mdi-fingerprint mr-1"></i>Open Terminal
            </a>
            @endhasanyrole
            <a href="{{ route('hr.attendance.index') }}" class="btn btn-outline-secondary btn-sm att-btn-clock">
                <i class="mdi mdi-arrow-left mr-1"></i>Attendance Dashboard
            </a>
        </div>
    </div>

    <div class="att-card">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
            <div class="input-group" style="max-width: 380px;">
                <input type="text" class="form-control form-control-sm" id="bio-hub-search" placeholder="Search staff by name, employee ID, or unit…">
                <button type="button" class="btn btn-outline-secondary btn-sm" id="bio-hub-search-btn">Search</button>
            </div>
            <div class="btn-group btn-group-sm" role="group">
                <button type="button" class="btn btn-outline-primary active" data-bio-filter="all">All</button>
                <button type="button" class="btn btn-outline-primary" data-bio-filter="enrolled">Enrolled</button>
                <button type="button" class="btn btn-outline-primary" data-bio-filter="pending">Pending</button>
            </div>
        </div>

        <div class="table-responsive">
            <table class="att-table" id="bio-hub-table">
                <thead>
                    <tr>
                        <th>Staff Member</th>
                        <th>Employee ID</th>
                        <th>Department / Unit</th>
                        <th>Fingerprint Status</th>
                        <th>SDK / Enrolled</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody id="bio-hub-body">
                    <tr><td colspan="6" class="att-empty">Loading staff directory…</td></tr>
                </tbody>
            </table>
        </div>
    </div>
</div>

@include('admin.hr.attendance.partials._biometric-modal', ['defaultName' => 'Staff Member'])
@endsection

@section('scripts')
<script>
    window.STAFF_BIOMETRICS_CONFIG = {
        staffId: null,
        enrollUrlTemplate: @json(route('hr.attendance.biometrics.enroll', ['staff' => 0])),
        removeUrlTemplate: @json(route('hr.attendance.biometrics.remove', ['staff' => 0])),
        staffListUrl: @json(route('hr.attendance.biometrics.staff-data')),
        extractUrl: @json(route('hr.attendance.biometrics.extract')),
        mergeUrl: @json(route('hr.attendance.biometrics.merge'))
    };
</script>
<script src="{{ versioned_asset('js/webusb-zkteco.js') }}"></script>
<script src="{{ versioned_asset('js/staff-biometrics.js') }}"></script>
@endsection
