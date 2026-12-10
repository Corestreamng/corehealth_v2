<div class="hc-cat-panel" id="cat-billing" data-category="billing">
    <form class="hc-cat-form" action="{{ route('hospital-config.update-category', 'billing') }}" method="POST">
        @csrf
        @method('PUT')

        <div class="hc-cat-banner">
            <div>
                <h4><i class="mdi mdi-cash-register mr-2"></i>Billing, Orders &amp; Walk-In</h4>
                <small class="text-muted">Order auto-billing switches, nursing billing mode, bed billing, credit audit, walk-in permissions, and service categories</small>
            </div>
            <span class="hc-dirty-pill"><i class="mdi mdi-circle-medium"></i> Unsaved changes</span>
        </div>

        <!-- Order Billing -->
        <div class="hc-card" data-keywords="order billing auto bill direct billing lab imaging pharmacy nursing bed credit audit">
            <div class="hc-card-header">
                <h5><i class="mdi mdi-cash-register mr-2"></i>Order Billing &amp; Receivables</h5>
            </div>
            <div class="hc-card-body">
                <div class="hc-searchable-row" data-keywords="lab requests require billing auto bill direct billing">
                    <div class="feature-toggle-row">
                        <div>
                            <label for="lab_requires_billing" class="mb-0 font-weight-bold" style="cursor: pointer;">Lab Requests Require Billing</label>
                            <small class="text-muted d-block">When on, new lab requests wait in the Lab Billing queue. When off, each request is billed the moment it is ordered and goes straight to Sample Collection. Payment and HMO validation must still clear before the sample is taken.</small>
                        </div>
                        <label class="toggle-switch">
                            <input type="checkbox" id="lab_requires_billing" name="lab_requires_billing" value="1" {{ ($config->lab_requires_billing ?? 1) ? 'checked' : '' }}>
                            <span class="toggle-slider"></span>
                        </label>
                    </div>
                </div>

                <div class="hc-searchable-row" data-keywords="imaging requests require billing auto bill direct billing radiology">
                    <div class="feature-toggle-row">
                        <div>
                            <label for="imaging_requires_billing" class="mb-0 font-weight-bold" style="cursor: pointer;">Imaging Requests Require Billing</label>
                            <small class="text-muted d-block">When on, new imaging requests wait in the Imaging Billing queue. When off, each request is billed the moment it is ordered and goes straight to Results. Payment and HMO validation must still clear before the scan.</small>
                        </div>
                        <label class="toggle-switch">
                            <input type="checkbox" id="imaging_requires_billing" name="imaging_requires_billing" value="1" {{ ($config->imaging_requires_billing ?? 1) ? 'checked' : '' }}>
                            <span class="toggle-slider"></span>
                        </label>
                    </div>
                </div>

                <div class="hc-searchable-row" data-keywords="prescriptions require billing pharmacy auto bill direct billing">
                    <div class="feature-toggle-row">
                        <div>
                            <label for="pharmacy_requires_billing" class="mb-0 font-weight-bold" style="cursor: pointer;">Prescriptions Require Billing</label>
                            <small class="text-muted d-block">When on, the pharmacist sets the quantity and bills each prescription. When off, the prescriber sets the quantity in packs, the prescription is billed when ordered and goes straight to Dispense. Payment and HMO validation must still clear before dispensing.</small>
                        </div>
                        <label class="toggle-switch">
                            <input type="checkbox" id="pharmacy_requires_billing" name="pharmacy_requires_billing" value="1" {{ ($config->pharmacy_requires_billing ?? 1) ? 'checked' : '' }}>
                            <span class="toggle-slider"></span>
                        </label>
                    </div>
                </div>

                <div class="hc-searchable-row" data-keywords="nursing maternity billing mode sheet tabbed">
                    <div class="feature-toggle-row flex-wrap" style="gap: 12px;">
                        <div style="flex: 1 1 260px; min-width: 220px;">
                            <label class="mb-0 font-weight-bold" style="cursor: default;">Nursing &amp; Maternity Billing Mode</label>
                            <small class="text-muted d-block">Choose how nurses and midwives record services and consumables in the Billing tab (both web and staff app). <strong>Sheet Mode</strong> opens a daily Services Rendered checklist with live bill accumulation; <strong>Tabbed Mode</strong> uses separate item search tabs.</small>
                        </div>
                        @php $billingMode = $config->nursing_billing_mode ?? 'sheet'; @endphp
                        <div class="btn-group btn-group-sm btn-group-toggle flex-shrink-0" data-toggle="buttons" role="group" aria-label="Nursing billing mode">
                            <label class="btn {{ $billingMode === 'sheet' ? 'btn-primary text-white active' : 'btn-outline-secondary' }} mb-0" style="cursor: pointer; white-space: nowrap;">
                                <input type="radio" name="nursing_billing_mode" id="nursing_billing_mode_sheet" value="sheet" autocomplete="off" {{ $billingMode === 'sheet' ? 'checked' : '' }}>
                                <i class="mdi mdi-clipboard-check-outline mr-1"></i> Sheet Mode
                            </label>
                            <label class="btn {{ $billingMode === 'tabbed' ? 'btn-primary text-white active' : 'btn-outline-secondary' }} mb-0" style="cursor: pointer; white-space: nowrap;">
                                <input type="radio" name="nursing_billing_mode" id="nursing_billing_mode_tabbed" value="tabbed" autocomplete="off" {{ $billingMode === 'tabbed' ? 'checked' : '' }}>
                                <i class="mdi mdi-tab mr-1"></i> Tabbed Mode
                            </label>
                        </div>
                    </div>
                </div>

                <div class="hc-searchable-row" data-keywords="auto daily bed billing cron admission">
                    <div class="feature-toggle-row">
                        <div>
                            <label for="auto_bed_billing_enabled" class="mb-0 font-weight-bold" style="cursor: pointer;">Auto Daily Bed Billing (Shared-Hosting Pseudo-Cron)</label>
                            <small class="text-muted d-block">When on, the first hospital request each day at/after 12:00 AM automatically posts 1 day's bed fee for every occupied admission unless paused by a nurse on that admission. Last sweep: <strong>{{ $config->last_bed_billing_date ? \Carbon\Carbon::parse($config->last_bed_billing_date)->format('d M Y') : 'Not yet run' }}</strong>.</small>
                        </div>
                        <label class="toggle-switch">
                            <input type="checkbox" id="auto_bed_billing_enabled" name="auto_bed_billing_enabled" value="1" {{ ($config->auto_bed_billing_enabled ?? 1) ? 'checked' : '' }}>
                            <span class="toggle-slider"></span>
                        </label>
                    </div>
                </div>

                <div class="hc-searchable-row" data-keywords="credit bills audit staff organisation receivables payroll">
                    <div class="feature-toggle-row">
                        <div>
                            <label for="credit_bills_require_audit" class="mb-0 font-weight-bold" style="cursor: pointer;">Audit Staff &amp; Organisation Bills Before They Become Receivables</label>
                            <small class="text-muted d-block">When on, a bill charged to a staff member or an organisation waits in Ops Audit until it is marked audited; only then can payroll deduct it from the staff member's salary. When off, it is a receivable the moment it is billed.</small>
                        </div>
                        <label class="toggle-switch">
                            <input type="checkbox" id="credit_bills_require_audit" name="credit_bills_require_audit" value="1" {{ ($config->credit_bills_require_audit ?? 1) ? 'checked' : '' }}>
                            <span class="toggle-slider"></span>
                        </label>
                    </div>
                </div>
            </div>
        </div>

        <!-- Walk-In Sales Configuration -->
        <div class="hc-card" data-keywords="walkin walk-in sales otc biller reception lab imaging products procedures free form">
            <div class="hc-card-header">
                <h5><i class="mdi mdi-walk mr-2"></i>Walk-In Sales Configuration</h5>
            </div>
            <div class="hc-card-body">
                <h6 class="text-uppercase text-muted font-weight-bold mb-2" style="font-size: 11px; letter-spacing: 0.5px;">Role Access Control</h6>
                <div class="hc-searchable-row" data-keywords="walkin biller cashier">
                    <div class="feature-toggle-row">
                        <div>
                            <label for="walkin_biller_enabled" class="mb-0 font-weight-bold" style="cursor:pointer;">Billers / Cashiers Can Perform Walk-In Sales</label>
                            <small class="text-muted d-block">Enables Walk-In Sales booking tab directly inside Billing Workbench</small>
                        </div>
                        <label class="toggle-switch">
                            <input type="checkbox" id="walkin_biller_enabled" name="walkin_biller_enabled" value="1" {{ ($config->walkin_biller_enabled ?? true) ? 'checked' : '' }}>
                            <span class="toggle-slider"></span>
                        </label>
                    </div>
                </div>

                <div class="hc-searchable-row mb-3" data-keywords="walkin receptionist">
                    <div class="feature-toggle-row">
                        <div>
                            <label for="walkin_reception_enabled" class="mb-0 font-weight-bold" style="cursor:pointer;">Receptionists Can Perform Walk-In Sales</label>
                            <small class="text-muted d-block">Enables Walk-In Sales booking tab inside Reception Workbench</small>
                        </div>
                        <label class="toggle-switch">
                            <input type="checkbox" id="walkin_reception_enabled" name="walkin_reception_enabled" value="1" {{ ($config->walkin_reception_enabled ?? true) ? 'checked' : '' }}>
                            <span class="toggle-slider"></span>
                        </label>
                    </div>
                </div>

                <h6 class="text-uppercase text-muted font-weight-bold mb-2 mt-3" style="font-size: 11px; letter-spacing: 0.5px;">Granular Departmental Controls</h6>
                @php
                    $walkin_dept_toggles = [
                        'walkin_lab_enabled' => ['Lab Investigations', 'Allow booking walk-in laboratory tests'],
                        'walkin_imaging_enabled' => ['Imaging & Radiology', 'Allow booking walk-in X-ray, Ultrasound & scans'],
                        'walkin_products_enabled' => ['Pharmacy Products', 'Allow OTC / walk-in drug sales'],
                        'walkin_procedures_enabled' => ['Minor & Major Procedures', 'Allow booking walk-in procedures & dressings'],
                        'walkin_free_form_enabled' => ['Free-Form & Custom Items', 'Allow booking unlisted / custom items with ad-hoc pricing'],
                    ];
                @endphp
                @foreach($walkin_dept_toggles as $key => $info)
                    <div class="hc-searchable-row" data-keywords="walkin {{ strtolower($info[0]) }}">
                        <div class="feature-toggle-row">
                            <div>
                                <label for="{{ $key }}" class="mb-0 font-weight-bold" style="cursor:pointer;">{{ $info[0] }}</label>
                                <small class="text-muted d-block">{{ $info[1] }}</small>
                            </div>
                            <label class="toggle-switch">
                                <input type="checkbox" id="{{ $key }}" name="{{ $key }}" value="1" {{ ($config->$key ?? true) ? 'checked' : '' }}>
                                <span class="toggle-slider"></span>
                            </label>
                        </div>
                    </div>
                @endforeach
            </div>
        </div>

        <!-- Service Categories -->
        <div class="hc-card" data-keywords="service categories bed investigation consultation nursing misc imaging morgue registration procedure">
            <div class="hc-card-header">
                <h5><i class="mdi mdi-shape-outline mr-2"></i>Service Categories</h5>
            </div>
            <div class="hc-card-body">
                <p class="text-muted small mb-3"><i class="mdi mdi-information-outline"></i> Configure the category IDs for different service types in your system.</p>
                <div class="row">
                    <div class="col-md-4 mb-3 hc-searchable-row" data-keywords="bed service category id">
                        <label class="form-label font-weight-bold text-secondary">Bed Service Category ID</label>
                        <input type="number" class="form-control" name="bed_service_category_id"
                               value="{{ old('bed_service_category_id', $config->bed_service_category_id ?? 3) }}" min="1">
                    </div>

                    <div class="col-md-4 mb-3 hc-searchable-row" data-keywords="investigation category id lab">
                        <label class="form-label font-weight-bold text-secondary">Investigation Category ID</label>
                        <input type="number" class="form-control" name="investigation_category_id"
                               value="{{ old('investigation_category_id', $config->investigation_category_id ?? 2) }}" min="1">
                    </div>

                    <div class="col-md-4 mb-3 hc-searchable-row" data-keywords="consultation category id">
                        <label class="form-label font-weight-bold text-secondary">Consultation Category ID</label>
                        <input type="number" class="form-control" name="consultation_category_id"
                               value="{{ old('consultation_category_id', $config->consultation_category_id ?? 1) }}" min="1">
                    </div>

                    <div class="col-md-4 mb-3 hc-searchable-row" data-keywords="nursing service category">
                        <label class="form-label font-weight-bold text-secondary">Nursing Service Category</label>
                        <input type="number" class="form-control" name="nursing_service_category"
                               value="{{ old('nursing_service_category', $config->nursing_service_category ?? 4) }}" min="1">
                    </div>

                    <div class="col-md-4 mb-3 hc-searchable-row" data-keywords="misc service category id">
                        <label class="form-label font-weight-bold text-secondary">Misc Service Category ID</label>
                        <input type="number" class="form-control" name="misc_service_category_id"
                               value="{{ old('misc_service_category_id', $config->misc_service_category_id ?? 5) }}" min="1">
                    </div>

                    <div class="col-md-4 mb-3 hc-searchable-row" data-keywords="imaging category id">
                        <label class="form-label font-weight-bold text-secondary">Imaging Category ID</label>
                        <input type="number" class="form-control" name="imaging_category_id"
                               value="{{ old('imaging_category_id', $config->imaging_category_id ?? 6) }}" min="1">
                    </div>

                    <div class="col-md-4 mb-3 hc-searchable-row" data-keywords="morgue category id mortuary">
                        <label class="form-label font-weight-bold text-secondary">Morgue Category ID</label>
                        <input type="number" class="form-control" name="morgue_category_id"
                               value="{{ old('morgue_category_id', $config->morgue_category_id ?? 9) }}" min="1">
                    </div>

                    <div class="col-md-4 mb-3 hc-searchable-row" data-keywords="registration category auto bill">
                        <label class="form-label font-weight-bold text-secondary">Registration Category</label>
                        <select class="form-control" name="registration_category_id">
                            <option value="">-- Select Category --</option>
                            @foreach($serviceCategories as $category)
                                <option value="{{ $category->id }}" {{ old('registration_category_id', $config->registration_category_id) == $category->id ? 'selected' : '' }}>
                                    {{ $category->category_name }} (ID: {{ $category->id }})
                                </option>
                            @endforeach
                        </select>
                        <small class="text-muted">Auto-billed at patient registration</small>
                    </div>

                    <div class="col-md-4 mb-3 hc-searchable-row" data-keywords="procedure category surgical">
                        <label class="form-label font-weight-bold text-secondary">Procedure Category</label>
                        <select class="form-control" name="procedure_category_id">
                            <option value="">-- Select Category --</option>
                            @foreach($serviceCategories as $category)
                                <option value="{{ $category->id }}" {{ old('procedure_category_id', $config->procedure_category_id) == $category->id ? 'selected' : '' }}>
                                    {{ $category->category_name }} (ID: {{ $category->id }})
                                </option>
                            @endforeach
                        </select>
                        <small class="text-muted">Shows procedure-specific fields</small>
                    </div>
                </div>
            </div>
        </div>

        <div class="hc-save-bar">
            <span class="text-muted small"><i class="mdi mdi-shield-check-outline mr-1"></i>Saves only <strong>Billing, Orders &amp; Walk-In</strong> settings</span>
            <button type="submit" class="btn hc-save-btn">
                <i class="mdi mdi-content-save mr-1"></i> Save Billing, Orders &amp; Walk-In
            </button>
        </div>
    </form>
</div>
