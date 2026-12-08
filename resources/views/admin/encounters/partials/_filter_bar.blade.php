{{-- Filter Bar Partial — Encounter Intelligence Workbench. Every change applies itself. --}}
<div class="card-modern ewb-filter-card mb-3" id="ewb-filter-bar">
    <div class="card-body py-2 px-3">
        <div class="ewb-filter-row">
            <div class="ewb-ranges" role="group" aria-label="Period">
                <button type="button" class="ewb-range" data-range="today" aria-pressed="false">Today</button>
                <button type="button" class="ewb-range" data-range="yesterday" aria-pressed="false">Yesterday</button>
                <button type="button" class="ewb-range" data-range="last7" aria-pressed="false">7 days</button>
                <button type="button" class="ewb-range" data-range="last30" aria-pressed="false">30 days</button>
                <button type="button" class="ewb-range" data-range="month" aria-pressed="false">This month</button>
                <button type="button" class="ewb-range" data-range="last_month" aria-pressed="false">Last month</button>
                <button type="button" class="ewb-range" data-range="year" aria-pressed="false">This year</button>
            </div>
            <div class="ewb-dates">
                <input type="date" class="form-control form-control-sm ewb-filter" id="ewb-f-date-from" aria-label="Date from">
                <span class="text-muted">to</span>
                <input type="date" class="form-control form-control-sm ewb-filter" id="ewb-f-date-to" aria-label="Date to">
            </div>
            <div class="ms-auto d-flex gap-2">
                <button type="button" class="btn btn-sm btn-outline-primary" id="ewb-btn-more" aria-expanded="false" aria-controls="ewb-more-filters">
                    <i class="mdi mdi-tune"></i> Filters <span class="badge bg-primary text-white d-none" id="ewb-more-count">0</span>
                </button>
                <button type="button" class="btn btn-sm btn-outline-secondary" id="ewb-btn-clear">
                    <i class="mdi mdi-close-circle-outline"></i> Clear
                </button>
            </div>
        </div>

        <div class="d-none" id="ewb-more-filters">
        <div class="row align-items-end g-2 mt-1">

            {{-- Clinic --}}
            <div class="col-md-2 col-sm-6">
                <label class="ewb-filter-label">Clinic</label>
                <select class="form-control form-control-sm ewb-filter" id="ewb-f-clinic">
                    <option value="">All Clinics</option>
                    @foreach($clinics as $clinic)
                        <option value="{{ $clinic->id }}">{{ $clinic->name }}</option>
                    @endforeach
                </select>
            </div>

            {{-- Doctor (admin/accounts only) --}}
            @if($canViewAnalytics || $canViewRevenue)
            <div class="col-md-2 col-sm-6">
                <label class="ewb-filter-label">Doctor</label>
                <select class="form-control form-control-sm ewb-filter" id="ewb-f-doctor">
                    <option value="">All Doctors</option>
                    @foreach($doctors as $doc)
                        <option value="{{ $doc->id }}">{{ trim($doc->surname . ' ' . $doc->firstname . ' ' . ($doc->othername ?? '')) }}</option>
                    @endforeach
                </select>
            </div>
            @endif

            {{-- HMO --}}
            <div class="col-md-2 col-sm-6">
                <label class="ewb-filter-label">HMO / Payer</label>
                <select class="form-control form-control-sm ewb-filter" id="ewb-f-hmo">
                    <option value="">All Payers</option>
                    @foreach($hmos as $hmo)
                        <option value="{{ $hmo->id }}">{{ $hmo->name }}</option>
                    @endforeach
                </select>
            </div>

            {{-- Status --}}
            <div class="col-md-2 col-sm-6">
                <label class="ewb-filter-label">Status</label>
                <select class="form-control form-control-sm ewb-filter" id="ewb-f-status">
                    <option value="">All</option>
                    <option value="active">Active</option>
                    <option value="completed">Completed</option>
                </select>
            </div>

        </div>

        <div class="d-flex flex-wrap gap-2 mt-2 align-items-center">
            <span class="ewb-filter-label me-1">Filter by tag:</span>
            <label class="ewb-tag-check"><input type="checkbox" class="ewb-filter-tag" id="ewb-f-has-lab" data-key="has_lab"> <span class="ewb-tag-pill ewb-tag-lab"><i class="mdi mdi-flask-outline"></i> Lab</span></label>
            <label class="ewb-tag-check"><input type="checkbox" class="ewb-filter-tag" id="ewb-f-has-imaging" data-key="has_imaging"> <span class="ewb-tag-pill ewb-tag-imaging"><i class="mdi mdi-radiobox-marked"></i> Imaging</span></label>
            <label class="ewb-tag-check"><input type="checkbox" class="ewb-filter-tag" id="ewb-f-has-rx" data-key="has_prescription"> <span class="ewb-tag-pill ewb-tag-rx"><i class="mdi mdi-pill"></i> Rx</span></label>
            <label class="ewb-tag-check"><input type="checkbox" class="ewb-filter-tag" id="ewb-f-has-referral" data-key="has_referral"> <span class="ewb-tag-pill ewb-tag-referral"><i class="mdi mdi-share-variant"></i> Referral</span></label>
            <label class="ewb-tag-check"><input type="checkbox" class="ewb-filter-tag" id="ewb-f-has-admission" data-key="has_admission"> <span class="ewb-tag-pill ewb-tag-admission"><i class="mdi mdi-bed"></i> Admitted</span></label>
            <label class="ewb-tag-check"><input type="checkbox" class="ewb-filter-tag" id="ewb-f-new-patient" data-key="is_new_patient"> <span class="ewb-tag-pill ewb-tag-new"><i class="mdi mdi-account-plus-outline"></i> New Patient</span></label>
        </div>
        </div>
    </div>
</div>
