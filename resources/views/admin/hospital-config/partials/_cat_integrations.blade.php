<div class="hc-cat-panel" id="cat-integrations" data-category="integrations">
    <form class="hc-cat-form" action="{{ route('hospital-config.update-category', 'integrations') }}" method="POST">
        @csrf
        @method('PUT')

        <div class="hc-cat-banner">
            <div>
                <h4><i class="mdi mdi-connection mr-2"></i>Integrations &amp; SDK</h4>
                <small class="text-muted">WeCare247 telehealth, DHIS2 tracker, CoreHMS SuperAdmin, API credentials, and Partner EMR SDK</small>
            </div>
            <span class="hc-dirty-pill"><i class="mdi mdi-circle-medium"></i> Unsaved changes</span>
        </div>

        <!-- WeCare247 Telehealth Integration -->
        <div class="hc-card" id="wecare-settings" data-keywords="wecare247 wecare telehealth sync encounters labs patient lookup connectivity probe">
            <div class="hc-card-header">
                <h5><i class="mdi mdi-cellphone-link mr-2"></i>WeCare247 Telehealth Integration</h5>
                <span class="badge {{ $config->wecare_enabled ? 'badge-success' : 'badge-secondary' }} px-3 py-2" id="wecare-header-badge" style="border-radius: 20px;">
                    <i class="mdi {{ $config->wecare_enabled ? 'mdi-check-circle' : 'mdi-power-standby' }} mr-1"></i>
                    {{ $config->wecare_enabled ? 'Integration Active' : 'Integration Turned Off' }}
                </span>
            </div>
            <div class="hc-card-body">
                <p class="text-muted small mb-3">
                    <i class="mdi mdi-information-outline text-info mr-1"></i>
                    Connect this CoreHealth hospital instance to the <strong>WeCare247 Telehealth Platform</strong> for bidirectional patient, encounter, and lab report sync.
                </p>

                <!-- Master Switch -->
                <div class="p-3 mb-4 rounded hc-searchable-row" style="background: {{ $config->wecare_enabled ? '#f0fdf4; border: 1px solid #bbf7d0;' : '#f8f9fa; border: 1px solid #e9ecef;' }}" id="wecare-master-switch-box" data-keywords="wecare enabled master sync toggle">
                    <div class="feature-toggle-row">
                        <div>
                            <label class="mb-0 font-weight-bold text-dark" for="wecare_enabled" style="cursor:pointer;">
                                <i class="mdi mdi-power mr-1 text-primary"></i>Master WeCare247 Sync Toggle
                            </label>
                            <small class="text-muted d-block">Turn on or off all inbound and outbound synchronization with WeCare247.</small>
                        </div>
                        <label class="toggle-switch">
                            <input type="checkbox" id="wecare_enabled" name="wecare_enabled" value="1" {{ $config->wecare_enabled ? 'checked' : '' }} onchange="toggleWeCareActiveBadge(this.checked)">
                            <span class="toggle-slider"></span>
                        </label>
                    </div>
                </div>

                <!-- Inbound Credentials -->
                <div class="p-3 mb-4 rounded border bg-light">
                    <h6 class="text-dark font-weight-bold mb-2"><i class="mdi mdi-key-variant text-warning mr-1"></i>CoreHealth Inbound Credentials</h6>
                    <p class="text-muted small mb-2">Copy these into <strong>WeCare247 Facility Admin &gt; Settings &gt; CoreHealth Sync</strong>.</p>
                    <div class="row">
                        <div class="col-md-6 mb-2">
                            <label class="text-xs text-muted font-weight-bold text-uppercase">CoreHealth Base URL</label>
                            <div class="input-group input-group-sm">
                                <input type="text" class="form-control bg-white" readonly value="{{ url('/api') }}" id="wecare_ch_base_url">
                                <div class="input-group-append">
                                    <button class="btn btn-outline-secondary" type="button" onclick="copyWeCareCredential('{{ url('/api') }}', 'Base URL')">
                                        <i class="mdi mdi-content-copy"></i>
                                    </button>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-3 mb-2">
                            <label class="text-xs text-muted font-weight-bold text-uppercase">Facility ID</label>
                            <input type="text" class="form-control form-control-sm bg-white" readonly value="{{ $config->id ?? 1 }}">
                        </div>
                        <div class="col-md-3 mb-2">
                            <label class="text-xs text-muted font-weight-bold text-uppercase">Client ID</label>
                            <input type="text" class="form-control form-control-sm bg-white" readonly value="{{ $config->client_id ?? '123' }}">
                        </div>
                    </div>
                </div>

                <!-- Outbound Config -->
                <div class="row mb-3">
                    <div class="col-md-6 mb-3 hc-searchable-row" data-keywords="wecare platform url">
                        <label class="form-label font-weight-bold">WeCare247 Platform URL</label>
                        <input type="url" class="form-control" name="wecare_url" id="wecare_url_input" value="{{ $config->wecare_url }}" placeholder="https://app.wecare247.com or http://localhost:3000">
                    </div>
                    <div class="col-md-6 mb-3 hc-searchable-row" data-keywords="wecare facility identifier code">
                        <label class="form-label font-weight-bold">WeCare Facility Identifier / Code</label>
                        <input type="text" class="form-control" name="wecare_facility_id" value="{{ $config->wecare_facility_id }}" placeholder="e.g. 67092b3a987654321...">
                    </div>
                    <div class="col-md-12 mb-3 hc-searchable-row" data-keywords="wecare shared api key webhook secret">
                        <label class="form-label font-weight-bold">WeCare Shared API Key / Webhook Secret</label>
                        <div class="input-group">
                            <input type="password" class="form-control" name="wecare_api_key" id="wecare_api_key_input" value="{{ $config->wecare_api_key }}" placeholder="Shared secret for signing outbound payloads">
                            <div class="input-group-append">
                                <button class="btn btn-outline-secondary" type="button" onclick="var el = document.getElementById('wecare_api_key_input'); el.type = el.type === 'password' ? 'text' : 'password';">
                                    <i class="mdi mdi-eye-outline"></i>
                                </button>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Sync Policies -->
                <div class="hc-searchable-row" data-keywords="ingest teleconsultation encounters">
                    <div class="feature-toggle-row">
                        <div>
                            <label class="mb-0 font-weight-bold" for="wecare_auto_sync_encounters" style="cursor:pointer;">Ingest Tele-Consultation Encounters</label>
                            <small class="text-muted d-block">Automatically create encounter records when a teleconsultation completes in WeCare.</small>
                        </div>
                        <label class="toggle-switch">
                            <input type="checkbox" id="wecare_auto_sync_encounters" name="wecare_auto_sync_encounters" value="1" {{ $config->wecare_auto_sync_encounters ? 'checked' : '' }}>
                            <span class="toggle-slider"></span>
                        </label>
                    </div>
                </div>

                <div class="hc-searchable-row" data-keywords="push verified lab investigation results wecare">
                    <div class="feature-toggle-row">
                        <div>
                            <label class="mb-0 font-weight-bold" for="wecare_auto_sync_labs" style="cursor:pointer;">Push Verified Lab &amp; Investigation Results</label>
                            <small class="text-muted d-block">Dispatch verified lab reports to WeCare247 patient portal when approved.</small>
                        </div>
                        <label class="toggle-switch">
                            <input type="checkbox" id="wecare_auto_sync_labs" name="wecare_auto_sync_labs" value="1" {{ $config->wecare_auto_sync_labs ? 'checked' : '' }}>
                            <span class="toggle-slider"></span>
                        </label>
                    </div>
                </div>

                <div class="hc-searchable-row mb-3" data-keywords="demographic lookup mrn phone wecare">
                    <div class="feature-toggle-row">
                        <div>
                            <label class="mb-0 font-weight-bold" for="wecare_allow_patient_lookup" style="cursor:pointer;">Allow Demographic Lookups</label>
                            <small class="text-muted d-block">Allow WeCare247 Facility Admin to query hospital MRN or phone number.</small>
                        </div>
                        <label class="toggle-switch">
                            <input type="checkbox" id="wecare_allow_patient_lookup" name="wecare_allow_patient_lookup" value="1" {{ $config->wecare_allow_patient_lookup ? 'checked' : '' }}>
                            <span class="toggle-slider"></span>
                        </label>
                    </div>
                </div>

                <!-- Connectivity Probe -->
                <div class="p-3 rounded bg-light border d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <div>
                        <h6 class="mb-1 font-weight-bold text-dark"><i class="mdi mdi-lan-connect mr-1 text-info"></i>Test Connectivity</h6>
                        <small class="text-muted d-block">Probe the remote WeCare247 instance to verify reachability and latency.</small>
                    </div>
                    <button type="button" class="btn btn-outline-primary btn-sm" id="btn-test-wecare-probe" onclick="runWeCareProbe()">
                        <i class="mdi mdi-refresh mr-1"></i> Test Connection
                    </button>
                </div>
                <div id="wecare-probe-result" class="mt-2" style="display: none;"></div>
            </div>
        </div>

        <!-- DHIS2 Integration -->
        <div class="hc-card" data-keywords="dhis2 api url username password org unit tracked entity program stage attribute">
            <div class="hc-card-header">
                <h5><i class="mdi mdi-server-network mr-2"></i>DHIS2 Integration</h5>
            </div>
            <div class="hc-card-body">
                <div class="row">
                    <div class="col-md-12 mb-3 hc-searchable-row" data-keywords="dhis2 api url">
                        <label class="form-label font-weight-bold text-secondary">DHIS2 API URL</label>
                        <input type="text" class="form-control" name="dhis_api_url" value="{{ old('dhis_api_url', $config->dhis_api_url) }}" placeholder="http://localhost:8080/api">
                        <small class="text-muted">No trailing slash</small>
                    </div>
                    <div class="col-md-6 mb-3 hc-searchable-row" data-keywords="dhis2 username">
                        <label class="form-label font-weight-bold text-secondary">Username</label>
                        <input type="text" class="form-control" name="dhis_username" value="{{ old('dhis_username', $config->dhis_username) }}">
                    </div>
                    <div class="col-md-6 mb-3 hc-searchable-row" data-keywords="dhis2 password">
                        <label class="form-label font-weight-bold text-secondary">Password</label>
                        <input type="password" class="form-control" name="dhis_pass" value="{{ old('dhis_pass', $config->dhis_pass) }}">
                    </div>
                    <div class="col-md-6 mb-3 hc-searchable-row" data-keywords="dhis2 organization unit">
                        <label class="form-label font-weight-bold text-secondary">Organization Unit</label>
                        <input type="text" class="form-control" name="dhis_org_unit" value="{{ old('dhis_org_unit', $config->dhis_org_unit) }}">
                    </div>
                    <div class="col-md-6 mb-3 hc-searchable-row" data-keywords="dhis2 tracked entity type">
                        <label class="form-label font-weight-bold text-secondary">Tracked Entity Type</label>
                        <input type="text" class="form-control" name="dhis_tracked_entity_type" value="{{ old('dhis_tracked_entity_type', $config->dhis_tracked_entity_type) }}">
                    </div>
                    <div class="col-md-12 mb-3 hc-searchable-row" data-keywords="dhis2 tracked entity program">
                        <label class="form-label font-weight-bold text-secondary">Tracked Entity Program</label>
                        <input type="text" class="form-control" name="dhis_tracked_entity_program" value="{{ old('dhis_tracked_entity_program', $config->dhis_tracked_entity_program) }}">
                    </div>
                    <div class="col-md-6 mb-3 hc-searchable-row" data-keywords="dhis2 program stage 1">
                        <label class="form-label font-weight-bold text-secondary">Program Stage 1 (First Visit)</label>
                        <input type="text" class="form-control" name="dhis_tracked_entity_program_stage1" value="{{ old('dhis_tracked_entity_program_stage1', $config->dhis_tracked_entity_program_stage1) }}">
                    </div>
                    <div class="col-md-6 mb-3 hc-searchable-row" data-keywords="dhis2 program stage 2">
                        <label class="form-label font-weight-bold text-secondary">Program Stage 2 (Follow Up)</label>
                        <input type="text" class="form-control" name="dhis_tracked_entity_program_stage2" value="{{ old('dhis_tracked_entity_program_stage2', $config->dhis_tracked_entity_program_stage2) }}">
                    </div>
                    <div class="col-md-12 mb-3 hc-searchable-row" data-keywords="dhis2 event data element">
                        <label class="form-label font-weight-bold text-secondary">Event Data Element</label>
                        <input type="text" class="form-control" name="dhis_tracked_entity_program_event_dataelement" value="{{ old('dhis_tracked_entity_program_event_dataelement', $config->dhis_tracked_entity_program_event_dataelement) }}">
                        <small class="text-muted">Data element for event (reason for encounter)</small>
                    </div>
                    <div class="col-md-12 mt-1 mb-2"><h6 class="font-weight-bold text-secondary border-bottom pb-2">Tracked Entity Attributes</h6></div>
                    <div class="col-md-6 mb-3 hc-searchable-row" data-keywords="dhis2 first name attribute">
                        <label class="form-label font-weight-bold text-secondary">First Name Attribute</label>
                        <input type="text" class="form-control" name="dhis_tracked_entity_attr_fname" value="{{ old('dhis_tracked_entity_attr_fname', $config->dhis_tracked_entity_attr_fname) }}">
                    </div>
                    <div class="col-md-6 mb-3 hc-searchable-row" data-keywords="dhis2 last name attribute">
                        <label class="form-label font-weight-bold text-secondary">Last Name Attribute</label>
                        <input type="text" class="form-control" name="dhis_tracked_entity_attr_lname" value="{{ old('dhis_tracked_entity_attr_lname', $config->dhis_tracked_entity_attr_lname) }}">
                    </div>
                    <div class="col-md-4 mb-0 hc-searchable-row" data-keywords="dhis2 gender attribute">
                        <label class="form-label font-weight-bold text-secondary">Gender Attribute</label>
                        <input type="text" class="form-control" name="dhis_tracked_entity_attr_gender" value="{{ old('dhis_tracked_entity_attr_gender', $config->dhis_tracked_entity_attr_gender) }}">
                    </div>
                    <div class="col-md-4 mb-0 hc-searchable-row" data-keywords="dhis2 date of birth attribute">
                        <label class="form-label font-weight-bold text-secondary">Date of Birth Attribute</label>
                        <input type="text" class="form-control" name="dhis_tracked_entity_attr_dob" value="{{ old('dhis_tracked_entity_attr_dob', $config->dhis_tracked_entity_attr_dob) }}">
                    </div>
                    <div class="col-md-4 mb-0 hc-searchable-row" data-keywords="dhis2 city attribute">
                        <label class="form-label font-weight-bold text-secondary">City Attribute</label>
                        <input type="text" class="form-control" name="dhis_tracked_entity_attr_city" value="{{ old('dhis_tracked_entity_attr_city', $config->dhis_tracked_entity_attr_city) }}">
                    </div>
                </div>
            </div>
        </div>

        <!-- CoreHMS SuperAdmin & Legacy API Credentials -->
        <div class="hc-card" data-keywords="corehms superadmin url username password client id secret">
            <div class="hc-card-header">
                <h5><i class="mdi mdi-account-supervisor mr-2"></i>CoreHMS SuperAdmin &amp; API Credentials</h5>
            </div>
            <div class="hc-card-body">
                <div class="row">
                    <div class="col-md-12 mb-3 hc-searchable-row" data-keywords="corehms superadmin url">
                        <label class="form-label font-weight-bold text-secondary">SuperAdmin URL</label>
                        <input type="text" class="form-control" name="corehms_superadmin_url" value="{{ old('corehms_superadmin_url', $config->corehms_superadmin_url) }}" placeholder="https://corehms.com/api">
                    </div>
                    <div class="col-md-6 mb-3 hc-searchable-row" data-keywords="corehms superadmin username">
                        <label class="form-label font-weight-bold text-secondary">SuperAdmin Username</label>
                        <input type="text" class="form-control" name="corehms_superadmin_username" value="{{ old('corehms_superadmin_username', $config->corehms_superadmin_username) }}">
                    </div>
                    <div class="col-md-6 mb-3 hc-searchable-row" data-keywords="corehms superadmin password">
                        <label class="form-label font-weight-bold text-secondary">SuperAdmin Password</label>
                        <input type="password" class="form-control" name="corehms_superadmin_pass" value="{{ old('corehms_superadmin_pass', $config->corehms_superadmin_pass) }}">
                    </div>
                    <div class="col-md-6 mb-0 hc-searchable-row" data-keywords="legacy client id">
                        <label class="form-label font-weight-bold text-secondary">Client ID</label>
                        <input type="text" class="form-control" name="client_id" value="{{ old('client_id', $config->client_id) }}">
                    </div>
                    <div class="col-md-6 mb-0 hc-searchable-row" data-keywords="legacy client secret">
                        <label class="form-label font-weight-bold text-secondary">Client Secret</label>
                        <input type="password" class="form-control" name="client_secret" value="{{ old('client_secret', $config->client_secret) }}">
                    </div>
                </div>
            </div>
        </div>

        <div class="hc-save-bar mb-4">
            <span class="text-muted small"><i class="mdi mdi-shield-check-outline mr-1"></i>Saves <strong>WeCare247, DHIS2, CoreHMS &amp; API Credentials</strong></span>
            <button type="submit" class="btn hc-save-btn">
                <i class="mdi mdi-content-save mr-1"></i> Save Integrations
            </button>
        </div>
    </form>

    <!-- Partner EMR SDK & AI Scribe Management (independent CRUD, outside config form) -->
    <div id="sdk-settings" class="hc-card" data-keywords="sdk partner emr ai scribe oauth token broker clients sessions telemetry">
        @if(session('new_client_secret'))
            <div class="alert alert-warning m-3 mb-0" role="alert" style="border-radius: 8px; border-left: 4px solid #f6c23e; background-color: #fffdf5;">
                <div class="d-flex justify-content-between align-items-start">
                    <div>
                        <h6 class="alert-heading text-dark font-weight-bold mb-1">
                            <i class="mdi mdi-key-alert mr-1 text-warning"></i> New Client Secret Generated!
                        </h6>
                        <p class="mb-2 text-muted small">
                            Client ID: <strong class="text-dark">{{ session('new_client_id') }}</strong>. Copy this secret now — it is stored as a bcrypt hash and will <strong>never</strong> be displayed again.
                        </p>
                        <div class="input-group input-group-sm" style="max-width: 520px;">
                            <input type="text" id="flash-new-secret-input" class="form-control font-monospace bg-white" readonly value="{{ session('new_client_secret') }}">
                            <div class="input-group-append">
                                <button type="button" class="btn btn-warning text-dark font-weight-bold" onclick="copySecretToClipboard('flash-new-secret-input')">
                                    <i class="mdi mdi-content-copy mr-1"></i> Copy Secret
                                </button>
                            </div>
                        </div>
                    </div>
                    <button type="button" class="close" data-dismiss="alert" aria-label="Close"><span aria-hidden="true">&times;</span></button>
                </div>
            </div>
        @endif

        <div class="hc-card-header">
            <h5><i class="mdi mdi-code-tags mr-2"></i>Partner EMR SDK &amp; AI Scribe Management</h5>
            <button type="button" class="btn btn-primary btn-sm font-weight-bold" data-toggle="modal" data-target="#registerSdkClientModal">
                <i class="mdi mdi-plus-circle mr-1"></i> Register Client
            </button>
        </div>
        <div class="hc-card-body">
            <!-- KPI Metrics -->
            <div class="row mb-4">
                <div class="col-md-2 col-6 mb-2">
                    <div class="p-3 rounded text-center bg-light border">
                        <div class="text-xs text-uppercase font-weight-bold text-muted">Clients</div>
                        <div class="h4 mb-0 font-weight-bold text-dark">{{ $totalClients ?? count($sdkClients) }}</div>
                        <small class="text-success font-weight-bold">{{ $activeClients ?? 0 }} Active</small>
                    </div>
                </div>
                <div class="col-md-2 col-6 mb-2">
                    <div class="p-3 rounded text-center bg-light border">
                        <div class="text-xs text-uppercase font-weight-bold text-muted">Active Sessions</div>
                        <div class="h4 mb-0 font-weight-bold text-primary">{{ $activeTokens ?? 0 }}</div>
                        <small class="text-muted">Live Bearers</small>
                    </div>
                </div>
                <div class="col-md-2 col-6 mb-2">
                    <div class="p-3 rounded text-center bg-light border">
                        <div class="text-xs text-uppercase font-weight-bold text-muted">Tokens Minted</div>
                        <div class="h4 mb-0 font-weight-bold text-dark">{{ $totalTokensIssued ?? 0 }}</div>
                        <small class="text-muted">OAuth Sessions</small>
                    </div>
                </div>
                <div class="col-md-3 col-6 mb-2">
                    <div class="p-3 rounded text-center bg-light border">
                        <div class="text-xs text-uppercase font-weight-bold text-muted">LLM Tokens</div>
                        <div class="h4 mb-0 font-weight-bold text-info">{{ number_format($totalTokensConsumed ?? 0) }}</div>
                        <small class="text-muted">{{ number_format($localScribeTokens ?? 0) }} Local &bull; {{ number_format($apiScribeTokens ?? 0) }} API</small>
                    </div>
                </div>
                <div class="col-md-3 col-12 mb-2">
                    <div class="p-3 rounded text-center bg-light border">
                        <div class="text-xs text-uppercase font-weight-bold text-muted">Scribe Sign-offs</div>
                        <div class="h4 mb-0 font-weight-bold text-success">{{ $totalScribeSigned ?? 0 }}</div>
                        <small class="text-muted">Clinical Notes</small>
                    </div>
                </div>
            </div>

            <!-- SDK Sub-navigation -->
            <ul class="nav nav-pills hc-subnav" id="sdkSubTabs" role="tablist">
                <li class="nav-item">
                    <a class="nav-link active" data-toggle="pill" href="#sdk-pane-clients" role="tab">
                        <i class="mdi mdi-key-variant"></i> Registered Clients ({{ count($sdkClients) }})
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link" data-toggle="pill" href="#sdk-pane-tokens" role="tab">
                        <i class="mdi mdi-history"></i> Session Tokens ({{ count($recentTokenAudits) }})
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link" data-toggle="pill" href="#sdk-pane-scribe" role="tab">
                        <i class="mdi mdi-robot-outline"></i> Scribe Sign-offs ({{ count($recentScribeAudits) }})
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link" data-toggle="pill" href="#sdk-pane-telemetry" role="tab">
                        <i class="mdi mdi-chart-timeline-variant-shimmer"></i> LLM Telemetry
                    </a>
                </li>
            </ul>

            <div class="tab-content">
                <!-- Clients -->
                <div class="tab-pane fade show active" id="sdk-pane-clients" role="tabpanel">
                    <div class="table-responsive">
                        <table class="table table-hover table-bordered mb-0" style="font-size: 0.88rem;">
                            <thead class="thead-light">
                                <tr>
                                    <th>Client ID &amp; Name</th>
                                    <th>Organization</th>
                                    <th>Allowed Scopes</th>
                                    <th>LLM Tokens</th>
                                    <th>Rate Limit</th>
                                    <th>Status</th>
                                    <th class="text-center" style="width: 190px;">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($sdkClients as $client)
                                    <tr>
                                        <td>
                                            <div class="font-weight-bold text-dark font-monospace">{{ $client->client_id }}</div>
                                            <small class="text-muted">{{ $client->name }}</small>
                                        </td>
                                        <td>{{ $client->organization ?? '—' }}</td>
                                        <td>
                                            @if(in_array('*', $client->allowed_scopes ?? []))
                                                <span class="badge badge-success">Full Access (*)</span>
                                            @else
                                                @foreach($client->allowed_scopes ?? [] as $scope)
                                                    <span class="badge badge-secondary mr-1 mb-1">{{ $scope }}</span>
                                                @endforeach
                                            @endif
                                        </td>
                                        <td><span class="badge badge-light border text-primary font-monospace">{{ number_format($clientTokensMap[$client->client_id] ?? 0) }}</span></td>
                                        <td><span class="badge badge-light border text-dark">{{ $client->rate_limit_rpm }} rpm</span></td>
                                        <td>
                                            @if($client->is_active)
                                                <span class="badge badge-success px-2 py-1">Active</span>
                                            @else
                                                <span class="badge badge-secondary px-2 py-1">Disabled</span>
                                            @endif
                                        </td>
                                        <td class="text-center">
                                            <div class="btn-group btn-group-sm" role="group">
                                                <button type="button" class="btn btn-outline-info" title="View / Copy .env Snippet"
                                                    onclick="openEnvSnippetModal('{{ $client->client_id }}', '{{ addslashes($client->name) }}', '{{ url('/') }}')">
                                                    <i class="mdi mdi-file-code-outline"></i> .env
                                                </button>
                                                <button type="button" class="btn btn-outline-warning" title="Rotate Secret Key"
                                                    onclick="confirmRotateSdkSecret('{{ $client->client_id }}', '{{ route('hospital-config.sdk-clients.rotate', $client->id) }}')">
                                                    <i class="mdi mdi-key-refresh"></i>
                                                </button>
                                                <button type="button" class="btn {{ $client->is_active ? 'btn-outline-secondary' : 'btn-outline-success' }}"
                                                    title="{{ $client->is_active ? 'Deactivate Client' : 'Activate Client' }}"
                                                    onclick="toggleSdkClientStatus('{{ $client->client_id }}', '{{ route('hospital-config.sdk-clients.toggle', $client->id) }}', {{ $client->is_active ? 'true' : 'false' }})">
                                                    <i class="mdi {{ $client->is_active ? 'mdi-pause-circle-outline' : 'mdi-play-circle-outline' }}"></i>
                                                </button>
                                                <button type="button" class="btn btn-outline-danger" title="Delete Client"
                                                    onclick="confirmDeleteSdkClient('{{ $client->client_id }}', '{{ route('hospital-config.sdk-clients.destroy', $client->id) }}')">
                                                    <i class="mdi mdi-trash-can-outline"></i>
                                                </button>
                                            </div>
                                        </td>
                                    </tr>
                                @empty
                                    <tr><td colspan="7" class="text-center py-4 text-muted">No Partner EMR SDK Clients registered yet.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>

                <!-- Session Tokens -->
                <div class="tab-pane fade" id="sdk-pane-tokens" role="tabpanel">
                    <div class="table-responsive">
                        <table class="table table-sm table-hover table-bordered mb-0" style="font-size: 0.85rem;">
                            <thead class="thead-light">
                                <tr>
                                    <th>Client</th>
                                    <th>Patient / Enc</th>
                                    <th>Token JTI</th>
                                    <th>Client IP</th>
                                    <th>Issued</th>
                                    <th>Status</th>
                                    <th class="text-center">Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($recentTokenAudits as $audit)
                                    @php
                                        $isRevoked = !is_null($audit->revoked_at);
                                        $isExpired = $audit->expires_at && $audit->expires_at->isPast();
                                    @endphp
                                    <tr>
                                        <td><span class="font-weight-bold font-monospace">{{ $audit->client_id }}</span></td>
                                        <td>
                                            <span class="badge badge-light border">Pt #{{ $audit->patient_id ?? 'N/A' }}</span>
                                            <span class="badge badge-light border">Enc #{{ $audit->encounter_id ?? 'N/A' }}</span>
                                        </td>
                                        <td><span class="font-monospace text-muted" title="{{ $audit->token_jti }}">{{ Str::limit($audit->token_jti, 18, '...') }}</span></td>
                                        <td>{{ $audit->ip_address ?? '127.0.0.1' }}</td>
                                        <td>{{ $audit->issued_at ? $audit->issued_at->diffForHumans() : '—' }}</td>
                                        <td>
                                            @if($isRevoked)
                                                <span class="badge badge-danger">Revoked</span>
                                            @elseif($isExpired)
                                                <span class="badge badge-secondary">Expired</span>
                                            @else
                                                <span class="badge badge-success">Active</span>
                                            @endif
                                        </td>
                                        <td class="text-center">
                                            @if(!$isRevoked && !$isExpired)
                                                <button type="button" class="btn btn-outline-danger btn-xs py-0 px-2"
                                                    onclick="confirmRevokeSdkToken('{{ $audit->token_jti }}', '{{ route('hospital-config.sdk-tokens.revoke', $audit->token_jti) }}')">
                                                    Revoke
                                                </button>
                                            @else
                                                <span class="text-muted">—</span>
                                            @endif
                                        </td>
                                    </tr>
                                @empty
                                    <tr><td colspan="7" class="text-center py-3 text-muted">No SDK session tokens issued yet.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>

                <!-- Scribe Audits -->
                <div class="tab-pane fade" id="sdk-pane-scribe" role="tabpanel">
                    <div class="table-responsive">
                        <table class="table table-sm table-hover table-bordered mb-0" style="font-size: 0.85rem;">
                            <thead class="thead-light">
                                <tr>
                                    <th>Date / Time</th>
                                    <th>Clinician</th>
                                    <th>Patient</th>
                                    <th>Taxonomy</th>
                                    <th>Model</th>
                                    <th>Orders</th>
                                    <th>Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($recentScribeAudits as $scribe)
                                    @php
                                        $clinicianUser = $scribe->user;
                                        $patientUser = optional($scribe->patient)->user;
                                        $dispatchedCount = is_array($scribe->orders_dispatched_json) ? count($scribe->orders_dispatched_json) : 0;
                                    @endphp
                                    <tr>
                                        <td>
                                            {{ $scribe->created_at ? $scribe->created_at->format('M d, H:i') : '—' }}
                                            <small class="text-muted d-block">{{ $scribe->created_at ? $scribe->created_at->diffForHumans() : '' }}</small>
                                        </td>
                                        <td>
                                            @if($clinicianUser)
                                                <span class="font-weight-bold text-dark">{{ $clinicianUser->surname . ' ' . $clinicianUser->firstname . ($clinicianUser->othername ? ' ' . $clinicianUser->othername : '') }}</span>
                                                <small class="text-muted d-block text-capitalize">{{ $scribe->role ?? 'Doctor' }}</small>
                                            @else
                                                <span class="text-muted">System / Unknown</span>
                                            @endif
                                        </td>
                                        <td>
                                            @if($patientUser)
                                                <span class="text-dark">{{ $patientUser->surname . ' ' . $patientUser->firstname . ($patientUser->othername ? ' ' . $patientUser->othername : '') }}</span>
                                                <small class="text-muted d-block">File: {{ optional($scribe->patient)->file_no ?? 'N/A' }}</small>
                                            @else
                                                <span class="text-muted">Pt #{{ $scribe->patient_id ?? 'N/A' }}</span>
                                            @endif
                                        </td>
                                        <td><span class="badge badge-info text-uppercase">{{ $scribe->taxonomy_type ?? 'SOAP' }}</span></td>
                                        <td><span class="badge badge-light border text-dark font-monospace">{{ $scribe->model_used ?? 'gemini-2.5-flash' }}</span></td>
                                        <td>
                                            @if($dispatchedCount > 0)
                                                <span class="badge badge-success">{{ $dispatchedCount }} dispatched</span>
                                            @else
                                                <span class="badge badge-light border text-muted">0 orders</span>
                                            @endif
                                        </td>
                                        <td>
                                            @if($scribe->signed_at)
                                                <span class="badge badge-success px-2 py-1">Signed</span>
                                            @else
                                                <span class="badge badge-warning px-2 py-1">Draft</span>
                                            @endif
                                        </td>
                                    </tr>
                                @empty
                                    <tr><td colspan="7" class="text-center py-3 text-muted">No AI scribe processing sessions recorded yet.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>

                <!-- LLM Telemetry -->
                <div class="tab-pane fade" id="sdk-pane-telemetry" role="tabpanel">
                    <div class="table-responsive">
                        <table class="table table-sm table-hover table-bordered mb-0" style="font-size: 0.85rem;">
                            <thead class="thead-light">
                                <tr>
                                    <th>Timestamp</th>
                                    <th>Source / Caller</th>
                                    <th>Provider &amp; Model</th>
                                    <th>Prompt</th>
                                    <th>Completion</th>
                                    <th>Total Tokens</th>
                                    <th>Latency</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($recentLlmAudits as $tokenAudit)
                                    @php $callerUser = $tokenAudit->user; @endphp
                                    <tr>
                                        <td>
                                            {{ $tokenAudit->created_at ? $tokenAudit->created_at->format('M d, H:i:s') : '—' }}
                                            <small class="text-muted d-block">{{ $tokenAudit->created_at ? $tokenAudit->created_at->diffForHumans() : '' }}</small>
                                        </td>
                                        <td>
                                            @if($tokenAudit->source === 'api_scribe')
                                                <span class="badge badge-primary px-2 py-1">API SCRIBE</span>
                                                <small class="font-monospace text-dark d-block mt-1 font-weight-bold">{{ $tokenAudit->client_id ?? 'Unknown Client' }}</small>
                                            @else
                                                <span class="badge badge-info px-2 py-1">LOCAL SCRIBE</span>
                                                @if($callerUser)
                                                    <small class="text-muted d-block mt-1 font-weight-bold">{{ $callerUser->surname . ' ' . $callerUser->firstname . ($callerUser->othername ? ' ' . $callerUser->othername : '') }}</small>
                                                @endif
                                            @endif
                                        </td>
                                        <td>
                                            <span class="text-uppercase font-weight-bold text-secondary text-xs">{{ $tokenAudit->provider ?? 'gemini' }}</span>
                                            <div class="font-monospace text-dark text-xs">{{ $tokenAudit->model ?? 'gemini-2.5-flash' }}</div>
                                        </td>
                                        <td><span class="font-monospace text-muted">{{ number_format($tokenAudit->prompt_tokens ?? 0) }}</span></td>
                                        <td><span class="font-monospace text-muted">{{ number_format($tokenAudit->completion_tokens ?? 0) }}</span></td>
                                        <td>
                                            <span class="badge badge-light border text-primary font-weight-bold font-monospace">{{ number_format($tokenAudit->total_tokens ?? 0) }}</span>
                                            @if($tokenAudit->is_estimated)
                                                <small class="badge badge-warning text-dark ml-1">est</small>
                                            @endif
                                        </td>
                                        <td>
                                            @if($tokenAudit->latency_ms)
                                                <span class="badge badge-light border text-dark">{{ number_format($tokenAudit->latency_ms) }} ms</span>
                                            @else
                                                <span class="text-muted">—</span>
                                            @endif
                                        </td>
                                    </tr>
                                @empty
                                    <tr><td colspan="7" class="text-center py-3 text-muted">No LLM token consumption records logged yet.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
