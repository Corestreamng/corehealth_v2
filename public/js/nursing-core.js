if (typeof window.wbUrl !== 'function') {
    window.wbUrl = function(path) {
        var base = (window.WORKBENCH_CONFIG && window.WORKBENCH_CONFIG.baseUrl) ? window.WORKBENCH_CONFIG.baseUrl : '';
        base = base.replace(/\/$/, '');
        var cleanPath = (path || '').replace(/^\//, '');
        return base ? (base + '/' + cleanPath) : ('/' + cleanPath);
    };
}
if (typeof window.wbRoute !== 'function') {
    window.wbRoute = function(name, fallbackPath) {
        if (window.WORKBENCH_CONFIG && window.WORKBENCH_CONFIG.routes) {
            if (window.WORKBENCH_CONFIG.routes[name]) return window.WORKBENCH_CONFIG.routes[name];
            var dotKey = name.replace(/_/g, '.');
            if (window.WORKBENCH_CONFIG.routes[dotKey]) return window.WORKBENCH_CONFIG.routes[dotKey];
            var underscoreKey = name.replace(/\./g, '_');
            if (window.WORKBENCH_CONFIG.routes[underscoreKey]) return window.WORKBENCH_CONFIG.routes[underscoreKey];
        }
        return window.wbUrl(fallbackPath || '');
    };
}

window.BILLING_KIT_CONFIG = Object.assign({
    csrf: (window.WORKBENCH_CONFIG?.csrf || $('meta[name="csrf-token"]').attr('content')),
    addServiceRoute: wbRoute('nursing-workbench.billing.add-service', '/nursing-workbench/add-service-bill'),
    addLabRoute: wbRoute('nursing-workbench.billing.add-lab-bill', '/nursing-workbench/add-lab-bill'),
    addImagingRoute: wbRoute('nursing-workbench.billing.add-imaging-bill', '/nursing-workbench/add-imaging-bill'),
    addConsumableRoute: wbRoute('nursing-workbench.billing.add-consumable', '/nursing-workbench/add-consumable-bill'),
    removeBillBase: '/nursing-workbench/remove-bill',
    pendingBillsBase: '/nursing-workbench/patient',
    serviceRequestsBase: '/nursing-workbench/patient',
    billingSheetBase: '/nursing-workbench/patient',
    admissionBedBillingBase: '/nursing-workbench/admission',
    signSheetRoute: '/nursing-workbench/billing/sign-sheet',
    sheetItemsRoute: '/nursing-workbench/billing/sheet-items',
    sheetScope: 'nursing',
    billingMode: (window.BILLING_KIT_CONFIG && window.BILLING_KIT_CONFIG.billingMode) || 'sheet',
    searchServicesRoute: wbRoute('nursing-workbench.search-services', '/nursing-workbench/search-services'),
    searchProductsRoute: wbRoute('nursing-workbench.search-products', '/nursing-workbench/search-products'),
    productBatchesRoute: wbRoute('nursing-workbench.product-batches', '/nursing-workbench/product-batches'),
    investigationCategoryId: '',
    imagingCategoryId: 6,
    resolvedStoreId: '',
    resolvedStoreName: '',
    showMedicationOption: true,
}, window.BILLING_KIT_CONFIG || {});
// Global state
var ClinicalRequests = null;
var selectedMedication = null;
let currentPatient = null;

// Nurse Medication & Intake-Output Chart Route Templates
var medicationChartIndexRoute = wbUrl('patients/:patient/nurse-chart/medication');
var medicationChartScheduleRoute = wbUrl('patients/nurse-chart/medication/schedule');
var medicationChartAdministerRoute = wbUrl('patients/nurse-chart/medication/administer');
var medicationChartDiscontinueRoute = wbUrl('patients/nurse-chart/medication/discontinue');
var medicationChartResumeRoute = wbUrl('patients/nurse-chart/medication/resume');
var medicationChartDeleteRoute = wbUrl('patients/nurse-chart/medication/delete');
var medicationChartEditRoute = wbUrl('patients/nurse-chart/medication/edit');
var medicationChartRemoveScheduleRoute = wbUrl('patients/nurse-chart/medication/remove-schedule');
var medicationChartCalendarRoute = wbUrl('patients/:patient/nurse-chart/medication/calendar/:medication/:start_date');
var medicationChartPrescribedRoute = wbUrl('patients/:patient/prescribed-drugs');
var medicationChartDismissRoute = wbUrl('patients/:patient/dismiss-prescription');
var medicationChartAdministerDirectRoute = wbUrl('patients/:patient/nurse-chart/medication/administer-direct');
var medicationChartDirectCalendarRoute = wbUrl('patients/:patient/nurse-chart/medication/direct-calendar');
var medicationChartOverviewRoute = wbUrl('patients/:patient/nurse-chart/medication/overview');

var intakeOutputChartIndexRoute = wbUrl('patients/:patient/nurse-chart/intake-output');
var intakeOutputChartLogsRoute = wbUrl('patients/:patient/nurse-chart/intake-output/logs/:period');
var intakeOutputChartStartRoute = wbUrl('patients/nurse-chart/intake-output/start');
var intakeOutputChartEndRoute = wbUrl('patients/nurse-chart/intake-output/end');
var intakeOutputChartRecordRoute = wbUrl('patients/nurse-chart/intake-output/record');
var intakeOutputChartDeleteRecordRoute = wbUrl('patients/nurse-chart/intake-output/record/:record');

let currentPatientData = null; // Store full patient data including allergies
let queueRefreshInterval = null;
let vitalTooltip = null;
let queueDataTable = null;
let currentQueueFilter = 'admitted';
let injectionPrescriptions = [];
let injectionPrescriptionsLoaded = false;

// =============================================
// VIEW MANAGEMENT HELPERS
// =============================================

// Hide all overlapping views - call this before showing any new view
function hideAllViews() {
    // Hide empty state
    $('#empty-state').hide();

    // Hide queue view
    $('#queue-view').removeClass('active').hide();
    $('.queue-item').removeClass('active');

    // Hide reports view
    $('#reports-view').removeClass('active').hide();

    // Hide ward dashboard
    $('#ward-dashboard-view').removeClass('active').hide();

    // Hide patient workspace
    $('#patient-header').removeClass('active');
    $('#workspace-content').removeClass('active').hide();
}

// =============================================
// QUEUE FUNCTIONALITY (derived from billing workbench pattern)
// =============================================

// Show queue view with specific filter
function showQueue(filter) {
    // First hide all other views to prevent stacking
    hideAllViews();
    currentQueueFilter = filter;

    // Update queue title based on filter type
    const titles = {
        'admitted': '<i class="mdi mdi-bed"></i> Admitted Patients',
        'vitals': '<i class="mdi mdi-heart-pulse"></i> Vitals Queue',
        'bed-requests': '<i class="mdi mdi-bed-empty"></i> Bed Requests',
        'discharge-requests': '<i class="mdi mdi-account-minus"></i> Discharge Requests',
        'medication-due': '<i class="mdi mdi-pill"></i> Medication Due',
        'emergency': '<i class="mdi mdi-ambulance"></i> Emergency Queue',
        'all': '<i class="mdi mdi-format-list-bulleted"></i> All Patients'
    };
    $('#queue-view-title').html(titles[filter] || titles['admitted']);

    // Update active state on queue buttons
    $('.queue-item').removeClass('active');
    $(`.queue-item[data-filter="${filter}"]`).addClass('active');

    // Show queue view
    $('#queue-view').addClass('active').css('display', 'flex');

    // On mobile, hide search pane and show main workspace
    if (window.innerWidth < 768) {
        $('#left-panel').addClass('hidden');
        $('#main-workspace').addClass('active');
    }

    // Load queue data based on filter
    loadQueueData(filter);
}

function hideQueue() {
    $('#queue-view').removeClass('active').hide().css('display', '');
    $('.queue-item').removeClass('active');

    if (currentPatient) {
        // If patient was selected, show their workspace
        $('#patient-header').removeClass('d-none hidden').css('display', '').addClass('active').show();
        $('#workspace-content').removeClass('d-none hidden').css('display', '').addClass('active').show();
        $('#empty-state').hide();
    } else {
        $('#patient-header').removeClass('active').hide();
        $('#workspace-content').removeClass('active').hide();
        $('#empty-state').show();
    }

    // On mobile, go back to search pane
    if (window.innerWidth < 768) {
        $('#main-workspace').removeClass('active');
        $('#left-panel').removeClass('hidden');
    }
}

// Load queue data based on filter type
function loadQueueData(filter) {
    const $container = $('#queue-view .queue-view-content');
    $container.html('<div class="text-center p-4"><i class="fa fa-spinner fa-spin fa-2x"></i><br>Loading...</div>');

    // Determine endpoint and handler based on filter
    let url = '';
    let handler = null;

    switch(filter) {
        case 'admitted':
            url = wbRoute('nursing-workbench.admitted-patients', '/nursing-workbench/admitted-patients');
            handler = displayAdmittedPatientsQueue;
            break;
        case 'vitals':
            url = wbRoute('nursing-workbench.vitals-queue', '/nursing-workbench/vitals-queue');
            handler = displayVitalsQueue;
            break;
        case 'bed-requests':
            url = wbRoute('nursing-workbench.bed-requests-queue', '/nursing-workbench/bed-requests-queue');
            handler = displayBedRequestsQueue;
            break;
        case 'discharge-requests':
            url = wbRoute('nursing-workbench.discharge-queue', '/nursing-workbench/discharge-queue');
            handler = displayDischargeRequestsQueue;
            break;
        case 'medication-due':
            url = wbRoute('nursing-workbench.medication-due', '/nursing-workbench/medication-due');
            handler = displayMedicationDueQueue;
            break;
        case 'emergency':
            url = wbRoute('emergency.queue', '/emergency/queue');
            handler = displayEmergencyQueue;
            break;
        case 'deceased':
            url = '/nursing-workbench/deceased-queue';
            handler = displayDeceasedQueue;
            break;
        default:
            url = wbRoute('nursing-workbench.admitted-patients', '/nursing-workbench/admitted-patients');
            handler = displayAdmittedPatientsQueue;
    }

    $.ajax({
        url: url,
        method: 'GET',
        success: function(response) {
            // Handle both array response and DataTables format
            const data = response.data || response;
            if (!data || (Array.isArray(data) && data.length === 0)) {
                $container.html('<div class="text-center p-4 text-muted"><i class="mdi mdi-account-off mdi-48px"></i><br>No patients found in this queue</div>');
                return;
            }
            handler(data);
        },
        error: function(xhr) {
            console.error('Error loading queue:', xhr);
            $container.html('<div class="text-center p-4 text-danger"><i class="mdi mdi-alert-circle mdi-48px"></i><br>Failed to load patients</div>');
        }
    });
}

// Display admitted patients in queue (card-based)
// Display admitted patients in queue — ward-grouped with filters
let admittedPatientsData = [];
let admittedWardFilter = 'all';
let admittedStatusFilter = 'all';

function displayAdmittedPatientsQueue(patients) {
    admittedPatientsData = patients;
    const $container = $('#queue-view .queue-view-content');

    // Collect unique wards
    const wards = [...new Set(patients.map(p => p.ward).filter(w => w && w !== 'N/A'))];

    // Filter bar
    let filterHtml = `<div class="d-flex flex-wrap gap-2 mb-3 p-2 bg-light rounded align-items-center">
        <div class="d-flex align-items-center gap-2">
            <label class="mb-0 fw-bold small"><i class="mdi mdi-hospital-building"></i> Ward:</label>
            <select class="form-select form-select-sm" id="admitted-ward-filter" style="width: auto; min-width: 150px;">
                <option value="all">All Wards (${patients.length})</option>
                ${wards.map(w => {
                    const count = patients.filter(p => p.ward === w).length;
                    return `<option value="${w}">${w} (${count})</option>`;
                }).join('')}
            </select>
        </div>
        <div class="d-flex align-items-center gap-2">
            <label class="mb-0 fw-bold small"><i class="mdi mdi-filter-variant"></i> Status:</label>
            <select class="form-select form-select-sm" id="admitted-status-filter" style="width: auto; min-width: 140px;">
                <option value="all">All Statuses</option>
                <option value="admitted">Admitted</option>
                <option value="discharge_requested">Discharge Requested</option>
                <option value="pending_checklist">Pending Checklist</option>
            </select>
        </div>
        <div class="ms-auto d-flex gap-2 small">
            <span class="badge bg-danger">${patients.filter(p => p.overdue_meds> 0).length} overdue meds</span>
            <span class="badge bg-warning text-dark">${patients.filter(p => p.vitals_due).length} vitals due</span>
            <span class="badge bg-info">${patients.filter(p => p.priority === 'emergency').length} emergency</span>
        </div>
    </div>`;

    let cardsHtml = renderAdmittedCards(patients);

    $container.html(filterHtml + '<div id="admitted-cards-container">' + cardsHtml + '</div>');

    // Attach filter handlers
    $('#admitted-ward-filter').on('change', function() {
        admittedWardFilter = $(this).val();
        applyAdmittedFilters();
    });
    $('#admitted-status-filter').on('change', function() {
        admittedStatusFilter = $(this).val();
        applyAdmittedFilters();
    });
}

function applyAdmittedFilters() {
    let filtered = admittedPatientsData;
    if (admittedWardFilter !== 'all') {
        filtered = filtered.filter(p => p.ward === admittedWardFilter);
    }
    if (admittedStatusFilter !== 'all') {
        filtered = filtered.filter(p => p.admission_status === admittedStatusFilter);
    }
    $('#admitted-cards-container').html(renderAdmittedCards(filtered));
}

function renderAdmittedCards(patients) {
    if (patients.length === 0) {
        return '<div class="text-center p-4 text-muted"><i class="mdi mdi-bed mdi-48px"></i><br>No patients match the selected filters</div>';
    }

    // Group by ward
    const wardGroups = {};
    patients.forEach(p => {
        const ward = p.ward || 'Unassigned';
        if (!wardGroups[ward]) wardGroups[ward] = [];
        wardGroups[ward].push(p);
    });

    let html = '';
    const wardTypeIcons = {
        'icu': 'mdi-heart-pulse',
        'emergency': 'mdi-ambulance',
        'pediatric': 'mdi-baby-carriage',
        'maternity': 'mdi-mother-nurse',
        'isolation': 'mdi-biohazard',
        'general': 'mdi-hospital-building',
    };

    Object.keys(wardGroups).sort().forEach(ward => {
        const wardPatients = wardGroups[ward];
        const wardType = wardPatients[0]?.ward_type || 'general';
        const wardIcon = wardTypeIcons[wardType] || 'mdi-hospital-building';

        html += `<div class="mb-3">
            <div class="d-flex align-items-center gap-2 mb-2 px-2">
                <h6 class="mb-0 fw-bold text-primary"><i class="mdi ${wardIcon}"></i> ${ward}</h6>
                <span class="badge bg-primary rounded-pill">${wardPatients.length}</span>
            </div>
            <div class="row px-2">`;

        wardPatients.forEach(p => {
            const priorityBorder = p.priority === 'emergency' ? 'border-left: 4px solid #dc3545;'
                : (p.priority === 'urgent' ? 'border-left: 4px solid #fd7e14;' : '');
            const priorityBadge = p.priority === 'emergency'
                ? '<span class="badge bg-danger"><i class="mdi mdi-alert"></i> Emergency</span>'
                : (p.priority === 'urgent' ? '<span class="badge bg-warning text-dark">Urgent</span>' : '');

            html += `
                <div class="col-md-6 col-lg-4 mb-3">
                    <div class="card-modern queue-patient-card" style="cursor: pointer; ${priorityBorder}" onclick="loadPatient(${p.patient_id}); hideQueue();">
                        <div class="card-body p-3">
                            <div class="d-flex justify-content-between align-items-start mb-1">
                                <h6 class="mb-0 ${p.priority === 'emergency' ? 'text-danger fw-bold' : ''}">${p.name || 'N/A'}</h6>
                                ${priorityBadge}
                            </div>
                            <small class="text-muted d-block">${p.file_no || ''} | ${p.age || ''} ${p.gender || ''}</small>
                            ${p.hmo ? `<small class="text-info d-block"><i class="mdi mdi-shield-check"></i> ${p.hmo}</small>` : ''}
                            <hr class="my-2">
                            <div class="d-flex justify-content-between align-items-center mb-1">
                                <span class="small"><i class="mdi mdi-bed text-primary"></i> ${p.bed_name || 'No bed'}</span>
                                <span class="small text-muted"><i class="mdi mdi-calendar"></i> Day ${p.days_admitted || 0}</span>
                            </div>
                            <div class="d-flex justify-content-between align-items-center mb-1">
                                <span class="small text-muted"><i class="mdi mdi-doctor"></i> ${p.doctor || 'N/A'}</span>
                                <span class="small text-muted"><i class="mdi mdi-heart-pulse"></i> ${p.last_vitals || 'Never'}</span>
                            </div>
                            <div class="d-flex flex-wrap gap-1 mt-2">
                                ${p.overdue_meds> 0 ? `<span class="badge bg-danger"><i class="mdi mdi-pill"></i> ${p.overdue_meds} overdue</span>` : ''}
                                ${p.pending_meds> 0 && p.overdue_meds === 0 ? `<span class="badge bg-warning text-dark"><i class="mdi mdi-pill"></i> ${p.pending_meds} due</span>` : ''}
                                ${p.vitals_due ? '<span class="badge bg-warning text-dark"><i class="mdi mdi-heart-pulse"></i> Vitals due</span>' : ''}
                                ${p.chief_complaint ? `<span class="badge bg-info" title="${p.chief_complaint}"><i class="mdi mdi-comment-medical"></i> CC</span>` : ''}
                            </div>
                        </div>
                    </div>
                </div>`;
        });

        html += '</div></div>';
    });

    return html;
}

// Display vitals queue with wait times and clinic filter
let vitalsQueueData = [];
let vitalsClinicFilter = 'all';
let vitalsClinicsLoaded = false;
let vitalsClinicsCache = [];

function displayVitalsQueue(patients) {
    vitalsQueueData = Array.isArray(patients) ? patients : (patients.data || []);
    const $container = $('#queue-view .queue-view-content');

    if (vitalsQueueData.length === 0) {
        $container.html('<div class="text-center p-4 text-muted"><i class="mdi mdi-heart-pulse mdi-48px"></i><br>No patients pending vitals</div>' +
            '<div id="consulting-section" class="mt-3"></div>');
        loadConsultingQueue();
        return;
    }

    // Load clinics for filter if not already loaded
    if (!vitalsClinicsLoaded) {
        $.get(wbRoute('nursing-workbench.clinics', '/nursing-workbench/clinics'), function(data) {
            vitalsClinicsCache = data.clinics || [];
            vitalsClinicsLoaded = true;
            renderVitalsQueueFull();
        });
    } else {
        renderVitalsQueueFull();
    }

    function renderVitalsQueueFull() {
        const patients = vitalsQueueData;
        const criticalWaits = patients.filter(p => p.wait_level === 'critical').length;
        const warningWaits = patients.filter(p => p.wait_level === 'warning').length;
        const emergencies = patients.filter(p => p.priority === 'emergency').length;

        // Calculate average wait time
        let avgWait = 0;
        if (patients.length > 0) {
            avgWait = Math.round(patients.reduce((acc, p) => acc + (p.wait_minutes || 0), 0) / patients.length);
        }

        let filterHtml = `
            <div class="vitals-dashboard-header mb-4">
                <div class="row g-3 mb-4">
                    <div class="col-md-3">
                        <div class="bh-stat-card bh-stat-blue">
                            <div class="bh-stat-icon"><i class="mdi mdi-account-group"></i></div>
                            <div>
                                <div class="bh-stat-value">${patients.length}</div>
                                <div class="bh-stat-label">Total Pending</div>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="bh-stat-card bh-stat-pink">
                            <div class="bh-stat-icon"><i class="mdi mdi-alert-circle"></i></div>
                            <div>
                                <div class="bh-stat-value">${emergencies}</div>
                                <div class="bh-stat-label">Emergencies</div>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="bh-stat-card bh-stat-purple">
                            <div class="bh-stat-icon"><i class="mdi mdi-clock-alert"></i></div>
                            <div>
                                <div class="bh-stat-value">${criticalWaits}</div>
                                <div class="bh-stat-label">Long Waits (>45m)</div>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="bh-stat-card bh-stat-green">
                            <div class="bh-stat-icon"><i class="mdi mdi-timer-outline"></i></div>
                            <div>
                                <div class="bh-stat-value">${avgWait}m</div>
                                <div class="bh-stat-label">Avg Wait Time</div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="d-flex justify-content-between align-items-center p-3 bg-white rounded shadow-sm border">
                    <div class="d-flex align-items-center gap-3">
                        <div class="input-group input-group-sm" style="width: 300px;">
                            <span class="input-group-text bg-light border-end-0"><i class="mdi mdi-hospital-building text-primary"></i></span>
                            <select class="form-select border-start-0" id="vitals-clinic-filter">
                                <option value="all">All Clinics (${patients.length})</option>
                                ${vitalsClinicsCache.map(c => `<option value="${c.id}" ${vitalsClinicFilter == c.id ? 'selected' : ''}>${c.name}</option>`).join('')}
                            </select>
                        </div>
                        <button class="btn btn-sm btn-outline-secondary" onclick="refreshVitalsQueue()"><i class="mdi mdi-refresh"></i></button>
                    </div>
                    <div class="d-flex gap-2">
                        <span class="badge rounded-pill bg-light text-dark border"><i class="mdi mdi-circle text-success small me-1"></i> Normal: ${patients.length - criticalWaits - warningWaits}</span>
                        <span class="badge rounded-pill bg-light text-dark border"><i class="mdi mdi-circle text-warning small me-1"></i> Warning: ${warningWaits}</span>
                        <span class="badge rounded-pill bg-light text-dark border"><i class="mdi mdi-circle text-danger small me-1"></i> Critical: ${criticalWaits}</span>
                    </div>
                </div>
            </div>`;

        $container.html(filterHtml + '<div id="vitals-cards-container">' + renderVitalsCards(patients) + '</div>' +
            '<div id="consulting-section" class="mt-3"></div>');

        // Load currently consulting patients
        loadConsultingQueue();

        $('#vitals-clinic-filter').on('change', function() {
            vitalsClinicFilter = $(this).val();
            // Show loading state
            $('#vitals-cards-container').html('<div class="text-center p-5"><i class="mdi mdi-loading mdi-spin mdi-48px text-primary"></i><br>Filtering queue...</div>');

            $.get(wbRoute('nursing-workbench.vitals-queue', '/nursing-workbench/vitals-queue'), { clinic_id: vitalsClinicFilter }, function(data) {
                vitalsQueueData = data;
                // Re-render the whole thing to update stats as well
                renderVitalsQueueFull();
            });
        });
    }
}

function renderVitalsCards(patients) {
    if (patients.length === 0) {
        return '<div class="text-center p-4 text-muted"><i class="mdi mdi-heart-pulse mdi-48px"></i><br>No patients pending vitals</div>';
    }

    let html = '<div class="row p-2">';
    patients.forEach((p, index) => {
        const waitColor = p.wait_level === 'critical' ? '#dc3545'
            : (p.wait_level === 'warning' ? '#fd7e14' : '#28a745');
        const waitBg = p.wait_level === 'critical' ? 'bg-danger'
            : (p.wait_level === 'warning' ? 'bg-warning text-dark' : 'bg-success');
        const priorityBorder = p.priority === 'emergency' ? 'border-left: 4px solid #dc3545;'
            : (p.priority === 'urgent' ? 'border-left: 4px solid #fd7e14;' : `border-left: 4px solid ${waitColor};`);
        const priorityBadge = p.priority === 'emergency'
            ? '<span class="badge bg-danger"><i class="mdi mdi-alert"></i> Emergency</span>'
            : (p.priority === 'urgent' ? '<span class="badge bg-warning text-dark">Urgent</span>' : '');
        let sourceBadge = '<span class="queue-source-badge source-walkin"><i class="mdi mdi-walk"></i> Walk-in</span>';
        if (p.source === 'appointment') {
            sourceBadge = '<span class="queue-source-badge source-appointment"><i class="mdi mdi-calendar-check"></i> Scheduled</span>';
        } else if (p.source === 'emergency' || p.source === 'emergency_intake') {
            sourceBadge = '<span class="queue-source-badge source-emergency"><i class="mdi mdi-ambulance"></i> Emergency</span>';
        }

        html += `
            <div class="col-md-6 col-lg-4 mb-3">
                <div class="card-modern queue-patient-card" style="cursor: pointer; ${priorityBorder}" onclick="loadPatient(${p.patient_id}); hideQueue();">
                    <div class="card-body p-3">
                        <div class="d-flex justify-content-between align-items-start mb-1">
                            <div>
                                <span class="badge bg-light text-dark border me-1">#${index + 1}</span>
                                <strong class="${p.priority === 'emergency' ? 'text-danger' : ''}">${p.patient_name || 'N/A'}</strong>
                            </div>
                            <div class="d-flex gap-1">
                                ${priorityBadge}${sourceBadge}
                            </div>
                        </div>
                        <small class="text-muted d-block">${p.file_no || ''} | ${p.age || ''} ${p.gender || ''}</small>
                        <hr class="my-2">
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <span class="small"><i class="mdi mdi-hospital-building text-primary"></i> ${p.clinic || 'N/A'}</span>
                            <span class="small"><i class="mdi mdi-doctor"></i> ${p.doctor || 'N/A'}</span>
                        </div>
                        <div class="d-flex justify-content-between align-items-center">
                            <span class="small text-muted"><i class="mdi mdi-clock-outline"></i> Queued ${p.queued_at || ''}</span>
                            <span class="badge ${waitBg}"><i class="mdi mdi-timer-sand"></i> ${p.wait_display || '0min'}</span>
                        </div>
                        ${p.triage_note ? `<div class="mt-2 p-2 bg-light rounded small"><i class="mdi mdi-note-text text-info"></i> ${p.triage_note.substring(0, 100)}${p.triage_note.length> 100 ? '...' : ''}</div>` : ''}
                    </div>
                </div>
            </div>`;
    });
    html += '</div>';
    return html;
}

function refreshVitalsQueue() {
    $.get(wbRoute('nursing-workbench.vitals-queue', '/nursing-workbench/vitals-queue'), { clinic_id: vitalsClinicFilter }, function(data) {
        vitalsQueueData = data;
        renderVitalsQueueFull();
        toastr.success('Queue refreshed');
    });
}

/**
 * Load currently consulting patients with mini-timers
 */
function loadConsultingQueue() {
    $.get(wbRoute('nursing-workbench.consulting-queue', '/nursing-workbench/consulting-queue'), { clinic_id: vitalsClinicFilter }, function(data) {
        if (!data || data.length === 0) {
            $('#consulting-section').html('');
            return;
        }
        $('#consulting-section').html(renderConsultingCards(data));
        initNurseMiniTimers();
    });
}

function renderConsultingCards(patients) {
    if (!patients || patients.length === 0) return '';

    let html = `<div class="border-top pt-3 mt-2">
        <div class="d-flex align-items-center gap-2 mb-2 px-2">
            <i class="mdi mdi-stethoscope text-primary"></i>
            <strong class="small text-uppercase text-muted">Currently In Consultation</strong>
            <span class="badge bg-primary">${patients.length}</span>
        </div>
        <div class="row p-2">`;

    patients.forEach(p => {
        const started = p.consultation_started_at;
        const paused = p.consultation_paused_seconds || 0;
        const isPaused = p.is_paused ? '1' : '0';
        const lastPaused = p.last_paused_at || '';
        const priorityBorder = p.priority === 'emergency' ? 'border-left: 4px solid #dc3545;'
            : (p.priority === 'urgent' ? 'border-left: 4px solid #fd7e14;' : 'border-left: 4px solid #0d6efd;');

        html += `
            <div class="col-md-6 col-lg-4 mb-3">
                <div class="card-modern" style="${priorityBorder}">
                    <div class="card-body p-3">
                        <div class="d-flex justify-content-between align-items-start mb-1">
                            <strong>${p.patient_name || 'N/A'}</strong>
                            <span class="badge bg-success-subtle text-success nurse-mini-timer"
                                data-started="${started}"
                                data-paused-seconds="${paused}"
                                data-is-paused="${isPaused}"
                                data-last-paused-at="${lastPaused}">
                                <i class="mdi mdi-timer"></i> <span class="timer-value">00:00:00</span>
                                ${p.is_paused ? ' <i class="mdi mdi-pause-circle text-warning"></i>' : ''}
                            </span>
                        </div>
                        <small class="text-muted d-block">${p.file_no || ''} | ${p.age || ''} ${p.gender || ''}</small>
                        <hr class="my-2">
                        <div class="d-flex justify-content-between align-items-center">
                            <span class="small"><i class="mdi mdi-hospital-building text-primary"></i> ${p.clinic || 'N/A'}</span>
                            <span class="small"><i class="mdi mdi-doctor"></i> ${p.doctor || 'N/A'}</span>
                        </div>
                    </div>
                </div>
            </div>`;
    });

    html += '</div></div>';
    return html;
}

/**
 * Initialize mini-timers for nurse consulting section
 */
function initNurseMiniTimers() {
    $('.nurse-mini-timer[data-started]').each(function() {
        var $el = $(this);
        if ($el.data('nurse-timer-init')) return;
        $el.data('nurse-timer-init', true);

        var startedAt = new Date($el.data('started'));
        var pausedSeconds = parseInt($el.data('paused-seconds')) || 0;
        var isPaused = $el.data('is-paused') == true || $el.data('is-paused') === 'true' || $el.data('is-paused') == 1;
        var lastPausedAt = $el.data('last-paused-at') ? new Date($el.data('last-paused-at')) : null;

        setInterval(function() {
            if (isPaused) return;
            var now = new Date();
            var total = Math.floor((now - startedAt) / 1000) - pausedSeconds;
            total = Math.max(0, total);
            var h = Math.floor(total / 3600);
            var m = Math.floor((total % 3600) / 60);
            var s = total % 60;
            $el.find('.timer-value').text(
                String(h).padStart(2, '0') + ':' + String(m).padStart(2, '0') + ':' + String(s).padStart(2, '0')
            );
        }, 1000);
    });
}

// Display bed requests queue (card-based)
function displayBedRequestsQueue(requests) {
    const $container = $('#queue-view .queue-view-content');

    if (!Array.isArray(requests)) {
        requests = requests.data || [];
    }

    if (requests.length === 0) {
        $container.html('<div class="text-center p-4 text-muted"><i class="mdi mdi-bed-empty mdi-48px"></i><br>No bed requests at this time</div>');
        return;
    }

    let html = '<div class="row p-2">';
    requests.forEach(r => {
        const priorityLower = (r.priority || 'routine').toLowerCase();
        const statusClass = priorityLower === 'urgent' || priorityLower === 'emergency' ? 'border-danger' : 'border-info';
        const badgeClass = priorityLower === 'urgent' || priorityLower === 'emergency' ? 'badge-danger' : 'badge-secondary';

        // Escape quotes for use in onclick attributes
        const patientName = (r.patient_name || r.name || 'N/A').replace(/'/g, "\\'");
        const fileNo = (r.file_no || '').replace(/'/g, "\\'");

        html += `
            <div class="col-md-6 col-lg-4 mb-3">
                <div class="card-modern ${statusClass} queue-patient-card" style="cursor: pointer;" onclick="loadPatient(${r.patient_id}); hideQueue();">
                    <div class="card-body p-3">
                        <h6 class="mb-1">${r.patient_name || r.name || 'N/A'}</h6>
                        <small class="text-muted d-block">${r.file_no || ''}</small>
                        <hr class="my-2">
                        <div class="d-flex justify-content-between">
                            <span><i class="mdi mdi-bed"></i> ${r.requested_ward || 'Any ward'}</span>
                            <span class="badge ${badgeClass}">${(r.priority || 'routine').toUpperCase()}</span>
                        </div>
                        <small class="text-muted mt-2 d-block">${r.reason || ''}</small>
                        <div class="mt-2">
                            <button class="btn btn-sm btn-info" onclick="event.stopPropagation(); WardDashboard.openBedAssignment(${r.admission_id || r.id}, '${patientName}', '${fileNo}');">
                                <i class="mdi mdi-clipboard-check"></i> Process Admission
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        `;
    });
    html += '</div>';

    $container.html(html);
}

// Display discharge requests queue — detailed cards with billing warnings
function displayDischargeRequestsQueue(requests) {
    const $container = $('#queue-view .queue-view-content');

    if (!Array.isArray(requests)) {
        requests = requests.data || [];
    }

    if (requests.length === 0) {
        $container.html('<div class="text-center p-4 text-muted"><i class="mdi mdi-account-minus mdi-48px"></i><br>No discharge requests at this time</div>');
        return;
    }

    // Summary bar
    const withUnpaid = requests.filter(r => r.unpaid_bills> 0).length;
    const checklistPhase = requests.filter(r => r.admission_status === 'discharge_checklist').length;

    let summaryHtml = `<div class="d-flex flex-wrap gap-2 mb-3 p-2 bg-light rounded align-items-center">
        <span class="fw-bold small"><i class="mdi mdi-account-minus"></i> ${requests.length} discharge requests</span>
        <div class="ms-auto d-flex gap-2 small">
            ${withUnpaid> 0 ? `<span class="badge bg-danger"><i class="mdi mdi-cash-remove"></i> ${withUnpaid} unpaid bills</span>` : ''}
            ${checklistPhase> 0 ? `<span class="badge bg-info"><i class="mdi mdi-clipboard-check"></i> ${checklistPhase} in checklist</span>` : ''}
        </div>
    </div>`;

    let html = '<div class="row p-2">';
    requests.forEach(r => {
        const patientName = (r.patient_name || r.name || 'N/A').replace(/'/g, "\\'");
        const fileNo = (r.file_no || '').replace(/'/g, "\\'");
        const bedName = (r.bed_name || 'No bed').replace(/'/g, "\\'");
        const hasUnpaid = r.unpaid_bills> 0;
        const borderStyle = hasUnpaid ? 'border-left: 4px solid #dc3545;' : 'border-left: 4px solid #ffc107;';
        const statusBadge = r.admission_status === 'discharge_checklist'
            ? '<span class="badge bg-info">Checklist In Progress</span>'
            : '<span class="badge bg-warning text-dark">Discharge Requested</span>';

        html += `
            <div class="col-md-6 col-lg-4 mb-3">
                <div class="card-modern queue-patient-card" style="cursor: pointer; ${borderStyle}" onclick="loadPatient(${r.patient_id}); hideQueue();">
                    <div class="card-body p-3">
                        <div class="d-flex justify-content-between align-items-start mb-1">
                            <h6 class="mb-0">${r.patient_name || r.name || 'N/A'}</h6>
                            ${statusBadge}
                        </div>
                        <small class="text-muted d-block">${r.file_no || ''}</small>
                        ${r.hmo ? `<small class="text-info d-block"><i class="mdi mdi-shield-check"></i> ${r.hmo}</small>` : ''}
                        <hr class="my-2">
                        <div class="d-flex justify-content-between align-items-center mb-1">
                            <span class="small"><i class="mdi mdi-bed text-primary"></i> ${r.bed_name || 'No bed'}</span>
                            <span class="small text-muted"><i class="mdi mdi-hospital-building"></i> ${r.ward || 'N/A'}</span>
                        </div>
                        <div class="d-flex justify-content-between align-items-center mb-1">
                            <span class="small text-muted"><i class="mdi mdi-doctor"></i> ${r.doctor || 'N/A'}</span>
                            <span class="small text-muted"><i class="mdi mdi-calendar"></i> ${r.days_admitted || 0} days admitted</span>
                        </div>
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <small class="text-muted"><i class="mdi mdi-clock"></i> Requested: ${r.wait_display || r.discharge_requested_at || 'N/A'}</small>
                        </div>
                        ${r.discharge_reason ? `<small class="d-block text-muted mb-2"><i class="mdi mdi-comment-text"></i> ${r.discharge_reason}</small>` : ''}
                        <div class="d-flex flex-wrap gap-1 mt-1">
                            ${hasUnpaid ? `<span class="badge bg-danger"><i class="mdi mdi-cash-remove"></i> ${r.unpaid_bills} unpaid bills</span>` : '<span class="badge bg-success"><i class="mdi mdi-check-circle"></i> Bills clear</span>'}
                        </div>
                        <div class="mt-2">
                            <button class="btn btn-sm btn-warning w-100" onclick="event.stopPropagation(); WardDashboard.openDischarge(${r.admission_id}, '${patientName}', '${fileNo}', '${bedName}');">
                                <i class="mdi mdi-clipboard-check"></i> Process Discharge
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        `;
    });
    html += '</div>';

    $container.html(summaryHtml + html);
}

// Display medication due queue — detailed with overdue timing and ward grouping
function displayMedicationDueQueue(patients) {
    const $container = $('#queue-view .queue-view-content');

    if (!Array.isArray(patients)) {
        patients = patients.data || [];
    }

    if (patients.length === 0) {
        $container.html('<div class="text-center p-4 text-muted"><i class="mdi mdi-pill mdi-48px"></i><br>No medications due at this time</div>');
        return;
    }

    // Sort by overdue_minutes desc (most overdue first)
    patients.sort((a, b) => (b.overdue_minutes || 0) - (a.overdue_minutes || 0));

    const overdueCount = patients.filter(p => p.overdue).length;
    const dueCount = patients.filter(p => !p.overdue).length;

    // Summary bar
    let summaryHtml = `<div class="d-flex flex-wrap gap-2 mb-3 p-2 bg-light rounded align-items-center">
        <span class="fw-bold small"><i class="mdi mdi-pill"></i> Medication Round</span>
        <div class="ms-auto d-flex gap-2 small">
            ${overdueCount> 0 ? `<span class="badge bg-danger"><i class="mdi mdi-clock-alert"></i> ${overdueCount} overdue</span>` : ''}
            ${dueCount> 0 ? `<span class="badge bg-warning text-dark"><i class="mdi mdi-clock"></i> ${dueCount} due now</span>` : ''}
            <span class="badge bg-secondary">${patients.length} patients total</span>
        </div>
    </div>`;

    let html = '<div class="row p-2">';
    patients.forEach(p => {
        const isOverdue = p.overdue;
        const borderStyle = isOverdue
            ? 'border-left: 4px solid #dc3545;'
            : 'border-left: 4px solid #ffc107;';
        const urgencyBadge = isOverdue
            ? `<span class="badge bg-danger"><i class="mdi mdi-clock-alert"></i> ${p.overdue_display || 'Overdue'}</span>`
            : '<span class="badge bg-warning text-dark"><i class="mdi mdi-clock"></i> Due now</span>';
        const priorityBadge = p.priority === 'emergency'
            ? ' <span class="badge bg-danger"><i class="mdi mdi-alert"></i> Emergency</span>'
            : '';

        html += `
            <div class="col-md-6 col-lg-4 mb-3">
                <div class="card-modern queue-patient-card" style="cursor: pointer; ${borderStyle}" onclick="loadPatient(${p.patient_id}); hideQueue();">
                    <div class="card-body p-3">
                        <div class="d-flex justify-content-between align-items-start mb-1">
                            <h6 class="mb-0 ${isOverdue ? 'text-danger fw-bold' : ''}">${p.name || p.patient_name || 'N/A'}</h6>
                            <div class="d-flex gap-1">${urgencyBadge}${priorityBadge}</div>
                        </div>
                        <small class="text-muted d-block">${p.file_no || ''}</small>
                        <hr class="my-2">
                        <div class="d-flex justify-content-between align-items-center mb-1">
                            <span class="small"><i class="mdi mdi-bed text-primary"></i> ${p.bed_name || 'N/A'}</span>
                            <span class="small text-muted"><i class="mdi mdi-hospital-building"></i> ${p.ward || 'N/A'}</span>
                        </div>
                        <div class="d-flex justify-content-between align-items-center">
                            <span class="small"><i class="mdi mdi-pill text-warning"></i> <strong>${p.medication_count || 0}</strong> medications${p.overdue_count> 0 ? ` (${p.overdue_count} overdue)` : ''}</span>
                            ${p.next_med_time ? `<span class="small text-muted"><i class="mdi mdi-clock-fast"></i> Next: ${p.next_med_time}</span>` : ''}
                        </div>
                    </div>
                </div>
            </div>
        `;
    });
    html += '</div>';

    $container.html(summaryHtml + html);
}

// Display emergency queue patients
function displayEmergencyQueue(patients) {
    const $container = $('#queue-view .queue-view-content');

    if (!Array.isArray(patients)) {
        patients = patients.data || [];
    }

    if (patients.length === 0) {
        $container.html('<div class="text-center p-4 text-muted"><i class="mdi mdi-ambulance mdi-48px"></i><br>No emergency patients at this time</div>');
        return;
    }

    const esiColors = { 1: '#dc3545', 2: '#fd7e14', 3: '#ffc107', 4: '#28a745', 5: '#17a2b8' };

    let html = '<div class="row p-2">';
    patients.forEach(p => {
        const esiLevel = p.esi_level;
        const esiColor = esiColors[esiLevel] || '#dc3545';
        const esiLabel = esiLevel ? ('ESI-' + esiLevel + ' ' + (p.esi_label || '')) : 'Emergency';

        const bedInfo = p.bed && p.bed !== 'Unassigned'
            ? `<span class="badge badge-info"><i class="mdi mdi-bed"></i> ${p.bed}</span>`
            : '<span class="badge badge-secondary">No Bed</span>';
        const wardInfo = p.ward && p.ward !== 'N/A' ? `<small class="text-muted">${p.ward}</small>` : '';

        html += `
            <div class="col-md-6 col-lg-4 mb-3">
                <div class="card-modern queue-patient-card" style="border-left: 4px solid ${esiColor};">
                    <div class="card-body p-3">
                        <div class="d-flex justify-content-between align-items-start" style="cursor:pointer;" onclick="loadPatient(${p.patient_id}); hideQueue();">
                            <h6 class="mb-1">${p.patient_name || 'N/A'}</h6>
                            <span class="badge" style="background: ${esiColor}; color: #fff; font-size: 0.7rem;">${esiLabel}</span>
                        </div>
                        <small class="text-muted d-block">${p.file_no || ''} | ${p.hmo || 'Private'}</small>
                        <hr class="my-2">
                        <div class="d-flex justify-content-between align-items-center">
                            ${bedInfo} ${wardInfo}
                        </div>
                        <div class="d-flex justify-content-between align-items-center mt-1">
                            ${p.status_badge || ''}
                            <small class="text-muted"><i class="mdi mdi-clock"></i> ${p.admitted_at || ''} (${p.duration || ''})</small>
                        </div>
                        <div class="mt-2 d-flex gap-1">
                            <button class="btn btn-sm btn-outline-primary flex-fill" onclick="openTransferWardModal(${p.admission_id}, '${(p.patient_name || '').replace(/'/g, "\\'")}')">
                                <i class="mdi mdi-swap-horizontal"></i> Transfer
                            </button>
                            <button class="btn btn-sm btn-outline-warning flex-fill" onclick="event.stopPropagation(); WardDashboard.openDischarge(${p.admission_id}, '${(p.patient_name || '').replace(/'/g, "\\'")}', '${(p.file_no || '').replace(/'/g, "\\'")}', '${(p.bed || '').replace(/'/g, "\\'")}')">
                                <i class="mdi mdi-account-minus"></i> Discharge
                            </button>
                            <button class="btn btn-sm btn-outline-secondary" onclick="loadPatient(${p.patient_id}); hideQueue();">
                                <i class="mdi mdi-eye"></i>
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        `;
    });
    html += '</div>';

    $container.html(html);
}

function displayDeceasedQueue(records) {
    const $container = $('#queue-view .queue-view-content');

    if (records.length === 0) {
        $container.html('<div class="text-center p-4 text-muted"><i class="mdi mdi-emoticon-dead-outline mdi-48px"></i><br>No deceased patients pending last office</div>');
        return;
    }

    let html = '<div class="row p-2">';
    records.forEach(r => {
        html += `
            <div class="col-md-6 col-lg-4 mb-3">
                <div class="card-modern queue-patient-card" style="border-left: 4px solid #6c757d;">
                    <div class="card-body p-3">
                        <div class="d-flex justify-content-between align-items-start">
                            <h6 class="mb-1">${r.name || 'N/A'}</h6>
                            <span class="badge bg-dark">${r.death_type}</span>
                        </div>
                        <small class="text-muted d-block">${r.file_no || ''} | ${r.gender}, ${r.age}</small>
                        <hr class="my-2">
                        <div class="mb-2 small">
                            <div class="d-flex justify-content-between">
                                <span class="fw-bold">Date of Death:</span>
                                <span>${r.date_of_death} ${r.time_of_death}</span>
                            </div>
                            <div class="d-flex justify-content-between">
                                <span class="fw-bold">Certified By:</span>
                                <span>${r.certified_by}</span>
                            </div>
                        </div>
                        <div class="mt-2">
                            <button class="btn btn-sm btn-dark w-100" onclick="openLastOfficeModal(${r.id}, '${(r.name || '').replace(/'/g, "\\'")}')">
                                <i class="mdi mdi-medical-bag"></i> Last Office Procedure
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        `;
    });
    html += '</div>';

    $container.html(html);
}

function openLastOfficeModal(recordId, patientName) {
    $('#last-office-record-id').val(recordId);
    $('#last-office-patient-name').text(patientName);
    $('#last-office-disposition').val('');
    $('#last-office-notes').val('');
    $('#lastOfficeModal').modal('show');
}

$(document).on('click', '#btn-submit-last-office', function() {
    const recordId = $('#last-office-record-id').val();
    const disposition = $('#last-office-disposition').val();
    const notes = $('#last-office-notes').val();

    if (!disposition) {
        toastr.warning('Please select a disposition.');
        return;
    }

    const $btn = $(this);
    $btn.prop('disabled', true).html('<i class="fa fa-spinner fa-spin"></i> Saving...');

    $.ajax({
        url: wbUrl('/nursing-workbench/deceased/' + recordId + '/last-office'),
        method: 'POST',
        data: {
            _token: (window.WORKBENCH_CONFIG?.csrf || $('meta[name="csrf-token"]').attr('content')),
            disposition: disposition,
            notes: notes
        },
        success: function(response) {
            toastr.success(response.message);
            $('#lastOfficeModal').modal('hide');
            loadQueueCounts();
            if (typeof currentQueueFilter !== 'undefined' && currentQueueFilter === 'deceased') {
                loadQueueData('deceased');
            }
        },
        error: function(xhr) {
            toastr.error(xhr.responseJSON?.message || 'Failed to complete last office.');
        },
        complete: function() {
            $btn.prop('disabled', false).html('<i class="mdi mdi-check-circle"></i> Complete Procedure');
        }
    });
});

// ===== EMERGENCY WARD TRANSFER =====
function openTransferWardModal(admissionId, patientName) {
    $('#transfer-ward-admission-id').val(admissionId);
    $('#transfer-ward-patient-name').text(patientName);
    $('#transfer-ward-bed-select').html('<option value="">Loading beds...</option>');

    // Load available non-emergency wards/beds
    $.get(wbRoute('nursing-workbench.ward-dashboard.available-beds', '/nursing-workbench/ward-dashboard/available-beds'), function(beds) {
        const $sel = $('#transfer-ward-bed-select').empty().append('<option value="">-- Select target bed --</option>');
        beds.forEach(function(b) {
            $sel.append(`<option value="${b.id}">${b.name} — ${b.ward_name}</option>`);
        });
    });

    $('#transferWardModal').modal('show');
}

function submitWardTransfer() {
    const admissionId = $('#transfer-ward-admission-id').val();
    const bedId = $('#transfer-ward-bed-select').val();

    if (!bedId) {
        toastr.warning('Please select a target bed.');
        return;
    }

    const $btn = $('#transfer-ward-submit-btn');
    $btn.prop('disabled', true).html('<i class="fa fa-spinner fa-spin"></i> Transferring...');

    $.ajax({
        url: 'wbUrl("nursing-workbench")/admission/' + admissionId + '/transfer-ward',
        method: 'POST',
        data: {
            _token: (window.WORKBENCH_CONFIG?.csrf || $('meta[name="csrf-token"]').attr('content')),
            bed_id: bedId
        },
        success: function(response) {
            if (response.success) {
                toastr.success(response.message);
                $('#transferWardModal').modal('hide');
                loadQueueCounts();
                // Refresh emergency queue view
                if (currentQueueFilter === 'emergency') {
                    loadQueueData('emergency');
                }
            } else {
                toastr.error(response.message || 'Transfer failed.');
            }
        },
        error: function(xhr) {
            toastr.error(xhr.responseJSON?.message || 'Server error during transfer.');
        },
        complete: function() {
            $btn.prop('disabled', false).html('<i class="mdi mdi-check"></i> Transfer Patient');
        }
    });
}

// Create vital tooltip element (defined early to avoid hoisting issues)
function createVitalTooltip() {
    vitalTooltip = $('<div class="vital-tooltip"></div>').appendTo('body');

    // Hide on mouse leave
    $(document).on('mouseleave', '.vital-item', function() {
        vitalTooltip.removeClass('active');
    });
}

$(document).ready(function() {
    // Initialize
    if (window.BillingKit && window.BILLING_KIT_CONFIG) {
        BillingKit.init(window.BILLING_KIT_CONFIG);
    }
    loadQueueCounts();
    startQueueRefresh();
    initializeEventListeners();
    loadUserPreferences();
    createVitalTooltip();
    updateQuickActions(); // Set initial state for patient-dependent buttons

    // Auto-select patient from URL query parameter (e.g., from Patient list workbench button)
    const urlParams = new URLSearchParams(window.location.search);
    const patientId = urlParams.get('patient_id');
    if (patientId) {
        loadPatient(patientId);
    }

    // Auto-open queue from URL parameter (e.g., from dashboard queue widget click)
    const queueFilter = urlParams.get('queue_filter');
    if (queueFilter && ['admitted', 'vitals', 'bed-requests', 'discharge-requests', 'medication-due', 'emergency'].includes(queueFilter)) {
        setTimeout(function() { showQueue(queueFilter); }, 500);
    }
});

function initializeEventListeners() {
    // Patient search (shared module)
    PatientSearch.init();

    // Workspace tabs
    $('.workspace-tab').on('click', function() {
        const tab = $(this).data('tab');
        switchWorkspaceTab(tab);
    });

    // Pending sub-tabs
    $('.pending-subtab').on('click', function() {
        const status = $(this).data('status');
        $('.pending-subtab').removeClass('active');
        $(this).addClass('active');
        renderPendingSubtabContent(status);
    });

    // Navigation buttons
    $('#btn-back-to-search').on('click', function() {
        // Mobile: go back to search pane
        $('#main-workspace').removeClass('active');
        $('#left-panel').removeClass('hidden');
    });

    $('#btn-view-work-pane').on('click', function() {
        // Mobile: switch to work pane without selecting a patient
        $('#left-panel').addClass('hidden');
        $('#main-workspace').addClass('active');
    });

    $('#btn-toggle-search').on('click', function() {
        // Desktop/Tablet: toggle search pane visibility
        $('#left-panel').toggleClass('hidden');
    });

    $('#btn-clinical-context').on('click', function() {
        // Check if patient is selected
        if (!currentPatient) {
            toastr.warning('Please select a patient first');
            return;
        }
        // Open clinical context modal with shared module
        ClinicalContext.load(currentPatient);
    });

    // Clinical modal refresh buttons
    $('.refresh-clinical-btn').on('click', function() {
        const panel = $(this).data('panel');
        refreshClinicalPanel(panel);
    });

    // Clinical panel collapse (legacy - keeping for compatibility)
    $('.clinical-panel-header').on('click', function(e) {
        if (!$(e.target).closest('.clinical-panel-actions').length) {
            $(this).next('.clinical-panel-body').slideToggle(200);
            $(this).find('.collapse-btn i').toggleClass('fa-chevron-up fa-chevron-down');
        }
    });

    // Queue filter buttons - use data-filter and showQueue
    $('.queue-item').on('click', function() {
        const filter = $(this).data('filter');
        showQueue(filter);
    });

    // Show all queue button
    $('#show-all-queue-btn, #view-queue-btn').on('click', function() {
        showQueue('all');
    });

    // Close queue button
    $('#btn-close-queue').on('click', function() {
        hideQueue();
    });
}

function loadPatient(patientId) {
    currentPatient = patientId;
    window.currentPatientId = patientId;

    if (window.loadUnviewedCounts) {
        window.loadUnviewedCounts(patientId);
    }

    // Set PATIENT_ID for medication and I/O charts
    PATIENT_ID = patientId;

    // Initialize patient summary manager for LLM integration
    if (typeof PatientSummaryManager !== 'undefined') {
        window.patientSummary = new PatientSummaryManager({
            patientId: patientId,
            encounterId: null,
            autoOpen: false
        });
    }

    // CRITICAL: Hide all other views first to prevent stacking
    hideAllViews();

    // Show patient workspace
    $('#empty-state').hide();
    $('#workspace-content').removeClass('d-none hidden').css('display', '').addClass('active').show();
    $('#patient-header').removeClass('d-none hidden').css('display', '').addClass('active').show();

    // Mobile: Switch to work pane
    $('#left-panel').addClass('hidden');
    $('#main-workspace').addClass('active');

    // Update quick actions visibility
    updateQuickActions();

    // Load patient details
    $.ajax({
        url: wbUrl(`/nursing-workbench/patient/${patientId}/details`),
        method: 'GET',
        success: function(data) {
            console.log('Patient details loaded:', data); // Debug log
            currentPatientData = data; // Store patient data including allergies

            // Store patient weight for dose calculators (last recorded weight from vitals)
            window.patientWeight = data.last_weight || null;

            displayPatientInfo(data);
            updateNursingAdmissionHeader(data);

            // Load overview content using the already fetched data
            populateOverviewTab(data);

            // Initialize Clinical Requests module early — search handlers must bind
            // before any potentially-failing module init below
            try { ClinicalRequests.init(patientId); } catch(e) { console.error('ClinicalRequests init error:', e); }

            // Initialize Clinical Alerts
            try { 
                $('#btn-manage-alerts').show();
                if(typeof ClinicalAlerts !== 'undefined') {
                    ClinicalAlerts.init(patientId, 'nurses_maternity');
                }
            } catch(e) { console.error('ClinicalAlerts init error:', e); }

            // Initialize medication and I/O charts for this patient
            initMedicationChart(patientId);
            initIntakeOutputChart(patientId);

            // Initialize Unified Vitals
            if(typeof window.initUnifiedVitals === 'function') {
                window.initUnifiedVitals(patientId, null, data.clinic_name, data.vitals_template, data.dynamic_ranges);
            }

            // Load other tab data
            loadInjectionHistory(patientId);
            loadImmunizationSchedule(patientId);
            loadImmunizationHistory(patientId);
            if (window.BillingKit) {
                BillingKit.setPatient(patientId);
            }
            loadNotesHistory(patientId);

            // Reset note autosave state when switching patients
            if (typeof WorkbenchNotesKit !== 'undefined' && WorkbenchNotesKit.autosaveTimers['nursing']) {
                clearTimeout(WorkbenchNotesKit.autosaveTimers['nursing']);
            }
            if (typeof nurseNoteAutosaveTimer !== 'undefined') {
                clearTimeout(nurseNoteAutosaveTimer);
            }
            $('#note-autosave-status').html('');
            if (nursingNoteEditor) { try { nursingNoteEditor.setData(''); } catch(e) {} }

            // Initialize procedures DataTable
            initializeProceduresDataTable(patientId);

            // Switch to overview tab
            switchWorkspaceTab('overview');
        },
        error: function(xhr) {
            console.error('Failed to load patient data:', xhr);
            toastr.error('Failed to load patient data');
        }
    });
}

function initializeHistoryDataTable(patientId) {
    if ($.fn.DataTable.isDataTable('#investigation_history_list')) {
        $('#investigation_history_list').DataTable().destroy();
    }

    $('#investigation_history_list').DataTable({
        processing: true,
        serverSide: true,
        responsive: false,
        autoWidth: false,
        dom: '<"top"f>rt<"bottom"lip><"clear">',
        ajax: {
            url: wbUrl(`/investigationHistoryList/${patientId}`),
            type: 'GET'
        },
        columns: [
            {
                data: "info",
                name: "info",
                orderable: false,
                searchable: true
            }
        ],
        order: [[0, 'desc']],
        pageLength: 10,
        lengthMenu: [[10, 25, 50, 100], [10, 25, 50, 100]],
        language: {
            emptyTable: "No investigation history found for this patient",
            processing: '<i class="fa fa-spinner fa-spin fa-2x fa-fw"></i><span class="sr-only">Loading...</span>'
        },
        drawCallback: function() {
            // Add click handler for view result buttons
            $('.view-invest-result-btn').off('click').on('click', function() {
                const requestId = $(this).data('request-id');
                viewInvestigationResult(requestId);
            });
        }
    });
}

// =====================================
// CLINICAL REQUESTS MODULE
// =====================================
ClinicalRequests = (function() {
    let patientId = null;
    let selectedProcedures = [];
    let crDoseStructuredMode = true; // Plan §2.2: structured is now the default
    const CSRF_TOKEN = $('meta[name="csrf-token"]').attr('content');
    const procedureCategoryId = '';
    const investigationCategoryId = '';

    function init(pid) {
        patientId = pid;
        $('#cr-patient-badge').text('Patient #' + pid).removeClass('bg-info').addClass('bg-primary');
        selectedProcedures = [];

        // Initialize Non-Pharmacological Bedside Care Orders
        window.NonPharmManager.init({
            patientId: pid,
            encounterId: null,
            containerId: '#cr-non-pharm-container',
            isNurseView: true
        });

        // Setup search handlers FIRST (only once) — must bind before any
        // ClinicalOrdersKit calls that could throw and abort the rest of init()
        if (!ClinicalRequests._searchBound) {
            setupSearchHandlers();
            ClinicalRequests._searchBound = true;
        }

        // Clear selection tables
        $('#cr-selected-products').empty();
        $('#cr-selected-labs').empty();
        $('#cr-selected-imaging').empty();
        $('#cr-selected-procedures').empty();

        // Init history DataTables
        initPrescHistory();
        initLabHistory();
        initImagingHistory();
        initProcHistory();

        // Clear duplicate tracking (Plan §4.4)
        ClinicalOrdersKit.clearAddedIds();

        // Initialize dose mode toggle, treatment plans, re-prescribe — wrapped in
        // try-catch so errors here cannot block the rest of the workbench
        try {
            if (!ClinicalRequests._doseToggleInit) {
                var nurseDoseState = ClinicalOrdersKit.initDoseModeToggle({
                    prefix: 'cr_',
                    cssPrefix: 'cr-',
                    tableSelector: '#cr-selected-products',
                    idInputName: 'cr_presc_id[]',
                    doseInputName: 'cr_presc_dose[]',
                    onchange: 'ClinicalOrdersKit.updateDoseValue(this, "cr-")',
                    onToggle: function(isStructured) { crDoseStructuredMode = isStructured; }
                });
                crDoseStructuredMode = nurseDoseState.isStructured;

                // Phase 2b (Plan §4.3): Register debounced dose auto-save for medications
                // A drafted prescription (billing at ordering) was ordered once its quantity was set
                $(document).off('co:prescription-placed.presc').on('co:prescription-placed.presc', function () { initPrescHistory(); });
                ClinicalOrdersKit.onDoseUpdate('cr-', function (recordId, doseValue, flashEl, packQty) {
                    ClinicalOrdersKit.debouncedUpdate({
        url: wbUrl('/nursing-workbench/clinical-requests/prescriptions/' + recordId + '/dose'),
                        payload: $.extend({ dose: doseValue }, packQty || {}),
                        csrfToken: CSRF_TOKEN,
                        flashTarget: flashEl,
                        onSuccess: function() { initPrescHistory(); }
                    });
                });

                // Phase 4d (Plan §6.4): Initialize treatment plans module
                ClinicalOrdersKit.initTreatmentPlans({
                    applyUrl: '/nursing-workbench/clinical-requests/apply-treatment-plan',
                    csrfToken: CSRF_TOKEN,
                    extraPayload: { patient_id: patientId },
                    onApplySuccess: function(response) {
                        initLabHistory();
                        initImagingHistory();
                        initPrescHistory();
                        initProcHistory();
                    },
                    currentItemsGatherer: function() {
                        // Gather all auto-saved items from selection tables (all 4 types)
                        var items = [];
                        $('#cr-selected-labs tr[data-record-id]').each(function() {
                            items.push({
                                item_type: 'lab',
                                reference_id: parseInt($(this).data('service-id')),
                                display_name: $(this).find('td:first').text().trim(),
                                note: $(this).find('input[name="cr_lab_note[]"]').val() || ''
                            });
                        });
                        $('#cr-selected-imaging tr[data-record-id]').each(function() {
                            items.push({
                                item_type: 'imaging',
                                reference_id: parseInt($(this).data('service-id')),
                                display_name: $(this).find('td:first').text().trim(),
                                note: $(this).find('input[name="cr_imaging_note[]"]').val() || ''
                            });
                        });
                        $('#cr-selected-products tr[data-record-id]').each(function() {
                            items.push({
                                item_type: 'medication',
                                reference_id: parseInt($(this).data('service-id')),
                                display_name: $(this).find('td:first').text().trim(),
                                dose: $(this).find('input[name="cr_presc_dose[]"]').val() || ''
                            });
                        });
                        $('#cr-selected-procedures tr[data-record-id]').each(function() {
                            items.push({
                                item_type: 'procedure',
                                reference_id: parseInt($(this).data('service-id')),
                                display_name: $(this).find('td:first').text().trim(),
                                note: ''
                            });
                        });
                        return items;
                    }
                });

                // Phase 3c (Plan §5.3): Initialize re-prescribe from encounter dropdown
                ClinicalOrdersKit.initRePrescribeFromEncounter({
                    recentUrl: '/nursing-workbench/clinical-requests/recent-encounters',
                    encounterItemsUrl: '/nursing-workbench/clinical-requests/encounter-items/{id}',
                    rePrescribeUrl: '/nursing-workbench/clinical-requests/re-prescribe',
                    csrfToken: CSRF_TOKEN,
                    extraPayload: { patient_id: patientId },
                    dropdownSelector: '#cr-rp-encounter-dropdown',
                    onRePrescribed: function() {
                        initLabHistory();
                        initImagingHistory();
                        initPrescHistory();
                        initProcHistory();
                    }
                });

                ClinicalRequests._doseToggleInit = true;
            }

            // A5 fix: Update treatment plan & re-prescribe config on EVERY patient switch
            // (Plan §6.4 + §5.3) — keeps extraPayload.patient_id current
            ClinicalOrdersKit.updateTreatmentPlanConfig({ extraPayload: { patient_id: patientId } });
            ClinicalOrdersKit.updateRePrescribeConfig({ extraPayload: { patient_id: patientId } });

            // Bind unified procedure configurator for Nursing Workbench
            ClinicalOrdersKit.bindProcedureConfigurator({
                prefix: 'cr_proc_',
                getPatientId: function() { return patientId; },
                submitUrl: wbUrl('/nursing-workbench/clinical-requests/add-procedure'),
                tableSelector: '#cr-selected-procedures',
                onSuccess: function() {
                    initProcHistory();
                }
            });
        } catch (e) {
            console.error('ClinicalRequests: error initializing ClinicalOrdersKit features:', e);
        }
    }

    // ===== HISTORY DATATABLES =====
    function initPrescHistory() {
        if ($.fn.DataTable.isDataTable('#cr_presc_history_list')) {
            $('#cr_presc_history_list').DataTable().destroy();
        }
        $('#cr_presc_history_list').DataTable({
            processing: true, serverSide: true,
        ajax: { url: wbUrl('/prescHistoryList/' + patientId), type: 'GET' },
            columns: [{ data: 'info', name: 'info', orderable: false }],
            order: [[0, 'desc']], pageLength: 10,
            language: { emptyTable: 'No prescription history', processing: '<i class="fa fa-spinner fa-spin"></i> Loading...' }
        });
    }
    function initLabHistory() {
        if ($.fn.DataTable.isDataTable('#cr_lab_history_list')) {
            $('#cr_lab_history_list').DataTable().destroy();
        }
        $('#cr_lab_history_list').DataTable({
            processing: true, serverSide: true,
        ajax: { url: wbUrl('/investigationHistoryList/' + patientId), type: 'GET' },
            columns: [{ data: 'info', name: 'info', orderable: false }],
            order: [[0, 'desc']], pageLength: 10,
            language: { emptyTable: 'No lab history', processing: '<i class="fa fa-spinner fa-spin"></i> Loading...' }
        });
    }
    function initImagingHistory() {
        if ($.fn.DataTable.isDataTable('#cr_imaging_history_list')) {
            $('#cr_imaging_history_list').DataTable().destroy();
        }
        $('#cr_imaging_history_list').DataTable({
            processing: true, serverSide: true,
        ajax: { url: wbUrl('/imagingHistoryList/' + patientId), type: 'GET' },
            columns: [{ data: 'info', name: 'info', orderable: false }],
            order: [[0, 'desc']], pageLength: 10,
            language: { emptyTable: 'No imaging history', processing: '<i class="fa fa-spinner fa-spin"></i> Loading...' }
        });
    }
    function initProcHistory() {
        if ($.fn.DataTable.isDataTable('#cr_proc_history_list')) {
            $('#cr_proc_history_list').DataTable().destroy();
        }
        $('#cr_proc_history_list').DataTable({
            processing: true, serverSide: true,
        ajax: { url: wbUrl('/procedureHistoryList/' + patientId), type: 'GET' },
            columns: [
                { data: 'info', name: 'info', orderable: false, searchable: false }
            ],
            order: [], pageLength: 10,
            language: { emptyTable: 'No procedure history', processing: '<i class="fa fa-spinner fa-spin"></i> Loading...' }
        });
    }

    // ===== SEARCH HANDLERS =====
    function setupSearchHandlers() {
        let searchTimeout;

        // Re-order / Re-prescribe from history (Plan §5.2)
        $(document).off('click.reorder').on('click.reorder', '.re-order-btn', function() {
            var $btn = $(this);
            if ($btn.prop('disabled')) return;

            var type          = $btn.data('type');
            var name          = $btn.data('name');
            var price         = $btn.data('price') || 0;
            var coverageMode  = $btn.data('coverage-mode') || null;
            var claims        = $btn.data('claims') || null;
            var payable       = $btn.data('payable') || null;
            if (coverageMode === '') coverageMode = null;

            if (type === 'labs') {
                var serviceId = parseInt($btn.data('service-id'));
                if (ClinicalOrdersKit.isAlreadyAdded('labs', serviceId)) {
                    toastr.warning(name + ' is already in your current lab requests');
                    return;
                }
                addLabService(name, serviceId, price, coverageMode, claims, payable);
            } else if (type === 'imaging') {
                var serviceId = parseInt($btn.data('service-id'));
                if (ClinicalOrdersKit.isAlreadyAdded('imaging', serviceId)) {
                    toastr.warning(name + ' is already in your current imaging requests');
                    return;
                }
                addImagingService(name, serviceId, price, coverageMode, claims, payable);
            } else if (type === 'prescriptions') {
                var productId = parseInt($btn.data('product-id'));
                if (ClinicalOrdersKit.isAlreadyAdded('meds', productId)) {
                    toastr.warning(name + ' is already in your current prescriptions');
                    return;
                }
                addProduct(name, productId, price, coverageMode, claims, payable);
            }

            $btn.prop('disabled', true).html('<i class="fa fa-check text-success"></i> Added');
        });

        // Initialize floating dropdowns (escape overflow:hidden ancestors)
        ClinicalOrdersKit.initSearchDropdown('#cr_presc_search', '#cr_presc_results');
        ClinicalOrdersKit.initSearchDropdown('#cr_lab_search', '#cr_lab_results');
        ClinicalOrdersKit.initSearchDropdown('#cr_imaging_search', '#cr_imaging_results');
        ClinicalOrdersKit.initSearchDropdown('#cr_proc_search', '#cr_proc_results');

        // Drug search
        $('#cr_presc_search').on('keyup', function() {
            const q = $(this).val();
            clearTimeout(searchTimeout);
            if (q.length < 2) { $('#cr_presc_results').hide(); return; }
            ClinicalOrdersKit.positionDropdown('#cr_presc_search', '#cr_presc_results');
            ClinicalOrdersKit.showSearchLoading('#cr_presc_results');
            searchTimeout = setTimeout(() => searchProducts(q), 300);
        });

        // Lab search
        $('#cr_lab_search').on('keyup', function() {
            const q = $(this).val();
            clearTimeout(searchTimeout);
            if (q.length < 2) { $('#cr_lab_results').hide(); return; }
            ClinicalOrdersKit.positionDropdown('#cr_lab_search', '#cr_lab_results');
            ClinicalOrdersKit.showSearchLoading('#cr_lab_results');
            searchTimeout = setTimeout(() => searchLabServices(q), 300);
        });

        // Imaging search
        $('#cr_imaging_search').on('keyup', function() {
            const q = $(this).val();
            clearTimeout(searchTimeout);
            if (q.length < 2) { $('#cr_imaging_results').hide(); return; }
            ClinicalOrdersKit.positionDropdown('#cr_imaging_search', '#cr_imaging_results');
            ClinicalOrdersKit.showSearchLoading('#cr_imaging_results');
            searchTimeout = setTimeout(() => searchImagingServices(q), 300);
        });

        // Procedure search
        $('#cr_proc_search').on('keyup', function() {
            const q = $(this).val();
            clearTimeout(searchTimeout);
            if (q.length < 2) { $('#cr_proc_results').hide(); return; }
            ClinicalOrdersKit.positionDropdown('#cr_proc_search', '#cr_proc_results');
            ClinicalOrdersKit.showSearchLoading('#cr_proc_results');
            searchTimeout = setTimeout(() => searchProcedureServices(q), 300);
        });
    }

    // ===== SEARCH FUNCTIONS =====
    let crSearchProdTimeout = null;
    let crSearchProdRequest = null;

    function searchProducts(q) {
        if (crSearchProdRequest) crSearchProdRequest.abort();
        clearTimeout(crSearchProdTimeout);

        const $res = $('#cr_presc_results');
        if (q.length < 2) { $res.empty().hide(); return; }

        $res.html('<li class="list-group-item text-center text-muted"><i class="fa fa-spinner fa-spin"></i> Loading...</li>').show();

        crSearchProdTimeout = setTimeout(() => {
            crSearchProdRequest = $.ajax({
                url: wbUrl('/live-search-products'),
                method: 'GET',
                dataType: 'json',
                data: { term: q, patient_id: patientId },
                success: (data) => {
                    $res.empty();
                    ClinicalOrdersKit.appendFreeFormLink($res, q, 'Add Free-Form Medication', 'Enter medication name:', '#cr_presc_search', function(val) {
                        ClinicalRequests.addProduct(val + ' [Free-form]', 'FF_' + val, 0, 'cash', 0, 0);
                    });
                    if (!data.length) { ClinicalOrdersKit.showSearchEmpty('#cr_presc_results', 'products'); return; }
                    else {
                        data.forEach(item => {
                            const name = item.product_name || 'Unknown';
                            const code = item.product_code || '';
                            const qty = item.stock?.current_quantity ?? 0;
                            const price = item.price?.initial_sale_price ?? 0;
                            const payable = item.payable_amount ?? price;
                            const claims = item.claims_amount ?? 0;
                            const mode = item.coverage_mode || null;
                            const displayName = `${name}[${code}](${qty} avail.)`;

                            const isCombo = item.is_combo || false;
                            const bundleItems = item.bundle_items || [];
                            if (isCombo) { window.comboDataMap = window.comboDataMap || {}; window.comboDataMap[item.id] = item; }

                            const alreadyAdded = isCombo ? false : ClinicalOrdersKit.isAlreadyAdded('meds', parseInt(item.id));
                            const onClick = alreadyAdded ? '' : (isCombo ? `ClinicalRequests.applyProductCombo(${item.id}, '${name.replace(/'/g,"\\'")}')` : `ClinicalRequests.addProduct('${displayName.replace(/'/g,"\\'")}', ${item.id}, ${price}, '${mode}', ${claims}, ${payable})`);
                            $res.append(ClinicalOrdersKit.renderSearchResultItem({
                                id: item.id,
                                name: name,
                                code: code,
                                qty: qty,
                                price: price,
                                payable: payable,
                                claims: claims,
                                mode: mode,
                                alreadyAdded: alreadyAdded,
                                alreadyLabel: 'Already Added',
                                onClick: onClick,
                                isCombo: isCombo,
                                bundleItems: bundleItems
                            }));
                        });
                    }
                    $res.show();
                },
                error: (jqXHR, textStatus) => {
                    if (textStatus !== 'abort') {
                        $res.html('<li class="list-group-item text-center text-danger">Error fetching results</li>').show();
                    }
                }
            });
        }, 300);
    }

    function searchLabServices(q) {
        const reqData = { term: q, patient_id: patientId };
        if (investigationCategoryId) reqData.category_id = investigationCategoryId;
        if (typeof SearchManager !== 'undefined') {
            SearchManager.execute({
                inputVal: q, minLength: 2, url: wbUrl('/live-search-services'), data: reqData,
                onStart: () => $('#cr_lab_results').html('<li class="list-group-item text-center text-muted"><i class="mdi mdi-loading mdi-spin"></i> Searching...</li>'),
                onEmptyQuery: () => $('#cr_lab_results').empty(),
                onSuccess: (data) => {
                    const $res = $('#cr_lab_results').empty();
                    ClinicalOrdersKit.appendFreeFormLink($res, q, 'Add Free-Form Lab Test', 'Enter lab test name:', '#cr_lab_search', function(val) {
                        ClinicalRequests.addLabService(val + ' [Free-form]', 'FF_' + val, 0, 'cash', 0, 0);
                    });
            if (!data.length) { ClinicalOrdersKit.showSearchEmpty('#cr_lab_results', 'lab services'); return; }
            else {
                data.forEach(item => {
                    const name = item.service_name || 'Unknown';
                    const code = item.service_code || '';
                    const price = item.price?.sale_price ?? 0;
                    const payable = item.payable_amount ?? price;
                    const claims = item.claims_amount ?? 0;
                    const mode = item.coverage_mode || null;
                    const isCombo = item.is_combo || false;
                    const bundleItems = item.bundle_items || [];
                    if (isCombo) { window.comboDataMap = window.comboDataMap || {}; window.comboDataMap[item.id] = item; }
                    
                    // For combos, check if already applied; for direct items, check if added to table
                    const alreadyAdded = false; // combos can't really be "added" twice, but can be selected again
                    const onClick = isCombo 
                        ? `ClinicalRequests.applyLabCombo(${item.id}, '${name.replace(/'/g,"\\'")}')` 
                        : `ClinicalRequests.addLabService('${(name+'['+code+']').replace(/'/g,"\\'")}', ${item.id}, ${price}, '${mode}', ${claims}, ${payable})`;
                    
                    $res.append(ClinicalOrdersKit.renderSearchResultItem({
                        id: item.id,
                        category: item.category?.category_name || 'Lab',
                        name: name,
                        code: code,
                        price: price,
                        payable: payable,
                        claims: claims,
                        mode: mode,
                        alreadyAdded: alreadyAdded,
                        alreadyLabel: 'Already Added',
                        onClick: onClick,
                        isCombo: isCombo,
                        bundleItems: bundleItems
                    }));
                });
            }
            $res.show();
                }
            });
        }
    }

    function searchImagingServices(q) {
        $.get('/live-search-services', { term: q, category_id: 6, patient_id: patientId }, function(data) {
            const $res = $('#cr_imaging_results').empty();
            ClinicalOrdersKit.appendFreeFormLink($res, q, 'Add Free-Form Imaging Request', 'Enter imaging request name:', '#cr_imaging_search', function(val) {
                ClinicalRequests.addImagingService(val + ' [Free-form]', 'FF_' + val, 0, 'cash', 0, 0);
            });
            if (!data.length) { ClinicalOrdersKit.showSearchEmpty('#cr_imaging_results', 'imaging services'); return; }
            else {
                data.forEach(item => {
                    const name = item.service_name || 'Unknown';
                    const code = item.service_code || '';
                    const price = item.price?.sale_price ?? 0;
                    const payable = item.payable_amount ?? price;
                    const claims = item.claims_amount ?? 0;
                    const mode = item.coverage_mode || null;
                    const isCombo = item.is_combo || false;
                    const bundleItems = item.bundle_items || [];
                    if (isCombo) { window.comboDataMap = window.comboDataMap || {}; window.comboDataMap[item.id] = item; }
                    
                    const alreadyAdded = false; // combos can't be "added" twice
                    const onClick = isCombo 
                        ? `ClinicalRequests.applyImagingCombo(${item.id}, '${name.replace(/'/g,"\\'")}')` 
                        : `ClinicalRequests.addImagingService('${(name+'['+code+']').replace(/'/g,"\\'")}', ${item.id}, ${price}, '${mode}', ${claims}, ${payable})`;
                    
                    $res.append(ClinicalOrdersKit.renderSearchResultItem({
                        id: item.id,
                        category: item.category?.category_name || 'Imaging',
                        name: name,
                        code: code,
                        price: price,
                        payable: payable,
                        claims: claims,
                        mode: mode,
                        alreadyAdded: alreadyAdded,
                        alreadyLabel: 'Already Added',
                        onClick: onClick,
                        isCombo: isCombo,
                        bundleItems: bundleItems
                    }));
                });
            }
            $res.show();
        });
    }

    function searchProcedureServices(q) {
        $.get('/live-search-services', { term: q, category_id: procedureCategoryId, patient_id: patientId }, function(data) {
            const $res = $('#cr_proc_results').empty();
            ClinicalOrdersKit.appendFreeFormLink($res, q, 'Add Free-Form Procedure', 'Enter procedure name:', '#cr_proc_search', function(val) {
                ClinicalRequests.selectProcedure({ id: 'FF_' + val, service_name: val + ' [Free-form]', price: {sale_price: 0}, claims_amount: 0, coverage_mode: 'cash' });
            });
            if (!data.length) { ClinicalOrdersKit.showSearchEmpty('#cr_proc_results', 'procedures'); return; }
            else {
                data.forEach(item => {
                    const isSelected = ClinicalOrdersKit.isAlreadyAdded('procedures', item.id);
                    const name = item.service_name || 'Unknown';
                    const code = item.service_code || '';
                    const price = item.price?.sale_price ?? 0;
                    const payable = item.payable_amount ?? price;
                    const isSurgical = Boolean(item.is_surgical);
                    const surgPill = isSurgical
                        ? ' <span class="badge bg-danger-subtle text-danger border border-danger-subtle"><i class="fa fa-cut"></i> Surgical</span>'
                        : ' <span class="badge bg-info-subtle text-info border border-info-subtle"><i class="fa fa-stethoscope"></i> Bedside</span>';
                    const category = (item.procedure_category || item.category?.category_name || 'Procedure') + surgPill;
                    const onClick = isSelected ? '' : `ClinicalRequests.selectProcedure(${JSON.stringify(item).replace(/"/g, '&quot;')})`;
                    $res.append(ClinicalOrdersKit.renderSearchResultItem({
                        id: item.id,
                        category: category,
                        name: name,
                        code: code,
                        price: price,
                        payable: payable,
                        claims: item.claims_amount ?? 0,
                        mode: item.coverage_mode || null,
                        alreadyAdded: isSelected,
                        alreadyLabel: 'Already Added',
                        onClick: onClick
                    }));
                });
            }
            $res.show();
        });
    }

    // ===== ADD TO SELECTION TABLE =====
    // Phase 2b (Plan §4.3): Two-phase medication auto-save
    // Phase 1 — instant POST with empty dose; Phase 2 — debounced PUT on dose field changes
    function addProduct(name, id, price, mode, claims, payable) {
        const rowId = 'crx_' + Date.now() + '_' + id;
        const coverageBadge = ClinicalOrdersKit.renderCoverageBadge(
            mode && mode !== 'null' ? mode : null, payable ?? price, claims ?? 0
        );

        ClinicalOrdersKit.addItem({
            url: wbUrl('/nursing-workbench/clinical-requests/add-prescription'),
            payload: { patient_id: patientId, product_id: id, dose: '' },
            csrfToken: CSRF_TOKEN,
            tableSelector: '#cr-selected-products',
            type: 'meds',
            referenceId: parseInt(id),
            buildRowHtml: function(resp) {
                const recordId = resp.id;
                const doseOnchange = "ClinicalOrdersKit.updateDoseValue(this, 'cr-'); ";

                let doseCell;
                if (crDoseStructuredMode) {
                    doseCell = '<td>' + ClinicalOrdersKit.buildStructuredDoseHtml({
                        cssPrefix: 'cr-',
                        hiddenName: 'cr_presc_dose[]',
                        onchange: doseOnchange,
                        drugName: name,
                        rowId: rowId
                    }) + '<input type="hidden" name="cr_presc_id[]" value="' + id + '"></td>';
                } else {
                    var simpleDoseCmd = "ClinicalOrdersKit.updateDoseValue(this, 'cr-');";
                    doseCell = '<td><input type="text" class="form-control form-control-sm" name="cr_presc_dose[]" ' +
                        'placeholder="e.g. 500mg BD x 5days" ' +
                        'onfocus="ClinicalOrdersKit.startPeriodicSave(this)" ' +
                        'onblur="ClinicalOrdersKit.stopPeriodicSave(this); ClinicalOrdersKit.cancelIdleTimer(this); ' + simpleDoseCmd + '" ' +
                        'oninput="ClinicalOrdersKit.scheduleIdleUpdate(this, function(){ ' + simpleDoseCmd + ' }, 3000)" required>' +
                        '<input type="hidden" name="cr_presc_id[]" value="' + id + '"></td>';
                }

                return '<tr data-record-id="' + recordId + '" data-record-type="prescription" data-service-id="' + id + '" data-drug-name="' + name.replace(/"/g, '&quot;') + '" data-row-id="' + rowId + '">' +
                    '<td>' + name + coverageBadge + '</td>' +
                    '<td>' + (payable ?? price) + '</td>' +
                    doseCell +
                    '<td><button class="btn btn-sm btn-danger" onclick="ClinicalRequests.removeAutoSavedRow(this,\'prescription\',' + recordId + ',' + id + ')"><span class="co-remove-btn"><i class="fa fa-times"></i></span></button></td>' +
                '</tr>';
            },
            onSuccess: function(resp) {
                initPrescHistory();
            }
        });
        $('#cr_presc_search').val('');
        $('#cr_presc_results').hide();
    }

    // Legacy dose functions (buildCrStructuredDoseHtml, crFreqMultiplierMap, crDurUnitMultiplierMap,
    // autoCalculateCrQty, updateDoseVal, toggleDoseMode) removed.
    // All dose logic now lives in ClinicalOrdersKit (clinical-orders-shared.js) per Plan §2.1—2.3.

    // Phase 0d (Plan §2.3): Old global calculator functions removed.
    // Per-drug inline calculator now lives in ClinicalOrdersKit (clinical-orders-shared.js).

    function addLabService(name, id, price, mode, claims, payable) {
        var csrfToken = $('meta[name="csrf-token"]').attr('content');

        ClinicalOrdersKit.addItem({
            url: wbUrl('/nursing-workbench/clinical-requests/add-lab'),
            payload: { service_id: id, patient_id: patientId, note: '' },
            csrfToken: csrfToken,
            tableSelector: '#cr-selected-labs',
            type: 'labs',
            referenceId: parseInt(id),
            buildRowHtml: function(response) {
                var coverageBadge = mode && mode !== 'null' ? '<div class="small mt-1"><span class="badge bg-info">' + (mode||'').toUpperCase() + '</span> <span class="text-danger">Pay: ' + payable + '</span> <span class="text-success">Claims: ' + claims + '</span></div>' : '';
                return '<tr data-record-id="' + response.id + '" data-record-type="lab" data-service-id="' + id + '">' +
                    '<td>' + name + coverageBadge + '</td>' +
                    '<td>' + (payable ?? price) + '</td>' +
                    '<td><input type="text" class="form-control form-control-sm" name="cr_lab_note[]" placeholder="e.g. Fasting, urgent, repeat in 2wks" ' +
                    'onblur="ClinicalOrdersKit.cancelIdleTimer(this); ClinicalOrdersKit.debouncedUpdate({url:\'/nursing-workbench/clinical-requests/labs/' + response.id + '/note\',payload:{note:this.value},csrfToken:\'' + csrfToken + '\',flashTarget:this.closest(\'td\')})" ' +
                    'oninput="ClinicalOrdersKit.scheduleIdleUpdate(this, function(){ ClinicalOrdersKit.debouncedUpdate({url:\'/nursing-workbench/clinical-requests/labs/' + response.id + '/note\',payload:{note:this.value},csrfToken:\'' + csrfToken + '\',flashTarget:this.closest(\'td\')}) }, 3000)">' +
                    '<input type="hidden" name="cr_lab_id[]" value="' + id + '"></td>' +
                    '<td><button class="btn btn-sm btn-danger" onclick="ClinicalRequests.removeAutoSavedRow(this,\'lab\',' + response.id + ',' + id + ')"><span class="co-remove-btn"><i class="fa fa-times"></i></span></button></td>' +
                '</tr>';
            },
            onSuccess: function(resp) {
                initLabHistory();
            }
        });

        $('#cr_lab_search').val('');
        $('#cr_lab_results').hide();
    }

    function addImagingService(name, id, price, mode, claims, payable) {
        var csrfToken = $('meta[name="csrf-token"]').attr('content');

        ClinicalOrdersKit.addItem({
            url: wbUrl('/nursing-workbench/clinical-requests/add-imaging'),
            payload: { service_id: id, patient_id: patientId, note: '' },
            csrfToken: csrfToken,
            tableSelector: '#cr-selected-imaging',
            type: 'imaging',
            referenceId: parseInt(id),
            buildRowHtml: function(response) {
                var coverageBadge = mode && mode !== 'null' ? '<div class="small mt-1"><span class="badge bg-info">' + (mode||'').toUpperCase() + '</span> <span class="text-danger">Pay: ' + payable + '</span> <span class="text-success">Claims: ' + claims + '</span></div>' : '';
                return '<tr data-record-id="' + response.id + '" data-record-type="imaging" data-service-id="' + id + '">' +
                    '<td>' + name + coverageBadge + '</td>' +
                    '<td>' + (payable ?? price) + '</td>' +
                    '<td><input type="text" class="form-control form-control-sm" name="cr_imaging_note[]" placeholder="e.g. R/O fracture, contrast required" ' +
                    'onblur="ClinicalOrdersKit.cancelIdleTimer(this); ClinicalOrdersKit.debouncedUpdate({url:\'/nursing-workbench/clinical-requests/imaging/' + response.id + '/note\',payload:{note:this.value},csrfToken:\'' + csrfToken + '\',flashTarget:this.closest(\'td\')})" ' +
                    'oninput="ClinicalOrdersKit.scheduleIdleUpdate(this, function(){ ClinicalOrdersKit.debouncedUpdate({url:\'/nursing-workbench/clinical-requests/imaging/' + response.id + '/note\',payload:{note:this.value},csrfToken:\'' + csrfToken + '\',flashTarget:this.closest(\'td\')}) }, 3000)">' +
                    '<input type="hidden" name="cr_imaging_id[]" value="' + id + '"></td>' +
                    '<td><button class="btn btn-sm btn-danger" onclick="ClinicalRequests.removeAutoSavedRow(this,\'imaging\',' + response.id + ',' + id + ')"><span class="co-remove-btn"><i class="fa fa-times"></i></span></button></td>' +
                '</tr>';
            },
            onSuccess: function(resp) {
                initImagingHistory();
            }
        });

        $('#cr_imaging_search').val('');
        $('#cr_imaging_results').hide();
    }

    function selectProcedure(item) {
        $('#cr_proc_results').hide();
        $('#cr_proc_search').val('');
        ClinicalOrdersKit.selectProcedureForBooking('cr_proc_', item);
    }

    function addProcedure(item) {
        selectProcedure(item);
    }

    function removeProcedure(procId) {
        // Legacy fallback — for non-auto-saved rows only
        selectedProcedures = selectedProcedures.filter(p => p.id !== procId);
        renderSelectedProcedures();
    }

    function renderSelectedProcedures() {
        const $tb = $('#cr-selected-procedures').empty();
        if (selectedProcedures.length === 0) {
            $tb.append('<tr><td colspan="4" class="text-center text-muted"><i class="fa fa-info-circle"></i> No procedures selected</td></tr>');
            return;
        }
        selectedProcedures.forEach(p => {
            const payable = p.payable_amount ?? (p.price?.sale_price ?? 0);
            const priorityClass = { routine: 'bg-success', urgent: 'bg-warning text-dark', emergency: 'bg-danger' }[p.priority] || 'bg-secondary';
            $tb.append(`
                <tr>
                    <td><strong>${p.service_name || 'N/A'}</strong><br><small class="text-muted">${p.service_code || ''}</small>${p.pre_notes ? '<br><small class="text-info"><i class="fa fa-sticky-note"></i> ' + p.pre_notes.substring(0, 60) + '</small>' : ''}</td>
                    <td>NGN ${payable}</td>
                    <td><span class="badge ${priorityClass}">${p.priority}</span>${p.scheduled_date ? '<br><small>' + p.scheduled_date + '</small>' : ''}</td>
                    <td><button class="btn btn-sm btn-danger" onclick="ClinicalRequests.removeProcedure(${p.id})"><span class="co-remove-btn"><i class="fa fa-times"></i></span></button></td>
                </tr>
            `);
        });
    }

    // ===== SAVE FUNCTIONS =====
    function showMessage(containerId, msg, type) {
        const alertType = type === 'error' ? 'danger' : type;
        $(`#${containerId}`).html(`<div class="alert alert-${alertType} alert-dismissible fade show">${msg}<button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>`);
        document.getElementById(containerId).scrollIntoView({ behavior: 'smooth', block: 'nearest' });
        setTimeout(() => $(`#${containerId} .alert`).alert('close'), 5000);
    }

    // Phase 2b (Plan §4.3): skip auto-saved prescription rows
    function savePrescriptions() {
        if (!patientId) { toastr.error('No patient selected'); return; }
        const products = [], doses = [];
        let autoSavedCount = 0;

        $('#cr-selected-products tr').each(function() {
            // Skip rows already auto-saved (Phase 2b)
            if ($(this).data('record-id')) { autoSavedCount++; return; }
            const id = $(this).find('input[name="cr_presc_id[]"]').val();
            // Try structured hidden input first, fallback to text input
            let dose = $(this).find('.cr-structured-dose-value').val();
            if (dose === undefined || dose === null) {
                dose = $(this).find('input[name="cr_presc_dose[]"]').val();
            }
            if (id) { products.push(id); doses.push(dose || ''); }
        });

        // If ALL rows are auto-saved, show success and clear
        if (products.length === 0 && autoSavedCount> 0) {
            showMessage('cr_presc_message', autoSavedCount + ' prescription(s) already auto-saved', 'success');
            $('#cr-selected-products').empty();
            ClinicalOrdersKit.addedIds.meds.clear(); // A3 fix: only clear meds
            initPrescHistory();
            try { new bootstrap.Tab($('[data-bs-target="#cr-presc-history"]')[0]).show(); } catch(e) { $('[data-bs-target="#cr-presc-history"]').tab('show'); }
            return;
        }

        if (products.length === 0) { showMessage('cr_presc_message', 'No prescriptions selected.', 'error'); return; }

        const $btn = $('#cr-save-prescriptions-btn').prop('disabled', true).html('<i class="fa fa-spinner fa-spin"></i> Saving...');
        $.ajax({
            url: wbUrl('/nursing-workbench/clinical-requests/prescriptions'),
            method: 'POST',
            data: { patient_id: patientId, product_ids: products, doses: doses, _token: CSRF_TOKEN },
            success: function(r) {
                if (r.success) {
                    const saved = autoSavedCount> 0 ? ` (${autoSavedCount} auto-saved earlier)` : '';
                    showMessage('cr_presc_message', r.message + saved, 'success');
                    $('#cr-selected-products').empty();
                    ClinicalOrdersKit.addedIds.meds.clear(); // A3 fix: only clear meds
                    initPrescHistory();
                    // Switch to history tab
                    try { new bootstrap.Tab($('[data-bs-target="#cr-presc-history"]')[0]).show(); } catch(e) { $('[data-bs-target="#cr-presc-history"]').tab('show'); }
                } else showMessage('cr_presc_message', r.message, 'error');
            },
            error: function(xhr) { showMessage('cr_presc_message', xhr.responseJSON?.message || 'Server error', 'error'); },
            complete: function() { $btn.prop('disabled', false).html('<i class="mdi mdi-content-save"></i> Save Prescriptions'); }
        });
    }

    function saveLabs() {
        if (!patientId) { toastr.error('No patient selected'); return; }
        const services = [], notes = [];
        var autoSavedCount = 0;

        $('#cr-selected-labs tr').each(function() {
            if ($(this).data('record-id')) { autoSavedCount++; return; }
            const id = $(this).find('input[name="cr_lab_id[]"]').val();
            const note = $(this).find('input[name="cr_lab_note[]"]').val();
            if (id) { services.push(id); notes.push(note || ''); }
        });

        // If all items were auto-saved
        if (services.length === 0 && autoSavedCount> 0) {
            showMessage('cr_lab_message', autoSavedCount + ' lab(s) already saved', 'success');
            $('#cr-selected-labs').empty();
            ClinicalOrdersKit.addedIds.labs.clear(); // A3 fix: only clear labs
            initLabHistory();
            try { new bootstrap.Tab($('[data-bs-target="#cr-lab-history"]')[0]).show(); } catch(e) { $('[data-bs-target="#cr-lab-history"]').tab('show'); }
            return;
        }

        if (services.length === 0) { showMessage('cr_lab_message', 'No lab services selected.', 'error'); return; }

        const $btn = $('#cr-save-labs-btn').prop('disabled', true).html('<i class="fa fa-spinner fa-spin"></i> Saving...');
        $.ajax({
            url: wbUrl('/nursing-workbench/clinical-requests/labs'),
            method: 'POST',
            data: { patient_id: patientId, service_ids: services, notes: notes, _token: CSRF_TOKEN },
            success: function(r) {
                if (r.success) {
                    showMessage('cr_lab_message', r.message, 'success');
                    $('#cr-selected-labs').empty();
                    initLabHistory();
                    // Switch to history tab
                    try { new bootstrap.Tab($('[data-bs-target="#cr-lab-history"]')[0]).show(); } catch(e) { $('[data-bs-target="#cr-lab-history"]').tab('show'); }
                } else showMessage('cr_lab_message', r.message, 'error');
            },
            error: function(xhr) { showMessage('cr_lab_message', xhr.responseJSON?.message || 'Server error', 'error'); },
            complete: function() { $btn.prop('disabled', false).html('<i class="mdi mdi-content-save"></i> Save Lab Requests'); }
        });
    }

    function saveImaging() {
        if (!patientId) { toastr.error('No patient selected'); return; }
        const services = [], notes = [];
        var autoSavedCount = 0;

        $('#cr-selected-imaging tr').each(function() {
            if ($(this).data('record-id')) { autoSavedCount++; return; }
            const id = $(this).find('input[name="cr_imaging_id[]"]').val();
            const note = $(this).find('input[name="cr_imaging_note[]"]').val();
            if (id) { services.push(id); notes.push(note || ''); }
        });

        if (services.length === 0 && autoSavedCount> 0) {
            showMessage('cr_imaging_message', autoSavedCount + ' imaging request(s) already saved', 'success');
            $('#cr-selected-imaging').empty();
            ClinicalOrdersKit.addedIds.imaging.clear(); // A3 fix: only clear imaging
            initImagingHistory();
            try { new bootstrap.Tab($('[data-bs-target="#cr-imaging-history"]')[0]).show(); } catch(e) { $('[data-bs-target="#cr-imaging-history"]').tab('show'); }
            return;
        }

        if (services.length === 0) { showMessage('cr_imaging_message', 'No imaging services selected.', 'error'); return; }

        const $btn = $('#cr-save-imaging-btn').prop('disabled', true).html('<i class="fa fa-spinner fa-spin"></i> Saving...');
        $.ajax({
            url: wbUrl('/nursing-workbench/clinical-requests/imaging'),
            method: 'POST',
            data: { patient_id: patientId, service_ids: services, notes: notes, _token: CSRF_TOKEN },
            success: function(r) {
                if (r.success) {
                    showMessage('cr_imaging_message', r.message, 'success');
                    $('#cr-selected-imaging').empty();
                    initImagingHistory();
                    // Switch to history tab
                    try { new bootstrap.Tab($('[data-bs-target="#cr-imaging-history"]')[0]).show(); } catch(e) { $('[data-bs-target="#cr-imaging-history"]').tab('show'); }
                } else showMessage('cr_imaging_message', r.message, 'error');
            },
            error: function(xhr) { showMessage('cr_imaging_message', xhr.responseJSON?.message || 'Server error', 'error'); },
            complete: function() { $btn.prop('disabled', false).html('<i class="mdi mdi-content-save"></i> Save Imaging Requests'); }
        });
    }

    function saveProcedures() {
        if (!patientId) { toastr.error('No patient selected'); return; }
        if (selectedProcedures.length === 0) { showMessage('cr_proc_message', 'No procedures selected.', 'error'); return; }

        const $btn = $('#cr-save-procedures-btn').prop('disabled', true).html('<i class="fa fa-spinner fa-spin"></i> Saving...');
        $.ajax({
            url: wbUrl('/nursing-workbench/clinical-requests/procedures'),
            method: 'POST',
            data: {
                patient_id: patientId,
                _token: CSRF_TOKEN,
                procedures: selectedProcedures.map(p => ({
                    service_id: p.id,
                    priority: p.priority,
                    scheduled_date: p.scheduled_date,
                    pre_notes: p.pre_notes
                }))
            },
            success: function(r) {
                if (r.success) {
                    showMessage('cr_proc_message', r.message, 'success');
                    selectedProcedures = [];
                    renderSelectedProcedures();
                    initProcHistory();
                    // Switch to history tab
                    try { new bootstrap.Tab($('[data-bs-target="#cr-proc-history"]')[0]).show(); } catch(e) { $('[data-bs-target="#cr-proc-history"]').tab('show'); }
                } else showMessage('cr_proc_message', r.message, 'error');
            },
            error: function(xhr) { showMessage('cr_proc_message', xhr.responseJSON?.message || 'Server error', 'error'); },
            complete: function() { $btn.prop('disabled', false).html('<i class="mdi mdi-content-save"></i> Save Procedures'); }
        });
    }

    /**
     * Remove an auto-saved row (lab/imaging) via DELETE.
     * Called from inline onclick in auto-saved rows.
     */
    function removeAutoSavedRow(btn, type, recordId, serviceId) {
        var deleteUrl;
        var tableSelector;
        if (type === 'lab') {
            deleteUrl = '/nursing-workbench/clinical-requests/labs/' + recordId;
            tableSelector = '#cr-selected-labs';
        } else if (type === 'imaging') {
            deleteUrl = '/nursing-workbench/clinical-requests/imaging/' + recordId;
            tableSelector = '#cr-selected-imaging';
        } else if (type === 'prescription') {
            deleteUrl = '/nursing-workbench/clinical-requests/prescriptions/' + recordId;
            tableSelector = '#cr-selected-products';
        } else if (type === 'procedure') {
            deleteUrl = '/nursing-workbench/clinical-requests/procedures/' + recordId;
            tableSelector = '#cr-selected-procedures';
        }

        // Map onclick type strings to addedIds keys
        var idsType = { lab: 'labs', imaging: 'imaging', prescription: 'meds', procedure: 'procedures' }[type] || type;

        ClinicalOrdersKit.removeItem({
            url: deleteUrl,
            csrfToken: $('meta[name="csrf-token"]').attr('content'),
            rowSelector: $(btn).closest('tr'),
            type: idsType,
            referenceId: serviceId ? parseInt(serviceId) : null,
            tableSelector: tableSelector
        });
    }

    function applyProductCombo(comboId, comboName) {
        if (window.ClinicalOrdersKit && typeof window.ClinicalOrdersKit.applyCombo === 'function') {
            ClinicalOrdersKit.applyCombo(comboId, {
                name: comboName,
                patientId: patientId,
                onSuccess: function() {
                    if (typeof initPrescHistory === 'function') { initPrescHistory(); }
                }
            });
            return;
        }

        var comboData = (window.comboDataMap || {})[comboId] || {};
        var name = comboName || comboData.product_name || comboData.service_name || 'Combo';

        $('#cr_presc_search').val('');
        $('#cr_presc_results').hide();

        ComboConfirmModal.show({
            name        : name,
            bundleItems : comboData.bundle_items || [],
            price       : parseFloat(comboData.base_price || 0),
            payable     : parseFloat(comboData.payable_amount != null ? comboData.payable_amount : (comboData.base_price || 0)),
            claims      : parseFloat(comboData.claims_amount || 0),
            mode        : comboData.coverage_mode || null,
            onConfirm   : function() {
                $.ajax({
                    url         : '/nursing-workbench/clinical-requests/apply-combo',
                    method      : 'POST',
                    headers     : { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') },
                    data        : JSON.stringify({ service_id: comboId, patient_id: patientId, note: '' }),
                    contentType : 'application/json',
                    dataType    : 'json',
                    success     : function(response) {
                        if (response.success) {
                            toastr.success(response.message, 'Combo Applied');
                            if (typeof initPrescHistory === 'function') { initPrescHistory(); }
                        } else {
                            toastr.error(response.message || 'Failed to apply combo', 'Error');
                        }
                    },
                    error       : function(err) {
                        toastr.error((err.responseJSON && err.responseJSON.message) ? err.responseJSON.message : ('Error: ' + err.statusText), 'Error');
                    }
                });
            }
        });
    }

    function applyLabCombo(comboId, comboName) {
        if (window.ClinicalOrdersKit && typeof window.ClinicalOrdersKit.applyCombo === 'function') {
            ClinicalOrdersKit.applyCombo(comboId, {
                name: comboName,
                patientId: patientId,
                onSuccess: function() {
                    if (typeof initLabHistory === 'function') { initLabHistory(); }
                }
            });
            return;
        }

        var comboData = (window.comboDataMap || {})[comboId] || {};
        var name = comboName || comboData.service_name || 'Combo';

        $('#cr_lab_search').val('');
        $('#cr_lab_results').hide();

        ComboConfirmModal.show({
            name        : name,
            bundleItems : comboData.bundle_items || [],
            price       : parseFloat(comboData.base_price || 0),
            payable     : parseFloat(comboData.payable_amount != null ? comboData.payable_amount : (comboData.base_price || 0)),
            claims      : parseFloat(comboData.claims_amount || 0),
            mode        : comboData.coverage_mode || null,
            onConfirm   : function() {
                $.ajax({
                    url         : '/nursing-workbench/clinical-requests/apply-combo',
                    method      : 'POST',
                    headers     : { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') },
                    data        : JSON.stringify({ service_id: comboId, patient_id: patientId, note: '' }),
                    contentType : 'application/json',
                    dataType    : 'json',
                    success     : function(response) {
                        if (response.success) {
                            toastr.success(response.message, 'Combo Applied');
                            initLabHistory();
                        } else {
                            toastr.error(response.message || 'Failed to apply combo', 'Error');
                        }
                    },
                    error       : function(err) {
                        toastr.error((err.responseJSON && err.responseJSON.message) ? err.responseJSON.message : ('Error: ' + err.statusText), 'Error');
                    }
                });
            }
        });
    }

    function applyImagingCombo(comboId, comboName) {
        if (window.ClinicalOrdersKit && typeof window.ClinicalOrdersKit.applyCombo === 'function') {
            ClinicalOrdersKit.applyCombo(comboId, {
                name: comboName,
                patientId: patientId,
                onSuccess: function() {
                    if (typeof initImagingHistory === 'function') { initImagingHistory(); }
                }
            });
            return;
        }

        var comboData = (window.comboDataMap || {})[comboId] || {};
        var name = comboName || comboData.service_name || 'Combo';

        $('#cr_imaging_search').val('');
        $('#cr_imaging_results').hide();

        ComboConfirmModal.show({
            name        : name,
            bundleItems : comboData.bundle_items || [],
            price       : parseFloat(comboData.base_price || 0),
            payable     : parseFloat(comboData.payable_amount != null ? comboData.payable_amount : (comboData.base_price || 0)),
            claims      : parseFloat(comboData.claims_amount || 0),
            mode        : comboData.coverage_mode || null,
            onConfirm   : function() {
                $.ajax({
                    url         : '/nursing-workbench/clinical-requests/apply-combo',
                    method      : 'POST',
                    headers     : { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') },
                    data        : JSON.stringify({ service_id: comboId, patient_id: patientId, note: '' }),
                    contentType : 'application/json',
                    dataType    : 'json',
                    success     : function(response) {
                        if (response.success) {
                            toastr.success(response.message, 'Combo Applied');
                            initImagingHistory();
                        } else {
                            toastr.error(response.message || 'Failed to apply combo', 'Error');
                        }
                    },
                    error       : function(err) {
                        toastr.error((err.responseJSON && err.responseJSON.message) ? err.responseJSON.message : ('Error: ' + err.statusText), 'Error');
                    }
                });
            }
        });
    }

    return {
        init: init,
        addProduct: addProduct,
        applyProductCombo: applyProductCombo,
        addLabService: addLabService,
        addImagingService: addImagingService,
        applyLabCombo: applyLabCombo,
        applyImagingCombo: applyImagingCombo,
        selectProcedure: selectProcedure,
        addProcedure: addProcedure,
        removeProcedure: removeProcedure,
        removeAutoSavedRow: removeAutoSavedRow,
        savePrescriptions: savePrescriptions,
        saveLabs: saveLabs,
        saveImaging: saveImaging,
        saveProcedures: saveProcedures,
        toggleDoseMode: function() { /* removed — now handled by ClinicalOrdersKit.initDoseModeToggle (Plan §2.2) */ },
        toggleCalculator: function() { /* removed — global calculator replaced by per-drug calc (Plan §2.3) */ },
        calculate: function() { /* removed */ },
        applyToSelected: function() { /* removed */ },
        updateDoseVal: function() { /* removed — now handled by ClinicalOrdersKit.updateDoseValue (Plan §2.2) */ },
        _searchBound: false,
        _doseToggleInit: false
    };
})();

function initializeProceduresDataTable(patientId) {
    if ($.fn.DataTable.isDataTable('#procedures_history_list')) {
        $('#procedures_history_list').DataTable().destroy();
    }

    $('#procedures_history_list').DataTable({
        processing: true,
        serverSide: true,
        responsive: false,
        autoWidth: false,
        dom: '<"top"f>rt<"bottom"lip><"clear">',
        ajax: {
            url: wbUrl(`/patient-procedures/list-by-patient/${patientId}`),
            type: 'GET'
        },
        columns: [
            {
                data: "info",
                name: "info",
                orderable: false,
                searchable: true
            }
        ],
        order: [[0, 'desc']],
        pageLength: 10,
        lengthMenu: [[10, 25, 50, 100], [10, 25, 50, 100]],
        language: {
            emptyTable: "No procedures found for this patient",
            processing: '<i class="fa fa-spinner fa-spin fa-2x fa-fw"></i><span class="sr-only">Loading...</span>'
        }
    });
}

/* LAB-SPECIFIC - DISABLED
function viewInvestigationResult(requestId) {
    // Open modal to view completed result
    $.ajax({
        url: wbUrl(`/lab-workbench/lab-service-requests/${requestId}`),
        method: 'GET',
        success: function(request) {
            // Show result in a view-only modal or open in new tab
            if (request.result_document) {
                window.open(request.result_document, '_blank');
            } else {
                alert('No result document found');
            }
        },
        error: function(xhr) {
            alert('Error loading result: ' + (xhr.responseJSON?.message || 'Unknown error'));
        }
    });
}
*/

function displayPatientInfo(patient) {
    $('#patient-name').text(`${patient.name} (#${patient.file_no})`);
    $('#patient-meta').html(`
        <div class="patient-meta-item">
            <i class="mdi mdi-account"></i>
            <span>${patient.age} ${patient.gender}</span>
        </div>
        <div class="patient-meta-item">
            <i class="mdi mdi-water"></i>
            <span>${patient.blood_group} ${patient.genotype !== 'N/A' ? '(' + patient.genotype + ')' : ''}</span>
        </div>
        <div class="patient-meta-item">
            <i class="mdi mdi-phone"></i>
            <span>${patient.phone}</span>
        </div>
        <div class="patient-meta-item">
            <i class="mdi mdi-hospital-building"></i>
            <span>${patient.hmo} ${patient.hmo_category !== 'N/A' ? '[' + patient.hmo_category + ']' : ''} ${patient.hmo_no !== 'N/A' ? '(' + patient.hmo_no + ')' : ''}</span>
        </div>
        <div class="patient-meta-item">
            <i class="mdi mdi-source-branch text-primary"></i>
            <span>From: <strong>${patient.registration_workbench_label || 'Reception'}</strong></span>
        </div>
        <div class="patient-meta-item">
            <i class="mdi mdi-calendar-clock"></i>
            <span>Reg: ${patient.registered_on || 'N/A'}</span>
        </div>
        <div class="patient-meta-item">
            <i class="mdi mdi-account-tie"></i>
            <span>By: ${patient.registered_by_name || 'System / Reception'}</span>
        </div>
    `);

    // Build detailed information grid - show ALL fields
    let detailsHtml = '';

    // Registration Info
    detailsHtml += `
        <div class="patient-detail-item">
            <div class="patient-detail-label"><i class="mdi mdi-source-branch"></i> Registered From</div>
            <div class="patient-detail-value"><span class="badge bg-soft-primary text-primary">${patient.registration_workbench_label || 'Reception'}</span></div>
        </div>
        <div class="patient-detail-item">
            <div class="patient-detail-label"><i class="mdi mdi-calendar-clock"></i> Registered On</div>
            <div class="patient-detail-value">${patient.registered_on || 'N/A'}</div>
        </div>
        <div class="patient-detail-item">
            <div class="patient-detail-label"><i class="mdi mdi-account-tie"></i> Registered By</div>
            <div class="patient-detail-value">${patient.registered_by_name || 'System / Reception'}</div>
        </div>
    `;

    // Age (detailed)
    detailsHtml += `
        <div class="patient-detail-item">
            <div class="patient-detail-label"><i class="mdi mdi-calendar-clock"></i> Age</div>
            <div class="patient-detail-value">${patient.age}</div>
        </div>
    `;

    // Gender
    detailsHtml += `
        <div class="patient-detail-item">
            <div class="patient-detail-label"><i class="mdi mdi-gender-male-female"></i> Gender</div>
            <div class="patient-detail-value">${patient.gender}</div>
        </div>
    `;

    // Blood Group
    detailsHtml += `
        <div class="patient-detail-item">
            <div class="patient-detail-label"><i class="mdi mdi-water"></i> Blood Group</div>
            <div class="patient-detail-value">${patient.blood_group}</div>
        </div>
    `;

    // Genotype
    detailsHtml += `
        <div class="patient-detail-item">
            <div class="patient-detail-label"><i class="mdi mdi-dna"></i> Genotype</div>
            <div class="patient-detail-value">${patient.genotype}</div>
        </div>
    `;

    // Phone
    detailsHtml += `
        <div class="patient-detail-item">
            <div class="patient-detail-label"><i class="mdi mdi-phone"></i> Phone Number</div>
            <div class="patient-detail-value">${patient.phone}</div>
        </div>
    `;

    // Address
    detailsHtml += `
        <div class="patient-detail-item">
            <div class="patient-detail-label"><i class="mdi mdi-map-marker"></i> Address</div>
            <div class="patient-detail-value">${patient.address}</div>
        </div>
    `;

    // Nationality
    detailsHtml += `
        <div class="patient-detail-item">
            <div class="patient-detail-label"><i class="mdi mdi-flag"></i> Nationality</div>
            <div class="patient-detail-value">${patient.nationality}</div>
        </div>
    `;

    // Ethnicity
    detailsHtml += `
        <div class="patient-detail-item">
            <div class="patient-detail-label"><i class="mdi mdi-account-group"></i> Ethnicity</div>
            <div class="patient-detail-value">${patient.ethnicity}</div>
        </div>
    `;

    // Disability Status
    detailsHtml += `
        <div class="patient-detail-item">
            <div class="patient-detail-label"><i class="mdi mdi-wheelchair-accessibility"></i> Disability</div>
            <div class="patient-detail-value">${patient.disability}</div>
        </div>
    `;

    // HMO
    detailsHtml += `
        <div class="patient-detail-item">
            <div class="patient-detail-label"><i class="mdi mdi-hospital-building"></i> HMO</div>
            <div class="patient-detail-value">${patient.hmo}</div>
        </div>
    `;

    // HMO Category
    detailsHtml += `
        <div class="patient-detail-item">
            <div class="patient-detail-label"><i class="mdi mdi-tag"></i> HMO Category</div>
            <div class="patient-detail-value">${patient.hmo_category}</div>
        </div>
    `;

    // HMO Number
    detailsHtml += `
        <div class="patient-detail-item">
            <div class="patient-detail-label"><i class="mdi mdi-card-account-details"></i> HMO Number</div>
            <div class="patient-detail-value">${patient.hmo_no}</div>
        </div>
    `;

    // Insurance Scheme
    detailsHtml += `
        <div class="patient-detail-item">
            <div class="patient-detail-label"><i class="mdi mdi-shield-account"></i> Insurance Scheme</div>
            <div class="patient-detail-value">${patient.insurance_scheme || 'N/A'}</div>
        </div>
    `;

    // Next of Kin
    detailsHtml += `
        <div class="patient-detail-item">
            <div class="patient-detail-label"><i class="mdi mdi-briefcase-outline"></i> Occupation</div>
            <div class="patient-detail-value">${patient.occupation || 'N/A'}</div>
        </div>
        <div class="patient-detail-item">
            <div class="patient-detail-label"><i class="mdi mdi-account-heart"></i> Next of Kin</div>
            <div class="patient-detail-value">${patient.next_of_kin_name || 'N/A'}${patient.next_of_kin_relationship ? ' (' + patient.next_of_kin_relationship + ')' : ''}</div>
        </div>
    `;

    // Next of Kin Phone
    detailsHtml += `
        <div class="patient-detail-item">
            <div class="patient-detail-label"><i class="mdi mdi-phone-outline"></i> NOK Phone</div>
            <div class="patient-detail-value">${patient.next_of_kin_phone || 'N/A'}</div>
        </div>
    `;

    // Next of Kin Address
    detailsHtml += `
        <div class="patient-detail-item">
            <div class="patient-detail-label"><i class="mdi mdi-map-marker-outline"></i> NOK Address</div>
            <div class="patient-detail-value">${patient.next_of_kin_address || 'N/A'}</div>
        </div>
    `;

    // Allergies - handle array, comma-separated string, JSON string, object, or null
    let allergiesArray = [];
    if (patient.allergies) {
        if (Array.isArray(patient.allergies)) {
            // Already an array
            allergiesArray = patient.allergies;
        } else if (typeof patient.allergies === 'string') {
            // Try parsing as JSON first
            try {
                const parsed = JSON.parse(patient.allergies);
                allergiesArray = Array.isArray(parsed) ? parsed : (parsed ? [parsed] : []);
            } catch(e) {
                // Not JSON, treat as comma-separated string
                allergiesArray = patient.allergies.split(',').map(a => a.trim()).filter(a => a);
            }
        } else if (typeof patient.allergies === 'object') {
            // Object - extract values
            allergiesArray = Object.values(patient.allergies).filter(a => a);
        }
    }

    if (allergiesArray.length> 0) {
        const allergiesList = allergiesArray.map(allergy =>
            `<span class="allergy-tag"><i class="mdi mdi-alert"></i> ${allergy}</span>`
        ).join('');
        detailsHtml += `
            <div class="patient-detail-item full-width">
                <div class="patient-detail-label"><i class="mdi mdi-alert-circle"></i> Allergies</div>
                <div class="patient-detail-value">
                    <div class="allergies-list">${allergiesList}</div>
                </div>
            </div>
        `;
    } else {
        detailsHtml += `
            <div class="patient-detail-item full-width">
                <div class="patient-detail-label"><i class="mdi mdi-alert-circle"></i> Allergies</div>
                <div class="patient-detail-value">No known allergies</div>
            </div>
        `;
    }

    // Medical History
    detailsHtml += `
        <div class="patient-detail-item full-width">
            <div class="patient-detail-label"><i class="mdi mdi-clipboard-text"></i> Medical History</div>
            <div class="patient-detail-value text-content">${patient.medical_history}</div>
        </div>
    `;

    // Miscellaneous Notes
    detailsHtml += `
        <div class="patient-detail-item full-width">
            <div class="patient-detail-label"><i class="mdi mdi-note-text"></i> Additional Notes</div>
            <div class="patient-detail-value text-content">${patient.misc}</div>
        </div>
    `;

    $('#patient-details-grid').html(detailsHtml);

    // Toggle edit button
    if (typeof patient.can_edit !== 'undefined') {
        $('#btn-edit-patient').toggle(!!patient.can_edit);
    }

    // Wire edit patient button
    $('#btn-edit-patient').off('click').on('click', function() {
        if (currentPatientData) {
            showPatientFormModal('edit', currentPatientData);
        }
    });

    // Toggle expand/collapse functionality
    $('#btn-expand-patient').off('click').on('click', function() {
        $(this).toggleClass('expanded');
        $('#patient-details-expanded').toggleClass('show');
    });
}

function updateNursingAdmissionHeader(patient) {
    const $widget = $('#nursing-admission-widget-btn');
    const $widgetText = $('#nursing-admission-widget-text');
    const $btnAdmit = $('#btn-nurse-admit');

    $widget.removeClass('d-inline-flex').addClass('d-none');
    $btnAdmit.hide();

    if (!patient || !patient.id) return;

    const cfg = window.WORKBENCH_CONFIG || {};
    const canAdmit = cfg.nurseCanAdmit !== false;
    const canDischarge = cfg.nurseCanDischarge !== false;
    const adm = patient.admission || null;

    const onBedFlowDone = function () {
        if (typeof loadQueueCounts === 'function') loadQueueCounts();
        if (typeof loadPatient === 'function' && patient.id) loadPatient(patient.id);
        if (window.BillingKit) BillingKit.refresh();
    };

    const overviewOptions = {
        allowControls: true,
        canDischarge: canDischarge,
        onAssignBed: function (a, p) {
            if (window.UnifiedBedFlow) window.UnifiedBedFlow.openAssignBed(a.id, p || patient, onBedFlowDone);
        },
        onTransferBed: function (a, p) {
            if (window.UnifiedBedFlow) window.UnifiedBedFlow.openTransferBed(a.id, p || patient, onBedFlowDone);
        },
        onDischarge: function (a, p) {
            if (window.UnifiedBedFlow) window.UnifiedBedFlow.openDischarge(a.id, p || patient, onBedFlowDone);
        },
        onOpenBilling: function () {
            if (typeof switchWorkspaceTab === 'function') switchWorkspaceTab('billing');
        },
        onBillingChanged: onBedFlowDone,
    };

    if (adm && adm.id && !adm.discharged) {
        const hasBed = !!adm.bed_id;
        const baseText = hasBed
            ? ((adm.bed_label || adm.bed || 'Bed Assigned') + (adm.days_admitted ? (' · Day ' + adm.days_admitted) : ''))
            : ((adm.ward_name ? (adm.ward_name + ' · ') : '') + 'Bed Pending');
        const extra = adm.auto_bed_billing_paused ? ' · Paused' : ((adm.status === 'discharge_requested' || adm.status === 'discharge_checklist') ? ' · Discharge Req' : '');
        $widgetText.text(baseText + extra);
        $widget.removeClass('d-none').addClass('d-inline-flex').off('click').on('click', function () {
            if (typeof window.openAdmissionOverviewModal === 'function') {
                window.openAdmissionOverviewModal(currentPatientData || patient, overviewOptions);
            }
        });
    } else if (canAdmit) {
        $btnAdmit.show().off('click').on('click', function () {
            if (window.UnifiedBedFlow) window.UnifiedBedFlow.openAdmit(currentPatientData || patient, onBedFlowDone);
        });
    }
}

let currentPendingRequests = null;
let currentPendingFilter = 'all';

function displayPendingRequests(requests) {
    currentPendingRequests = requests;
    const totalPending = requests.billing.length + requests.sample.length + requests.results.length;
    $('#pending-badge').text(totalPending);

    updatePendingSubtabBadges(requests);
    renderPendingSubtabContent(currentPendingFilter);
}

function updatePendingSubtabBadges(requests) {
    const totalPending = requests.billing.length + requests.sample.length + requests.results.length;
    $('#all-pending-badge').text(totalPending);
    $('#billing-subtab-badge').text(requests.billing.length);
    $('#sample-subtab-badge').text(requests.sample.length);
    $('#results-subtab-badge').text(requests.results.length);
}

function renderPendingSubtabContent(filter) {
    if (!currentPendingRequests) return;

    currentPendingFilter = filter;
    const requests = currentPendingRequests;
    const totalPending = requests.billing.length + requests.sample.length + requests.results.length;

    const $container = $('#pending-subtab-container');
    $container.empty();

    if (totalPending === 0) {
        $container.html('<div class="alert alert-info">No pending lab requests for this patient</div>');
        return;
    }

    // Billing Section (Status 1)
    if ((filter === 'all' || filter === 'billing') && requests.billing.length> 0) {
        const billingHtml = `
            <div class="request-section" data-section="billing">
                <div class="request-section-header">
                    <h5>
                        <i class="mdi mdi-cash-register"></i>
                        Awaiting Billing (${requests.billing.length})
                    </h5>
                </div>
                <div class="request-cards-container" id="billing-cards"></div>
                <div class="section-actions-footer">
                    <div class="select-all-container">
                        <input type="checkbox" id="select-all-billing" class="select-all-checkbox">
                        <label for="select-all-billing">Select All</label>
                    </div>
                    <div class="action-buttons">
                        <button class="btn-action btn-action-billing" id="btn-record-billing" disabled>
                            <i class="mdi mdi-check-circle"></i>
                            Record Billing
                        </button>
                        <button class="btn-action btn-action-dismiss" id="btn-dismiss-billing" disabled>
                            <i class="mdi mdi-close-circle"></i>
                            Dismiss
                        </button>
                    </div>
                </div>
            </div>
        `;
        $container.append(billingHtml);

        requests.billing.forEach(request => {
            $('#billing-cards').append(createRequestCard(request, 'billing'));
        });
    }

    // Sample Section (Status 2)
    if ((filter === 'all' || filter === 'sample') && requests.sample.length> 0) {
        const sampleHtml = `
            <div class="request-section" data-section="sample">
                <div class="request-section-header">
                    <h5>
                        <i class="mdi mdi-test-tube"></i>
                        Sample Collection (${requests.sample.length})
                    </h5>
                </div>
                <div class="request-cards-container" id="sample-cards"></div>
                <div class="section-actions-footer">
                    <div class="select-all-container">
                        <input type="checkbox" id="select-all-sample" class="select-all-checkbox">
                        <label for="select-all-sample">Select All</label>
                    </div>
                    <div class="action-buttons">
                        <button class="btn-action btn-action-sample" id="btn-collect-sample" disabled>
                            <i class="mdi mdi-check-circle"></i>
                            Collect Sample
                        </button>
                        <button class="btn-action btn-action-dismiss" id="btn-dismiss-sample" disabled>
                            <i class="mdi mdi-close-circle"></i>
                            Dismiss
                        </button>
                    </div>
                </div>
            </div>
        `;
        $container.append(sampleHtml);

        requests.sample.forEach(request => {
            $('#sample-cards').append(createRequestCard(request, 'sample'));
        });
    }

    // Results Section (Status 3)
    if ((filter === 'all' || filter === 'results') && requests.results.length> 0) {
        const resultsHtml = `
            <div class="request-section" data-section="results">
                <div class="request-section-header">
                    <h5>
                        <i class="mdi mdi-file-document-edit"></i>
                        Result Entry (${requests.results.length})
                    </h5>
                </div>
                <div class="request-cards-container" id="results-cards"></div>
                <div class="section-actions-footer">
                    <div class="select-all-container">
                        <span class="text-muted"><i class="mdi mdi-information"></i> Results must be entered individually</span>
                    </div>
                    <div class="action-buttons">
                        <button class="btn-action btn-action-dismiss" id="btn-dismiss-results" disabled>
                            <i class="mdi mdi-close-circle"></i>
                            Dismiss Selected
                        </button>
                    </div>
                </div>
            </div>
        `;
        $container.append(resultsHtml);

        requests.results.forEach(request => {
            $('#results-cards').append(createRequestCard(request, 'results'));
        });
    }

    // Initialize event handlers
    initializeRequestHandlers();
}

function createRequestCard(request, section) {
    let serviceName = request.service?.service_name || request.service_name || request.name || 'Unknown Service';
    if (request.treatment_plan_id && request.treatment_plan_name) {
        serviceName += ` <br><a href="#" class="tp-view-link badge mt-1" style="background-color: #e0f2f1; color: #00796b; border: 1px solid #00897b; text-decoration: none;" onclick="ClinicalOrdersKit.viewTreatmentPlan(${request.treatment_plan_id}); event.stopPropagation(); return false;"><i class="fa fa-clipboard-list"></i> ${escapeHtml(request.treatment_plan_name)}</a>`;
    }
    const doctorName = request.doctor ? (request.doctor.firstname + ' ' + request.doctor.surname) : 'N/A';
    const requestDate = formatDateTime(request.created_at);
    const note = request.note || '';

    const hasNote = note && note.trim() !== '';
    const noteHtml = hasNote ? `<div class="request-note"><i class="mdi mdi-note-text"></i> ${note}</div>` : '';

    // Check delivery status
    const deliveryCheck = request.delivery_check;
    const canDeliver = deliveryCheck ? deliveryCheck.can_deliver : true;

    // Delivery warning message
    let deliveryWarningHtml = '';
    if (!canDeliver && deliveryCheck) {
        deliveryWarningHtml = `
            <div class="alert alert-warning py-2 px-2 mb-2 mt-2" style="font-size: 0.85rem;">
                <i class="fa fa-exclamation-triangle"></i> <strong>${deliveryCheck.reason}</strong><br>
                <small>${deliveryCheck.hint}</small>
            </div>
        `;
    }

    // Results section has individual action button instead of checkbox
    const checkboxOrAction = section === 'results' ? `
        <button class="btn btn-sm btn-primary enter-result-btn" data-request-id="${request.id}" ${!canDeliver ? 'disabled title="' + (deliveryCheck?.reason || 'Cannot deliver service') + '"' : ''}>
            <i class="mdi mdi-file-document-edit"></i>
            Enter Result
        </button>
    ` : `
        <div class="request-card-checkbox">
            <input type="checkbox" class="request-checkbox" data-request-id="${request.id}" data-section="${section}">
        </div>
    `;

    return `
        <div class="request-card">
            ${checkboxOrAction}
            <div class="request-card-content">
                <div class="request-card-header">
                    <div>
                        <div class="request-service-name">${serviceName}</div>
                        <div class="request-card-meta">
                            <div class="request-meta-item">
                                <i class="mdi mdi-doctor"></i>
                                <span>${doctorName}</span>
                            </div>
                            <div class="request-meta-item">
                                <i class="mdi mdi-clock-outline"></i>
                                <span>${requestDate}</span>
                            </div>
                        </div>
                    </div>
                </div>
                ${noteHtml}
                ${deliveryWarningHtml}
            </div>
        </div>
    `;
}

function initializeRequestHandlers() {
    // Select all checkboxes
    $('.select-all-checkbox').on('change', function() {
        const section = $(this).attr('id').replace('select-all-', '');
        const isChecked = $(this).is(':checked');
        $(`.request-checkbox[data-section="${section}"]`).prop('checked', isChecked).trigger('change');
    });

    // Individual checkboxes
    $('.request-checkbox').on('change', function() {
        const section = $(this).data('section');
        const checkedCount = $(`.request-checkbox[data-section="${section}"]:checked`).length;

        // Enable/disable action buttons
        $(`#btn-record-${section}, #btn-collect-${section}, #btn-dismiss-${section}`).prop('disabled', checkedCount === 0);

        // Update select all checkbox state
        const totalCount = $(`.request-checkbox[data-section="${section}"]`).length;
        $(`#select-all-${section}`).prop('checked', checkedCount === totalCount);
    });

    // Record Billing button
    $('#btn-record-billing').on('click', function() {
        const selectedIds = $('.request-checkbox[data-section="billing"]:checked').map(function() {
            return $(this).data('request-id');
        }).get();

        if (selectedIds.length> 0) {
            recordBilling(selectedIds);
        }
    });

    // Collect Sample button
    $('#btn-collect-sample').on('click', function() {
        const selectedIds = $('.request-checkbox[data-section="sample"]:checked').map(function() {
            return $(this).data('request-id');
        }).get();

        if (selectedIds.length> 0) {
            collectSample(selectedIds);
        }
    });

    // Dismiss buttons
    $('.btn-action-dismiss').on('click', function() {
        const btnId = $(this).attr('id');
        const section = btnId.replace('btn-dismiss-', '');
        const selectedIds = $(`.request-checkbox[data-section="${section}"]:checked`).map(function() {
            return $(this).data('request-id');
        }).get();

        if (selectedIds.length> 0) {
            dismissRequests(selectedIds, section);
        }
    });

    // Enter Result buttons (individual)
    $('.enter-result-btn').on('click', function() {
        const requestId = $(this).data('request-id');
        enterResult(requestId);
    });
}

// loadClinicalContext, displayVitals, displayNotes, displayMedications, and classifiers
// are now handled by ClinicalContext module (clinical-context.js)

function truncateText(text, maxLength) {
    if (!text || text.length <= maxLength) return text;
    return text.substring(0, maxLength) + '...';
}

function escapeHtml(text) {
    const div = document.createElement('div');
    div.textContent = text;
    return div.innerHTML;
}

// displayMedications is now handled by ClinicalContext.displayMedications() from clinical-context.js

function formatDate(dateString) {
    const date = new Date(dateString);
    const options = { year: 'numeric', month: 'short', day: 'numeric' };
    return date.toLocaleDateString('en-US', options);
}

function formatDateTime(dateString) {
    const date = new Date(dateString);
    const dateOptions = { month: 'short', day: 'numeric' };
    const timeOptions = { hour: '2-digit', minute: '2-digit' };
    return date.toLocaleDateString('en-US', dateOptions) + ', ' + date.toLocaleTimeString('en-US', timeOptions);
}

function loadQueueCounts() {
    $.get(wbRoute('nursing-workbench.queue-counts', '/nursing-workbench/queue-counts'), function(counts) {
        $('#queue-admitted-count').text(counts.admitted || 0);
        $('#queue-vitals-count').text(counts.vitals || 0);
        $('#queue-bed-count').text(counts.bed_requests || 0);
        $('#queue-discharge-count').text(counts.discharge_requests || 0);
        $('#queue-medication-count').text(counts.medication_due || 0);
        $('#queue-emergency-count').text(counts.emergency || 0);
        $('#queue-deceased-count').text(counts.deceased || 0);
        updateSyncIndicator();
    });
}

function startQueueRefresh() {
    queueRefreshInterval = setInterval(function() {
        loadQueueCounts();

        // Also refresh current patient data if a patient is selected
        if (currentPatient) {
            refreshCurrentPatientData();
        }

        // Refresh queue DataTable if queue view is active
        if ($('#queue-view').hasClass('active') && queueDataTable) {
            queueDataTable.ajax.reload(null, false);
        }
    }, 30000); // 30 seconds
}

function refreshCurrentPatientData() {
    if (!currentPatient) return;

    // Silently reload clinical logs (BillingKit only refreshes on completed actions)
    loadInjectionHistory(currentPatient);
    loadInjectionPrescriptions(true);
    loadImmunizationHistory(currentPatient);
    loadNotesHistory(currentPatient);
}

let lastSyncTimestamp = null;
let syncTimeUpdateInterval = null;

function updateSyncIndicator() {
    lastSyncTimestamp = Date.now();
    updateSyncTimeDisplay();

    // Start interval to update relative time every 10 seconds
    if (syncTimeUpdateInterval) {
        clearInterval(syncTimeUpdateInterval);
    }
    syncTimeUpdateInterval = setInterval(updateSyncTimeDisplay, 10000);
}

function updateSyncTimeDisplay() {
    if (!lastSyncTimestamp) {
        $('#last-sync-time').text('Just now');
        return;
    }

    const secondsAgo = Math.floor((Date.now() - lastSyncTimestamp) / 1000);

    if (secondsAgo < 10) {
        $('#last-sync-time').text('Just now');
    } else if (secondsAgo < 60) {
        $('#last-sync-time').text(secondsAgo + 's ago');
    } else {
        const minutesAgo = Math.floor(secondsAgo / 60);
        $('#last-sync-time').text(minutesAgo + 'm ago');
    }
}

function refreshClinicalPanel(panel) {
    if (!currentPatient) return;

    const $btn = $(`.refresh-clinical-btn[data-panel="${panel}"]`);
    $btn.find('i').addClass('fa-spin');

    // Vitals, medications, and allergies refresh is handled by clinical-context.js
    // Only notes refresh is handled locally (if needed)
    if (panel === 'medications') {
        // Reload medication chart (nursing-specific)
        loadMedicationsList();
        $btn.find('i').removeClass('fa-spin');
    } else {
        // For vitals/allergies — the shared module handles these via delegated click events
        setTimeout(function() { $btn.find('i').removeClass('fa-spin'); }, 1000);
    }
}



function loadUserPreferences() {
    const clinicalVisible = localStorage.getItem('clinicalPanelVisible') === 'true';
    if (clinicalVisible) {
        $('#right-panel').addClass('active');
        $('#toggle-clinical-btn').html('📊 Clinical Context 🔽');
    }
}

// Removed lab-specific functions (recordBilling, collectSample, dismissRequests, enterResult)
// These were carried over from lab workbench and are not needed for nursing workbench

