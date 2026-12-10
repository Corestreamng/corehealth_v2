@extends('admin.layouts.app')

@section('content')
<div class="container-fluid pb-4">
    <!-- Page Header & Live Search -->
    <div class="hc-page-header">
        <div>
            <h3 class="mb-1 font-weight-bold" style="color: var(--hospital-primary, #011b33);">Hospital Configuration</h3>
            <p class="text-muted mb-0">Find any setting instantly and save each category independently</p>
        </div>

        <div class="hc-search-wrap">
            <i class="mdi mdi-magnify hc-search-icon"></i>
            <input type="text" id="config-search" class="hc-search-input"
                   placeholder="Search settings (e.g. auto bill, smtp, wecare, consent)..."
                   autocomplete="off" aria-label="Search hospital configuration settings">
            <div class="hc-search-meta">
                <span id="hc-search-count" class="badge badge-primary d-none">0 matches</span>
                <button type="button" id="hc-search-clear" class="btn btn-sm btn-light border d-none" title="Clear search">
                    <i class="mdi mdi-close"></i>
                </button>
                <span class="hc-search-kbd" title="Press / or Ctrl+K to search">/</span>
            </div>
        </div>
    </div>

    @if(session('success'))
        <div class="alert alert-success alert-dismissible fade show" role="alert" style="border-radius: 8px; border-left: 4px solid #28a745;">
            <i class="mdi mdi-check-circle mr-2"></i>{{ session('success') }}
            <button type="button" class="close" data-dismiss="alert" aria-label="Close"><span aria-hidden="true">&times;</span></button>
        </div>
    @endif

    @if($errors->any())
        <div class="alert alert-danger alert-dismissible fade show" role="alert" style="border-radius: 8px; border-left: 4px solid #dc3545;">
            <strong><i class="mdi mdi-alert-circle mr-1"></i>Please fix the following errors:</strong>
            <ul class="mb-0 mt-1 pl-3">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
            <button type="button" class="close" data-dismiss="alert" aria-label="Close"><span aria-hidden="true">&times;</span></button>
        </div>
    @endif

    <!-- Empty Search State -->
    <div id="hc-search-empty" class="alert alert-light border text-center py-4 d-none">
        <i class="mdi mdi-magnify-close mdi-36px text-muted d-block mb-2"></i>
        <h6 class="font-weight-bold mb-1">No matching settings found</h6>
        <p class="text-muted small mb-2">Try another keyword such as <code>billing</code>, <code>lab</code>, <code>smtp</code>, <code>wecare</code>, or <code>consent</code>.</p>
        <button type="button" id="hc-search-reset-btn" class="btn btn-sm btn-outline-primary">Clear Search</button>
    </div>

    <!-- Settings Workspace Shell -->
    <div class="hc-shell">
        @php
            $navCategories = [
                ['key' => 'branding', 'label' => 'Hospital & Branding', 'icon' => 'mdi-domain'],
                ['key' => 'clinical', 'label' => 'Clinical & Admissions', 'icon' => 'mdi-stethoscope'],
                ['key' => 'billing', 'label' => 'Billing, Orders & Walk-In', 'icon' => 'mdi-cash-register'],
                ['key' => 'diagnostics_pharmacy', 'label' => 'Lab, Imaging & Pharmacy', 'icon' => 'mdi-flask-outline'],
                ['key' => 'printing_locale', 'label' => 'Printing & Localization', 'icon' => 'mdi-printer-pos'],
                ['key' => 'comms', 'label' => 'Email & Notifications', 'icon' => 'mdi-email-send-outline'],
                ['key' => 'ai', 'label' => 'AI & LLM Gateway', 'icon' => 'mdi-robot-outline'],
                ['key' => 'integrations', 'label' => 'Integrations & SDK', 'icon' => 'mdi-connection'],
                ['key' => 'system', 'label' => 'System & Backups', 'icon' => 'mdi-server-security'],
            ];
        @endphp

        <!-- Sticky Category Rail -->
        <nav class="hc-rail" aria-label="Hospital Configuration Categories">
            @foreach($navCategories as $idx => $cat)
                <button type="button" class="hc-rail-btn {{ $idx === 0 ? 'active' : '' }}" data-category="{{ $cat['key'] }}">
                    <span class="hc-rail-label">
                        <i class="mdi {{ $cat['icon'] }}"></i>
                        <span>{{ $cat['label'] }}</span>
                    </span>
                    <span class="d-flex align-items-center gap-1">
                        <span class="hc-rail-dirty" title="Unsaved changes"></span>
                        <span class="hc-rail-badge hc-rail-match-count"></span>
                    </span>
                </button>
            @endforeach
        </nav>

        <!-- Category Panels -->
        <div class="hc-canvas">
            @include('admin.hospital-config.partials._cat_branding')
            @include('admin.hospital-config.partials._cat_clinical')
            @include('admin.hospital-config.partials._cat_billing')
            @include('admin.hospital-config.partials._cat_diagnostics_pharmacy')
            @include('admin.hospital-config.partials._cat_printing_locale')
            @include('admin.hospital-config.partials._cat_comms')
            @include('admin.hospital-config.partials._cat_ai')
            @include('admin.hospital-config.partials._cat_integrations')
            @include('admin.hospital-config.partials._cat_system')
        </div>
    </div>
</div>

@include('admin.hospital-config.partials._modals')

<link rel="stylesheet" href="{{ versioned_asset('css/hospital-config.css') }}">
@endsection

@push('scripts')
<script src="{{ asset('plugins/ckeditor/ckeditor5/ckeditor.js') }}"></script>
<script>window.WECARE_PROBE_URL = "{{ route('hospital-config.test-wecare') }}";</script>
<script src="{{ versioned_asset('js/hospital-config.js') }}"></script>
<script src="{{ versioned_asset('js/wecare-config.js') }}"></script>
<script src="{{ versioned_asset('js/hospital-config-sdk.js') }}"></script>
<script>initSdkConfigTab({{ session('new_client_secret') ? 'true' : 'false' }});</script>
@endpush
