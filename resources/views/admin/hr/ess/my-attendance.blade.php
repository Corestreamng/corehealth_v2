@extends('admin.layouts.app')

@section('title', 'ESS - My Attendance')

@section('style')
<link rel="stylesheet" href="{{ versioned_asset('css/attendance.css') }}">
@endsection

@section('content')
<div class="container-fluid">
    <div class="att-header">
        <div>
            <h3 class="mb-1"><i class="mdi mdi-fingerprint mr-2"></i>My Attendance</h3>
            <p class="text-muted mb-0">Clock in and out, review your monthly attendance and request corrections.</p>
        </div>
        <div class="d-flex align-items-center gap-2">
            <input type="month" class="form-control form-control-sm" id="my-att-month" value="{{ $month }}" aria-label="Attendance month">
            <button type="button" class="btn btn-outline-secondary btn-sm" id="my-att-refresh"><i class="mdi mdi-refresh mr-1"></i>Refresh</button>
        </div>
    </div>

    <div id="my-att-message" class="alert d-none" role="alert"></div>

    <div class="row g-3 mb-4">
        <div class="col-lg-5">
            <div class="att-clock-panel h-100">
                <div class="small text-uppercase opacity-75">Today</div>
                <div class="att-clock-time" id="my-att-since">
                    {{ $today['status'] === 'clocked_in' ? 'Since ' . ($today['clocked_in_since'] ?? '—') : ($today['first_in_at'] ? 'First in ' . $today['first_in_at'] . ($today['last_out_at'] ? ' · Last out ' . $today['last_out_at'] : '') : 'Not clocked in yet') }}
                </div>
                <div class="att-clock-status">
                    <span id="my-att-status"><span class="att-badge att-badge-{{ $today['status'] }}">{{ $today['status_label'] }}</span></span>
                    <span id="my-att-status-label" class="d-none">{{ $today['status_label'] }}</span>
                    · {{ \Carbon\Carbon::parse($today['date'])->format('l, j F Y') }}
                </div>
                <div class="att-clock-actions">
                    <button type="button" class="btn btn-light att-btn-clock" id="my-att-clock-in" @if($today['status'] === 'clocked_in') disabled @endif>
                        <i class="mdi mdi-login mr-1"></i>Clock In
                    </button>
                    <button type="button" class="btn btn-outline-light att-btn-clock" id="my-att-clock-out" @if($today['status'] !== 'clocked_in') disabled @endif>
                        <i class="mdi mdi-logout mr-1"></i>Clock Out
                    </button>
                </div>
            </div>
        </div>
        <div class="col-lg-7">
            <div class="row g-3 h-100">
                <div class="col-6 col-md-4">
                    <div class="att-card">
                        <div class="att-card-label">Days present</div>
                        <div class="att-card-value" id="my-att-days-present">{{ $summary['days_present'] ?? 0 }}</div>
                    </div>
                </div>
                <div class="col-6 col-md-4">
                    <div class="att-card">
                        <div class="att-card-label">Days late</div>
                        <div class="att-card-value" id="my-att-days-late">{{ $summary['days_late'] ?? 0 }}</div>
                    </div>
                </div>
                <div class="col-6 col-md-4">
                    <div class="att-card">
                        <div class="att-card-label">Days absent</div>
                        <div class="att-card-value" id="my-att-days-absent">{{ $summary['days_absent'] ?? 0 }}</div>
                    </div>
                </div>
                <div class="col-6 col-md-4">
                    <div class="att-card">
                        <div class="att-card-label">On leave</div>
                        <div class="att-card-value" id="my-att-days-leave">{{ $summary['days_on_leave'] ?? 0 }}</div>
                    </div>
                </div>
                <div class="col-6 col-md-4">
                    <div class="att-card">
                        <div class="att-card-label">Total hours</div>
                        <div class="att-card-value" id="my-att-total-hours">{{ intdiv((int) ($summary['total_minutes'] ?? 0), 60) }}h {{ (int) ($summary['total_minutes'] ?? 0) % 60 }}m</div>
                    </div>
                </div>
                <div class="col-12 col-md-4">
                    <div class="att-card">
                        <div class="att-card-label">Today total</div>
                        <div class="att-card-value" id="my-att-total">{{ $today['last_out_at'] ? $today['status_label'] : '—' }}</div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="att-card mb-4">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
            <div>
                <h5 class="mb-0 fw-semibold"><i class="mdi mdi-calendar-month-outline mr-1"></i>Monthly attendance</h5>
                <small class="text-muted">Daily summary for the selected month.</small>
            </div>
            @can('ess.attendance.request-correction')
            <button type="button" class="btn btn-outline-primary btn-sm" data-bs-toggle="modal" data-bs-target="#my-att-correction-modal">
                <i class="mdi mdi-file-document-edit-outline mr-1"></i>Request correction
            </button>
            @endcan
        </div>
        <div class="table-responsive">
            <table class="att-table">
                <thead>
                    <tr><th>Date</th><th>Status</th><th>First In</th><th>Last Out</th><th>Total</th><th>Late</th><th>Action</th></tr>
                </thead>
                <tbody id="my-att-records">
                    <tr><td colspan="7" class="att-empty">Loading…</td></tr>
                </tbody>
            </table>
        </div>
    </div>

    @if($corrections->count())
    <div class="att-card">
        <h5 class="fw-semibold mb-3"><i class="mdi mdi-history mr-1"></i>My correction requests</h5>
        <div class="table-responsive">
            <table class="att-table">
                <thead>
                    <tr><th>Work date</th><th>Type</th><th>Proposed value</th><th>Reason</th><th>Status</th><th>Submitted</th></tr>
                </thead>
                <tbody>
                    @foreach($corrections as $correction)
                    <tr>
                        <td>{{ $correction->work_date?->format('Y-m-d') }}</td>
                        <td>{{ \App\Models\Attendance\AttendanceCorrection::types()[$correction->correction_type] ?? ucfirst((string) $correction->correction_type) }}</td>
                        <td>{{ $correction->proposed_value ?: '—' }}</td>
                        <td>{{ $correction->reason }}</td>
                        <td><span class="att-badge att-badge-{{ $correction->status }}">{{ ucfirst($correction->status) }}</span></td>
                        <td>{{ $correction->created_at?->format('d M Y H:i') }}</td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
    @endif

    @can('ess.attendance.request-correction')
    <div class="modal fade" id="my-att-correction-modal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="mdi mdi-file-document-edit-outline mr-1"></i>Request attendance correction</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <form id="my-att-correction-form">
                    <div class="modal-body">
                        <div class="mb-3">
                            <label class="form-label fw-semibold" for="my-att-corr-date">Work date <span class="text-danger">*</span></label>
                            <input type="date" class="form-control" id="my-att-corr-date" name="work_date" max="{{ now()->toDateString() }}" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-semibold" for="my-att-corr-type">Issue type</label>
                            <select class="form-select" id="my-att-corr-type" name="correction_type">
                                @foreach($types as $key => $label)
                                <option value="{{ $key }}">{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-semibold" for="my-att-corr-value">Correct time / value</label>
                            <input type="text" class="form-control" id="my-att-corr-value" name="proposed_value" maxlength="120" placeholder="e.g. 08:05 or replacement date">
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-semibold" for="my-att-corr-reason">What happened? <span class="text-danger">*</span></label>
                            <textarea class="form-control" id="my-att-corr-reason" name="reason" rows="3" minlength="5" maxlength="1000" required placeholder="Explain the missing or incorrect attendance record"></textarea>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary">Submit to HR</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    @endcan
</div>
@endsection

@section('scripts')
<script>
    window.MY_ATTENDANCE_CONFIG = {
        month: @json($month),
        todayUrl: @json(route('hr.ess.my-attendance.today')),
        dataUrl: @json(route('hr.ess.my-attendance.data')),
        clockInUrl: @json(route('hr.ess.my-attendance.clock-in')),
        clockOutUrl: @json(route('hr.ess.my-attendance.clock-out')),
        correctionUrl: @json(route('hr.ess.my-attendance.correction'))
    };
</script>
<script src="{{ versioned_asset('js/my-attendance.js') }}"></script>
@endsection
