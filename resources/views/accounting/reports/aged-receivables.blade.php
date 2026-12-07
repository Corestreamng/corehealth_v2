@extends('admin.layouts.app')

@section('page_name', 'Accounting')
@section('subpage_name', 'Aged Receivables')

@section('content')
@include('accounting.partials.breadcrumb', ['items' => [
    ['label' => 'Reports', 'url' => route('accounting.reports.index'), 'icon' => 'mdi-file-chart'],
    ['label' => 'Aged Receivables', 'url' => '#', 'icon' => 'mdi-clock-alert']
]])

<link rel="stylesheet" href="{{ asset('plugins/dataT/datatables.min.css') }}">
<style>
    .card-modern { border: none; box-shadow: 0 0 15px rgba(0,0,0,0.08); border-radius: 12px; }
    .card-modern .card-header { background-color: transparent; border-bottom: 1px solid #eee; padding: 1rem 1.25rem; }
    .border-left-primary { border-left: 4px solid #007bff !important; }
    .border-left-success { border-left: 4px solid #28a745 !important; }
    .border-left-info { border-left: 4px solid #17a2b8 !important; }
    .border-left-warning { border-left: 4px solid #ffc107 !important; }
    .border-left-danger { border-left: 4px solid #dc3545 !important; }
    .border-left-dark { border-left: 4px solid #343a40 !important; }
    .border-left-purple { border-left: 4px solid #6f42c1 !important; }

    .stat-value { font-size: clamp(1rem, 1.25vw, 1.35rem); font-weight: 700; white-space: nowrap; }
    .stat-label { font-size: 0.75rem; color: #6c757d; text-transform: uppercase; letter-spacing: 0.5px; }

    .nav-tabs .nav-link { color: #495057; font-weight: 500; border: none; padding: 0.75rem 1.25rem; }
    .nav-tabs .nav-link.active { color: #007bff; border-bottom: 3px solid #007bff; background: transparent; }
    .nav-tabs .nav-link:hover { border-bottom: 3px solid #dee2e6; }

    .category-card { background: #f8f9fa; border-radius: 8px; padding: 1rem; margin-bottom: 1rem; height: 100%; }
    .category-card > .d-flex { flex-direction: column; align-items: flex-start !important; gap: .35rem; }
    .category-card .text-right { text-align: left !important; }
    .category-card h5 { white-space: nowrap; font-size: 1.1rem; }
    .category-card h6 { color: #495057; margin-bottom: 0.5rem; }
    .category-card .badge { font-size: 0.7rem; }

    .expandable-row { cursor: pointer; }
    .expandable-row:hover { background-color: #f8f9fa; }
    .detail-row { background-color: #fafbfc; }
    .detail-row td { padding-left: 2rem !important; }

    .aging-badge { font-size: 0.7rem; padding: 0.25rem 0.5rem; border-radius: 4px; }
    .aging-current { background: #d4edda; color: #155724; }
    .aging-1-30 { background: #cce5ff; color: #004085; }
    .aging-31-60 { background: #fff3cd; color: #856404; }
    .aging-61-90 { background: #f8d7da; color: #721c24; }
    .aging-over-90 { background: #721c24; color: #fff; }

    .filter-card { background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: white; }
    .filter-card .form-label { color: rgba(255,255,255,0.9); font-size: 0.8rem; }
    .filter-card .form-control, .filter-card .form-select { background: rgba(255,255,255,0.95); border: none; }

    .summary-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 1rem; }
</style>

<div class="container-fluid">
    {{-- Header --}}
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h4 class="mb-1"><i class="mdi mdi-account-cash text-primary mr-2"></i>Aged Receivables Report</h4>
            <p class="text-muted mb-0">Comprehensive view of all amounts owed to the hospital</p>
        </div>
        <div>
            <a href="{{ route('accounting.reports.index') }}" class="btn btn-outline-secondary mr-2">
                <i class="mdi mdi-arrow-left mr-1"></i> Back
            </a>
            <div class="btn-group">
                <a href="{{ route('accounting.reports.aged-receivables', array_merge(request()->all(), ['export' => 'pdf'])) }}" class="btn btn-danger">
                    <i class="mdi mdi-file-pdf-box mr-1"></i> PDF
                </a>
                <a href="{{ route('accounting.reports.aged-receivables', array_merge(request()->all(), ['export' => 'excel'])) }}" class="btn btn-success">
                    <i class="mdi mdi-file-excel mr-1"></i> Excel
                </a>
            </div>
        </div>
    </div>

    {{-- Filters Card --}}
    <div class="card-modern filter-card mb-4">
        <div class="card-body py-3">
            <form method="GET" action="{{ route('accounting.reports.aged-receivables') }}" id="filterForm">
                <div class="row align-items-end">
                    <div class="col-md-2">
                        <label class="form-label">As of Date</label>
                        <input type="date" name="as_of_date" class="form-control" value="{{ $asOfDate->format('Y-m-d') }}">
                    </div>
                    <div class="col-md-2">
                        <label class="form-label">Receivable Type</label>
                        <select name="receivable_type" class="form-select">
                            <option value="all">All Types</option>
                            <option value="patient_overdrafts" {{ ($filters['receivable_type'] ?? '') == 'patient_overdrafts' ? 'selected' : '' }}>Patient Overdrafts</option>
                            <option value="hmo_claims" {{ ($filters['receivable_type'] ?? '') == 'hmo_claims' ? 'selected' : '' }}>HMO Claims</option>
                            <option value="gl_receivables" {{ ($filters['receivable_type'] ?? '') == 'gl_receivables' ? 'selected' : '' }}>GL Receivables</option>
                            <option value="staff_receivables" {{ ($filters['receivable_type'] ?? '') == 'staff_receivables' ? 'selected' : '' }}>Staff Receivables</option>
                            <option value="organization_receivables" {{ ($filters['receivable_type'] ?? '') == 'organization_receivables' ? 'selected' : '' }}>Organisation Receivables</option>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label">HMO</label>
                        <select name="hmo_id" class="form-select">
                            <option value="">All HMOs</option>
                            @foreach($hmos ?? [] as $hmo)
                            <option value="{{ $hmo->id }}" {{ ($filters['hmo_id'] ?? '') == $hmo->id ? 'selected' : '' }}>{{ $hmo->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label">Minimum Amount</label>
                        <input type="number" name="min_amount" class="form-control" placeholder="₦0.00" value="{{ $filters['min_amount'] ?? '' }}" step="0.01">
                    </div>
                    <div class="col-md-2">
                        <button type="submit" class="btn btn-light w-100">
                            <i class="mdi mdi-filter mr-1"></i> Apply Filters
                        </button>
                    </div>
                    <div class="col-md-2">
                        <a href="{{ route('accounting.reports.aged-receivables') }}" class="btn btn-outline-light w-100">
                            <i class="mdi mdi-refresh mr-1"></i> Reset
                        </a>
                    </div>
                </div>
            </form>
        </div>
    </div>

    {{-- Summary Cards --}}
    @php
        $totals = $report['totals'] ?? [];
        $summary = $report['summary'] ?? [];
        $categories = $report['categories'] ?? [];
    @endphp

    {{-- Grand Total & Aging Summary --}}
    <div class="row mb-4">
        <div class="col-xl-2 col-md-4 mb-3">
            <div class="card-modern h-100 border-left-primary">
                <div class="card-body py-3 text-center">
                    <div class="stat-label">Total Receivables</div>
                    <div class="stat-value text-primary">₦{{ number_format($report['total'] ?? 0, 2) }}</div>
                </div>
            </div>
        </div>
        <div class="col-xl-2 col-md-4 mb-3">
            <div class="card-modern h-100 border-left-success">
                <div class="card-body py-3 text-center">
                    <div class="stat-label">Current</div>
                    <div class="stat-value text-success">₦{{ number_format($totals['current'] ?? 0, 2) }}</div>
                </div>
            </div>
        </div>
        <div class="col-xl-2 col-md-4 mb-3">
            <div class="card-modern h-100 border-left-info">
                <div class="card-body py-3 text-center">
                    <div class="stat-label">1-30 Days</div>
                    <div class="stat-value text-info">₦{{ number_format($totals['1_30'] ?? 0, 2) }}</div>
                </div>
            </div>
        </div>
        <div class="col-xl-2 col-md-4 mb-3">
            <div class="card-modern h-100 border-left-warning">
                <div class="card-body py-3 text-center">
                    <div class="stat-label">31-60 Days</div>
                    <div class="stat-value text-warning">₦{{ number_format($totals['31_60'] ?? 0, 2) }}</div>
                </div>
            </div>
        </div>
        <div class="col-xl-2 col-md-4 mb-3">
            <div class="card-modern h-100 border-left-danger">
                <div class="card-body py-3 text-center">
                    <div class="stat-label">61-90 Days</div>
                    <div class="stat-value text-danger">₦{{ number_format($totals['61_90'] ?? 0, 2) }}</div>
                </div>
            </div>
        </div>
        <div class="col-xl-2 col-md-4 mb-3">
            <div class="card-modern h-100 border-left-dark">
                <div class="card-body py-3 text-center">
                    <div class="stat-label">Over 90 Days</div>
                    <div class="stat-value text-dark">₦{{ number_format($totals['over_90'] ?? 0, 2) }}</div>
                </div>
            </div>
        </div>
    </div>

    {{-- Category Summary Cards --}}
    <div class="row row-cols-1 row-cols-md-3 row-cols-xl-5 g-3 mb-4">
        <div class="col">
            <div class="category-card border-left-danger">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <h6><i class="mdi mdi-account-alert mr-1"></i> Patient Overdrafts</h6>
                        <small class="text-muted">{{ $categories['patient_overdrafts']['count'] ?? 0 }} patients owe money</small>
                    </div>
                    <div class="text-right">
                        <h5 class="mb-0 text-danger">₦{{ number_format($summary['patient_overdrafts'] ?? 0, 2) }}</h5>
                    </div>
                </div>
            </div>
        </div>
        <div class="col">
            <div class="category-card border-left-purple">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <h6><i class="mdi mdi-hospital-building mr-1"></i> HMO Claims Pending</h6>
                        <small class="text-muted">{{ $categories['hmo_claims']['count'] ?? 0 }} HMOs with pending claims</small>
                    </div>
                    <div class="text-right">
                        <h5 class="mb-0" style="color: #6f42c1;">₦{{ number_format($summary['hmo_claims'] ?? 0, 2) }}</h5>
                    </div>
                </div>
            </div>
        </div>
        <div class="col">
            <div class="category-card border-left-info">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <h6><i class="mdi mdi-book-open-page-variant mr-1"></i> GL Receivables</h6>
                        <small class="text-muted">{{ $categories['gl_receivables']['count'] ?? 0 }} accounts</small>
                    </div>
                    <div class="text-right">
                        <h5 class="mb-0 text-info">₦{{ number_format($summary['gl_receivables'] ?? 0, 2) }}</h5>
                    </div>
                </div>
            </div>
        </div>
        <div class="col">
            <div class="category-card border-left-warning">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <h6><i class="mdi mdi-account-supervisor mr-1"></i> Staff Receivables</h6>
                        <small class="text-muted">{{ $categories['staff_receivables']['count'] ?? 0 }} active bills</small>
                    </div>
                    <div class="text-right">
                        <h5 class="mb-0 text-warning">₦{{ number_format($summary['staff_receivables'] ?? 0, 2) }}</h5>
                    </div>
                </div>
            </div>
        </div>
        <div class="col">
            <div class="category-card border-left-danger">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <h6><i class="mdi mdi-domain mr-1"></i> Organisation Receivables</h6>
                        <small class="text-muted">{{ $categories['organization_receivables']['count'] ?? 0 }} bills</small>
                    </div>
                    <div class="text-right">
                        <h5 class="mb-0 text-danger">₦{{ number_format($summary['organization_receivables'] ?? 0, 2) }}</h5>
                    </div>
                </div>
            </div>
        </div>
    </div>

    {{-- Tabbed Content --}}
    <div class="card-modern card-modern">
        <div class="card-header p-0 border-0">
            <ul class="nav nav-tabs" id="receivablesTabs" role="tablist">
                <li class="nav-item">
                    <a class="nav-link active" id="patient-tab" data-bs-toggle="tab" href="#patientOverdrafts" role="tab">
                        <i class="mdi mdi-account-alert mr-1"></i> Patient Overdrafts
                        <span class="badge bg-danger ms-1">{{ $categories['patient_overdrafts']['count'] ?? 0 }}</span>
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link" id="hmo-tab" data-bs-toggle="tab" href="#hmoClaims" role="tab">
                        <i class="mdi mdi-hospital-building mr-1"></i> HMO Claims
                        <span class="badge bg-purple ms-1" style="background: #6f42c1;">{{ $categories['hmo_claims']['count'] ?? 0 }}</span>
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link" id="gl-tab" data-bs-toggle="tab" href="#glReceivables" role="tab">
                        <i class="mdi mdi-book-open-page-variant mr-1"></i> GL Accounts
                        <span class="badge bg-info ms-1">{{ $categories['gl_receivables']['count'] ?? 0 }}</span>
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link" id="organisation-tab" data-bs-toggle="tab" href="#organisationReceivables" role="tab">
                        <i class="mdi mdi-domain mr-1"></i> Organisations
                        <span class="badge bg-danger ms-1">{{ $categories['organization_receivables']['count'] ?? 0 }}</span>
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link" id="staff-tab" data-bs-toggle="tab" href="#staffReceivables" role="tab">
                        <i class="mdi mdi-account-supervisor mr-1"></i> Staff Receivables
                        <span class="badge bg-warning ms-1">{{ $categories['staff_receivables']['count'] ?? 0 }}</span>
                    </a>
                </li>
            </ul>
        </div>
        <div class="card-body">
            <div class="tab-content" id="receivablesTabContent">
                {{-- Patient Overdrafts Tab --}}
                <div class="tab-pane fade show active" id="patientOverdrafts" role="tabpanel">
                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <p class="text-muted mb-0">
                            <i class="mdi mdi-information-outline mr-1"></i>
                            {{ $categories['patient_overdrafts']['description'] ?? 'Patients with negative account balance' }}
                        </p>
                        <span class="badge bg-light text-dark">Total: ₦{{ number_format($categories['patient_overdrafts']['total'] ?? 0, 2) }}</span>
                    </div>
                    <div class="table-responsive">
                        <table class="table table-hover" id="patientTable">
                            <thead class="table-light">
                                <tr>
                                    <th>File No.</th>
                                    <th>Patient Name</th>
                                    <th>Phone</th>
                                    <th>HMO</th>
                                    <th>Last Activity</th>
                                    <th>Aging</th>
                                    <th class="text-right">Amount Owed</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($categories['patient_overdrafts']['details'] ?? [] as $item)
                                <tr>
                                    <td><code>{{ $item['patient_file_no'] }}</code></td>
                                    <td>
                                        <strong>{{ $item['patient_name'] }}</strong>
                                    </td>
                                    <td>{{ $item['patient_phone'] }}</td>
                                    <td><span class="badge bg-light text-dark">{{ $item['hmo_name'] }}</span></td>
                                    <td>{{ $item['last_activity'] }}</td>
                                    <td>
                                        @php
                                            $agingClass = match($item['aging_bucket']) {
                                                'current' => 'aging-current',
                                                '1_30' => 'aging-1-30',
                                                '31_60' => 'aging-31-60',
                                                '61_90' => 'aging-61-90',
                                                'over_90' => 'aging-over-90',
                                                default => 'aging-current'
                                            };
                                            $agingLabel = match($item['aging_bucket']) {
                                                'current' => 'Current',
                                                '1_30' => '1-30 Days',
                                                '31_60' => '31-60 Days',
                                                '61_90' => '61-90 Days',
                                                'over_90' => '90+ Days',
                                                default => 'Current'
                                            };
                                        @endphp
                                        <span class="aging-badge {{ $agingClass }}">{{ $agingLabel }}</span>
                                    </td>
                                    <td class="text-right">
                                        <strong class="text-danger">₦{{ number_format($item['amount'], 2) }}</strong>
                                    </td>
                                    <td>
                                        <a href="#" class="btn btn-sm btn-outline-primary" title="View Patient">
                                            <i class="mdi mdi-eye"></i>
                                        </a>
                                    </td>
                                </tr>
                                @empty
                                <tr>
                                    <td colspan="8" class="text-center py-4 text-muted">
                                        <i class="mdi mdi-check-circle mdi-48px text-success"></i>
                                        <p class="mb-0 mt-2">No patient overdrafts found</p>
                                    </td>
                                </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>

                {{-- HMO Claims Tab --}}
                <div class="tab-pane fade" id="hmoClaims" role="tabpanel">
                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <p class="text-muted mb-0">
                            <i class="mdi mdi-information-outline mr-1"></i>
                            {{ $categories['hmo_claims']['description'] ?? 'Validated HMO claims awaiting payment' }}
                        </p>
                        <span class="badge bg-light text-dark">Total: ₦{{ number_format($categories['hmo_claims']['total'] ?? 0, 2) }}</span>
                    </div>
                    <div class="table-responsive">
                        <table class="table table-hover" id="hmoTable">
                            <thead class="table-light">
                                <tr>
                                    <th></th>
                                    <th>HMO Name</th>
                                    <th>Claims Count</th>
                                    <th>Aging</th>
                                    <th class="text-right">Total Amount</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($categories['hmo_claims']['details'] ?? [] as $hmoItem)
                                <tr class="expandable-row" data-bs-toggle="collapse" data-bs-target="#hmo-claims-{{ $hmoItem['hmo_id'] }}">
                                    <td width="30">
                                        <i class="mdi mdi-chevron-right expand-icon"></i>
                                    </td>
                                    <td>
                                        <strong><i class="mdi mdi-hospital-building mr-1"></i> {{ $hmoItem['hmo_name'] }}</strong>
                                    </td>
                                    <td>
                                        <span class="badge bg-info">{{ $hmoItem['claim_count'] }} claims</span>
                                    </td>
                                    <td>
                                        @php
                                            $agingClass = match($hmoItem['aging_bucket'] ?? 'current') {
                                                'current' => 'aging-current',
                                                '1_30' => 'aging-1-30',
                                                '31_60' => 'aging-31-60',
                                                '61_90' => 'aging-61-90',
                                                'over_90' => 'aging-over-90',
                                                default => 'aging-current'
                                            };
                                            $agingLabel = match($hmoItem['aging_bucket'] ?? 'current') {
                                                'current' => 'Current',
                                                '1_30' => '1-30 Days',
                                                '31_60' => '31-60 Days',
                                                '61_90' => '61-90 Days',
                                                'over_90' => '90+ Days',
                                                default => 'Current'
                                            };
                                        @endphp
                                        <span class="aging-badge {{ $agingClass }}">{{ $agingLabel }}</span>
                                    </td>
                                    <td class="text-right">
                                        <strong style="color: #6f42c1;">₦{{ number_format($hmoItem['amount'], 2) }}</strong>
                                    </td>
                                </tr>
                                <tr class="collapse" id="hmo-claims-{{ $hmoItem['hmo_id'] }}">
                                    <td colspan="5" class="p-0">
                                        <table class="table table-sm mb-0 bg-light">
                                            <thead>
                                                <tr>
                                                    <th>Patient</th>
                                                    <th>Service/Product</th>
                                                    <th>Auth Code</th>
                                                    <th>Validated At</th>
                                                    <th class="text-right">Claim Amount</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                @foreach($hmoItem['claims'] ?? [] as $claim)
                                                <tr class="detail-row">
                                                    <td>{{ $claim['patient_name'] }}</td>
                                                    <td>{{ $claim['service_name'] }}</td>
                                                    <td><code>{{ $claim['auth_code'] }}</code></td>
                                                    <td>{{ $claim['validated_at'] }}</td>
                                                    <td class="text-right">₦{{ number_format($claim['claim_amount'], 2) }}</td>
                                                </tr>
                                                @endforeach
                                            </tbody>
                                        </table>
                                    </td>
                                </tr>
                                @empty
                                <tr>
                                    <td colspan="5" class="text-center py-4 text-muted">
                                        <i class="mdi mdi-check-circle mdi-48px text-success"></i>
                                        <p class="mb-0 mt-2">No pending HMO claims found</p>
                                    </td>
                                </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>

                {{-- GL Receivables Tab --}}
                <div class="tab-pane fade" id="glReceivables" role="tabpanel">
                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <p class="text-muted mb-0">
                            <i class="mdi mdi-information-outline mr-1"></i>
                            {{ $categories['gl_receivables']['description'] ?? 'General ledger receivables accounts' }}
                        </p>
                        <span class="badge bg-light text-dark">Total: ₦{{ number_format($categories['gl_receivables']['total'] ?? 0, 2) }}</span>
                    </div>
                    <div class="table-responsive">
                        <table class="table table-hover" id="glTable">
                            <thead class="table-light">
                                <tr>
                                    <th>Account Code</th>
                                    <th>Account Name</th>
                                    <th class="text-right">Balance</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($categories['gl_receivables']['details'] ?? [] as $item)
                                <tr>
                                    <td><code>{{ $item['account_code'] }}</code></td>
                                    <td>{{ $item['account_name'] }}</td>
                                    <td class="text-right">
                                        <strong class="text-info">₦{{ number_format($item['balance'], 2) }}</strong>
                                    </td>
                                    <td>
                                        <a href="{{ route('accounting.reports.account-activity', ['account_id' => $item['account_id']]) }}" class="btn btn-sm btn-outline-info" title="View Account Activity">
                                            <i class="mdi mdi-file-document-outline"></i>
                                        </a>
                                    </td>
                                </tr>
                                @empty
                                <tr>
                                    <td colspan="4" class="text-center py-4 text-muted">
                                        <i class="mdi mdi-check-circle mdi-48px text-success"></i>
                                        <p class="mb-0 mt-2">No GL receivables found</p>
                                    </td>
                                </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>

                @include('accounting.reports.partials._aged-organisation-receivables')

                {{-- Staff Receivables Tab --}}
                <div class="tab-pane fade" id="staffReceivables" role="tabpanel">
                    <ul class="nav nav-pills mb-4" id="staffSubTabs" role="tablist">
                        <li class="nav-item">
                            <a class="nav-link active font-weight-bold" id="staff-outstanding-tab" data-toggle="pill" href="#staff-outstanding" role="tab">
                                <i class="mdi mdi-format-list-bulleted mr-1"></i> Outstanding staff receivables
                            </a>
                        </li>
                        <li class="nav-item ml-2">
                            <a class="nav-link font-weight-bold" id="staff-history-tab" data-toggle="pill" href="#staff-history" role="tab">
                                <i class="mdi mdi-history mr-1"></i> Clearance & Settlement History
                            </a>
                        </li>
                    </ul>

                    <div class="tab-content" id="staffSubTabsContent">
                        <!-- Sub-tab 1: Outstanding -->
                        <div class="tab-pane fade show active" id="staff-outstanding" role="tabpanel">
                            <div class="d-flex justify-content-between align-items-center mb-3">
                                <p class="text-muted mb-0">
                                    <i class="mdi mdi-information-outline mr-1"></i>
                                    {{ $categories['staff_receivables']['description'] ?? 'Staff billed receivables outstanding balances' }}
                                </p>
                                <span class="badge bg-light text-dark">Total: ₦{{ number_format($categories['staff_receivables']['total'] ?? 0, 2) }}</span>
                            </div>
                            <div class="table-responsive">
                                <table class="table table-hover" id="staffTable">
                                    <thead class="table-light">
                                        <tr>
                                            <th>Date</th>
                                            <th>Staff Name & Code</th>
                                            <th>Reference Details</th>
                                            <th>Aging</th>
                                            <th>Days</th>
                                            <th class="text-right">Outstanding Amount</th>
                                            <th>Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @forelse($categories['staff_receivables']['details'] ?? [] as $item)
                                        <tr>
                                            <td>{{ $item['date'] }}</td>
                                            <td><strong>{{ $item['name'] }}</strong></td>
                                            <td><span class="text-muted small">{{ $item['reference'] }}</span></td>
                                            <td>
                                                @php
                                                    $agingClass = match($item['aging_bucket']) {
                                                        'current' => 'aging-current',
                                                        '1_30' => 'aging-1-30',
                                                        '31_60' => 'aging-31-60',
                                                        '61_90' => 'aging-61-90',
                                                        'over_90' => 'aging-over-90',
                                                        default => 'aging-current'
                                                    };
                                                    $agingLabel = match($item['aging_bucket']) {
                                                        'current' => 'Current',
                                                        '1_30' => '1-30 Days',
                                                        '31_60' => '31-60 Days',
                                                        '61_90' => '61-90 Days',
                                                        'over_90' => '90+ Days',
                                                        default => 'Current'
                                                    };
                                                @endphp
                                                <span class="aging-badge {{ $agingClass }}">{{ $agingLabel }}</span>
                                            </td>
                                            <td>{{ $item['days_old'] }} d</td>
                                            <td class="text-right">
                                                <strong class="text-warning">₦{{ number_format($item['amount'], 2) }}</strong>
                                                @if(($item['in_payroll'] ?? 0) > 0)
                                                    <span class="badge bg-info text-white d-block mt-1" title="Deducted from salary; settled when the payroll is paid">
                                                        In payroll {{ implode(', ', $item['payroll_batches']) }}: ₦{{ number_format($item['in_payroll'], 2) }}
                                                    </span>
                                                @endif
                                            </td>
                                            <td>
                                                @if(($item['amount'] - ($item['in_payroll'] ?? 0)) <= 0)
                                                    <span class="text-muted small">Settles with payroll</span>
                                                @elseif(Auth::user()->hasAnyRole(['SUPERADMIN', 'ADMIN', 'super-admin', 'ACCOUNTS', 'accounts', 'AUDITOR', 'auditor']))
                                                    <button type="button" class="btn btn-xs btn-primary settle-single-bill-btn"
                                                        data-id="{{ $item['id'] }}"
                                                        data-staff-id="{{ $item['staff_id'] }}"
                                                        data-staff-name="{{ $item['name'] }}"
                                                        data-reference="{{ $item['reference'] }}"
                                                        data-amount="{{ $item['amount'] - ($item['in_payroll'] ?? 0) }}">
                                                        Settle
                                                    </button>
                                                @else
                                                    <span class="text-muted small">No access</span>
                                                @endif
                                            </td>
                                        </tr>
                                        @empty
                                        <tr>
                                            <td colspan="7" class="text-center py-4 text-muted">
                                                <i class="mdi mdi-check-circle mdi-48px text-success"></i>
                                                <p class="mb-0 mt-2">No staff receivables found</p>
                                            </td>
                                        </tr>
                                        @endforelse
                                    </tbody>
                                </table>
                            </div>
                        </div>

                        <!-- Sub-tab 2: History -->
                        <div class="tab-pane fade" id="staff-history" role="tabpanel">
                            <div class="table-responsive">
                                <table class="table table-hover table-bordered table-striped" id="staffBillsHistoryTable" style="width:100%;">
                                    <thead>
                                        <tr>
                                            <th>Incurred Date</th>
                                            <th>Staff Member</th>
                                            <th>Patient Name</th>
                                            <th>Ref Details</th>
                                            <th class="text-right">Original Amt</th>
                                            <th class="text-right">Outstanding</th>
                                            <th>Status</th>
                                            <th>Settlement Details / Breakdown</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @forelse($allStaffBills ?? [] as $bill)
                                            @php
                                                $staffName = $bill->staffUser 
                                                    ? trim($bill->staffUser->surname . ' ' . $bill->staffUser->firstname . ' ' . $bill->staffUser->othername) 
                                                    : 'Unknown Staff';
                                                $empCode = $bill->staffUser?->staff_profile?->employee_id ?? 'N/A';
                                                
                                                $patientName = $bill->patient && $bill->patient->user 
                                                    ? trim($bill->patient->user->surname . ' ' . $bill->patient->user->firstname . ' ' . $bill->patient->user->othername) 
                                                    : ($bill->patient?->fullname ?? 'N/A');
                                                $fileNo = $bill->patient?->file_no ?? 'N/A';
                                            @endphp
                                            <tr>
                                                <td><span class="small text-muted">{{ $bill->created_at->format('Y-m-d H:i') }}</span></td>
                                                <td>
                                                    <strong>{{ $staffName }}</strong><br>
                                                    <code class="small">{{ $empCode }}</code>
                                                </td>
                                                <td>
                                                    <strong>{{ $patientName }}</strong><br>
                                                    <code class="small">File: {{ $fileNo }}</code>
                                                </td>
                                                <td>
                                                    <span class="small text-muted">Ref: {{ $bill->checkoutPayment?->reference_no ?? 'N/A' }}</span>
                                                </td>
                                                <td class="text-right font-weight-bold">₦{{ number_format($bill->total_amount, 2) }}</td>
                                                <td class="text-right font-weight-bold @if($bill->outstanding_amount > 0) text-warning @else text-success @endif">
                                                    ₦{{ number_format($bill->outstanding_amount, 2) }}
                                                </td>
                                                <td>
                                                    @if($bill->status == 'paid' || $bill->status == 'settled' || floatval($bill->outstanding_amount) <= 0)
                                                        <span class="badge bg-success text-white">Fully Settled</span>
                                                    @elseif($bill->payments->isNotEmpty() && floatval($bill->outstanding_amount) > 0)
                                                        <span class="badge bg-warning text-dark">Partially Cleared</span>
                                                    @else
                                                        <span class="badge bg-danger text-white">Pending</span>
                                                    @endif
                                                </td>
                                                <td>
                                                    @if($bill->payments->isNotEmpty())
                                                        <div class="small p-2 bg-light rounded border d-flex flex-column gap-3" style="min-width: 280px; max-width: 400px;">
                                                            @foreach($bill->payments as $payment)
                                                                <div class="p-2 bg-white rounded border shadow-sm @if(!$loop->last) mb-2 @endif">
                                                                    <div class="d-flex justify-content-between align-items-center mb-2 pb-1 border-bottom">
                                                                        <span class="badge bg-info text-white font-weight-black" style="font-size: 0.65rem;">Payment #{{ $loop->iteration }}</span>
                                                                        <span class="small text-muted font-weight-bold" style="font-size: 0.7rem;">{{ $payment->created_at->format('Y-m-d H:i') }}</span>
                                                                    </div>
                                                                    <div class="mb-1"><strong>Amount Cleared:</strong> <span class="text-success font-weight-black">₦{{ number_format(floatval($payment->pivot->amount_allocated), 2) }}</span></div>
                                                                    @if(floatval($payment->pivot->discount_allocated) > 0)
                                                                        <div class="mb-1"><strong>Discount Portion:</strong> <span class="text-danger font-weight-bold">₦{{ number_format(floatval($payment->pivot->discount_allocated), 2) }}</span></div>
                                                                    @endif
                                                                    <div class="mb-1"><strong>Method:</strong> <span class="badge bg-secondary text-white font-weight-bold text-uppercase" style="font-size:0.6rem;">{{ str_replace('_', ' ', $payment->payment_method) }}</span></div>
                                                                    @if($payment->bank)
                                                                        <div class="mb-1 text-truncate"><strong>Bank:</strong> <span class="text-muted" style="font-size: 0.75rem;">{{ $payment->bank->name }}</span></div>
                                                                    @endif
                                                                    @if($payment->reference_no)
                                                                        <div class="mb-2"><strong>Receipt Ref:</strong> <code>{{ $payment->reference_no }}</code></div>
                                                                    @endif

                                                                    <div class="d-flex flex-wrap gap-1 align-items-center mt-2">
                                                                        <button type="button" class="btn btn-xs btn-outline-primary show-breakdown-btn d-flex align-items-center font-weight-bold" 
                                                                            data-payment-id="{{ $payment->id }}" style="font-size: 0.65rem; padding: 2px 5px;">
                                                                            <i class="mdi mdi-receipt-text-check mr-1"></i> View Breakdown
                                                                        </button>

                                                                        @if($payment->journalEntry)
                                                                            <button type="button" class="btn btn-xs btn-outline-secondary d-flex align-items-center toggle-journal-btn ml-1" 
                                                                                data-target="journal-entry-aged-{{ $bill->id }}-{{ $payment->id }}" style="font-size: 0.65rem; padding: 2px 5px;">
                                                                                <i class="mdi mdi-book-open-page-variant mr-1"></i> GL Journal
                                                                            </button>
                                                                        @endif
                                                                    </div>

                                                                    @if($payment->journalEntry)
                                                                        <div id="journal-entry-aged-{{ $bill->id }}-{{ $payment->id }}" class="mt-2 d-none p-2 bg-light rounded border">
                                                                            <div class="d-flex justify-content-between align-items-center mb-1 pb-1 border-bottom">
                                                                                <span class="small font-weight-bold text-dark" style="font-size: 0.65rem;">Entry: {{ $payment->journalEntry->entry_number }}</span>
                                                                                <span class="badge bg-{{ $payment->journalEntry->status === 'posted' ? 'success' : 'warning' }} text-white text-uppercase" style="font-size:0.55rem;">
                                                                                    {{ $payment->journalEntry->status }}
                                                                                </span>
                                                                            </div>
                                                                            <table class="table table-xs table-bordered mb-0" style="font-size: 0.6rem; width: 100%;">
                                                                                <thead class="bg-white">
                                                                                    <tr>
                                                                                        <th>Account</th>
                                                                                        <th class="text-right">Dr</th>
                                                                                        <th class="text-right">Cr</th>
                                                                                    </tr>
                                                                                </thead>
                                                                                <tbody>
                                                                                    @foreach($payment->journalEntry->lines as $line)
                                                                                        <tr>
                                                                                            <td class="text-truncate" style="max-width: 90px;">
                                                                                                <span class="font-weight-bold text-dark">{{ $line->account?->code }}</span><br>
                                                                                                <span class="text-muted" style="font-size:0.55rem;">{{ $line->account?->name }}</span>
                                                                                            </td>
                                                                                            <td class="text-right text-success">{{ $line->debit > 0 ? '₦' . number_format($line->debit, 2) : '-' }}</td>
                                                                                            <td class="text-right text-danger">{{ $line->credit > 0 ? '₦' . number_format($line->credit, 2) : '-' }}</td>
                                                                                        </tr>
                                                                                    @endforeach
                                                                                </tbody>
                                                                                <tfoot class="font-weight-bold bg-white" style="font-size:0.6rem;">
                                                                                    <tr>
                                                                                        <td>Total</td>
                                                                                        <td class="text-right text-success">₦{{ number_format($payment->journalEntry->lines->sum('debit'), 2) }}</td>
                                                                                        <td class="text-right text-danger">₦{{ number_format($payment->journalEntry->lines->sum('credit'), 2) }}</td>
                                                                                    </tr>
                                                                                </tfoot>
                                                                            </table>
                                                                        </div>
                                                                    @endif
                                                                </div>
                                                            @endforeach
                                                        </div>
                                                    @else
                                                        <span class="text-muted small">No settlement breakdown available.</span>
                                                    @endif
                                                </td>
                                            </tr>
                                        @empty
                                            <tr>
                                                <td colspan="8" class="text-center py-4 text-muted">No staff bills history found</td>
                                            </tr>
                                        @endforelse
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
            </div>

            {{-- Settle Staff Bill Modal --}}
            <div class="modal fade" id="settleSingleBillModal" tabindex="-1" role="dialog" aria-hidden="true">
                <div class="modal-dialog modal-dialog-centered modal-xl" role="document">
                    <div class="modal-content">
                        <div class="modal-header bg-primary text-white">
                            <h5 class="modal-title font-weight-bold"><i class="mdi mdi-cash-register mr-1"></i> Settle Staff Receivable</h5>
                            <button type="button" class="close text-white" data-bs-dismiss="modal" aria-label="Close">
                                <span aria-hidden="true">&times;</span>
                            </button>
                        </div>
                        <form id="settleForm">
                            @csrf
                            <input type="hidden" name="staff_id" id="settle_staff_id">
                            <input type="hidden" name="bill_ids[]" id="settle_bill_id">

                            <div class="modal-body">
                                <div class="mb-3 p-3 bg-light rounded border border-primary-light">
                                    <div class="row">
                                        <div class="col-md-3">
                                            <div class="small text-muted font-weight-bold">Responsible Staff</div>
                                            <div class="h6 font-weight-bold text-dark mb-0" id="settle_staff_name">Staff Name</div>
                                        </div>
                                        <div class="col-md-3 border-left">
                                            <div class="small text-muted font-weight-bold">Patient Details</div>
                                            <div class="small text-dark font-weight-bold mb-0" id="settle_reference">Patient Details</div>
                                        </div>
                                        <div class="col-md-3 border-left">
                                            <div class="small text-muted font-weight-bold">Outstanding Bill</div>
                                            <div class="h5 font-weight-bold text-warning mb-0" id="settle_staff_balance">₦0.00</div>
                                        </div>
                                        <div class="col-md-3 border-left">
                                            <div class="small text-muted font-weight-bold">Remaining Balance</div>
                                            <div class="h5 font-weight-bold text-success mb-0" id="settle_remaining_balance">₦0.00</div>
                                        </div>
                                    </div>
                                </div>

                                <div class="alert alert-info py-2 px-3 mb-3 small" style="border-left: 4px solid #17a2b8; font-size: 0.82rem;">
                                    <i class="mdi mdi-information-outline mr-1 text-info"></i>
                                    <strong>Settlement Allocation Note:</strong> The outstanding balance will be cleared by the sum of your <strong>Amount Paid</strong> and any <strong>Discount Allowed</strong>. The remaining balance represents what stays outstanding on the staff ledger. Overpayments are automatically capped.
                                </div>

                                <div class="row">
                                    <div class="col-md-6">
                                        <div class="form-group mb-3">
                                            <label class="form-label font-weight-bold">Payment Method <span class="text-danger">*</span></label>
                                            <select name="payment_method" id="settle_payment_method" class="form-control" required>
                                                <option value="CASH">CASH</option>
                                                <option value="POS">POS CARD</option>
                                                <option value="TRANSFER">BANK TRANSFER</option>
                                                <option value="MOBILE">MOBILE MONEY</option>
                                            </select>
                                        </div>

                                        <div class="form-group mb-3" id="settle_bank_group" style="display: none;">
                                            <label class="form-label font-weight-bold">Receiving Bank Account <span class="text-danger">*</span></label>
                                            <select name="bank_id" id="settle_bank_id" class="form-control">
                                                <option value="">-- Select Hospital Bank --</option>
                                                @foreach($activeBanks ?? [] as $bank)
                                                    <option value="{{ $bank->id }}">{{ $bank->name }} ({{ $bank->account_number }})</option>
                                                @endforeach
                                            </select>
                                        </div>

                                        <div class="form-group mb-3">
                                            <label class="form-label font-weight-bold">Amount Paid (₦) <span class="text-danger">*</span></label>
                                            <input type="number" step="0.01" name="amount_paid" id="settle_amount_paid" class="form-control font-weight-bold text-success" min="0.01" required>
                                        </div>

                                        <div class="form-group mb-3">
                                            <label class="form-label font-weight-bold text-danger">Discount Allowed (₦)</label>
                                            <input type="number" step="0.01" name="discount_amount" id="settle_discount_amount" class="form-control font-weight-bold" min="0" value="0.00">
                                        </div>
                                    </div>
                                    <div class="col-md-6">
                                        @include('accounting.partials.journal-entry-preview', [
                                            'title' => 'Journal Entry Preview',
                                            'description' => 'Live preview of the GL journal entry generated upon settlement',
                                            'bodyId' => 'settleJePreviewBody',
                                            'debitTotalId' => 'settleJeTotalDebit',
                                            'creditTotalId' => 'settleJeTotalCredit',
                                            'class' => 'shadow-sm border'
                                        ])
                                    </div>
                                </div>
                            </div>
                            <div class="modal-footer bg-light">
                                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                                <button type="submit" class="btn btn-primary font-weight-bold">Clear Outstanding Bill</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

{{-- Settlement Breakdown Modal --}}
<div class="modal fade" id="settlementBreakdownModal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-xl" role="document">
        <div class="modal-content border-0 shadow-lg">
            <div class="modal-header bg-gradient-info text-white py-3">
                <h5 class="modal-title font-weight-bold d-flex align-items-center">
                    <i class="mdi mdi-receipt-text-check mdi-24px mr-2"></i>
                    <span>Settlement Transaction Breakdown</span>
                </h5>
                <button type="button" class="close text-white" data-bs-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body p-4 bg-light">
                <!-- Receipt Master Info Card -->
                <div class="card-modern border-0 shadow-sm mb-4 rounded">
                    <div class="card-body p-3">
                        <div class="row">
                            <div class="col-md-3">
                                <div class="text-muted small font-weight-bold text-uppercase">Receipt Reference</div>
                                <div class="h5 font-weight-black text-primary mb-0" id="breakdown_ref">N/A</div>
                            </div>
                            <div class="col-md-3 border-left-dashed">
                                <div class="text-muted small font-weight-bold text-uppercase">Payment Method</div>
                                <div class="h6 font-weight-bold text-dark mb-0">
                                    <span id="breakdown_method" class="badge bg-info text-white">CASH</span>
                                    <span id="breakdown_bank" class="text-muted small ml-1"></span>
                                </div>
                            </div>
                            <div class="col-md-3 border-left-dashed">
                                <div class="text-muted small font-weight-bold text-uppercase">Total Cash Cleared</div>
                                <div class="h5 font-weight-bold text-success mb-0" id="breakdown_total_paid">₦0.00</div>
                            </div>
                            <div class="col-md-3 border-left-dashed">
                                <div class="text-muted small font-weight-bold text-uppercase">Total Discount Allowed</div>
                                <div class="h5 font-weight-bold text-danger mb-0" id="breakdown_total_discount">₦0.00</div>
                            </div>
                        </div>
                        <div class="row mt-3 pt-3 border-top small text-muted">
                            <div class="col-md-6">
                                <i class="mdi mdi-calendar-clock mr-1"></i> <strong>Settlement Date:</strong> <span id="breakdown_date">N/A</span>
                            </div>
                            <div class="col-md-6 text-md-right">
                                <i class="mdi mdi-account-tie mr-1"></i> <strong>Processed By:</strong> <span id="breakdown_processed_by">N/A</span>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Allocation Details Table -->
                <div class="card-modern border-0 shadow-sm rounded">
                    <div class="card-header bg-white border-0 py-3">
                        <h6 class="mb-0 text-dark font-weight-bold">
                            <i class="mdi mdi-format-list-bulleted mr-1 text-info"></i>
                            Allocated Staff Receivables Breakdown
                        </h6>
                    </div>
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0" id="breakdown_bills_table">
                            <thead class="bg-light">
                                <tr>
                                    <th class="py-3 px-4">Incurred Date</th>
                                    <th class="py-3">Patient Details</th>
                                    <th class="py-3">Invoice Ref</th>
                                    <th class="py-3 text-right">Original Bill</th>
                                    <th class="py-3 text-right text-success">Cash Allocated</th>
                                    <th class="py-3 text-right text-danger">Discount Allocated</th>
                                    <th class="py-3 text-right">Remaining Balance</th>
                                    <th class="py-3 text-center">Status</th>
                                </tr>
                            </thead>
                            <tbody id="breakdown_bills_tbody">
                                <!-- Dynamic Content -->
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
            <div class="modal-footer bg-white py-3 border-top-0">
                <button type="button" class="btn btn-secondary px-4 font-weight-bold" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
$(document).ready(function() {
    // Initialize DataTables only if there's actual data (not just the empty state row)
    var patientRows = $('#patientTable tbody tr:not(:has(.text-center))');
    if (patientRows.length > 0) {
        $('#patientTable').DataTable({
            dom: 'Bfrtip',
            pageLength: 25,
            order: [[6, 'desc']], // Sort by amount descending
            columnDefs: [
                { orderable: false, targets: [7] }
            ],
            language: {
                emptyTable: "No patient overdrafts found"
            }
        });
    }

    var glRows = $('#glTable tbody tr:not(:has(.text-center))');
    if (glRows.length > 0) {
        $('#glTable').DataTable({
            dom: 'Bfrtip',
            pageLength: 25,
            order: [[2, 'desc']],
            language: {
                emptyTable: "No GL receivables found"
            }
        });
    }

    var staffRows = $('#staffTable tbody tr:not(:has(.text-center))');
    if (staffRows.length > 0) {
        $('#staffTable').DataTable({
            dom: 'Bfrtip',
            pageLength: 25,
            order: [[5, 'desc']],
            language: {
                emptyTable: "No staff receivables found"
            }
        });
    }

    // Toggle expand icon on row click
    $('.expandable-row').on('click', function() {
        var $icon = $(this).find('.expand-icon');
        $icon.toggleClass('mdi-chevron-right mdi-chevron-down');
    });

    // Settle button click handler
    $(document).on('click', '.settle-single-bill-btn', function() {
        var billId = $(this).data('id');
        var staffId = $(this).data('staff-id');
        var staffName = $(this).data('staff-name');
        var reference = $(this).data('reference');
        var amount = $(this).data('amount');

        $('#settle_bill_id').val(billId);
        $('#settle_staff_id').val(staffId);
        $('#settle_staff_name').text(staffName);
        $('#settle_reference').text(reference);
        $('#settle_staff_balance').text('₦' + parseFloat(amount).toFixed(2));
        $('#settle_amount_paid').val(parseFloat(amount).toFixed(2));
        $('#settle_discount_amount').val('0.00');

        $('#settleSingleBillModal').data('raw-balance', parseFloat(amount));
        $('#settleSingleBillModal').modal('show');
        updateJournalEntryPreview();
    });

    // Payment method switch bank visibility
    $('#settle_payment_method').on('change', function() {
        if ($(this).val() === 'CASH') {
            $('#settle_bank_group').hide().find('select').prop('required', false);
        } else {
            $('#settle_bank_group').show().find('select').prop('required', true);
        }
        updateJournalEntryPreview();
    });

    $('#settle_bank_id').on('change', function() {
        updateJournalEntryPreview();
    });

    $('#settle_amount_paid').on('input keyup change', function() {
        updateJournalEntryPreview();
    });

    $('#settle_discount_amount').on('input keyup change', function() {
        updateJournalEntryPreview();
    });

    function updateJournalEntryPreview() {
        var amount = parseFloat($('#settle_amount_paid').val()) || 0;
        var discount = parseFloat($('#settle_discount_amount').val()) || 0;
        var method = $('#settle_payment_method').val();
        var bankText = $('#settle_bank_id option:selected').text();
        var bankId = $('#settle_bank_id').val();

        var $tbody = $('#settleJePreviewBody');
        var $debitTotal = $('#settleJeTotalDebit');
        var $creditTotal = $('#settleJeTotalCredit');

        var rawBalance = parseFloat($('#settleSingleBillModal').data('raw-balance')) || 0;
        var totalSettled = amount + discount;

        // Calculate remaining balance dynamically
        var remaining = Math.max(0, rawBalance - totalSettled);
        var remainingFormatted = '₦' + remaining.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        $('#settle_remaining_balance').text(remainingFormatted);
        if (remaining <= 0) {
            $('#settle_remaining_balance').removeClass('text-warning').addClass('text-success');
        } else {
            $('#settle_remaining_balance').removeClass('text-success').addClass('text-warning');
        }

        if (totalSettled <= 0) {
            $tbody.html('<tr><td colspan="3" class="text-center text-muted py-2"><i class="mdi mdi-information-outline mr-1"></i>Enter a valid amount or discount to see preview</td></tr>');
            $debitTotal.text('₦0.00');
            $creditTotal.text('₦0.00');
            return;
        }

        var debitAccount = "Cash in Hand (1010)";
        if (method !== 'CASH') {
            if (bankId && bankText && bankText.indexOf('--') === -1) {
                debitAccount = bankText.trim() + " (1020)";
            } else {
                debitAccount = "Bank Account (1020)";
            }
        }
        var creditAccount = "Accounts Receivable - Staff (1130)";
        var discountAccount = "Discount Allowed (6280)";

        var html = '';

        // 1. Cash / Bank Debit
        if (amount > 0) {
            var amountFormatted = '₦' + amount.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
            html += '<tr>' +
                '<td class="pl-2 py-1" style="overflow: hidden; text-overflow: ellipsis; white-space: nowrap;" title="' + debitAccount + '"><span class="font-weight-bold text-dark">' + debitAccount + '</span></td>' +
                '<td class="text-right text-success font-weight-bold py-1">' + amountFormatted + '</td>' +
                '<td class="text-right text-muted pr-2 py-1">-</td>' +
                '</tr>';
        }

        // 2. Discount Debit
        if (discount > 0) {
            var discountFormatted = '₦' + discount.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
            html += '<tr>' +
                '<td class="pl-2 py-1" style="overflow: hidden; text-overflow: ellipsis; white-space: nowrap;" title="' + discountAccount + '"><span class="font-weight-bold text-dark">' + discountAccount + '</span></td>' +
                '<td class="text-right text-success font-weight-bold py-1">' + discountFormatted + '</td>' +
                '<td class="text-right text-muted pr-2 py-1">-</td>' +
                '</tr>';
        }

        // 3. Accounts Receivable Credit
        if (totalSettled > 0) {
            var totalFormatted = '₦' + totalSettled.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
            html += '<tr>' +
                '<td class="pl-2 py-1" style="overflow: hidden; text-overflow: ellipsis; white-space: nowrap;" title="' + creditAccount + '"><span class="font-weight-bold text-dark">' + creditAccount + '</span></td>' +
                '<td class="text-right text-muted py-1">-</td>' +
                '<td class="text-right text-danger pr-2 font-weight-bold py-1">' + totalFormatted + '</td>' +
                '</tr>';
        }

        $tbody.html(html);
        
        var totalFormatted = '₦' + totalSettled.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        $debitTotal.text(totalFormatted);
        $creditTotal.text(totalFormatted);
    }

    // AJAX form submit
    $('#settleForm').on('submit', function(e) {
        e.preventDefault();
        var btn = $(this).find('button[type="submit"]');
        btn.prop('disabled', true).text('Settling...');

        $.ajax({
            url: "{{ route('audit.settle-bills') }}",
            method: "POST",
            data: $(this).serialize(),
            success: function(res) {
                $('#settleSingleBillModal').modal('hide');
                alert(res.message);
                window.location.reload();
            },
            error: function(err) {
                btn.prop('disabled', false).text('Clear Outstanding Bill');
                alert(err.responseJSON ? err.responseJSON.message : 'An error occurred.');
            }
        });
    });

    // Initialize staff bills history table DataTable
    var historyRows = $('#staffBillsHistoryTable tbody tr:not(:has(.text-center))');
    if (historyRows.length > 0) {
        $('#staffBillsHistoryTable').DataTable({
            pageLength: 25,
            order: [[0, 'desc']],
            language: {
                emptyTable: "No staff bills history found"
            }
        });
    }

    // Toggle journal entries inline listener
    $(document).on('click', '.toggle-journal-btn', function() {
        var target = $(this).data('target');
        $('#' + target).toggleClass('d-none');
    });

    // Fetch and display breakdown details in #settlementBreakdownModal
    $(document).on('click', '.show-breakdown-btn', function() {
        var paymentId = $(this).data('payment-id');
        if (!paymentId) return;

        var $tbody = $('#breakdown_bills_tbody');
        $tbody.html('<tr><td colspan="8" class="text-center py-4 text-muted"><i class="mdi mdi-loading mdi-spin mr-1"></i>Loading settlement breakdown...</td></tr>');
        $('#settlementBreakdownModal').modal('show');

        $.ajax({
            url: "{{ url('/audit-workbench/settlement-breakdown') }}/" + paymentId,
            method: "GET",
            dataType: "json",
            success: function(response) {
                if (response.success) {
                    var p = response.payment;
                    $('#breakdown_ref').text(p.reference_no || ('Payment #' + p.id));
                    $('#breakdown_method').text(p.payment_method);
                    $('#breakdown_bank').text(p.payment_method !== 'CASH' ? (' - ' + p.bank_name) : '');
                    $('#breakdown_total_paid').text('₦' + p.total_paid.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 }));
                    $('#breakdown_total_discount').text('₦' + p.total_discount.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 }));
                    $('#breakdown_date').text(p.settled_at);
                    $('#breakdown_processed_by').text(p.settled_by);

                    $tbody.empty();
                    response.bills.forEach(function(bill) {
                        var statusBadge = '';
                        if (bill.status === 'paid' || bill.status === 'settled') {
                            statusBadge = '<span class="badge bg-success text-white">Fully Settled</span>';
                        } else if (bill.status === 'partial') {
                            statusBadge = '<span class="badge bg-warning text-dark">Partially Cleared</span>';
                        } else {
                            statusBadge = '<span class="badge bg-danger text-white">Pending</span>';
                        }

                        var row = $('<tr>' +
                            '<td class="py-3 px-4"><span class="small text-muted">' + bill.incurred_date + '</span></td>' +
                            '<td><strong>' + bill.patient_name + '</strong><br><code class="small text-muted">File: ' + bill.file_no + '</code></td>' +
                            '<td><code class="small text-dark">' + bill.reference + '</code></td>' +
                            '<td class="text-right font-weight-bold">₦' + bill.original_amount.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + '</td>' +
                            '<td class="text-right text-success font-weight-bold">₦' + bill.allocated_paid.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + '</td>' +
                            '<td class="text-right text-danger font-weight-bold">₦' + bill.allocated_discount.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + '</td>' +
                            '<td class="text-right font-weight-bold text-secondary">₦' + bill.remaining_balance.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + '</td>' +
                            '<td class="text-center">' + statusBadge + '</td>' +
                            '</tr>');
                        $tbody.append(row);
                    });
                } else {
                    $tbody.html('<tr><td colspan="8" class="text-center text-danger py-4"><i class="mdi mdi-alert-circle mr-1"></i>Failed to load breakdown details.</td></tr>');
                }
            },
            error: function() {
                $tbody.html('<tr><td colspan="8" class="text-center text-danger py-4"><i class="mdi mdi-alert-circle mr-1"></i>Error connecting to server.</td></tr>');
            }
        });
    });
});
</script>
@endpush
