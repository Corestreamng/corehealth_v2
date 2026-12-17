@extends('admin.layouts.app')

@section('title', 'Attendance Terminal')
@section('page_name', 'Attendance')
@section('subpage_name', 'Terminal')

@section('style')
<link rel="stylesheet" href="{{ versioned_asset('css/attendance.css') }}">
@endsection

@section('content')
<div class="container-fluid">
    <div class="att-terminal-kiosk">
        <div class="att-card">
            <div class="att-kiosk-icon mb-3"><i class="mdi mdi-fingerprint"></i></div>
            <h3 class="fw-bold mb-2">CoreHealth Attendance Terminal</h3>
            <p class="text-muted mb-4">Staff clock-in and clock-out run inside the CoreHealth staff mobile app on a registered terminal. This page confirms your terminal account is active.</p>
            <div class="alert alert-success mb-4"><i class="mdi mdi-check-circle mr-1"></i>Signed in as an attendance terminal.</div>
            <div class="text-start mb-4">
                <div class="fw-semibold mb-2">To start clocking staff:</div>
                <ol class="text-muted small mb-0">
                    <li>Open the CoreHealth Staff app on the tablet or desktop kiosk.</li>
                    <li>Choose <strong>Attendance Terminal</strong> on the sign-in screen.</li>
                    <li>Enter the server URL, terminal code and token issued by HR under Attendance &rarr; Terminals.</li>
                    <li>Staff verify with their enrolled fingerprint or employee ID fallback.</li>
                </ol>
            </div>
            <a href="{{ route('hr.ess.my-attendance') }}" class="btn btn-outline-primary btn-sm" style="display:none;">My attendance</a>
        </div>
    </div>
</div>
@endsection
