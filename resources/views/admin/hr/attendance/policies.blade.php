@extends('admin.layouts.app')

@section('title', 'Attendance Policies')
@section('page_name', 'Human Resources')
@section('subpage_name', 'Attendance')

@section('style')
<link rel="stylesheet" href="{{ versioned_asset('css/attendance.css') }}">
@endsection

@section('content')
<div class="container-fluid">
    @include('admin.hr.partials.hr-subnav')

    <div class="att-header">
        <div>
            <h3 class="mb-1"><i class="mdi mdi-clock-cog mr-2"></i>Attendance Policy</h3>
            <p class="text-muted mb-0">Expected working hours, grace period and half-day threshold.</p>
        </div>
        <a href="{{ route('hr.attendance.index') }}" class="btn btn-outline-secondary btn-sm"><i class="mdi mdi-arrow-left mr-1"></i>Dashboard</a>
    </div>

    <div id="att-message" class="alert d-none" role="alert"></div>

    <div class="row">
        <div class="col-lg-7">
            <div class="att-card">
                <form id="att-policy-form">
                    <div class="mb-3">
                        <label class="form-label fw-semibold" for="att-policy-name">Policy name</label>
                        <input type="text" class="form-control" id="att-policy-name" name="name" value="{{ $policy->name }}" maxlength="120">
                    </div>
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label fw-semibold" for="att-expected-in">Expected clock-in <span class="text-danger">*</span></label>
                            <input type="time" class="form-control" id="att-expected-in" name="expected_in_time" value="{{ substr((string) $policy->expected_in_time, 0, 5) }}" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold" for="att-expected-out">Expected clock-out <span class="text-danger">*</span></label>
                            <input type="time" class="form-control" id="att-expected-out" name="expected_out_time" value="{{ substr((string) $policy->expected_out_time, 0, 5) }}" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold" for="att-grace">Grace period (minutes) <span class="text-danger">*</span></label>
                            <input type="number" class="form-control" id="att-grace" name="grace_period_minutes" min="0" max="240" value="{{ $policy->grace_period_minutes }}" required>
                            <small class="text-muted">Arrivals after expected in-time plus grace are marked late.</small>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold" for="att-half-day">Half-day threshold (minutes) <span class="text-danger">*</span></label>
                            <input type="number" class="form-control" id="att-half-day" name="min_half_day_minutes" min="30" max="720" value="{{ $policy->min_half_day_minutes }}" required>
                            <small class="text-muted">Minimum worked minutes to count as a half day.</small>
                        </div>
                    </div>
                    <div class="mt-4 d-flex justify-content-between align-items-center flex-wrap gap-2">
                        <small class="text-muted"><i class="mdi mdi-information-outline mr-1"></i>Changes apply when summaries are next recomputed.</small>
                        @can('attendance.policy.manage')
                        <button type="submit" class="btn btn-primary att-btn-clock"><i class="mdi mdi-content-save mr-1"></i>Save policy</button>
                        @endcan
                    </div>
                </form>
            </div>
        </div>
        <div class="col-lg-5 mt-4 mt-lg-0">
            <div class="att-card">
                <h5 class="fw-semibold mb-3"><i class="mdi mdi-help-circle-outline mr-1"></i>How late and status are calculated</h5>
                <div class="d-flex justify-content-between border-bottom py-2"><span>Expected clock-in</span><strong>{{ substr((string) $policy->expected_in_time, 0, 5) }}</strong></div>
                <div class="d-flex justify-content-between border-bottom py-2"><span>Grace period</span><strong>{{ $policy->grace_period_minutes }} min</strong></div>
                <div class="d-flex justify-content-between border-bottom py-2"><span>Late threshold</span><strong>{{ \Carbon\Carbon::parse($policy->expected_in_time)->addMinutes($policy->grace_period_minutes)->format('H:i') }}</strong></div>
                <div class="d-flex justify-content-between py-2"><span>Half-day minimum</span><strong>{{ $policy->min_half_day_minutes }} min</strong></div>
                <p class="text-muted small mb-0 mt-3">Raw punch events are never edited or deleted. Corrections void events and keep an audit trail.</p>
            </div>
        </div>
    </div>
</div>
@endsection

@section('scripts')
<script>
    window.ATTENDANCE_CONFIG = {
        policyUrl: @json(route('hr.attendance.policies.update')),
        policyDataUrl: @json(route('hr.attendance.policies'))
    };
</script>
<script src="{{ versioned_asset('js/attendance-workbench.js') }}"></script>
@endsection
