@extends('admin.layouts.app')

@section('title', 'Attendance Terminals')
@section('page_name', 'Human Resources')
@section('subpage_name', 'Attendance')

@section('style')
<link rel="stylesheet" href="{{ versioned_asset('css/attendance.css') }}">
@endsection

@section('content')
<div class="container-fluid" id="attendance-terminals">
    @include('admin.hr.partials.hr-subnav')

    <div class="att-header">
        <div>
            <h3 class="mb-1"><i class="mdi mdi-devices mr-2"></i>Attendance Terminals</h3>
            <p class="text-muted mb-0">Register the staff app kiosk or a web clock point and manage terminal tokens.</p>
        </div>
        <button type="button" class="btn btn-primary btn-sm att-btn-clock" data-bs-toggle="modal" data-bs-target="#att-terminal-modal">
            <i class="mdi mdi-plus mr-1"></i>Register terminal
        </button>
    </div>

    <div id="att-message" class="alert d-none" role="alert"></div>

    <div class="att-card">
        <div class="table-responsive">
            <table class="att-table">
                <thead>
                    <tr><th>Terminal</th><th>Terminal code</th><th>Platform</th><th>Status</th><th>Last seen</th><th>Actions</th></tr>
                </thead>
                <tbody id="att-terminals-body">
                    @forelse($terminals as $terminal)
                    <tr>
                        <td>
                            <strong>{{ $terminal->name }}</strong>
                            @if($terminal->location_note)<div class="text-muted small">{{ $terminal->location_note }}</div>@endif
                        </td>
                        <td><code>{{ $terminal->terminal_code }}</code></td>
                        <td>{{ \App\Models\Attendance\AttendanceTerminal::platforms()[$terminal->platform] ?? ucfirst((string) $terminal->platform) }}</td>
                        <td>
                            @if($terminal->is_active)
                                <span class="att-badge att-badge-active">Active</span>
                            @else
                                <span class="att-badge att-badge-revoked">Revoked</span>
                            @endif
                        </td>
                        <td>{{ $terminal->last_seen_at?->toDateTimeString() ?? '—' }}</td>
                        <td class="text-nowrap">
                            <button type="button" class="btn btn-sm btn-outline-primary att-reissue-terminal mr-1" data-id="{{ $terminal->id }}">Reissue</button>
                            @if($terminal->is_active)
                            <button type="button" class="btn btn-sm btn-outline-danger att-revoke-terminal" data-id="{{ $terminal->id }}">Revoke</button>
                            @endif
                        </td>
                    </tr>
                    @empty
                    <tr><td colspan="6" class="att-empty">No terminals registered yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="modal fade" id="att-terminal-modal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="mdi mdi-devices mr-1"></i>Register terminal</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <form id="att-terminal-form">
                    <div class="modal-body">
                        <div class="mb-3">
                            <label class="form-label fw-semibold" for="att-terminal-name">Terminal name <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" id="att-terminal-name" name="name" required maxlength="120" placeholder="Main Gate Kiosk">
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-semibold" for="att-terminal-platform">Platform</label>
                            <select class="form-select" id="att-terminal-platform" name="platform">
                                <option value="android">Android</option>
                                <option value="windows">Windows</option>
                                <option value="web">Web</option>
                                <option value="unknown">Unknown</option>
                            </select>
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-semibold" for="att-terminal-location">Location note</label>
                            <input type="text" class="form-control" id="att-terminal-location" name="location_note" maxlength="255" placeholder="Reception entrance">
                        </div>
                        <div class="alert alert-info small mb-0">The terminal code and token are generated once. Copy them into the staff app terminal setup screen.</div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary">Register</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <div class="modal fade" id="att-token-modal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="att-token-modal-title">Terminal credentials</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body" id="att-token-modal-body"></div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-primary" data-bs-dismiss="modal">Done</button>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection

@section('scripts')
<script>
    window.ATTENDANCE_CONFIG = {
        terminalsUrl: @json(route('hr.attendance.terminals')),
        terminalsStore: @json(route('hr.attendance.terminals.store')),
        terminalReissue: @json(route('hr.attendance.terminals.reissue', ['terminal' => '__ID__'])),
        terminalRevoke: @json(route('hr.attendance.terminals.revoke', ['terminal' => '__ID__']))
    };
</script>
<script src="{{ versioned_asset('js/attendance-workbench.js') }}"></script>
@endsection
