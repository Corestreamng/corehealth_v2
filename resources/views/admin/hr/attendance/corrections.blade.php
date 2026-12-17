@extends('admin.layouts.app')

@section('title', 'Attendance Corrections')
@section('page_name', 'Human Resources')
@section('subpage_name', 'Attendance')

@section('style')
<link rel="stylesheet" href="{{ versioned_asset('css/attendance.css') }}">
@endsection

@section('content')
<div class="container-fluid" id="attendance-corrections">
    @include('admin.hr.partials.hr-subnav')

    <div class="att-header">
        <div>
            <h3 class="mb-1"><i class="mdi mdi-clipboard-check-outline mr-2"></i>Attendance Correction Requests</h3>
            <p class="text-muted mb-0">Review correction requests raised by staff from ESS.</p>
        </div>
        <a href="{{ route('hr.attendance.index') }}" class="btn btn-outline-secondary btn-sm"><i class="mdi mdi-arrow-left mr-1"></i>Dashboard</a>
    </div>

    <div id="att-message" class="alert d-none" role="alert"></div>

    <div class="att-toolbar">
        @foreach($statuses as $key => $label)
            <a href="{{ route('hr.attendance.corrections', ['status' => $key]) }}" class="btn btn-sm {{ $status === $key ? 'btn-primary' : 'btn-outline-secondary' }}">{{ $label }}</a>
        @endforeach
    </div>

    <div class="att-card">
        <div class="table-responsive">
            <table class="att-table">
                <thead>
                    <tr><th>Staff</th><th>Work date</th><th>Type</th><th>Proposed value</th><th>Reason</th><th>Status</th><th>Action</th></tr>
                </thead>
                <tbody>
                    @forelse($corrections as $correction)
                    <tr>
                        <td>
                            <strong>{{ $correction->staff?->user?->surname }} {{ $correction->staff?->user?->firstname }} {{ $correction->staff?->user?->othername }}</strong>
                            <div class="text-muted small">{{ $correction->staff?->employee_id }}</div>
                        </td>
                        <td>{{ $correction->work_date?->format('Y-m-d') }}</td>
                        <td>{{ \App\Models\Attendance\AttendanceCorrection::types()[$correction->correction_type] ?? ucfirst((string) $correction->correction_type) }}</td>
                        <td>{{ $correction->proposed_value ?: '—' }}</td>
                        <td style="max-width: 280px;">{{ $correction->reason }}</td>
                        <td>
                            <span class="att-badge att-badge-{{ $correction->status }}">{{ ucfirst($correction->status) }}</span>
                            @if($correction->review_notes)<div class="text-muted small mt-1">{{ $correction->review_notes }}</div>@endif
                        </td>
                        <td>
                            @if($correction->status === 'pending')
                            <button type="button" class="btn btn-sm btn-outline-primary att-review-correction"
                                data-id="{{ $correction->id }}"
                                data-staff="{{ trim(($correction->staff?->user?->surname ?? '') . ' ' . ($correction->staff?->user?->firstname ?? '')) }}"
                                data-date="{{ $correction->work_date?->format('Y-m-d') }}"
                                data-type="{{ \App\Models\Attendance\AttendanceCorrection::types()[$correction->correction_type] ?? $correction->correction_type }}"
                                data-proposed="{{ $correction->proposed_value }}"
                                data-reason="{{ $correction->reason }}">
                                <i class="mdi mdi-gavel mr-1"></i>Review
                            </button>
                            @else
                            <small class="text-muted">Reviewed {{ $correction->reviewed_at?->format('d M Y H:i') ?? '' }}</small>
                            @endif
                        </td>
                    </tr>
                    @empty
                    <tr><td colspan="7" class="att-empty">No {{ $status }} correction requests.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($corrections->hasPages())
        <div class="mt-3">{{ $corrections->links() }}</div>
        @endif
    </div>

    <div class="modal fade" id="att-correction-modal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="mdi mdi-gavel mr-1"></i>Review correction</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <form id="att-correction-form">
                    <div class="modal-body">
                        <div id="att-correction-info" class="mb-3"></div>
                        <div class="mb-3">
                            <label class="form-label fw-semibold" for="att-correction-decision">Decision <span class="text-danger">*</span></label>
                            <select class="form-select" id="att-correction-decision" name="decision" required>
                                <option value="approved">Approve</option>
                                <option value="rejected">Reject</option>
                            </select>
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-semibold" for="att-correction-notes">Review notes</label>
                            <textarea class="form-control" id="att-correction-notes" name="review_notes" rows="3" placeholder="Optional note for HR records"></textarea>
                        </div>
                        <div class="alert alert-warning small mb-0">Approving records the decision for audit. HR still records any resulting adjustment from the day detail panel.</div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary">Submit decision</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>
@endsection

@section('scripts')
<script>
    window.ATTENDANCE_CONFIG = {
        correctionReview: @json(route('hr.attendance.corrections.review', ['correction' => '__ID__']))
    };
</script>
<script src="{{ versioned_asset('js/attendance-workbench.js') }}"></script>
@endsection
