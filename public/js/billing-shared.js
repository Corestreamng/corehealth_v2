/**
 * BillingKit — Shared Sheet-Mode Billing & Services Rendered Module
 * Used in: Nursing Workbench, Maternity Workbench, Patient Procedures
 *
 * Emits window.BILLING_KIT_CONFIG before loading this script.
 */
window.BillingKit = (function ($) {
    'use strict';

    let _cfg = {};
    let _patientId = null;
    let _billingHistoryTable = null;
    let _billingHistoryLoaded = false;

    // Sheet-mode state
    let _sheet = null;
    let _sheetDate = null;
    let _sheetFilter = 'all'; // all | service | product | signed | staged
    let _productTypeFilter = 'all'; // all | consumable | drug | utility
    let _staged = {}; // key -> { key, item_type, item_id, name, unit_price, payable_unit, claims_unit, qty, packaging_id, packaging_breakdown, pack_label, packagings, allow_decimal_qty, is_medication, dose, itemRef }
    let _mixOpenKeys = {};
    let _extraSearchItems = []; // non-sheet items temporarily staged from unified search
    let _sheetTimer = null;
    let _sheetSearchCache = [];
    let _signedEntryMap = {}; // bill_id -> { entry, item }

    // Daily bed billing monitor state (shared across Sheet Mode and Tabbed Mode)
    let _bedBilling = null;
    let _bedCountdownTimer = null;
    let _bedHistoryExpanded = false;
    let _bedPausePromptOpen = false;

    // Legacy / Lab / Imaging search timers
    let _svcTimer = null, _svcXhr = null;
    let _labTimer = null, _labXhr = null;
    let _imgTimer = null, _imgXhr = null;
    let _conTimer = null, _conXhr = null;

    function _isSheetMode() {
        return !_cfg.procedureId && ((_cfg.billingMode || 'sheet') === 'sheet') && _cfg.enableSheetMode !== false;
    }

    function _escHtml(s) {
        return String(s || '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }

    function _notify(type, msg) {
        if (typeof showNotification === 'function') { showNotification(type, msg); return; }
        if (typeof toastr !== 'undefined') { toastr[type === 'error' ? 'error' : (type === 'warning' ? 'warning' : (type === 'info' ? 'info' : 'success'))](msg); return; }
        alert(msg);
    }

    function _csrf() { return _cfg.csrf || $('meta[name="csrf-token"]').attr('content') || ''; }

    function _toNum(v, fallback) {
        const n = parseFloat(v);
        return Number.isFinite(n) ? n : (fallback || 0);
    }

    function _money(v) {
        const n = _toNum(v, 0);
        return '₦' + n.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }

    function _buildSignatureTooltip(en, item, qtyLabel) {
        const lines = [];
        const baseUnit = en.base_unit_name || (item && item.base_unit_name) || 'Piece';
        let qtyLine = '<strong>Qty:</strong> ' + _escHtml(qtyLabel);
        if ((en.display_label || en.packaging_name) && en.qty && String(en.qty) !== String(en.display_qty)) {
            qtyLine += ' (' + _escHtml(en.qty) + ' ' + _escHtml(baseUnit) + ')';
        }
        lines.push(qtyLine);
        lines.push('<strong>Signed By:</strong> ' + _escHtml(en.signed_by || 'System'));
        lines.push('<strong>Time:</strong> ' + _escHtml(en.signed_at_full || en.signed_at || '—'));
        let finLine = '<strong>Payable:</strong> ' + _money(en.payable || 0);
        if (_toNum(en.claims, 0) > 0) {
            finLine += ' &middot; <strong>HMO:</strong> ' + _money(en.claims);
        }
        lines.push(finLine);
        const statusParts = [en.is_paid ? 'Paid' : 'Unpaid'];
        if ((en.item_type || (item && item.item_type)) === 'product') {
            statusParts.push(en.delivered ? 'Delivered' : 'Pending Dispense');
        }
        if (en.validation_status) {
            statusParts.push('HMO ' + String(en.validation_status).replace(/_/g, ' '));
        }
        lines.push('<strong>Status:</strong> ' + _escHtml(statusParts.join(' · ')));
        if (en.is_medication && en.dose) {
            lines.push('<strong>Med Dose:</strong> ' + _escHtml(en.dose));
        }
        lines.push('<span style="opacity:0.75;font-size:0.7rem;">Click badge for full details</span>');
        return lines.join('<br>');
    }

    function _ensureSignatureModal() {
        if ($('#bk-signature-modal').length) return $('#bk-signature-modal');
        const modalHtml =
            '<div class="modal fade" id="bk-signature-modal" tabindex="-1" role="dialog" aria-labelledby="bk-sig-modal-title" aria-hidden="true">' +
                '<div class="modal-dialog modal-dialog-centered" role="document">' +
                    '<div class="modal-content border-0 shadow">' +
                        '<div class="modal-header py-2" id="bk-sig-modal-header">' +
                            '<h6 class="modal-title font-weight-bold mb-0" id="bk-sig-modal-title"><i class="mdi mdi-draw mr-1"></i> Billing Signature Details</h6>' +
                            '<button type="button" class="close btn-close" data-dismiss="modal" data-bs-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button>' +
                        '</div>' +
                        '<div class="modal-body" id="bk-sig-modal-body"></div>' +
                        '<div class="modal-footer py-2">' +
                            '<button type="button" class="btn btn-sm btn-outline-danger mr-auto d-none" id="bk-sig-modal-remove-btn"><i class="mdi mdi-undo-variant"></i> Undo / Remove</button>' +
                            '<button type="button" class="btn btn-sm btn-secondary" data-dismiss="modal" data-bs-dismiss="modal">Close</button>' +
                        '</div>' +
                    '</div>' +
                '</div>' +
            '</div>';
        $('body').append(modalHtml);
        const $modal = $('#bk-signature-modal');
        $modal.on('click', '[data-dismiss="modal"], [data-bs-dismiss="modal"]', function () {
            _closeSignatureModal();
        });
        $modal.on('click', '#bk-sig-modal-remove-btn', function () {
            const billId = $(this).data('bill-id');
            _closeSignatureModal();
            if (billId) _removeBillItem(billId);
        });
        return $modal;
    }

    function _closeSignatureModal() {
        const el = document.getElementById('bk-signature-modal');
        if (!el) return;
        try {
            if (window.bootstrap && window.bootstrap.Modal) {
                const inst = window.bootstrap.Modal.getInstance(el) || new window.bootstrap.Modal(el);
                inst.hide();
                return;
            }
        } catch (e) { /* fallback */ }
        if (typeof $(el).modal === 'function') $(el).modal('hide');
    }

    function _openSignatureDetailsModal(billId) {
        const rec = _signedEntryMap[billId];
        if (!rec || !rec.entry) return;
        const en = rec.entry;
        const item = rec.item || {};
        const $modal = _ensureSignatureModal();

        const itemName = en.item_name || item.name || 'Billed Item';
        const itemType = en.item_type || item.item_type || 'service';
        const typeLabel = en.is_medication ? 'Medication (Rx)' : (itemType === 'product' ? 'Consumable / Product' : 'Service');
        const qtyLabel = en.display_label ? en.display_label : (en.packaging_name ? (en.display_qty + ' ' + en.packaging_name) : ('x' + en.display_qty));
        const baseUnit = en.base_unit_name || item.base_unit_name || 'Piece';
        const isPendingAuth = String(en.validation_status || '').toLowerCase() === 'pending';

        const $header = $('#bk-sig-modal-header').removeClass('bg-success bg-warning bg-primary text-white text-dark');
        if (en.is_paid) $header.addClass('bg-success text-white');
        else if (isPendingAuth) $header.addClass('bg-warning text-dark');
        else $header.addClass('bg-primary text-white');

        let qtyDisplay = '<strong>' + _escHtml(qtyLabel) + '</strong>';
        if ((en.display_label || en.packaging_name) && en.qty && String(en.qty) !== String(en.display_qty)) {
            qtyDisplay += ' <span class="text-muted small">(= ' + _escHtml(en.qty) + ' ' + _escHtml(baseUnit) + ')</span>';
        }

        const payBadge = en.is_paid
            ? '<span class="badge badge-success">Paid</span>' + (en.payment_ref ? ' <small class="text-muted">Ref: ' + _escHtml(en.payment_ref) + '</small>' : '')
            : '<span class="badge badge-secondary">Unpaid</span>';

        const delivHtml = itemType === 'product'
            ? (en.delivered ? '<span class="badge badge-success">Delivered</span>' : '<span class="badge badge-warning text-dark">Pending Dispense</span>')
            : '<span class="text-muted">N/A (Service)</span>';

        let hmoHtml = '<span class="text-muted">Self-Pay / Cash</span>';
        if (_toNum(en.claims, 0) > 0 || en.hmo_name || en.coverage_mode) {
            const parts = [];
            if (en.hmo_name) parts.push('<strong>' + _escHtml(en.hmo_name) + '</strong>');
            if (en.coverage_mode) parts.push('<span class="badge badge-info text-uppercase">' + _escHtml(en.coverage_mode) + '</span>');
            if (en.validation_status) parts.push('<span class="badge badge-light border">' + _escHtml(en.validation_status) + '</span>');
            if (en.auth_code) parts.push('<code>Auth: ' + _escHtml(en.auth_code) + '</code>');
            hmoHtml = parts.join(' ');
        }

        const bodyHtml =
            '<div class="bk-sig-person-card mb-3">' +
                '<div class="bk-sig-avatar">' + _escHtml(en.signed_initials || 'SY') + '</div>' +
                '<div class="flex-grow-1">' +
                    '<div class="font-weight-bold text-dark">' + _escHtml(en.signed_by || 'System') + '</div>' +
                    '<div class="small text-muted"><i class="mdi mdi-clock-outline"></i> Signed ' + _escHtml(en.signed_at_full || en.signed_at || '—') + '</div>' +
                '</div>' +
                '<span class="badge badge-light border">' + _escHtml(typeLabel) + '</span>' +
            '</div>' +
            '<h6 class="font-weight-bold text-dark mb-2">' + _escHtml(itemName) + '</h6>' +
            '<table class="table table-sm table-borderless mb-0 bk-sig-detail-table">' +
                '<tr><th class="text-muted" width="38%">Quantity</th><td>' + qtyDisplay + '</td></tr>' +
                '<tr><th class="text-muted">Patient Payable</th><td><strong>' + _money(en.payable || 0) + '</strong></td></tr>' +
                '<tr><th class="text-muted">HMO Claim</th><td><strong>' + _money(en.claims || 0) + '</strong></td></tr>' +
                '<tr><th class="text-muted">Coverage / Auth</th><td>' + hmoHtml + '</td></tr>' +
                '<tr><th class="text-muted">Payment</th><td>' + payBadge + '</td></tr>' +
                '<tr><th class="text-muted">Fulfillment</th><td>' + delivHtml + '</td></tr>' +
                (en.is_medication && en.dose ? '<tr><th class="text-muted">Medication Dose</th><td><code>' + _escHtml(en.dose) + '</code></td></tr>' : '') +
            '</table>';

        $('#bk-sig-modal-body').html(bodyHtml);

        const $removeBtn = $('#bk-sig-modal-remove-btn');
        if (en.can_remove) {
            $removeBtn.data('bill-id', en.bill_id).removeClass('d-none');
        } else {
            $removeBtn.data('bill-id', null).addClass('d-none');
        }

        const el = $modal[0];
        try {
            if (window.bootstrap && window.bootstrap.Modal) {
                const inst = window.bootstrap.Modal.getOrCreateInstance ? window.bootstrap.Modal.getOrCreateInstance(el) : new window.bootstrap.Modal(el);
                inst.show();
                return;
            }
        } catch (e) { /* fallback */ }
        if (typeof $modal.modal === 'function') $modal.modal('show');
    }

    function _extractPrice(raw) {
        if (raw && typeof raw === 'object') {
            return _toNum(raw.sale_price ?? raw.initial_sale_price ?? raw.unit_price, 0);
        }
        return _toNum(raw, 0);
    }

    function _sheetUrl(patientId) {
        const base = _cfg.billingSheetBase || _cfg.serviceRequestsBase || '/nursing-workbench/patient';
        return base + '/' + patientId + '/billing-sheet';
    }

    function _signSheetUrl() {
        return _cfg.signSheetRoute || '/nursing-workbench/billing/sign-sheet';
    }

    function _sheetItemsUrl() {
        return _cfg.sheetItemsRoute || '/nursing-workbench/billing/sheet-items';
    }

    function _bedStatusUrl(patientId) {
        const base = _cfg.billingSheetBase || _cfg.serviceRequestsBase || '/nursing-workbench/patient';
        return base + '/' + patientId + '/bed-billing-status';
    }

    function _bedAdmissionBase() {
        return _cfg.admissionBedBillingBase || '/nursing-workbench/admission';
    }

    function _selectedStoreId() {
        const $sel = $('#bk-sheet-store');
        if ($sel.length) return $sel.val() || '';
        const $legacy = $('#consumable-store');
        if ($legacy.length) return $legacy.val() || '';
        return _cfg.resolvedStoreId || '';
    }

    function _buildStoreOptions() {
        let storeOpts = _cfg.resolvedStoreId
            ? '<option value="' + _cfg.resolvedStoreId + '" selected>' + _escHtml(_cfg.resolvedStoreName || ('Store #' + _cfg.resolvedStoreId)) + '</option>'
            : '<option value="">-- Select Store (for consumables) --</option>';

        if (_cfg.accessibleStores && Array.isArray(_cfg.accessibleStores) && _cfg.accessibleStores.length) {
            let opts = '<option value="">-- Select Store --</option>';
            _cfg.accessibleStores.forEach(function (s) {
                const sel = String(s.id) === String(_cfg.resolvedStoreId) ? 'selected' : '';
                opts += '<option value="' + s.id + '" ' + sel + '>' + _escHtml(s.store_name || s.name) + '</option>';
            });
            storeOpts = opts;
        }
        return storeOpts;
    }

    /* ═══════════════════════════════════════════════════════════
       HTML BUILDER
       ═══════════════════════════════════════════════════════════ */

    function _buildHtml() {
        const storeOpts = _buildStoreOptions();
        const sheetMode = _isSheetMode();

        const bundleHtml = (id) => _cfg.canBundle ? `
            <div class="form-group mb-3">
                <div class="custom-control custom-checkbox">
                    <input type="checkbox" class="custom-control-input" id="${id}" checked>
                    <label class="custom-control-label" for="${id}">
                        <i class="mdi mdi-package-variant"></i> Included in Procedure Bundle
                    </label>
                </div>
            </div>` : '';

        const medicationSection = _cfg.showMedicationOption !== false ? `
            <div class="form-group mb-3">
                <div class="custom-control custom-checkbox">
                    <input type="checkbox" class="custom-control-input" id="consumable-is-medication">
                    <label class="custom-control-label" for="consumable-is-medication">
                        <i class="mdi mdi-pill"></i> Treat as Medication (use HMO Drug Tariff &amp; record Rx dose)
                    </label>
                </div>
                <div id="consumable-med-context-hint" class="small text-muted mt-1 p-2 rounded bg-light border">
                    <span id="consumable-pricing-mode-badge" class="badge badge-info mr-1">Consumable · Store Price</span>
                    <span id="consumable-med-context-text">Leave unchecked to bill from the selected store at its <strong>Store Selling Price</strong> (still following the patient's HMO coverage &amp; validation rules). Check only when dispensing as a medication prescription.</span>
                </div>
            </div>
            <div id="consumable-dose-section" style="display:none;">
                <div class="form-row">
                    <div class="form-group col-md-12">
                        <label for="consumable-dose"><i class="mdi mdi-pencil-outline"></i> Dose / Frequency</label>
                        <input type="text" class="form-control" id="consumable-dose" placeholder="e.g. 500mg BD x 5 days">
                        <small class="form-text text-muted">This item will also appear in the patient's prescription history and MAR.</small>
                    </div>
                </div>
            </div>` : '';

        const accumHeaderHtml = sheetMode ? `
        <div class="bk-accum-strip" id="bk-accumulation-strip">
            <div class="bk-accum-top">
                <div class="bk-accum-context">
                    <span class="bk-admission-pill" id="bk-admission-badge">
                        <i class="mdi mdi-clipboard-text-outline"></i> Loading patient billing sheet...
                    </span>
                    <div class="bk-date-pills" id="bk-date-chips"></div>
                </div>
                <div class="bk-accum-controls">
                    <label class="small text-muted mb-0 font-weight-bold"><i class="mdi mdi-calendar"></i> Date:</label>
                    <input type="date" class="form-control form-control-sm" id="bk-sheet-date" style="width:142px;">
                    <label class="small text-muted mb-0 font-weight-bold"><i class="mdi mdi-store"></i> Store:</label>
                    <select class="form-control form-control-sm" id="bk-sheet-store" style="min-width:170px;">
                        ${storeOpts}
                    </select>
                </div>
            </div>
            <div class="bk-metrics-grid">
                <div class="bk-metric-card">
                    <div class="bk-metric-label">Selected Day</div>
                    <div class="bk-metric-value" id="bk-sum-day">₦0.00</div>
                    <div class="bk-metric-sub" id="bk-sum-day-sub">0 items signed</div>
                </div>
                <div class="bk-metric-card">
                    <div class="bk-metric-label">Total Accumulated Bill</div>
                    <div class="bk-metric-value" id="bk-sum-gross">₦0.00</div>
                    <div class="bk-metric-sub" id="bk-sum-breakdown">Svc ₦0 · Cons ₦0 · Bed ₦0 · Orders ₦0</div>
                </div>
                <div class="bk-metric-card">
                    <div class="bk-metric-label">HMO Covers / Paid</div>
                    <div class="bk-metric-value" id="bk-sum-hmo">₦0.00</div>
                    <div class="bk-metric-sub" id="bk-sum-paid">Paid: ₦0.00</div>
                </div>
                <div class="bk-metric-card is-highlight">
                    <div class="bk-metric-label">Balance Due</div>
                    <div class="bk-metric-value" id="bk-sum-balance">₦0.00</div>
                    <div class="bk-metric-sub" id="bk-sum-projected">Updates live as you stage</div>
                </div>
            </div>
        </div>` : '';

        const navTabsHtml = sheetMode ? `
        <ul class="nav nav-tabs mb-3" id="billing-sub-tabs" role="tablist">
            <li class="nav-item"><a class="nav-link active" id="billing-sheet-tab" data-toggle="tab" href="#billing-sheet" role="tab"><i class="mdi mdi-clipboard-check-outline"></i> Services Rendered Sheet <span class="badge badge-primary ml-1" id="bk-tab-signed-count">0</span></a></li>
            <li class="nav-item"><a class="nav-link" id="billing-labs-tab" data-toggle="tab" href="#billing-labs" role="tab"><i class="mdi mdi-flask"></i> Direct Lab</a></li>
            <li class="nav-item"><a class="nav-link" id="billing-imaging-tab" data-toggle="tab" href="#billing-imaging" role="tab"><i class="mdi mdi-radioactive"></i> Direct Imaging</a></li>
            <li class="nav-item"><a class="nav-link" id="billing-history-tab" data-toggle="tab" href="#billing-history" role="tab"><i class="mdi mdi-clipboard-list"></i> Billing History</a></li>
        </ul>` : `
        <ul class="nav nav-tabs mb-3" id="billing-sub-tabs" role="tablist">
            <li class="nav-item"><a class="nav-link active" id="billing-services-tab" data-toggle="tab" href="#billing-services" role="tab"><i class="mdi mdi-medical-bag"></i> Services</a></li>
            <li class="nav-item"><a class="nav-link" id="billing-labs-tab" data-toggle="tab" href="#billing-labs" role="tab"><i class="mdi mdi-flask"></i> Labs</a></li>
            <li class="nav-item"><a class="nav-link" id="billing-imaging-tab" data-toggle="tab" href="#billing-imaging" role="tab"><i class="mdi mdi-radioactive"></i> Imaging</a></li>
            <li class="nav-item"><a class="nav-link" id="billing-consumables-tab" data-toggle="tab" href="#billing-consumables" role="tab"><i class="mdi mdi-package-variant"></i> Consumables</a></li>
            <li class="nav-item"><a class="nav-link" id="billing-history-tab" data-toggle="tab" href="#billing-history" role="tab"><i class="mdi mdi-clipboard-list"></i> Billing History</a></li>
        </ul>`;

        const sheetPaneHtml = sheetMode ? `
        <div class="tab-pane fade show active" id="billing-sheet" role="tabpanel">
            <div class="bk-sheet-toolbar">
                <div class="bk-sheet-search-wrap">
                    <div class="input-group input-group-sm">
                        <div class="input-group-prepend">
                            <span class="input-group-text bg-white"><i class="mdi mdi-magnify text-primary"></i></span>
                        </div>
                        <input type="text" class="form-control" id="bk-sheet-search" placeholder="Search any service or consumable to stage or ★ pin to sheet..." autocomplete="off">
                    </div>
                    <ul class="list-group bk-sheet-search-results" id="bk-sheet-search-results" style="display:none;"></ul>
                </div>
                <div class="bk-filter-pills" id="bk-sheet-filters">
                    <button type="button" class="bk-filter-pill active" data-filter="all">All</button>
                    <button type="button" class="bk-filter-pill" data-filter="service">Services</button>
                    <button type="button" class="bk-filter-pill" data-filter="product">Products / Consumables</button>
                    <button type="button" class="bk-filter-pill" data-filter="signed">Signed</button>
                    <button type="button" class="bk-filter-pill" data-filter="staged">Staged (<span id="bk-staged-pill-cnt">0</span>)</button>
                </div>
                <div>
                    <select class="form-control form-control-sm" id="bk-product-type-filter" style="width:auto;min-width:130px;height:30px;font-size:0.78rem;" title="Filter products by type">
                        <option value="all">All Product Types</option>
                        <option value="consumable">Consumable</option>
                        <option value="drug">Drug</option>
                        <option value="utility">Utility</option>
                    </select>
                </div>
                <div>
                    <button type="button" class="btn btn-sm btn-outline-secondary" id="bk-refresh-sheet" title="Refresh sheet"><i class="mdi mdi-refresh"></i></button>
                </div>
            </div>

            <div class="bk-sheet-card">
                <div class="bk-sheet-scroll">
                    <table class="table table-sm table-hover bk-sheet-table" id="bk-sheet-table">
                        <thead id="bk-sheet-thead"></thead>
                        <tbody id="bk-sheet-tbody">
                            <tr><td colspan="6" class="text-center text-muted py-4">Select a patient to load their Services Rendered Sheet</td></tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="bk-sign-bar" id="bk-sign-bar" style="display:none;">
                <div>
                    <strong id="bk-sign-bar-title">0 item(s) staged</strong>
                    <span class="ml-2 small" id="bk-sign-bar-sub" style="opacity:0.9;"></span>
                </div>
                <div class="d-flex align-items-center gap-2">
                    <button type="button" class="btn btn-sm btn-outline-light mr-2" id="bk-clear-staged"><i class="mdi mdi-close"></i> Clear</button>
                    <button type="button" class="btn btn-sm btn-success font-weight-bold px-3" id="bk-sign-sheet-btn">
                        <i class="mdi mdi-check-decagram"></i> Sign &amp; Bill Selected
                    </button>
                </div>
            </div>
        </div>` : '';

        const legacyServiceAndConsumableHtml = !sheetMode ? `
        <!-- SERVICES -->
        <div class="tab-pane fade show active" id="billing-services" role="tabpanel">
            <div class="card-modern">
                <div class="card-header bg-warning py-2"><h6 class="mb-0"><i class="mdi mdi-medical-bag"></i> Add Service</h6></div>
                <div class="card-body">
                    <form id="service-billing-form">
                        <div class="form-row">
                            <div class="form-group col-md-6" style="position:relative;">
                                <label for="service-search"><i class="mdi mdi-magnify"></i> Search Service *</label>
                                <input type="text" class="form-control" id="service-search" placeholder="Type to search..." autocomplete="off">
                                <input type="hidden" id="service-id">
                                <input type="hidden" id="service-unit-price" value="0">
                                <ul class="list-group" id="service-search-results" style="display:none;position:absolute;z-index:1050;max-height:280px;overflow-y:auto;width:100%;left:0;"></ul>
                            </div>
                            <div class="form-group col-md-2">
                                <label for="service-qty"><i class="mdi mdi-numeric"></i> Qty *</label>
                                <input type="number" class="form-control" id="service-qty" min="1" value="1" required>
                            </div>
                            <div class="form-group col-md-4">
                                <label for="service-price"><i class="mdi mdi-currency-ngn"></i> Total</label>
                                <input type="text" class="form-control" id="service-price" readonly placeholder="Auto-calculated">
                            </div>
                        </div>
                        <div class="form-group">
                            <label for="service-notes"><i class="mdi mdi-note-text"></i> Notes</label>
                            <textarea class="form-control" id="service-notes" rows="2" placeholder="Any additional notes..."></textarea>
                        </div>
                        ${bundleHtml('service-is-bundled')}
                        <div class="form-actions text-right">
                            <button type="submit" class="btn btn-warning"><i class="mdi mdi-plus"></i> Add Service</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>` : '';

        const legacyConsumableHtml = !sheetMode ? `
        <!-- CONSUMABLES -->
        <div class="tab-pane fade" id="billing-consumables" role="tabpanel">
            <div class="card-modern">
                <div class="card-header bg-info text-white py-2"><h6 class="mb-0"><i class="mdi mdi-package-variant"></i> Add Consumable</h6></div>
                <div class="card-body">
                    <div class="store-selection-panel mb-4 p-3 rounded" style="background:linear-gradient(135deg,#e1f5fe 0%,#b3e5fc 100%);border:2px solid #4fc3f7;">
                        <div class="row align-items-center">
                            <div class="col-md-6">
                                <label class="form-label fw-bold mb-2" style="font-size:1rem;"><i class="mdi mdi-store text-info"></i> Step 1: Select Dispensing Store</label>
                                <select id="consumable-store" class="form-control form-control-lg" style="border:2px solid #0288d1;font-weight:500;" required>
                                    ${storeOpts}
                                </select>
                            </div>
                            <div class="col-md-6">
                                <div id="consumable-store-info" class="p-3 bg-white rounded shadow-sm" style="display:none;">
                                    <h6 class="text-info mb-2"><i class="mdi mdi-package-variant"></i> Store Stock</h6>
                                    <div id="consumable-store-stock-summary" class="small"></div>
                                </div>
                                <div id="consumable-store-placeholder" class="p-3 text-muted text-center">
                                    <i class="mdi mdi-arrow-left-bold mdi-24px"></i>
                                    <p class="mb-0 small">Select store first, then search product</p>
                                </div>
                            </div>
                        </div>
                    </div>
                    <form id="consumable-billing-form">
                        <div class="form-row">
                            <div class="form-group col-md-2">
                                <label for="consumable-product-type"><i class="mdi mdi-filter-outline"></i> Type</label>
                                <select class="form-control" id="consumable-product-type">
                                    <option value="">All Types</option>
                                    <option value="consumable">Consumable</option>
                                    <option value="drug">Drug</option>
                                    <option value="utility">Utility</option>
                                </select>
                            </div>
                            <div class="form-group col-md-4" style="position:relative;">
                                <label for="consumable-search"><i class="mdi mdi-magnify"></i> Step 2: Search Product *</label>
                                <input type="text" class="form-control" id="consumable-search" placeholder="Type to search consumables or drugs..." autocomplete="off">
                                <input type="hidden" id="consumable-id">
                                <ul class="list-group" id="consumable-search-results" style="display:none;position:absolute;z-index:1050;max-height:280px;overflow-y:auto;width:100%;left:0;"></ul>
                            </div>
                            <div class="form-group col-md-2">
                                <label for="consumable-quantity"><i class="mdi mdi-numeric"></i> Qty *</label>
                                <input type="number" class="form-control" id="consumable-quantity" min="1" value="1" required>
                            </div>
                            <div class="form-group col-md-2">
                                <label for="consumable-packaging"><i class="mdi mdi-package-variant"></i> Unit</label>
                                <select class="form-control" id="consumable-packaging">
                                    <option value="" data-base="1">Base Unit</option>
                                </select>
                                <small class="text-muted" id="consumable-base-equiv" style="display:none;">= <strong id="consumable-base-qty">0</strong> <span id="consumable-base-unit-name">units</span> <span class="text-muted">(base unit equivalent)</span></small>
                            </div>
                            <div class="form-group col-md-2">
                                <label for="consumable-price"><i class="mdi mdi-currency-ngn"></i> Total</label>
                                <input type="text" class="form-control" id="consumable-price" readonly placeholder="Auto">
                            </div>
                        </div>
                        <div id="consumable-pack-stepper-wrap" class="mb-2 p-2 border rounded bg-light" style="display:none;">
                            <div class="small fw-bold text-muted mb-1"><i class="mdi mdi-package-variant"></i> Mix Packaging Levels (Pharmacy-Style)</div>
                            <div id="consumable-pack-stepper"></div>
                        </div>
                        <div class="form-row">
                            <div class="form-group col-md-5">
                                <label for="consumable-batch-select">
                                    <i class="mdi mdi-package-variant"></i> Batch <span class="badge badge-info badge-sm" title="FIFO">FIFO</span>
                                </label>
                                <select class="form-control" id="consumable-batch-select">
                                    <option value="">-- Select product first --</option>
                                </select>
                                <input type="hidden" id="consumable-batch-id">
                            </div>
                        </div>
                        <div id="consumable-selected-stock" class="alert alert-light mb-3" style="display:none;">
                            <div class="d-flex justify-content-between align-items-center">
                                <div>
                                    <strong id="consumable-selected-name">-</strong>
                                    <br><small class="text-muted" id="consumable-selected-code">-</small>
                                </div>
                                <div id="consumable-stock-info" class="text-right"></div>
                            </div>
                            <div id="consumable-batch-info" class="mt-2 pt-2 border-top small" style="display:none;">
                                <i class="mdi mdi-information-outline text-info"></i>
                                <span id="consumable-batch-detail">FIFO batch will be auto-selected</span>
                            </div>
                        </div>
                        ${medicationSection}
                        ${bundleHtml('consumable-is-bundled')}
                        <div class="form-actions text-right">
                            <button type="submit" class="btn btn-info btn-lg"><i class="mdi mdi-plus"></i> Add Consumable</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>` : '';

        return `<div class="billing-container p-3">
    ${accumHeaderHtml}
    ${!_cfg.procedureId ? '<div id="bk-bed-billing-slot"></div>' : ''}
    ${navTabsHtml}
    <div class="tab-content" id="billing-sub-content">
        ${sheetPaneHtml}
        ${legacyServiceAndConsumableHtml}

        <!-- LABS -->
        <div class="tab-pane fade" id="billing-labs" role="tabpanel">
            <div class="card-modern">
                <div class="card-header bg-success text-white py-2"><h6 class="mb-0"><i class="mdi mdi-flask"></i> Direct Lab Billing</h6></div>
                <div class="card-body">
                    <div class="alert alert-light py-2 px-3 mb-3 small" style="border-left:4px solid #28a745;">
                        <i class="mdi mdi-information-outline text-success"></i> Creates a lab request <strong>and bills it directly</strong>.
                    </div>
                    <form id="lab-billing-form">
                        <div class="form-row">
                            <div class="form-group col-md-8" style="position:relative;">
                                <label for="lab-billing-search"><i class="mdi mdi-magnify"></i> Search Lab Service *</label>
                                <input type="text" class="form-control" id="lab-billing-search" placeholder="Type to search lab services..." autocomplete="off">
                                <input type="hidden" id="lab-billing-id">
                                <ul class="list-group" id="lab-billing-search-results" style="display:none;position:absolute;z-index:1050;max-height:280px;overflow-y:auto;width:100%;left:0;"></ul>
                            </div>
                            <div class="form-group col-md-4">
                                <label for="lab-billing-price"><i class="mdi mdi-currency-ngn"></i> Price</label>
                                <input type="text" class="form-control" id="lab-billing-price" readonly placeholder="Auto-calculated">
                            </div>
                        </div>
                        <div class="form-group">
                            <label for="lab-billing-notes"><i class="mdi mdi-note-text"></i> Clinical Notes</label>
                            <textarea class="form-control" id="lab-billing-notes" rows="2" placeholder="Any clinical notes..."></textarea>
                        </div>
                        ${bundleHtml('lab-is-bundled')}
                        <div class="form-actions text-right">
                            <button type="submit" class="btn btn-success"><i class="mdi mdi-flask-plus"></i> Add Lab Bill</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <!-- IMAGING -->
        <div class="tab-pane fade" id="billing-imaging" role="tabpanel">
            <div class="card-modern">
                <div class="card-header py-2" style="background:#6f42c1;color:white;"><h6 class="mb-0"><i class="mdi mdi-radioactive"></i> Direct Imaging Billing</h6></div>
                <div class="card-body">
                    <div class="alert alert-light py-2 px-3 mb-3 small" style="border-left:4px solid #6f42c1;">
                        <i class="mdi mdi-information-outline" style="color:#6f42c1;"></i> Creates an imaging request <strong>and bills it directly</strong>.
                    </div>
                    <form id="imaging-billing-form">
                        <div class="form-row">
                            <div class="form-group col-md-8" style="position:relative;">
                                <label for="imaging-billing-search"><i class="mdi mdi-magnify"></i> Search Imaging Service *</label>
                                <input type="text" class="form-control" id="imaging-billing-search" placeholder="Type to search imaging services..." autocomplete="off">
                                <input type="hidden" id="imaging-billing-id">
                                <ul class="list-group" id="imaging-billing-search-results" style="display:none;position:absolute;z-index:1050;max-height:280px;overflow-y:auto;width:100%;left:0;"></ul>
                            </div>
                            <div class="form-group col-md-4">
                                <label for="imaging-billing-price"><i class="mdi mdi-currency-ngn"></i> Price</label>
                                <input type="text" class="form-control" id="imaging-billing-price" readonly placeholder="Auto-calculated">
                            </div>
                        </div>
                        <div class="form-group">
                            <label for="imaging-billing-notes"><i class="mdi mdi-note-text"></i> Clinical Notes</label>
                            <textarea class="form-control" id="imaging-billing-notes" rows="2" placeholder="Any clinical notes..."></textarea>
                        </div>
                        ${bundleHtml('imaging-is-bundled')}
                        <div class="form-actions text-right">
                            <button type="submit" class="btn" style="background:#6f42c1;color:white;"><i class="mdi mdi-radioactive"></i> Add Imaging Bill</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        ${legacyConsumableHtml}

        <!-- BILLING HISTORY -->
        <div class="tab-pane fade" id="billing-history" role="tabpanel">
            <div class="row mb-3">
                <div class="col-md-3"><div class="bh-stat-card bh-stat-purple"><div class="bh-stat-icon"><i class="mdi mdi-clipboard-list mdi-24px"></i></div><div><div class="bh-stat-value" id="bh-total-requests">0</div><div class="bh-stat-label">Total Requests</div></div></div></div>
                <div class="col-md-3"><div class="bh-stat-card bh-stat-green"><div class="bh-stat-icon"><i class="mdi mdi-shield-check mdi-24px"></i></div><div><div class="bh-stat-value" id="bh-hmo-covered">₦0.00</div><div class="bh-stat-label">HMO Covered</div></div></div></div>
                <div class="col-md-3"><div class="bh-stat-card bh-stat-pink"><div class="bh-stat-icon"><i class="mdi mdi-cash mdi-24px"></i></div><div><div class="bh-stat-value" id="bh-patient-payable">₦0.00</div><div class="bh-stat-label">Patient Payable</div></div></div></div>
                <div class="col-md-3"><div class="bh-stat-card bh-stat-blue"><div class="bh-stat-icon"><i class="mdi mdi-check-circle mdi-24px"></i></div><div><div class="bh-stat-value" id="bh-completed-count">0</div><div class="bh-stat-label">Completed</div></div></div></div>
            </div>
            <div class="card-modern mb-3">
                <div class="card-body py-2">
                    <form id="bh-filter-form" class="form-inline flex-wrap">
                        <div class="form-group mr-2 mb-2"><label class="mr-1 small font-weight-bold">From</label><input type="date" class="form-control form-control-sm" id="bh-date-from"></div>
                        <div class="form-group mr-2 mb-2"><label class="mr-1 small font-weight-bold">To</label><input type="date" class="form-control form-control-sm" id="bh-date-to"></div>
                        <div class="form-group mr-2 mb-2">
                            <select class="form-control form-control-sm" id="bh-type-filter">
                                <option value="">All Types</option>
                                <option value="lab">Lab Test</option>
                                <option value="imaging">Imaging</option>
                                <option value="product">Product/Drug</option>
                                <option value="service">Service</option>
                            </select>
                        </div>
                        <div class="form-group mr-2 mb-2">
                            <select class="form-control form-control-sm" id="bh-billing-filter">
                                <option value="">All Billing</option>
                                <option value="pending">Pending</option>
                                <option value="billed">Billed</option>
                                <option value="paid">Paid</option>
                            </select>
                        </div>
                        <div class="form-group mr-2 mb-2">
                            <select class="form-control form-control-sm" id="bh-delivery-filter">
                                <option value="">All Delivery</option>
                                <option value="pending">Pending</option>
                                <option value="in_progress">In Progress</option>
                                <option value="completed">Completed</option>
                            </select>
                        </div>
                        <div class="form-group mb-2">
                            <button type="button" class="btn btn-sm btn-outline-secondary mr-1" id="bh-clear-filters" title="Clear Filters"><i class="mdi mdi-refresh"></i></button>
                            <button type="submit" class="btn btn-sm btn-primary"><i class="mdi mdi-filter"></i> Apply</button>
                        </div>
                    </form>
                </div>
            </div>
            <div class="card-modern">
                <div class="card-body">
                    <div class="table-responsive">
                        <table class="table table-sm table-hover" id="billing-history-table" style="width:100%">
                            <thead><tr>
                                <th>Date</th><th>Request #</th><th>Type</th><th>Service/Item</th>
                                <th>Requester</th>
                                <th>Price</th><th>HMO Covers</th><th>Payable</th>
                                <th>Billing</th><th>Delivery</th><th>Actions</th>
                            </tr></thead>
                            <tbody></tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

    </div><!-- /tab-content -->
</div><!-- /billing-container -->`;
    }

    /* ═══════════════════════════════════════════════════════════
       SHEET MODE LOGIC & REAL-TIME ACCUMULATION
       ═══════════════════════════════════════════════════════════ */

    function _allSheetItems() {
        const base = (_sheet && Array.isArray(_sheet.items)) ? _sheet.items.slice() : [];
        const seen = {};
        base.forEach((it) => { seen[it.key] = true; });
        _extraSearchItems.forEach((it) => {
            if (!seen[it.key]) {
                seen[it.key] = true;
                base.unshift(it);
            }
        });
        return base;
    }

    function _packMultiplier(item, packagingId) {
        if (!item || item.item_type !== 'product' || !packagingId || !Array.isArray(item.packagings)) return 1;
        const found = item.packagings.find((p) => String(p.id) === String(packagingId));
        return found ? _toNum(found.base_unit_qty, 1) : 1;
    }

    function _stageBaseUnits(item, stage) {
        if (!stage) return 0;
        if (Array.isArray(stage.packaging_breakdown) && stage.packaging_breakdown.length) {
            let sum = 0;
            stage.packaging_breakdown.forEach((r) => {
                sum += _toNum(r.count, 0) * _toNum(r.base_unit_qty, 1);
            });
            return sum;
        }
        return _toNum(stage.qty, 0) * _packMultiplier(item, stage.packaging_id);
    }

    function _stagedTotals() {
        let count = 0;
        let qtySum = 0;
        let payableDelta = 0;
        let hmoDelta = 0;
        const list = [];
        Object.keys(_staged).forEach((key) => {
            const s = _staged[key];
            if (!s || (_toNum(s.qty, 0) <= 0 && !(Array.isArray(s.packaging_breakdown) && s.packaging_breakdown.length))) return;
            const baseUnits = _stageBaseUnits(s.itemRef, s);
            if (baseUnits <= 0) return;
            count++;
            qtySum += _toNum(s.qty, 0);
            payableDelta += _toNum(s.payable_unit, 0) * baseUnits;
            hmoDelta += _toNum(s.claims_unit, 0) * baseUnits;
            list.push(s);
        });
        return { count, qtySum, payableDelta, hmoDelta, items: list };
    }

    function _loadSheet(patientId, dateOverride) {
        if (!patientId || !_isSheetMode()) return;
        const targetDate = dateOverride || _sheetDate || '';
        const storeId = _selectedStoreId();

        $('#bk-sheet-tbody').html('<tr><td colspan="6" class="text-center text-muted py-4"><i class="mdi mdi-loading mdi-spin"></i> Loading sheet &amp; real-time bills...</td></tr>');

        $.ajax({
            url: _sheetUrl(patientId),
            method: 'GET',
            data: {
                store_id: storeId,
                date: targetDate,
                scope: _cfg.sheetScope || 'all',
            },
            success: function (res) {
                if (!res || !res.success) return;
                _sheet = res;
                _sheetDate = res.selected_date;
                _renderSheetView();
            },
            error: function (xhr) {
                $('#bk-sheet-tbody').html('<tr><td colspan="6" class="text-center text-danger py-4">Failed to load sheet: ' + _escHtml(xhr.responseJSON?.message || xhr.statusText) + '</td></tr>');
            }
        });
    }

    function _renderSheetView() {
        if (!_sheet) return;
        _bedBilling = _sheet.bed_billing || null;
        _syncProductTypeOptions();
        _renderAdmissionHeader();
        _renderAccumulation();
        _renderBedBillingCard();
        _renderSheetRows();
        _renderSignBar();
    }

    function _syncProductTypeOptions() {
        const $sel = $('#bk-product-type-filter');
        if (!$sel.length || !_sheet) return;
        const dynamicTypes = Array.isArray(_sheet.product_types) ? _sheet.product_types : [];
        const base = ['consumable', 'drug', 'utility'];
        const merged = [];
        base.concat(dynamicTypes).forEach((t) => {
            const val = String(t || '').trim().toLowerCase();
            if (val && merged.indexOf(val) === -1) merged.push(val);
        });
        let optHtml = '<option value="all">All Product Types</option>';
        merged.forEach((t) => {
            const label = t.charAt(0).toUpperCase() + t.slice(1);
            optHtml += '<option value="' + _escHtml(t) + '"' + (_productTypeFilter === t ? ' selected' : '') + '>' + _escHtml(label) + '</option>';
        });
        $sel.html(optHtml);
        if (_productTypeFilter !== 'all' && merged.indexOf(_productTypeFilter) === -1) {
            _productTypeFilter = 'all';
            $sel.val('all');
        }
    }

    function _productTypeBadgeHtml(it, extraCls) {
        const clsSpace = extraCls ? (' ' + extraCls) : '';
        if (it.item_type === 'service') {
            return '<span class="badge badge-primary' + clsSpace + '" style="font-size:0.65rem;">Service</span>';
        }
        const pt = String(it.product_type || 'consumable').toLowerCase();
        if (pt === 'drug') {
            return '<span class="badge badge-warning' + clsSpace + '" style="font-size:0.65rem;">Drug</span>';
        }
        if (pt === 'utility') {
            return '<span class="badge badge-secondary' + clsSpace + '" style="font-size:0.65rem;">Utility</span>';
        }
        return '<span class="badge badge-info' + clsSpace + '" style="font-size:0.65rem;">Consumable</span>';
    }

    function _formatCountdown(totalSec) {
        const s = Math.max(0, parseInt(totalSec, 10) || 0);
        const h = Math.floor(s / 3600);
        const m = Math.floor((s % 3600) / 60);
        if (h > 0) return h + 'h ' + String(m).padStart(2, '0') + 'm';
        return m + 'm';
    }

    function _syncBedCountdownTicker() {
        if (_bedCountdownTimer) {
            clearInterval(_bedCountdownTimer);
            _bedCountdownTimer = null;
        }
        if (!_bedBilling || !_bedBilling.next_drop_at || _bedBilling.status_code !== 'active_billed_today') {
            return;
        }
        const serverNow = _bedBilling.server_now ? Date.parse(_bedBilling.server_now) : Date.now();
        const dropAt = Date.parse(_bedBilling.next_drop_at);
        if (!Number.isFinite(dropAt)) return;
        const skew = serverNow - Date.now();

        const tick = () => {
            const rem = Math.max(0, Math.floor((dropAt - (Date.now() + skew)) / 1000));
            const $el = $('#bk-bed-countdown');
            if ($el.length) {
                $el.text(rem > 0 ? ('Drops in ' + _formatCountdown(rem)) : 'Due on next visit');
            }
        };
        tick();
        _bedCountdownTimer = setInterval(tick, 30000);
    }

    function _loadBedStatus(patientId) {
        if (!patientId || _cfg.procedureId) return;
        $.ajax({
            url: _bedStatusUrl(patientId),
            method: 'GET',
            success: function (res) {
                if (res && res.success) {
                    _bedBilling = res.bed_billing || null;
                    _renderBedBillingCard();
                }
            }
        });
    }

    function _renderBedBillingCard() {
        const $slot = $('#bk-bed-billing-slot');
        if (!$slot.length || _cfg.procedureId) return;
        if (!_bedBilling) {
            $slot.empty();
            return;
        }

        const bb = _bedBilling;
        if (!bb.has_active_admission) {
            $slot.html(
                '<div class="bk-bed-card" id="bk-bed-billing-card">' +
                    '<div class="bk-bed-top">' +
                        '<div class="bk-bed-title-row">' +
                            '<span class="bk-bed-pill is-off"><i class="mdi mdi-bed-empty"></i> Outpatient</span>' +
                            '<span class="small text-muted">Daily bed auto-billing is inactive on outpatient visits and activates automatically once assigned an inpatient bed.</span>' +
                        '</div>' +
                        '<span class="small text-muted">Last sweep: ' + _escHtml(bb.last_sweep_at_label || '—') + '</span>' +
                    '</div>' +
                '</div>'
            );
            _syncBedCountdownTicker();
            return;
        }

        const cardCls = bb.is_paused ? 'is-paused' : (bb.status_code === 'active_billed_today' ? 'is-active' : (bb.status_code === 'active_due_today' ? 'is-due' : ''));
        const pillCls = bb.is_paused ? 'is-paused' : (bb.status_code === 'active_billed_today' ? 'is-on' : (bb.status_code === 'active_due_today' ? 'is-due' : 'is-off'));
        const pillIcon = bb.is_paused ? 'mdi-pause-circle-outline' : (bb.status_code === 'active_billed_today' ? 'mdi-check-circle-outline' : (bb.status_code === 'active_due_today' ? 'mdi-clock-alert-outline' : 'mdi-cancel'));

        const countdownHtml = (bb.status_code === 'active_billed_today' && bb.next_drop_seconds > 0)
            ? ' <span class="badge badge-light border ml-1" id="bk-bed-countdown">Drops in ' + _formatCountdown(bb.next_drop_seconds) + '</span>'
            : '';

        const pauseBtnHtml = bb.can_toggle_pause
            ? (bb.is_paused
                ? '<button type="button" class="btn btn-xs btn-success" id="bk-bed-resume-btn"><i class="mdi mdi-play"></i> Resume Auto-Billing</button>'
                : '<button type="button" class="btn btn-xs btn-outline-warning" id="bk-bed-pause-btn"><i class="mdi mdi-pause"></i> Pause Auto-Billing</button>')
            : '';

        const billTodayBtnHtml = bb.can_bill_today
            ? '<button type="button" class="btn btn-xs btn-primary" id="bk-bed-bill-today-btn"><i class="mdi mdi-cash-plus"></i> Drop Today\'s Bed Bill</button>'
            : '';

        const histCount = Array.isArray(bb.history) ? bb.history.length : 0;
        const histBtnHtml = '<button type="button" class="btn btn-xs btn-outline-secondary" id="bk-bed-history-toggle"><i class="mdi mdi-history"></i> Bed Bills (' + histCount + ')</button>';

        let histHtml = '';
        if (_bedHistoryExpanded) {
            if (!histCount) {
                histHtml = '<div class="bk-bed-history-list small text-muted">No daily bed bills recorded yet for this admission.</div>';
            } else {
                histHtml = '<div class="bk-bed-history-list"><table class="table table-sm mb-0" style="font-size:0.78rem;"><thead><tr><th>Date</th><th>Bed Service</th><th class="text-right">Payable</th><th class="text-right">HMO</th><th>Source</th><th>Status</th></tr></thead><tbody>';
                bb.history.forEach((h) => {
                    const paidBadge = h.is_paid
                        ? '<span class="badge badge-success">Paid</span>'
                        : '<span class="badge badge-warning">Unpaid</span>';
                    histHtml += '<tr>' +
                        '<td>' + _escHtml(h.date_label) + ' <span class="text-muted">(' + _escHtml(h.created_at_label) + ')</span></td>' +
                        '<td>' + _escHtml(h.bed_service_name) + '</td>' +
                        '<td class="text-right font-weight-bold">' + _money(h.payable) + '</td>' +
                        '<td class="text-right text-success">' + (h.claims > 0 ? _money(h.claims) : '—') + '</td>' +
                        '<td><span class="badge badge-light border">' + _escHtml(h.source) + '</span></td>' +
                        '<td>' + paidBadge + '</td>' +
                    '</tr>';
                });
                histHtml += '</tbody></table></div>';
            }
        }

        const pauseBoxHtml = (_bedPausePromptOpen && !bb.is_paused) ? `
            <div class="bk-bed-pause-box" id="bk-bed-pause-box">
                <span class="small font-weight-bold text-dark"><i class="mdi mdi-pause-circle text-warning"></i> Pause daily bed auto-billing:</span>
                <input type="text" class="form-control form-control-sm" id="bk-bed-pause-reason" style="max-width:260px;" placeholder="Optional reason (e.g. On pass, Discharge pending)">
                <button type="button" class="btn btn-xs btn-outline-secondary bk-pause-preset" data-reason="Patient on temporary pass">On pass</button>
                <button type="button" class="btn btn-xs btn-outline-secondary bk-pause-preset" data-reason="Discharge clearance pending">Discharge pending</button>
                <button type="button" class="btn btn-xs btn-warning font-weight-bold" id="bk-bed-confirm-pause"><i class="mdi mdi-pause"></i> Confirm Pause</button>
                <button type="button" class="btn btn-xs btn-light" id="bk-bed-cancel-pause">Cancel</button>
            </div>` : '';

        const hmoSplit = bb.daily_rate_claims > 0
            ? (' · HMO ' + _money(bb.daily_rate_claims))
            : '';

        $slot.html(
            '<div class="bk-bed-card ' + cardCls + '" id="bk-bed-billing-card">' +
                '<div class="bk-bed-top">' +
                    '<div class="bk-bed-title-row">' +
                        '<span class="bk-bed-pill ' + pillCls + '"><i class="mdi ' + pillIcon + '"></i> ' + _escHtml(bb.status_label) + '</span>' +
                        countdownHtml +
                        '<strong class="small">' + _escHtml(bb.ward_name) + ' / ' + _escHtml(bb.bed_name) + '</strong>' +
                        '<span class="small text-muted">' + _money(bb.daily_rate_payable) + '/day' + _escHtml(hmoSplit) + ' · Bed total: <strong>' + _money(bb.total_bed_payable) + '</strong></span>' +
                    '</div>' +
                    '<div class="bk-bed-actions">' +
                        billTodayBtnHtml + pauseBtnHtml + histBtnHtml +
                    '</div>' +
                '</div>' +
                '<div class="bk-bed-progress-row">' +
                    '<div>' +
                        '<div class="d-flex justify-content-between small">' +
                            '<span><strong>' + bb.days_billed + ' / ' + bb.days_admitted + '</strong> day(s) billed (' + bb.progress_percent + '%)</span>' +
                            '<span class="text-muted">' + (bb.unbilled_days > 0 ? (bb.unbilled_days + ' day(s) unbilled') : 'Up to date') + '</span>' +
                        '</div>' +
                        '<div class="bk-bed-bar-wrap"><div class="bk-bed-bar-fill" style="width:' + bb.progress_percent + '%"></div></div>' +
                    '</div>' +
                    '<div class="small">' +
                        '<div><i class="mdi mdi-clock-outline text-primary"></i> ' + _escHtml(bb.next_drop_label) + '</div>' +
                        '<div class="text-muted" style="font-size:0.72rem;">Shared-hosting auto-sweep (no cron needed) · Last sweep: ' + _escHtml(bb.last_sweep_at_label) + ' · Paid: ' + _money(bb.total_bed_paid) + '</div>' +
                    '</div>' +
                '</div>' +
                pauseBoxHtml +
                histHtml +
            '</div>'
        );
        _syncBedCountdownTicker();
    }

    function _renderAdmissionHeader() {
        const adm = _sheet.admission;
        const pat = _sheet.patient || {};
        if (adm) {
            $('#bk-admission-badge').html(
                '<i class="mdi mdi-bed"></i> ' + _escHtml(adm.ward) + ' / ' + _escHtml(adm.bed) +
                ' &bull; Day ' + adm.day_number + ' (Admitted ' + _escHtml(adm.admitted_at_label) + ')' +
                (pat.hmo_name && !pat.is_private ? ' &bull; <span class="text-success">' + _escHtml(pat.hmo_name) + '</span>' : ' &bull; Self-Pay')
            );
            $('#bk-sheet-date').attr('min', adm.admit_date);
        } else {
            $('#bk-admission-badge').html(
                '<i class="mdi mdi-account"></i> Outpatient / Visit Sheet' +
                (pat.hmo_name && !pat.is_private ? ' &bull; <span class="text-success">' + _escHtml(pat.hmo_name) + '</span>' : ' &bull; Self-Pay')
            );
            $('#bk-sheet-date').removeAttr('min');
        }

        const days = _sheet.days || [];
        const todayStr = days.length ? days[days.length - 1].date : _sheet.selected_date;
        $('#bk-sheet-date').val(_sheet.selected_date).attr('max', todayStr);

        let chipsHtml = '';
        const visibleDays = days.slice(-5); // Show quick pills for up to last 5 days
        visibleDays.forEach((d) => {
            const cls = d.date === _sheet.selected_date ? 'bk-date-chip active' : 'bk-date-chip';
            chipsHtml += '<button type="button" class="' + cls + '" data-date="' + _escHtml(d.date) + '">' + _escHtml(d.short_label) + '</button>';
        });
        $('#bk-date-chips').html(chipsHtml);
    }

    function _renderAccumulation() {
        const sum = (_sheet && _sheet.summary) ? _sheet.summary : {};
        const staged = _stagedTotals();

        const dayBase = _toNum(sum.selected_date_payable, 0);
        const dayDelta = staged.payableDelta;
        $('#bk-sum-day').html(_money(dayBase + dayDelta) + (dayDelta > 0 ? ' <span class="bk-delta-pill">+' + _money(dayDelta) + '</span>' : ''));
        $('#bk-sum-day-sub').text((sum.selected_date_count || 0) + ' signed' + (staged.count ? (' + ' + staged.count + ' staged') : ''));
        $('#bk-tab-signed-count').text(sum.selected_date_count || 0);

        const totalGross = _toNum(sum.gross_total, 0) + staged.payableDelta + staged.hmoDelta;
        $('#bk-sum-gross').html(_money(totalGross) + ((staged.payableDelta + staged.hmoDelta) > 0 ? ' <span class="bk-delta-pill">live</span>' : ''));
        $('#bk-sum-breakdown').text(
            'Svc ' + _money(sum.services_total) +
            ' · Cons ' + _money(sum.consumables_total) +
            ' · Bed ' + _money(sum.bed_total) +
            ' · Orders ' + _money(sum.clinical_orders_total)
        );

        const hmoTotal = _toNum(sum.hmo_covered, 0) + staged.hmoDelta;
        $('#bk-sum-hmo').text(_money(hmoTotal));
        $('#bk-sum-paid').text('Paid: ' + _money(sum.paid_total));

        const balNow = _toNum(sum.balance_due, 0);
        const balProj = balNow + dayDelta;
        $('#bk-sum-balance').html(_money(balProj) + (dayDelta > 0 ? ' <span class="bk-delta-pill">+' + _money(dayDelta) + '</span>' : ''));
        $('#bk-sum-projected').text(dayDelta > 0 ? ('Current ' + _money(balNow) + ' → With staged') : 'Includes unpaid bills across stay');
        $('#bk-staged-pill-cnt').text(staged.count);
    }

    function _effectiveRowRates(it, isMed) {
        if (!it || it.item_type === 'service') {
            return {
                payable: _toNum(it ? it.payable_unit : 0, 0),
                claims: _toNum(it ? it.claims_unit : 0, 0),
                modeTag: '',
                badgeClass: 'badge-light'
            };
        }
        if (isMed) {
            const pay = _toNum(it.tariff_payable_unit ?? it.payable_unit, 0);
            const claim = _toNum(it.tariff_claims_unit ?? it.claims_unit, 0);
            return {
                payable: pay,
                claims: claim,
                modeTag: claim > 0 ? 'Med · HMO Tariff' : 'Med · Drug Rate',
                badgeClass: claim > 0 ? 'badge-success' : 'badge-primary'
            };
        }
        const storePay = _toNum(it.payable_unit ?? it.store_unit_price, 0);
        const storeClaim = _toNum(it.claims_unit, 0);
        return {
            payable: storePay,
            claims: storeClaim,
            modeTag: it.has_store_price ? 'Consumable · Store Override' : 'Consumable · Store Rate',
            badgeClass: it.has_store_price ? 'badge-info' : 'badge-light'
        };
    }

    function _renderSheetRows() {
        const allItems = _allSheetItems();
        const days = (_sheet && _sheet.days) ? _sheet.days : [];
        const matrixDays = days.slice(-4); // Last 4 days in table matrix for crisp scan without horizontal clutter
        const targetDate = _sheet.selected_date;

        // Table Header
        let th = '<tr><th style="min-width:220px;">Service / Consumable</th><th style="width:120px;">Rate</th>';
        matrixDays.forEach((d) => {
            const isTarget = d.date === targetDate;
            th += '<th class="text-center' + (isTarget ? ' bg-primary text-white' : '') + '">' + _escHtml(d.short_label) + '</th>';
        });
        th += '<th class="text-center" style="width:155px;">Sign Qty (' + _escHtml(targetDate.slice(5)) + ')</th></tr>';
        $('#bk-sheet-thead').html(th);

        // Filter items
        const filtered = allItems.filter((it) => {
            if (_sheetFilter === 'service' && it.item_type !== 'service') return false;
            if (_sheetFilter === 'product' && it.item_type !== 'product') return false;
            if (_sheetFilter === 'signed') {
                const de = (it.day_entries || {})[targetDate];
                if (!de || _toNum(de.qty, 0) <= 0) return false;
            }
            if (_sheetFilter === 'staged') {
                if (!_staged[it.key] || _toNum(_staged[it.key].qty, 0) <= 0) return false;
            }
            if (_productTypeFilter !== 'all') {
                if (it.item_type !== 'product') return false;
                if (String(it.product_type || 'consumable').toLowerCase() !== _productTypeFilter) return false;
            }
            return true;
        });

        if (!filtered.length) {
            $('#bk-sheet-tbody').html('<tr><td colspan="' + (matrixDays.length + 3) + '" class="text-center text-muted py-4">No matching items. Use the search box above to find any service or consumable.</td></tr>');
            return;
        }

        // Group items cleanly
        _signedEntryMap = {};
        let html = '';
        let lastGroup = null;
        filtered.forEach((it) => {
            if (it.group_label !== lastGroup) {
                lastGroup = it.group_label;
                html += '<tr class="bk-sheet-group-row"><td colspan="' + (matrixDays.length + 3) + '"><i class="mdi mdi-folder-outline mr-1"></i> ' + _escHtml(lastGroup) + '</td></tr>';
            }

            const st = _staged[it.key] || null;
            const stagedQty = st ? _toNum(st.qty, 0) : 0;
            const isMed = !!(st && st.is_medication);
            const effRates = _effectiveRowRates(it, isMed);
            const pkgId = st ? st.packaging_id : (it.default_packaging_id || '');
            const mult = _packMultiplier(it, pkgId);
            const effPayUnit = effRates.payable * mult;
            const effClaimUnit = effRates.claims * mult;

            const typeBadge = _productTypeBadgeHtml(it, '');

            let stockBadge = '';
            if (it.item_type === 'product' && it.available_stock !== null && it.available_stock !== undefined) {
                const cls = it.available_stock > 10 ? 'badge-success' : (it.available_stock > 0 ? 'badge-warning' : 'badge-danger');
                stockBadge = ' <span class="badge ' + cls + '" style="font-size:0.65rem;">Stock: ' + it.available_stock + '</span>';
            }

            let pkgHtml = '';
            const hasMix = st && Array.isArray(st.packaging_breakdown) && st.packaging_breakdown.length > 0;
            if (it.item_type === 'product' && Array.isArray(it.packagings) && it.packagings.length > 0) {
                const equivQty = hasMix
                    ? _stageBaseUnits(it, st)
                    : Math.round((stagedQty > 0 ? stagedQty : 1) * mult * 10000) / 10000;
                const baseLabel = _escHtml(it.base_unit_name || 'Piece');
                const equivDetail = (hasMix && st.pack_label)
                    ? (' · <span class="text-primary">' + _escHtml(st.pack_label) + '</span>')
                    : (mult > 1 ? (' (1 = ' + mult + ' ' + baseLabel + ')') : ' (base unit)');
                pkgHtml = '<div class="d-flex flex-wrap align-items-center gap-1 mt-1">' +
                    '<select class="form-control form-control-sm bk-row-pkg" data-key="' + _escHtml(it.key) + '" style="height:24px;font-size:0.72rem;max-width:155px;"' + (hasMix ? ' disabled' : '') + '>' +
                    '<option value="" data-base="1">' + _escHtml(it.base_unit_name || 'Piece') + ' (base)</option>';
                it.packagings.forEach((p) => {
                    const sel = String(p.id) === String(pkgId) ? 'selected' : '';
                    pkgHtml += '<option value="' + p.id + '" data-base="' + p.base_unit_qty + '" ' + sel + '>' + _escHtml(p.name) + ' (' + p.base_unit_qty + ' ' + _escHtml(it.base_unit_name || 'u') + ')</option>';
                });
                pkgHtml += '</select>' +
                    '<button type="button" class="btn btn-xs ' + (_mixOpenKeys[it.key] || hasMix ? 'btn-primary' : 'btn-outline-secondary') + ' bk-row-mix-btn" data-key="' + _escHtml(it.key) + '" style="height:24px;font-size:0.7rem;" title="Mix packaging levels">' +
                        '<i class="mdi mdi-package-variant"></i> Mix Packs' +
                    '</button></div>' +
                    '<div class="small text-muted mt-1 bk-row-equiv">= <strong>' + equivQty + ' ' + baseLabel + '</strong>' + equivDetail + '</div>' +
                    (_mixOpenKeys[it.key] ? '<div class="mt-2 p-1 border rounded bg-light bk-row-mix-slot" data-key="' + _escHtml(it.key) + '"></div>' : '');
            } else if (it.item_type === 'product') {
                const baseLabel = _escHtml(it.base_unit_name || 'Piece');
                const equivQty = stagedQty > 0 ? stagedQty : 1;
                pkgHtml = '<div class="small text-muted mt-1 bk-row-equiv">= <strong>' + equivQty + ' ' + baseLabel + '</strong> (base unit)</div>';
            }

            const pinHtml = '<button type="button" class="bk-pin-btn ' + (it.is_pinned ? 'pinned' : '') + '" data-key="' + _escHtml(it.key) + '" data-sheet-id="' + (it.sheet_item_id || '') + '" title="' + (it.is_pinned ? 'Unpin from ward sheet' : 'Pin to ward sheet') + '"><i class="mdi ' + (it.is_pinned ? 'mdi-star' : 'mdi-star-outline') + '"></i></button>';

            let rateHtml = '<strong>' + _money(effPayUnit) + '</strong>';
            if (effClaimUnit > 0) {
                rateHtml += '<br><small class="text-success">HMO ' + _money(effClaimUnit) + '</small>';
            }
            const covMode = String(it.coverage_mode || it.tariff_coverage_mode || '').toLowerCase();
            if (covMode && covMode !== 'none') {
                const covBadgeCls = covMode === 'express' ? 'badge-success' : 'badge-warning text-dark';
                const covLabel = covMode === 'express' ? 'Express' : (covMode.charAt(0).toUpperCase() + covMode.slice(1) + ' · Auth');
                rateHtml += '<br><span class="badge ' + covBadgeCls + '" style="font-size:0.62rem;">' + covLabel + '</span>';
            }
            if (it.item_type === 'product' && !isMed && it.has_store_price) {
                rateHtml += '<br><small class="text-info">Store Rate</small>';
            }

            let daysHtml = '';
            matrixDays.forEach((d) => {
                const de = (it.day_entries || {})[d.date];
                const isTarget = d.date === targetDate;
                daysHtml += '<td class="bk-day-cell' + (isTarget ? ' is-target' : '') + '">';
                if (de && Array.isArray(de.entries) && de.entries.length) {
                    de.entries.forEach((en) => {
                        _signedEntryMap[en.bill_id] = { entry: en, item: it };
                        const qtyLabel = en.display_label ? en.display_label : (en.packaging_name ? (en.display_qty + ' ' + en.packaging_name) : ('x' + en.display_qty));
                        const isPendingAuth = String(en.validation_status || '').toLowerCase() === 'pending';
                        const tagClass = en.is_paid ? ' is-paid' : (isPendingAuth ? ' is-pending-auth' : '');
                        const sigIcon = en.is_paid
                            ? '<i class="mdi mdi-check-circle"></i>'
                            : (isPendingAuth ? '<i class="mdi mdi-shield-alert-outline"></i>' : '<i class="mdi mdi-check-decagram"></i>');
                        const tipHtml = _buildSignatureTooltip(en, it, qtyLabel);
                        daysHtml += '<span class="bk-signed-tag' + tagClass + '" data-bill-id="' + en.bill_id + '" data-toggle="tooltip" data-bs-toggle="tooltip" data-html="true" data-placement="top" title="' + _escHtml(tipHtml) + '" data-bs-title="' + _escHtml(tipHtml) + '">' +
                            sigIcon + ' ' +
                            '<span class="bk-sig-qty">' + _escHtml(qtyLabel) + '</span>' +
                            ' · <span class="bk-sig-init">' + _escHtml(en.signed_initials) + '</span>' +
                            (en.signed_at ? ' <span class="bk-sig-time">' + _escHtml(en.signed_at) + '</span>' : '') +
                            (en.can_remove ? ' <button type="button" class="bk-undo-sign bk-remove-bill-btn" data-id="' + en.bill_id + '" title="Undo / Remove">&times;</button>' : '') +
                            '</span>';
                    });
                } else {
                    daysHtml += '<span class="text-muted">—</span>';
                }
                daysHtml += '</td>';
            });

            const medTooltip = 'Leave unchecked to bill as Ward Consumable at Store Price (even for drug items). Check to bill via HMO Drug Tariff and add Dose/Rx to Med Chart.';
            const medHtml = (it.item_type === 'product' && _cfg.showMedicationOption !== false)
                ? '<div class="mt-1 bk-row-med-wrap"><label class="small text-muted mb-0 d-inline-flex align-items-center" style="cursor:pointer;gap:4px;" title="' + _escHtml(medTooltip) + '"><input type="checkbox" class="bk-row-med" data-key="' + _escHtml(it.key) + '" ' + (isMed ? 'checked' : '') + '> <span>Med (Tariff + Rx)</span> <i class="mdi mdi-information-outline text-info"></i></label>' +
                  '<span class="badge ' + effRates.badgeClass + ' border ml-1 bk-row-mode-badge" style="font-size:0.62rem;">' + _escHtml(effRates.modeTag) + '</span>' +
                  (isMed ? '<input type="text" class="form-control form-control-sm mt-1 bk-row-dose" data-key="' + _escHtml(it.key) + '" value="' + _escHtml(st.dose || '') + '" placeholder="Dose (e.g. STAT)">' : '') +
                  '</div>'
                : '';

            html += '<tr class="bk-sheet-row' + (stagedQty > 0 ? ' is-staged' : '') + '" data-key="' + _escHtml(it.key) + '">' +
                '<td class="bk-item-cell"><div class="d-flex align-items-start">' + pinHtml + '<div class="ml-1 flex-grow-1"><strong>' + _escHtml(it.name) + '</strong> ' + typeBadge + stockBadge +
                (it.code ? '<div class="small text-muted">' + _escHtml(it.code) + '</div>' : '') + pkgHtml + medHtml + '</div></div></td>' +
                '<td class="align-middle bk-rate-cell">' + rateHtml + '</td>' +
                daysHtml +
                '<td class="text-center align-middle">' +
                    '<div class="bk-stepper">' +
                        '<button type="button" class="bk-step-dec" data-key="' + _escHtml(it.key) + '" title="Decrease"' + (hasMix ? ' disabled' : '') + '>−</button>' +
                        '<input type="number" class="bk-step-input" data-key="' + _escHtml(it.key) + '" min="0" step="' + (it.allow_decimal_qty ? '0.5' : '1') + '" value="' + (hasMix ? _stageBaseUnits(it, st) : stagedQty) + '"' + (hasMix ? ' readonly' : '') + '>' +
                        '<button type="button" class="bk-step-inc" data-key="' + _escHtml(it.key) + '" title="Add 1"' + (hasMix ? ' disabled' : '') + '>+</button>' +
                    '</div>' +
                    '<div class="small text-success font-weight-bold mt-1 bk-row-subtotal">' + ((stagedQty > 0 || hasMix) ? _money(effRates.payable * _stageBaseUnits(it, st)) : '') + '</div>' +
                '</td></tr>';
        });

        $('#bk-sheet-tbody').html(html);

        try {
            const $tips = $('#bk-sheet-tbody .bk-signed-tag[data-toggle="tooltip"]');
            if (typeof $tips.tooltip === 'function') {
                $tips.tooltip('dispose').tooltip({
                    placement: 'top',
                    trigger: 'hover',
                    container: 'body',
                    html: true,
                    boundary: 'window',
                    delay: { show: 120, hide: 80 },
                });
            }
        } catch (e) { /* ignore tooltip init errors */ }

        $('#bk-sheet-tbody .bk-row-mix-slot').each(function () {
            const key = $(this).data('key');
            const item = _findItemByKey(key);
            if (item) _mountMixSlot($(this), item);
        });
    }

    function _mountMixSlot($slot, item) {
        if (!window.CoreHealth || !window.CoreHealth.PackStepper || !$slot.length || !item) return;
        const key = item.key;
        const st = _staged[key] || null;
        window.CoreHealth.PackStepper.mount($slot, item.item_id, {
            initialPackagings: item.packagings || [],
            baseUnitName: item.base_unit_name || 'Piece',
            allowDecimalQty: !!item.allow_decimal_qty,
            initialBreakdown: st && Array.isArray(st.packaging_breakdown) ? st.packaging_breakdown : null,
            initialQty: st ? st.qty : null,
            preferDefaultDispense: !st,
            emitInitial: true,
            onChange: function (pState) {
                if (pState.totalBaseQty <= 0) {
                    delete _staged[item.key];
                } else {
                    const prev = _staged[item.key] || {};
                    _staged[item.key] = {
                        key: item.key,
                        item_type: item.item_type,
                        item_id: item.item_id,
                        name: item.name,
                        unit_price: item.unit_price,
                        payable_unit: item.payable_unit,
                        claims_unit: item.claims_unit,
                        qty: pState.totalBaseQty,
                        packaging_id: '',
                        packaging_breakdown: pState.breakdown,
                        pack_label: pState.label,
                        is_medication: !!prev.is_medication,
                        dose: prev.dose || '',
                        itemRef: item,
                    };
                }
                _renderAccumulation();
                _renderSignBar();
                if (_sheetFilter === 'staged') _renderSheetRows();
                else _syncSheetRowDom(key);
            },
        });
    }

    function _syncSheetRowDom(key) {
        const it = _findItemByKey(key);
        const $row = $('#bk-sheet-tbody tr[data-key="' + key + '"]');
        if (!it || !$row.length) return;
        const st = _staged[key] || null;
        const stagedQty = st ? _toNum(st.qty, 0) : 0;
        const hasMix = st && Array.isArray(st.packaging_breakdown) && st.packaging_breakdown.length > 0;
        const baseUnits = _stageBaseUnits(it, st);
        const isMed = !!(st && st.is_medication);
        const effRates = _effectiveRowRates(it, isMed);
        const pkgId = st ? st.packaging_id : (it.default_packaging_id || '');
        const mult = _packMultiplier(it, pkgId);
        const effPayUnit = effRates.payable * mult;
        const effClaimUnit = effRates.claims * mult;

        $row.toggleClass('is-staged', stagedQty > 0 || hasMix);
        $row.find('.bk-step-input').val(hasMix ? baseUnits : stagedQty).prop('readonly', !!hasMix);
        $row.find('.bk-step-dec, .bk-step-inc').prop('disabled', !!hasMix);
        $row.find('.bk-row-pkg').prop('disabled', !!hasMix);
        $row.find('.bk-row-mix-btn')
            .toggleClass('btn-primary', !!(_mixOpenKeys[key] || hasMix))
            .toggleClass('btn-outline-secondary', !(_mixOpenKeys[key] || hasMix));

        let rateHtml = '<strong>' + _money(effPayUnit) + '</strong>';
        if (effClaimUnit > 0) rateHtml += '<br><small class="text-success">HMO ' + _money(effClaimUnit) + '</small>';
        else if (it.item_type === 'product' && !isMed && it.has_store_price) rateHtml += '<br><small class="text-info">Store Rate</small>';
        $row.find('.bk-rate-cell').html(rateHtml);

        const baseLabel = _escHtml(it.base_unit_name || 'Piece');
        if (it.item_type === 'product') {
            const equivQty = hasMix ? baseUnits : Math.round((stagedQty > 0 ? stagedQty : 1) * mult * 10000) / 10000;
            const equivDetail = (hasMix && st.pack_label)
                ? (' · <span class="text-primary">' + _escHtml(st.pack_label) + '</span>')
                : (mult > 1 ? (' (1 = ' + mult + ' ' + baseLabel + ')') : ' (base unit)');
            $row.find('.bk-row-equiv').html('= <strong>' + equivQty + ' ' + baseLabel + '</strong>' + equivDetail);
        }

        $row.find('.bk-row-subtotal').text((stagedQty > 0 || hasMix) ? _money(effRates.payable * baseUnits) : '');

        const $medWrap = $row.find('.bk-row-med-wrap');
        if ($medWrap.length) {
            const checked = isMed;
            $medWrap.find('.bk-row-med').prop('checked', checked);
            $medWrap.find('.bk-row-mode-badge')
                .attr('class', 'badge ' + effRates.badgeClass + ' border ml-1 bk-row-mode-badge')
                .text(effRates.modeTag);
            if (checked && !$medWrap.find('.bk-row-dose').length) {
                $medWrap.append('<input type="text" class="form-control form-control-sm mt-1 bk-row-dose" data-key="' + _escHtml(key) + '" value="' + _escHtml((st && st.dose) || '') + '" placeholder="Dose (e.g. STAT)">');
            } else if (!checked) {
                $medWrap.find('.bk-row-dose').remove();
            }
        }
    }

    function _renderSignBar() {
        const st = _stagedTotals();
        if (st.count <= 0) {
            $('#bk-sign-bar').hide();
            return;
        }
        const sum = (_sheet && _sheet.summary) ? _sheet.summary : {};
        const projBal = _toNum(sum.balance_due, 0) + st.payableDelta;
        $('#bk-sign-bar-title').text(st.count + ' item(s) staged · +' + _money(st.payableDelta));
        $('#bk-sign-bar-sub').text('Projected balance due: ' + _money(projBal));
        $('#bk-sign-bar').css('display', 'flex');
    }

    function _setStage(item, qty, opts) {
        const q = Math.max(0, _toNum(qty, 0));
        if (q <= 0) {
            delete _staged[item.key];
        } else {
            const prev = _staged[item.key] || {};
            const nextIsMed = opts && opts.is_medication !== undefined ? opts.is_medication : !!prev.is_medication;
            const effRates = _effectiveRowRates(item, nextIsMed);
            _staged[item.key] = {
                key: item.key,
                item_type: item.item_type,
                item_id: item.item_id,
                name: item.name,
                unit_price: effRates.payable,
                payable_unit: effRates.payable,
                claims_unit: effRates.claims,
                qty: q,
                packaging_id: opts && opts.packaging_id !== undefined ? opts.packaging_id : (prev.packaging_id !== undefined ? prev.packaging_id : (item.default_packaging_id || '')),
                packaging_breakdown: opts && opts.packaging_breakdown !== undefined ? opts.packaging_breakdown : (prev.packaging_breakdown || null),
                pack_label: opts && opts.pack_label !== undefined ? opts.pack_label : (prev.pack_label || null),
                is_medication: nextIsMed,
                dose: opts && opts.dose !== undefined ? opts.dose : (prev.dose || ''),
                itemRef: item,
            };
        }
        _renderAccumulation();
        if (_sheetFilter === 'staged' || !$('#bk-sheet-tbody tr[data-key="' + item.key + '"]').length) {
            _renderSheetRows();
        } else {
            _syncSheetRowDom(item.key);
        }
        _renderSignBar();
    }

    function _findItemByKey(key) {
        return _allSheetItems().find((it) => it.key === key) || null;
    }

    function _signStagedItems() {
        const st = _stagedTotals();
        if (!st.count || !_patientId) return;

        const hasProduct = st.items.some((s) => s.item_type === 'product');
        const storeId = _selectedStoreId();
        if (hasProduct && !storeId) {
            _notify('warning', 'Please select a Dispensing Store in the header before signing consumables.');
            $('#bk-sheet-store').focus();
            return;
        }

        const $btn = $('#bk-sign-sheet-btn');
        const orig = $btn.html();
        $btn.prop('disabled', true).html('<i class="mdi mdi-loading mdi-spin"></i> Signing...');

        const payloadItems = st.items.map((s) => ({
            item_type: s.item_type,
            item_id: s.item_id,
            qty: s.qty,
            packaging_id: (Array.isArray(s.packaging_breakdown) && s.packaging_breakdown.length) ? null : (s.packaging_id || null),
            packaging_breakdown: (Array.isArray(s.packaging_breakdown) && s.packaging_breakdown.length) ? s.packaging_breakdown : null,
            is_medication: s.is_medication ? 1 : 0,
            dose: s.is_medication ? s.dose : null,
        }));

        $.ajax({
            url: _signSheetUrl(),
            method: 'POST',
            contentType: 'application/json',
            headers: { 'X-CSRF-TOKEN': _csrf() },
            data: JSON.stringify({
                patient_id: _patientId,
                store_id: storeId || null,
                service_date: _sheetDate,
                admission_id: _sheet && _sheet.admission ? _sheet.admission.id : null,
                scope: _cfg.sheetScope || 'all',
                items: payloadItems,
            }),
            success: function (res) {
                $btn.prop('disabled', false).html(orig);
                _staged = {};
                _mixOpenKeys = {};
                _extraSearchItems = [];
                if (res && res.success) {
                    _sheet = res;
                    _sheetDate = res.selected_date;
                    _renderSheetView();
                    _notify('success', res.message || 'Signed and added to bill');
                    if (_billingHistoryLoaded && _billingHistoryTable) {
                        _billingHistoryTable.ajax.reload(null, false);
                    }
                }
            },
            error: function (xhr) {
                $btn.prop('disabled', false).html(orig);
                _notify('error', (xhr.responseJSON && xhr.responseJSON.message) || 'Failed to sign selected items');
            }
        });
    }

    function _runUnifiedSheetSearch(q) {
        const storeId = _selectedStoreId();
        const pt = _productTypeFilter !== 'all' ? _productTypeFilter : '';
        const svcReq = $.ajax({ url: _cfg.searchServicesRoute, data: { term: q, patient_id: _patientId || null }, dataType: 'json' });
        const prodReq = $.ajax({ url: _cfg.searchProductsRoute, data: { term: q, store_id: storeId, patient_id: _patientId || null, product_type: pt }, dataType: 'json' });

        $.when(svcReq, prodReq).done(function (svcRes, prodRes) {
            const services = Array.isArray(svcRes[0]) ? svcRes[0] : [];
            const products = Array.isArray(prodRes[0]) ? prodRes[0] : [];
            const combined = [];
            const seen = {};

            products.forEach((p) => {
                const isSvc = !!p.is_service;
                const key = (isSvc ? 'service:' : 'product:') + p.id;
                if (seen[key]) return;
                seen[key] = true;
                const storeUnitPrice = _extractPrice(p.store_unit_price ?? p.price);
                const globalPrice = _extractPrice(p.global_price ?? p.price);
                const tariffPayable = _toNum(p.hmo ? p.hmo.payable : globalPrice, globalPrice);
                const tariffClaims = _toNum(p.hmo ? p.hmo.claims : 0, 0);
                const tariffTotal = tariffPayable + tariffClaims;
                const hasHmo = !!p.hmo;
                let consPayable = storeUnitPrice;
                let consClaims = 0;
                if (!isSvc && hasHmo) {
                    const claimsRatio = tariffTotal > 0 ? (tariffClaims / tariffTotal) : 0;
                    consClaims = Math.round(storeUnitPrice * claimsRatio * 100) / 100;
                    consPayable = Math.round(Math.max(0, storeUnitPrice - consClaims) * 100) / 100;
                }
                combined.push({
                    key,
                    item_type: isSvc ? 'service' : 'product',
                    product_type: isSvc ? null : (p.product_type || 'consumable'),
                    item_id: p.id,
                    name: p.name,
                    code: p.code || '',
                    category: p.category || (isSvc ? 'Service' : 'Consumable'),
                    group_label: isSvc ? 'Searched Services' : 'Searched Consumables',
                    unit_price: isSvc ? globalPrice : storeUnitPrice,
                    payable_unit: isSvc ? tariffPayable : consPayable,
                    claims_unit: isSvc ? tariffClaims : consClaims,
                    store_unit_price: storeUnitPrice,
                    global_sale_price: globalPrice,
                    has_store_price: !!p.has_store_price,
                    tariff_payable_unit: tariffPayable,
                    tariff_claims_unit: tariffClaims,
                    tariff_coverage_mode: p.hmo ? p.hmo.mode : null,
                    coverage_mode: p.hmo ? p.hmo.mode : 'none',
                    available_stock: isSvc ? null : (p.stock ?? null),
                    base_unit_name: p.base_unit_name || 'Piece',
                    allow_decimal_qty: !!p.allow_decimal_qty,
                    packagings: Array.isArray(p.packagings) ? p.packagings : [],
                    default_packaging_id: null,
                    is_pinned: false,
                    day_entries: {},
                });
            });

            services.forEach((s) => {
                const key = 'service:' + s.id;
                if (seen[key]) return;
                seen[key] = true;
                combined.push({
                    key,
                    item_type: 'service',
                    item_id: s.id,
                    name: s.name,
                    code: s.code || '',
                    category: s.category || 'Service',
                    group_label: 'Searched Services',
                    unit_price: _extractPrice(s.price),
                    payable_unit: _toNum(s.hmo ? s.hmo.payable : s.price, _extractPrice(s.price)),
                    claims_unit: _toNum(s.hmo ? s.hmo.claims : 0, 0),
                    coverage_mode: s.hmo ? s.hmo.mode : null,
                    available_stock: null,
                    base_unit_name: 'service',
                    allow_decimal_qty: false,
                    packagings: [],
                    default_packaging_id: null,
                    is_pinned: false,
                    day_entries: {},
                });
            });

            _sheetSearchCache = combined.slice(0, 20);
            _renderSheetSearchDropdown();
        });
    }

    function _renderSheetSearchDropdown() {
        const $ul = $('#bk-sheet-search-results');
        if (!_sheetSearchCache.length) {
            $ul.html('<li class="list-group-item text-muted small">No matching service or consumable found</li>').show();
            return;
        }
        let html = '';
        _sheetSearchCache.forEach((it, idx) => {
            const badge = _productTypeBadgeHtml(it, 'ml-1');
            const stock = it.available_stock !== null ? (' <span class="text-muted small">· ' + it.available_stock + ' avail</span>') : '';
            const covMode = String(it.coverage_mode || it.tariff_coverage_mode || '').toLowerCase();
            const covTag = (covMode && covMode !== 'none')
                ? (' <span class="badge ' + (covMode === 'express' ? 'badge-success' : 'badge-warning text-dark') + '" style="font-size:0.65rem;">' + (covMode === 'express' ? 'Express' : (covMode.charAt(0).toUpperCase() + covMode.slice(1) + ' · Auth')) + '</span>')
                : '';
            html += '<li class="list-group-item list-group-item-action d-flex justify-content-between align-items-center py-2" style="cursor:pointer;">' +
                '<div class="bk-pick-search-item flex-grow-1" data-idx="' + idx + '">' +
                    '<strong>' + _escHtml(it.name) + '</strong>' + badge + covTag + stock +
                    '<div class="small text-muted">' + _money(it.payable_unit) + (it.claims_unit > 0 ? (' · Claim ' + _money(it.claims_unit)) : '') + ' · ' + _escHtml(it.category) + '</div>' +
                '</div>' +
                '<button type="button" class="btn btn-xs btn-outline-warning ml-2 bk-pin-search-item" data-idx="' + idx + '" title="Pin permanently to ward sheet"><i class="mdi mdi-star-plus"></i> Pin</button>' +
            '</li>';
        });
        $ul.html(html).show();
    }

    /* ═══════════════════════════════════════════════════════════
       LEGACY SEARCH HELPERS (LAB, IMAGING & BUNDLE MODE)
       ═══════════════════════════════════════════════════════════ */

    function _renderSearchResults(results, $container, onSelectFn) {
        if (!results || !Array.isArray(results) || !results.length) {
            $container.html('<li class="list-group-item billing-search-no-results text-muted">No items found</li>').show();
            return;
        }
        let html = '';
        results.forEach(function (svc, idx) {
            const isConsumableProduct = (onSelectFn === '_bkSelectConsumable') && !svc.is_service;
            const price = _extractPrice(isConsumableProduct ? (svc.store_unit_price ?? svc.price) : svc.price);
            const hmo = svc.hmo || null;
            const tariffPayable = _toNum(svc.payable_amount ?? (hmo ? hmo.payable : null), _extractPrice(svc.global_price ?? svc.price));
            const tariffClaims = _toNum(svc.claims_amount ?? (hmo ? hmo.claims : null), 0);
            const payable = isConsumableProduct
                ? ($('#consumable-is-medication').is(':checked') ? tariffPayable : price)
                : tariffPayable;
            const claims = isConsumableProduct
                ? ($('#consumable-is-medication').is(':checked') ? tariffClaims : 0)
                : tariffClaims;
            const mode = String((!isConsumableProduct || $('#consumable-is-medication').is(':checked')) ? (svc.coverage_mode ?? (hmo ? hmo.mode : '') ?? '') : '').toLowerCase();
            const category = svc.category?.category_name || svc.category || '';
            const code = svc.service_code || svc.product_code || svc.code || '';
            const stock = svc.stock?.current_quantity ?? svc.current_quantity ?? null;
            const isService = !!svc.is_service;

            const rawName = svc.name || svc.service_name || svc.product_name || '';
            const name = _escHtml(rawName);
            const escapedName = rawName.replace(/'/g, "\\'").replace(/\n/g, ' ').replace(/\r/g, ' ');
            const escapedCode = String(code).replace(/'/g, "\\'");
            const modeClass = mode ? (' mode-' + mode.replace(/[^a-z0-9_-]/g, '')) : '';
            const showCoverage = !!mode || claims > 0 || payable !== price;
            const storeOverrideBadge = (isConsumableProduct && !$('#consumable-is-medication').is(':checked') && svc.has_store_price)
                ? '<span class="badge bg-info text-white ms-2" style="font-size:0.68rem;vertical-align:middle;">Store Price</span>'
                : '';
            const typeBadge = isService
                ? '<span class="badge bg-primary text-white ms-2" style="font-size:0.7rem;vertical-align:middle;"><i class="mdi mdi-medical-bag"></i> Service</span>'
                : (svc.product_type ? '<span class="badge bg-info text-white ms-2" style="font-size:0.7rem;vertical-align:middle;"><i class="mdi mdi-package-variant"></i> Product</span>' : '');

            const metaPayload = isConsumableProduct ? {
                store_unit_price: price,
                global_price: _extractPrice(svc.global_price ?? svc.price),
                has_store_price: !!svc.has_store_price,
                tariff_payable: tariffPayable,
                tariff_claims: tariffClaims,
                coverage_mode: hmo ? hmo.mode : null
            } : null;

            html += '<li class="list-group-item list-group-item-action" data-meta="' + (metaPayload ? _escHtml(JSON.stringify(metaPayload)) : '') + '" onclick="' + onSelectFn + '(' + svc.id + ', \'' + escapedName + '\', ' + payable + ', \'' + escapedCode + '\', ' + (isService ? 'true' : 'false') + ', this)" style="cursor:pointer;">' +
                '<div class="billing-search-item-name"><b>' + name + '</b>' + typeBadge + storeOverrideBadge + '</div>' +
                '<div class="billing-search-item-meta">' +
                    '<span class="billing-search-item-price">' + (showCoverage ? '<s style="color:#999;font-weight:400">' + _money(price) + '</s>' : _money(price)) + '</span>' +
                    (category ? '<span class="billing-search-item-badge">' + _escHtml(category) + '</span>' : '') +
                    (code ? '<span class="billing-search-item-badge">' + _escHtml(code) + '</span>' : '') +
                    (stock !== null ? '<span class="billing-search-item-stock text-muted">' + _escHtml(String(stock)) + ' avail.</span>' : '') +
                '</div>' +
                (showCoverage ? '<div class="billing-search-hmo-row">' +
                    '<span class="billing-search-hmo-label">Coverage:</span>' +
                    '<span class="billing-search-hmo-payable">Pay ' + _money(payable) + '</span>' +
                    '<span class="billing-search-hmo-claims">Claim ' + _money(claims) + '</span>' +
                    (mode ? '<span class="billing-search-hmo-mode' + modeClass + '">' + _escHtml(mode.toUpperCase()) + '</span>' : '') +
                '</div>' : '') +
            '</li>';
        });
        $container.html(html).show();
    }

    function _selectService(id, name, price) {
        $('#service-id').val(id);
        $('#service-unit-price').val(price);
        $('#service-search').val(name);
        _updateServiceTotal();
        $('#service-search-results').hide();
    }
    window._bkSelectService = _selectService;

    function _updateServiceTotal() {
        const unitPrice = parseFloat($('#service-unit-price').val()) || 0;
        const qty = parseInt($('#service-qty').val()) || 1;
        const total = unitPrice * qty;
        $('#service-price').val(total > 0 ? _money(total) : '');
    }

    function _selectLabBilling(id, name, price) {
        $('#lab-billing-id').val(id);
        $('#lab-billing-search').val(name);
        $('#lab-billing-price').val(_money(price));
        $('#lab-billing-search-results').hide();
    }
    window._bkSelectLabBilling = _selectLabBilling;

    function _selectImagingBilling(id, name, price) {
        $('#imaging-billing-id').val(id);
        $('#imaging-billing-search').val(name);
        $('#imaging-billing-price').val(_money(price));
        $('#imaging-billing-search-results').hide();
    }
    window._bkSelectImagingBilling = _selectImagingBilling;

    function _syncTabbedConsumableModeDisplay() {
        const isMed = $('#consumable-is-medication').is(':checked');
        const $badge = $('#consumable-pricing-mode-badge');
        const $text = $('#consumable-med-context-text');
        const meta = $('#consumable-id').data('item-meta') || null;
        if (isMed) {
            const claimTxt = (meta && meta.tariff_claims > 0) ? (' · HMO Claim ' + _money(meta.tariff_claims)) : '';
            $badge.attr('class', 'badge badge-primary mr-1').text('Medication · HMO Tariff / Rx' + claimTxt);
            $text.html('Billed via <strong>HMO Drug Tariff</strong> (or standard drug rate), captures Dose/Frequency, and logs a dispensed prescription.');
            if (meta) _updateConsumablePrice(_toNum(meta.tariff_payable ?? meta.global_price, 0));
        } else {
            const storeLbl = (meta && meta.has_store_price) ? 'Consumable · Store Price Override' : 'Consumable · Store Price';
            $badge.attr('class', 'badge badge-info mr-1').text(storeLbl);
            $text.html('Leave unchecked to bill from the selected store at its <strong>Store Selling Price</strong> (still following the patient\'s HMO coverage &amp; validation rules). Check only when dispensing as a medication prescription.');
            if (meta) _updateConsumablePrice(_toNum(meta.store_unit_price, 0));
        }
    }

    function _selectConsumable(id, name, unitPrice, code, isService, el) {
        if (isService) {
            $('#billing-services-tab').tab('show');
            _selectService(id, name, unitPrice);
            $('#consumable-search-results').hide();
            _notify('info', 'Switched to Services tab for ' + name);
            return;
        }

        const storeId = $('#consumable-store').val();
        if (!storeId) { _notify('warning', 'Please select a store first'); $('#consumable-store').focus(); return; }

        let meta = null;
        if (el) {
            const rawMeta = $(el).attr('data-meta');
            if (rawMeta) {
                try { meta = JSON.parse(rawMeta); } catch (e) { meta = null; }
            }
        }
        if (!meta) {
            meta = { store_unit_price: unitPrice, global_price: unitPrice, has_store_price: false, tariff_payable: unitPrice, tariff_claims: 0 };
        }
        $('#consumable-id').val(id).data('item-meta', meta);
        $('#consumable-search').val(name);
        $('#consumable-quantity').data('unit-price', unitPrice);
        _syncTabbedConsumableModeDisplay();
        $('#consumable-search-results').hide();

        $('#consumable-selected-name').text(name);
        $('#consumable-selected-code').text('[' + (code || 'N/A') + ']');
        $('#consumable-selected-stock').show();
        _updateConsumableStockDisplay();
        _loadConsumablePackagings(id);

        _fetchBatchesForSelect(id, storeId, '#consumable-batch-select', function (resp) {
            if (resp.success && resp.total_available > 0) {
                $('#consumable-batch-info').show();
                const batch = resp.fifo_recommended || resp.batches[0];
                if (batch) {
                    $('#consumable-batch-detail').html(
                        '<strong>FIFO Recommended:</strong> ' + _escHtml(batch.batch_number) +
                        ' (' + batch.current_qty + ' avail)' +
                        (batch.expiry_formatted ? ' | Exp: ' + _escHtml(batch.expiry_formatted) : '')
                    );
                }
            } else {
                $('#consumable-batch-info').hide();
            }
        });
    }
    window._bkSelectConsumable = _selectConsumable;

    function _updateConsumablePrice(unitPrice) {
        const quantity = parseFloat($('#consumable-quantity').val()) || 1;
        const base = parseFloat($('#consumable-packaging').find(':selected').data('base')) || 1;
        const total = unitPrice * quantity * base;
        $('#consumable-price').val(_money(total));
        $('#consumable-quantity').data('unit-price', unitPrice);
    }

    function _updateConsumableStockDisplay() {
        const productId = $('#consumable-id').val();
        const storeId = $('#consumable-store').val();
        if (!productId || !storeId) return;
        $.get('/products/' + productId + '/stock-in-store/' + storeId, function (data) {
            if (data && data.available !== undefined) {
                const qty = data.available;
                const cls = qty > 10 ? 'text-success' : qty > 0 ? 'text-warning' : 'text-danger';
                const icon = qty > 0 ? 'mdi-package-variant' : 'mdi-package-variant-closed';
                $('#consumable-stock-info').html('<span class="' + cls + '"><i class="mdi ' + icon + '"></i> Stock: ' + qty + '</span>');
            }
        });
    }

    function _loadConsumablePackagings(productId) {
        const $select = $('#consumable-packaging');
        $select.html('<option value="" data-base="1">Base Unit</option>');
        $('#consumable-base-equiv').hide();
        $('#consumable-pack-stepper-wrap').hide();
        $('#consumable-pack-stepper').empty().removeData('pack-stepper-api');

        $.get('/products/' + productId + '/packagings', function (resp) {
            const baseUnitName = resp.base_unit_name || 'units';
            $select.html('<option value="" data-base="1">' + _escHtml(baseUnitName) + ' (base)</option>');
            $('#consumable-base-unit-name').text(baseUnitName);

            if (resp.packagings && resp.packagings.length > 0) {
                resp.packagings.forEach(function (pkg) {
                    const sel = pkg.is_default_dispense ? ' selected' : '';
                    $select.append('<option value="' + pkg.id + '" data-base="' + pkg.base_unit_qty + '"' + sel + '>' +
                        _escHtml(pkg.name) + ' (' + parseFloat(pkg.base_unit_qty) + ' ' + baseUnitName + ')</option>');
                });
                _updateConsumableBaseEquiv();

                if (window.CoreHealth && window.CoreHealth.PackStepper) {
                    $('#consumable-pack-stepper-wrap').show();
                    window.CoreHealth.PackStepper.mount($('#consumable-pack-stepper'), productId, {
                        initialPackagings: resp.packagings,
                        baseUnitName: baseUnitName,
                        allowDecimalQty: !!resp.allow_decimal_qty,
                        preferDefaultDispense: true,
                        emitInitial: true,
                        onChange: function (st) {
                            if (st.totalBaseQty > 0) {
                                $('#consumable-packaging').val('');
                                $('#consumable-quantity').val(st.totalBaseQty);
                                _updateConsumableBaseEquiv();
                            }
                        }
                    });
                }
            }

            if (resp.allow_decimal_qty) {
                $('#consumable-quantity').attr('step', 'any').attr('min', '0.01');
            } else {
                $('#consumable-quantity').attr('step', '1').attr('min', '1');
            }
            _updateConsumableBaseEquiv();
        });
    }

    function _updateConsumableBaseEquiv() {
        const $sel = $('#consumable-packaging');
        const base = parseFloat($sel.find(':selected').data('base')) || 1;
        const qty = parseFloat($('#consumable-quantity').val()) || 0;
        const total = qty * base;
        $('#consumable-base-qty').text(parseFloat(total.toFixed(4)));
        $('#consumable-base-equiv').show();
        const price = $('#consumable-quantity').data('unit-price');
        if (price !== undefined) _updateConsumablePrice(price);
    }

    function _fetchBatchesForSelect(productId, storeId, selectId, callback) {
        const $select = $(selectId);
        $select.html('<option value="">Loading batches...</option>').prop('disabled', true);

        $.ajax({
            url: _cfg.productBatchesRoute || '/nursing-workbench/product-batches',
            method: 'GET',
            data: { product_id: productId, store_id: storeId },
            success: function (resp) {
                $select.prop('disabled', false);
                if (resp.success && resp.batches && resp.batches.length > 0) {
                    let opts = '<option value="">Auto (FIFO) - Recommended</option>';
                    resp.batches.forEach(function (b, i) {
                        const expiryText = b.expiry_formatted ? ' | Exp: ' + b.expiry_formatted : '';
                        opts += '<option value="' + b.id + '" data-qty="' + b.current_qty + '">' +
                            _escHtml(b.batch_number) + ' (' + b.current_qty + ' avail)' + expiryText + (i === 0 ? ' ★' : '') + '</option>';
                    });
                    $select.html(opts);
                    if (callback) callback(resp);
                } else {
                    $select.html('<option value="">No batches in this store</option>');
                    if (callback) callback({ success: false, batches: [], total_available: 0 });
                }
            },
            error: function () {
                $select.prop('disabled', false);
                $select.html('<option value="">Error loading batches</option>');
                if (callback) callback({ success: false, error: true });
            }
        });
    }

    function _removeBillItem(id) {
        if (!confirm('Remove this bill item?')) return;
        $.ajax({
            url: (_cfg.removeBillBase || '/nursing-workbench/remove-bill') + '/' + id,
            method: 'DELETE',
            headers: { 'X-CSRF-TOKEN': _csrf() },
            success: function (resp) {
                _notify('success', resp.message || 'Item removed');
                if (_isSheetMode()) _loadSheet(_patientId, _sheetDate);
                if (_billingHistoryLoaded && _billingHistoryTable) _billingHistoryTable.ajax.reload();
            },
            error: function (xhr) {
                _notify('error', (xhr.responseJSON && xhr.responseJSON.message) ? xhr.responseJSON.message : 'Failed to remove item');
            }
        });
    }

    /* ═══════════════════════════════════════════════════════════
       BILLING HISTORY
       ═══════════════════════════════════════════════════════════ */

    function _initBillingHistory(patientId) {
        if (!patientId) return;
        const now = new Date();
        const first = new Date(now.getFullYear(), now.getMonth(), 1);
        const last = new Date(now.getFullYear(), now.getMonth() + 1, 0);
        $('#bh-date-from').val(first.toISOString().split('T')[0]);
        $('#bh-date-to').val(last.toISOString().split('T')[0]);
        _loadBillingHistoryTable(patientId);
        _loadBillingHistoryStats(patientId);
        _billingHistoryLoaded = true;
    }

    function _loadBillingHistoryTable(patientId) {
        if (_billingHistoryTable) { _billingHistoryTable.destroy(); _billingHistoryTable = null; }
        _billingHistoryTable = $('#billing-history-table').DataTable({
            processing: true,
            serverSide: true,
            ajax: {
                url: (_cfg.serviceRequestsBase || '/nursing-workbench/patient') + '/' + patientId + '/service-requests',
                data: function (d) {
                    d.date_from = $('#bh-date-from').val();
                    d.date_to = $('#bh-date-to').val();
                    d.type_filter = $('#bh-type-filter').val();
                    d.billing_filter = $('#bh-billing-filter').val();
                    d.delivery_filter = $('#bh-delivery-filter').val();
                }
            },
            columns: [
                { data: 'date_formatted' }, { data: 'request_no' }, { data: 'type_badge' },
                { data: 'name' }, { data: 'requested_by' }, { data: 'price_formatted', className: 'text-right' },
                { data: 'hmo_covers_formatted', className: 'text-right text-success' },
                { data: 'payable_formatted', className: 'text-right text-primary font-weight-bold' },
                { data: 'billing_badge' }, { data: 'delivery_badge' },
                { data: 'actions', orderable: false, searchable: false }
            ],
            order: [[0, 'desc']],
            pageLength: 25,
            lengthMenu: [[10, 25, 50, -1], [10, 25, 50, 'All']],
            language: { emptyTable: 'No service requests found', processing: '<i class="mdi mdi-loading mdi-spin mdi-24px"></i>' },
            drawCallback: function () { _loadBillingHistoryStats(_patientId); }
        });
    }

    function _loadBillingHistoryStats(patientId) {
        if (!patientId) return;
        $.ajax({
            url: (_cfg.serviceRequestsBase || '/nursing-workbench/patient') + '/' + patientId + '/service-requests-stats',
            data: { date_from: $('#bh-date-from').val(), date_to: $('#bh-date-to').val() },
            success: function (res) {
                if (res.success) {
                    $('#bh-total-requests').text(res.stats.total_requests);
                    $('#bh-hmo-covered').text(res.stats.hmo_covered);
                    $('#bh-patient-payable').text(res.stats.patient_payable);
                    $('#bh-completed-count').text(res.stats.completed);
                }
            }
        });
    }

    /* ═══════════════════════════════════════════════════════════
       EVENT BINDING (delegated to #billing-kit-root)
       ═══════════════════════════════════════════════════════════ */

    function _bindEvents() {
        const $root = $('#billing-kit-root');

        // Close dropdowns on outside click
        $(document).on('click.billingKit', function (e) {
            if (!$(e.target).closest('#bk-sheet-search, #bk-sheet-search-results').length) $('#bk-sheet-search-results').hide();
            if (!$(e.target).closest('#service-search, #service-search-results').length) $('#service-search-results').hide();
            if (!$(e.target).closest('#lab-billing-search, #lab-billing-search-results').length) $('#lab-billing-search-results').hide();
            if (!$(e.target).closest('#imaging-billing-search, #imaging-billing-search-results').length) $('#imaging-billing-search-results').hide();
            if (!$(e.target).closest('#consumable-search, #consumable-search-results').length) $('#consumable-search-results').hide();
        });

        // Explicit sub-tab switching safety for both Bootstrap 4 & 5
        $root.on('click', '#billing-sub-tabs a.nav-link', function (e) {
            e.preventDefault();
            if (typeof $(this).tab === 'function') {
                $(this).tab('show');
            }
        });

        // Sheet date chips & input
        $root.on('click', '#bk-date-chips .bk-date-chip', function () {
            const newDate = $(this).data('date');
            if (!newDate || newDate === _sheetDate) return;
            _staged = {};
            _mixOpenKeys = {};
            _loadSheet(_patientId, newDate);
        });
        $root.on('change', '#bk-sheet-date', function () {
            const newDate = $(this).val();
            if (!newDate || newDate === _sheetDate) return;
            _staged = {};
            _mixOpenKeys = {};
            _loadSheet(_patientId, newDate);
        });
        $root.on('change', '#bk-sheet-store', function () {
            if (_patientId) _loadSheet(_patientId, _sheetDate);
        });
        $root.on('click', '#bk-refresh-sheet', function () {
            if (_patientId) _loadSheet(_patientId, _sheetDate);
        });

        // Filter pills
        $root.on('click', '#bk-sheet-filters .bk-filter-pill', function () {
            $('#bk-sheet-filters .bk-filter-pill').removeClass('active');
            $(this).addClass('active');
            _sheetFilter = $(this).data('filter') || 'all';
            if (_sheetFilter === 'service' && _productTypeFilter !== 'all') {
                _productTypeFilter = 'all';
                $('#bk-product-type-filter').val('all');
            }
            _renderSheetRows();
        });
        $root.on('change', '#bk-product-type-filter', function () {
            _productTypeFilter = $(this).val() || 'all';
            if (_productTypeFilter !== 'all' && _sheetFilter === 'service') {
                _sheetFilter = 'all';
                $('#bk-sheet-filters .bk-filter-pill').removeClass('active');
                $('#bk-sheet-filters .bk-filter-pill[data-filter="all"]').addClass('active');
            }
            _renderSheetRows();
            const q = ($('#bk-sheet-search').val() || '').trim();
            if (q.length >= 2) _runUnifiedSheetSearch(q);
        });

        // Unified Sheet Search
        $root.on('input', '#bk-sheet-search', function () {
            const q = $(this).val().trim();
            clearTimeout(_sheetTimer);
            if (q.length < 2) { $('#bk-sheet-search-results').hide(); return; }
            $('#bk-sheet-search-results').html('<li class="list-group-item text-muted small"><i class="mdi mdi-loading mdi-spin"></i> Searching services &amp; consumables...</li>').show();
            _sheetTimer = setTimeout(function () { _runUnifiedSheetSearch(q); }, 260);
        });

        $root.on('click', '.bk-pick-search-item', function () {
            const idx = $(this).data('idx');
            const item = _sheetSearchCache[idx];
            if (!item) return;
            $('#bk-sheet-search-results').hide();
            $('#bk-sheet-search').val('');
            const existing = _findItemByKey(item.key);
            if (!existing) _extraSearchItems.unshift(item);
            const target = existing || item;

            // Ensure the item is visible regardless of active sheet/product-type filters
            _sheetFilter = 'all';
            _productTypeFilter = 'all';
            $root.find('.bk-filter-pill').removeClass('active');
            $root.find('.bk-filter-pill[data-filter="all"]').addClass('active');
            $root.find('.bk-ptype-pill').removeClass('active');
            $root.find('.bk-ptype-pill[data-ptype="all"]').addClass('active');

            _renderSheetRows();

            const $row = $root.find('tr.bk-sheet-row').filter(function () {
                return $(this).attr('data-key') === target.key;
            }).first();
            if ($row.length) {
                $row.addClass('table-warning');
                $row[0].scrollIntoView({ behavior: 'smooth', block: 'center' });
                const $qtyInput = $row.find('.bk-step-input');
                if ($qtyInput.length && !$qtyInput.prop('readonly')) {
                    $qtyInput.focus().select();
                }
                setTimeout(function () { $row.removeClass('table-warning'); }, 3500);
            }
        });

        $root.on('click', '.bk-pin-search-item', function (e) {
            e.stopPropagation();
            const idx = $(this).data('idx');
            const item = _sheetSearchCache[idx];
            if (!item) return;
            $('#bk-sheet-search-results').hide();
            $('#bk-sheet-search').val('');
            $.ajax({
                url: _sheetItemsUrl(),
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': _csrf() },
                data: {
                    item_type: item.item_type,
                    item_id: item.item_id,
                    scope: _cfg.sheetScope || 'all',
                    group_label: item.item_type === 'service' ? 'Nursing Services' : 'Consumables & Supplies',
                },
                success: function (res) {
                    _notify('success', (res && res.message) || 'Pinned to sheet');
                    _loadSheet(_patientId, _sheetDate);
                },
                error: function (xhr) {
                    _notify('error', xhr.responseJSON?.message || 'Could not pin item');
                }
            });
        });

        // Row pin/unpin toggle
        $root.on('click', '.bk-pin-btn', function () {
            const key = $(this).data('key');
            const sheetId = $(this).data('sheet-id');
            const item = _findItemByKey(key);
            if (!item) return;
            if (sheetId) {
                $.ajax({
                    url: _sheetItemsUrl() + '/' + sheetId,
                    method: 'DELETE',
                    headers: { 'X-CSRF-TOKEN': _csrf() },
                    success: function () {
                        _notify('info', 'Removed from ward sheet');
                        _loadSheet(_patientId, _sheetDate);
                    }
                });
            } else {
                $.ajax({
                    url: _sheetItemsUrl(),
                    method: 'POST',
                    headers: { 'X-CSRF-TOKEN': _csrf() },
                    data: {
                        item_type: item.item_type,
                        item_id: item.item_id,
                        scope: _cfg.sheetScope || 'all',
                        group_label: item.group_label,
                    },
                    success: function () {
                        _notify('success', 'Pinned to ward sheet');
                        _loadSheet(_patientId, _sheetDate);
                    }
                });
            }
        });

        // Row steppers & packaging / med toggles
        $root.on('click', '.bk-step-inc', function () {
            const item = _findItemByKey($(this).data('key'));
            if (!item) return;
            const cur = _staged[item.key] ? _toNum(_staged[item.key].qty, 0) : 0;
            _setStage(item, cur + 1);
        });
        $root.on('click', '.bk-step-dec', function () {
            const item = _findItemByKey($(this).data('key'));
            if (!item) return;
            const cur = _staged[item.key] ? _toNum(_staged[item.key].qty, 0) : 0;
            _setStage(item, Math.max(0, cur - 1));
        });
        $root.on('change', '.bk-step-input', function () {
            const item = _findItemByKey($(this).data('key'));
            if (!item) return;
            _setStage(item, Math.max(0, _toNum($(this).val(), 0)));
        });
        $root.on('change', '.bk-row-pkg', function () {
            const item = _findItemByKey($(this).data('key'));
            if (!item) return;
            const cur = _staged[item.key] ? _toNum(_staged[item.key].qty, 0) : 0;
            if (cur > 0) {
                _setStage(item, cur, { packaging_id: $(this).val(), packaging_breakdown: null, pack_label: null });
            } else {
                item.default_packaging_id = $(this).val();
                _syncSheetRowDom(item.key);
            }
        });
        $root.on('click', '.bk-row-mix-btn', function () {
            const key = $(this).data('key');
            const item = _findItemByKey(key);
            _mixOpenKeys[key] = !_mixOpenKeys[key];
            const $row = $('#bk-sheet-tbody tr[data-key="' + key + '"]');
            if (_mixOpenKeys[key]) {
                if (item && $row.length && !$row.find('.bk-row-mix-slot').length) {
                    const $slot = $('<div class="mt-2 p-1 border rounded bg-light bk-row-mix-slot" data-key="' + _escHtml(key) + '"></div>');
                    const $medWrap = $row.find('.bk-row-med-wrap');
                    if ($medWrap.length) $slot.insertBefore($medWrap);
                    else $row.find('.bk-item-cell .flex-grow-1').append($slot);
                    _mountMixSlot($slot, item);
                } else {
                    _renderSheetRows();
                }
            } else {
                if (_staged[key] && _staged[key].packaging_breakdown) {
                    delete _staged[key].packaging_breakdown;
                    delete _staged[key].pack_label;
                    delete _staged[key];
                }
                $row.find('.bk-row-mix-slot').remove();
                _syncSheetRowDom(key);
            }
            _renderAccumulation();
            _renderSignBar();
        });
        $root.on('change', '.bk-row-med', function () {
            const item = _findItemByKey($(this).data('key'));
            if (!item) return;
            const cur = _staged[item.key] ? _toNum(_staged[item.key].qty, 0) : 1;
            _setStage(item, cur, { is_medication: $(this).is(':checked') });
        });
        $root.on('input', '.bk-row-dose', function () {
            const key = $(this).data('key');
            if (_staged[key]) _staged[key].dose = $(this).val();
        });

        $root.on('click', '#bk-clear-staged', function () {
            _staged = {};
            _mixOpenKeys = {};
            _renderAccumulation();
            _renderSheetRows();
            _renderSignBar();
        });
        $root.on('click', '#bk-sign-sheet-btn', _signStagedItems);

        // Legacy Service search & submit
        $root.on('input', '#service-search', function () {
            const q = $(this).val().trim();
            clearTimeout(_svcTimer);
            if (_svcXhr) { _svcXhr.abort(); _svcXhr = null; }
            if (q.length < 2) { $('#service-search-results').hide(); return; }
            $('#service-search-results').html('<li class="billing-search-no-results"><i class="mdi mdi-loading mdi-spin"></i> Searching...</li>').show();
            _svcTimer = setTimeout(function () {
                _svcXhr = $.ajax({
                    url: _cfg.searchServicesRoute,
                    data: { term: q, patient_id: _patientId || null },
                    dataType: 'json',
                    success: function (res) { _svcXhr = null; _renderSearchResults(res, $('#service-search-results'), '_bkSelectService'); }
                });
            }, 300);
        });
        $root.on('input', '#service-qty', function () { if ($('#service-id').val()) _updateServiceTotal(); });
        $root.on('submit', '#service-billing-form', function (e) {
            e.preventDefault();
            const svcId = $('#service-id').val();
            if (!svcId) { _notify('error', 'Please select a service'); return; }
            const $btn = $(this).find('button[type="submit"]');
            const orig = $btn.html();
            $btn.prop('disabled', true).html('<i class="mdi mdi-loading mdi-spin"></i> Adding...');
            $.ajax({
                url: _cfg.addServiceRoute,
                method: 'POST',
                data: {
                    patient_id: _patientId,
                    procedure_id: _cfg.procedureId || null,
                    service_id: svcId,
                    qty: parseInt($('#service-qty').val()) || 1,
                    notes: $('#service-notes').val(),
                    is_bundled: $('#service-is-bundled').is(':checked') ? 1 : 0
                },
                headers: { 'X-CSRF-TOKEN': _csrf() },
                success: function (r) {
                    $btn.prop('disabled', false).html(orig);
                    _notify('success', r.message || 'Service added');
                    $('#service-billing-form')[0].reset();
                    $('#service-id, #service-unit-price').val('0');
                    if (_isSheetMode()) _loadSheet(_patientId, _sheetDate);
                    if (_billingHistoryLoaded && _billingHistoryTable) _billingHistoryTable.ajax.reload();
                },
                error: function (xhr) {
                    $btn.prop('disabled', false).html(orig);
                    _notify('error', (xhr.responseJSON && xhr.responseJSON.message) || 'Failed to add service');
                }
            });
        });

        // Lab search & submit
        $root.on('input', '#lab-billing-search', function () {
            const q = $(this).val().trim();
            clearTimeout(_labTimer);
            if (_labXhr) { _labXhr.abort(); _labXhr = null; }
            if (q.length < 2) { $('#lab-billing-search-results').hide(); return; }
            $('#lab-billing-search-results').html('<li class="list-group-item billing-search-no-results"><i class="mdi mdi-loading mdi-spin"></i> Searching...</li>').show();
            _labTimer = setTimeout(function () {
                _labXhr = $.ajax({
                    url: _cfg.searchServicesRoute,
                    data: { term: q, patient_id: _patientId || null, category_id: _cfg.investigationCategoryId || '' },
                    dataType: 'json',
                    success: function (res) { _labXhr = null; _renderSearchResults(res, $('#lab-billing-search-results'), '_bkSelectLabBilling'); }
                });
            }, 300);
        });
        $root.on('submit', '#lab-billing-form', function (e) {
            e.preventDefault();
            const svcId = $('#lab-billing-id').val();
            if (!svcId) { _notify('error', 'Please select a lab service'); return; }
            const $btn = $(this).find('button[type="submit"]');
            const orig = $btn.html();
            $btn.prop('disabled', true).html('<i class="mdi mdi-loading mdi-spin"></i> Processing...');
            $.ajax({
                url: _cfg.addLabRoute,
                method: 'POST',
                data: {
                    patient_id: _patientId,
                    procedure_id: _cfg.procedureId || null,
                    service_id: svcId,
                    note: $('#lab-billing-notes').val(),
                    notes: $('#lab-billing-notes').val(),
                    is_bundled: $('#lab-is-bundled').is(':checked') ? 1 : 0
                },
                headers: { 'X-CSRF-TOKEN': _csrf() },
                success: function (r) {
                    $btn.prop('disabled', false).html(orig);
                    _notify('success', r.message || 'Lab request created');
                    $('#lab-billing-form')[0].reset();
                    $('#lab-billing-id').val('');
                    if (_isSheetMode()) _loadSheet(_patientId, _sheetDate);
                    if (_billingHistoryLoaded && _billingHistoryTable) _billingHistoryTable.ajax.reload();
                },
                error: function (xhr) {
                    $btn.prop('disabled', false).html(orig);
                    _notify('error', (xhr.responseJSON && xhr.responseJSON.message) || 'Failed to create lab request');
                }
            });
        });

        // Imaging search & submit
        $root.on('input', '#imaging-billing-search', function () {
            const q = $(this).val().trim();
            clearTimeout(_imgTimer);
            if (_imgXhr) { _imgXhr.abort(); _imgXhr = null; }
            if (q.length < 2) { $('#imaging-billing-search-results').hide(); return; }
            $('#imaging-billing-search-results').html('<li class="list-group-item billing-search-no-results"><i class="mdi mdi-loading mdi-spin"></i> Searching...</li>').show();
            _imgTimer = setTimeout(function () {
                _imgXhr = $.ajax({
                    url: _cfg.searchServicesRoute,
                    data: { term: q, patient_id: _patientId || null, category_id: _cfg.imagingCategoryId || '' },
                    dataType: 'json',
                    success: function (res) { _imgXhr = null; _renderSearchResults(res, $('#imaging-billing-search-results'), '_bkSelectImagingBilling'); }
                });
            }, 300);
        });
        $root.on('submit', '#imaging-billing-form', function (e) {
            e.preventDefault();
            const svcId = $('#imaging-billing-id').val();
            if (!svcId) { _notify('error', 'Please select an imaging service'); return; }
            const $btn = $(this).find('button[type="submit"]');
            const orig = $btn.html();
            $btn.prop('disabled', true).html('<i class="mdi mdi-loading mdi-spin"></i> Processing...');
            $.ajax({
                url: _cfg.addImagingRoute,
                method: 'POST',
                data: {
                    patient_id: _patientId,
                    procedure_id: _cfg.procedureId || null,
                    service_id: svcId,
                    note: $('#imaging-billing-notes').val(),
                    notes: $('#imaging-billing-notes').val(),
                    is_bundled: $('#imaging-is-bundled').is(':checked') ? 1 : 0
                },
                headers: { 'X-CSRF-TOKEN': _csrf() },
                success: function (r) {
                    $btn.prop('disabled', false).html(orig);
                    _notify('success', r.message || 'Imaging request created');
                    $('#imaging-billing-form')[0].reset();
                    $('#imaging-billing-id').val('');
                    if (_isSheetMode()) _loadSheet(_patientId, _sheetDate);
                    if (_billingHistoryLoaded && _billingHistoryTable) _billingHistoryTable.ajax.reload();
                },
                error: function (xhr) {
                    $btn.prop('disabled', false).html(orig);
                    _notify('error', (xhr.responseJSON && xhr.responseJSON.message) || 'Failed to create imaging request');
                }
            });
        });

        // Legacy Consumable events (Procedure bundle mode)
        $root.on('change', '#consumable-store', function () {
            const storeId = $(this).val();
            if (storeId) {
                $('#consumable-store-placeholder').hide();
                $('#consumable-store-info').show();
                const productId = $('#consumable-id').val();
                if (productId) {
                    _updateConsumableStockDisplay();
                    _fetchBatchesForSelect(productId, storeId, '#consumable-batch-select');
                    $.get('/nursing-workbench/products/' + productId + '/stock/' + storeId, function (resp) {
                        if (resp && resp.success && resp.price !== undefined) {
                            const meta = $('#consumable-id').data('item-meta') || {};
                            meta.store_unit_price = _toNum(resp.price, meta.store_unit_price || 0);
                            meta.global_price = _toNum(resp.global_price ?? resp.price, meta.global_price || 0);
                            meta.has_store_price = !!resp.has_store_price;
                            $('#consumable-id').data('item-meta', meta);
                            _syncTabbedConsumableModeDisplay();
                        }
                    });
                }
            } else {
                $('#consumable-store-placeholder').show();
                $('#consumable-store-info').hide();
                $('#consumable-batch-select').html('<option value="">-- Select store first --</option>');
            }
        });
        $root.on('change', '#consumable-product-type', function () {
            const q = ($('#consumable-search').val() || '').trim();
            if (q.length >= 2) $('#consumable-search').trigger('input');
        });
        $root.on('input', '#consumable-search', function () {
            const q = $(this).val().trim();
            const storeId = $('#consumable-store').val();
            const productType = $('#consumable-product-type').val() || '';
            clearTimeout(_conTimer);
            if (_conXhr) { _conXhr.abort(); _conXhr = null; }
            if (q.length < 2) { $('#consumable-search-results').hide(); return; }
            $('#consumable-search-results').html('<li class="list-group-item billing-search-no-results"><i class="mdi mdi-loading mdi-spin"></i> Searching...</li>').show();
            _conTimer = setTimeout(function () {
                _conXhr = $.ajax({
                    url: _cfg.searchProductsRoute,
                    data: { term: q, store_id: storeId, patient_id: _patientId || null, product_type: productType },
                    dataType: 'json',
                    success: function (res) { _conXhr = null; _renderSearchResults(res, $('#consumable-search-results'), '_bkSelectConsumable'); }
                });
            }, 300);
        });
        $root.on('change', '#consumable-packaging', _updateConsumableBaseEquiv);
        $root.on('input', '#consumable-quantity', _updateConsumableBaseEquiv);
        $root.on('change', '#consumable-is-medication', function () {
            if ($(this).is(':checked')) $('#consumable-dose-section').slideDown();
            else $('#consumable-dose-section').slideUp();
            _syncTabbedConsumableModeDisplay();
        });
        $root.on('submit', '#consumable-billing-form', function (e) {
            e.preventDefault();
            const productId = $('#consumable-id').val();
            const storeId = $('#consumable-store').val();
            if (!productId || !storeId) { _notify('error', 'Select product and store'); return; }
            const qty = $('#consumable-quantity').val();
            const batchId = $('#consumable-batch-select').val();
            const packagingId = $('#consumable-packaging').val();
            const isMed = $('#consumable-is-medication').is(':checked');
            const packApi = $('#consumable-pack-stepper').data('pack-stepper-api');
            const pState = packApi ? packApi.getState() : null;
            const useBreakdown = !packagingId && pState && Array.isArray(pState.breakdown) && pState.breakdown.length > 0;

            const $btn = $(this).find('button[type="submit"]');
            const orig = $btn.html();
            $btn.prop('disabled', true).html('<i class="mdi mdi-loading mdi-spin"></i> Adding...');

            $.ajax({
                url: _cfg.addConsumableRoute,
                method: 'POST',
                data: {
                    patient_id: _patientId,
                    procedure_id: _cfg.procedureId || null,
                    store_id: storeId,
                    product_id: productId,
                    batch_id: batchId,
                    qty: qty,
                    packaging_id: useBreakdown ? null : packagingId,
                    packaging_breakdown: useBreakdown ? pState.breakdown : null,
                    is_medication: isMed ? 1 : 0,
                    dose: isMed ? $('#consumable-dose').val() : null,
                    is_bundled: $('#consumable-is-bundled').is(':checked') ? 1 : 0
                },
                headers: { 'X-CSRF-TOKEN': _csrf() },
                success: function (r) {
                    $btn.prop('disabled', false).html(orig);
                    _notify('success', r.message || 'Consumable added');
                    $('#consumable-billing-form')[0].reset();
                    $('#consumable-dose-section').hide();
                    $('#consumable-pack-stepper-wrap').hide();
                    $('#consumable-pack-stepper').empty().removeData('pack-stepper-api');
                    $('#consumable-base-equiv').hide();
                    $('#consumable-id').val('');
                    $('#consumable-selected-stock').hide();
                    if (_isSheetMode()) _loadSheet(_patientId, _sheetDate);
                    if (_billingHistoryLoaded && _billingHistoryTable) _billingHistoryTable.ajax.reload();
                },
                error: function (xhr) {
                    $btn.prop('disabled', false).html(orig);
                    _notify('error', (xhr.responseJSON && xhr.responseJSON.message) || 'Failed to add consumable');
                }
            });
        });

        // Rich signature details modal on pill click
        $root.on('click', '.bk-signed-tag', function (e) {
            if ($(e.target).closest('.bk-remove-bill-btn').length) return;
            const billId = $(this).data('bill-id');
            if (billId) _openSignatureDetailsModal(billId);
        });

        // Remove bill item (both sheet undo and history table action)
        $root.on('click', '.bk-remove-bill-btn', function (e) {
            e.stopPropagation();
            _removeBillItem($(this).data('id'));
        });

        // Daily Bed Billing Pause / Resume / Drop Today / History
        $root.on('click', '#bk-bed-pause-btn', function () {
            _bedPausePromptOpen = true;
            _renderBedBillingCard();
            $('#bk-bed-pause-reason').focus();
        });
        $root.on('click', '#bk-bed-cancel-pause', function () {
            _bedPausePromptOpen = false;
            _renderBedBillingCard();
        });
        $root.on('click', '.bk-pause-preset', function () {
            $('#bk-bed-pause-reason').val($(this).data('reason') || '');
        });
        $root.on('click', '#bk-bed-confirm-pause', function () {
            if (!_bedBilling || !_bedBilling.admission_id) return;
            const $btn = $(this).prop('disabled', true);
            const reason = ($('#bk-bed-pause-reason').val() || '').trim();
            $.ajax({
                url: _bedAdmissionBase() + '/' + _bedBilling.admission_id + '/bed-billing/toggle-pause',
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': _csrf() },
                data: { paused: 1, reason: reason },
                success: function (res) {
                    _bedPausePromptOpen = false;
                    if (res && res.bed_billing) {
                        _bedBilling = res.bed_billing;
                        if (_sheet) _sheet.bed_billing = _bedBilling;
                        _renderBedBillingCard();
                    }
                    _notify('success', (res && res.message) || 'Auto-billing paused');
                },
                error: function (xhr) {
                    $btn.prop('disabled', false);
                    _notify('error', (xhr.responseJSON && xhr.responseJSON.message) || 'Failed to pause auto-billing');
                }
            });
        });
        $root.on('click', '#bk-bed-resume-btn', function () {
            if (!_bedBilling || !_bedBilling.admission_id) return;
            const $btn = $(this).prop('disabled', true);
            $.ajax({
                url: _bedAdmissionBase() + '/' + _bedBilling.admission_id + '/bed-billing/toggle-pause',
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': _csrf() },
                data: { paused: 0 },
                success: function (res) {
                    if (res && res.bed_billing) {
                        _bedBilling = res.bed_billing;
                        if (_sheet) _sheet.bed_billing = _bedBilling;
                        _renderBedBillingCard();
                    }
                    _notify('success', (res && res.message) || 'Auto-billing resumed');
                },
                error: function (xhr) {
                    $btn.prop('disabled', false);
                    _notify('error', (xhr.responseJSON && xhr.responseJSON.message) || 'Failed to resume auto-billing');
                }
            });
        });
        $root.on('click', '#bk-bed-bill-today-btn', function () {
            if (!_bedBilling || !_bedBilling.admission_id) return;
            const $btn = $(this);
            const orig = $btn.html();
            $btn.prop('disabled', true).html('<i class="mdi mdi-loading mdi-spin"></i> Posting...');
            $.ajax({
                url: _bedAdmissionBase() + '/' + _bedBilling.admission_id + '/bed-billing/bill-today',
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': _csrf() },
                success: function (res) {
                    if (res && res.bed_billing) {
                        _bedBilling = res.bed_billing;
                        if (_sheet) _sheet.bed_billing = _bedBilling;
                    }
                    if (_isSheetMode()) _loadSheet(_patientId, _sheetDate);
                    else _renderBedBillingCard();
                    if (_billingHistoryLoaded && _billingHistoryTable) _billingHistoryTable.ajax.reload(null, false);
                    _notify('success', (res && res.message) || 'Today\'s bed charge posted');
                },
                error: function (xhr) {
                    $btn.prop('disabled', false).html(orig);
                    _notify('error', (xhr.responseJSON && xhr.responseJSON.message) || 'Failed to post today\'s bed bill');
                }
            });
        });
        $root.on('click', '#bk-bed-history-toggle', function () {
            _bedHistoryExpanded = !_bedHistoryExpanded;
            _renderBedBillingCard();
        });

        // Discard unbilled clinical request
        $root.on('click', '.discard-request-btn', function () {
            const id = $(this).data('id');
            const type = $(this).data('type');
            if (!confirm('Discard this unbilled request?')) return;

            let url = '';
            if (type === 'lab') url = '/lab-workbench/lab-service-requests/' + id;
            else if (type === 'imaging') url = '/imaging-workbench/imaging-service-requests/' + id;
            else if (type === 'product') url = '/product-requests/' + id;
            else return;

            const $btn = $(this);
            const origHtml = $btn.html();
            $btn.prop('disabled', true).html('<i class="mdi mdi-loading mdi-spin"></i>');

            $.ajax({
                url: url,
                method: 'DELETE',
                headers: { 'X-CSRF-TOKEN': _csrf() },
                success: function (resp) {
                    _notify('success', resp.message || 'Request discarded');
                    if (_isSheetMode()) _loadSheet(_patientId, _sheetDate);
                    if (_billingHistoryLoaded && _billingHistoryTable) _billingHistoryTable.ajax.reload(null, false);
                },
                error: function (xhr) {
                    $btn.prop('disabled', false).html(origHtml);
                    _notify('error', (xhr.responseJSON && xhr.responseJSON.message) ? xhr.responseJSON.message : 'Failed to discard request');
                }
            });
        });

        // History filters
        $root.on('change', '#bh-date-from, #bh-date-to, #bh-type-filter, #bh-billing-filter, #bh-delivery-filter', function () {
            if (_billingHistoryTable) _billingHistoryTable.ajax.reload();
        });
        $root.on('click', '#bh-clear-filters', function () {
            const now = new Date();
            const first = new Date(now.getFullYear(), now.getMonth(), 1);
            const last = new Date(now.getFullYear(), now.getMonth() + 1, 0);
            $('#bh-date-from').val(first.toISOString().split('T')[0]);
            $('#bh-date-to').val(last.toISOString().split('T')[0]);
            $('#bh-type-filter, #bh-billing-filter, #bh-delivery-filter').val('');
            if (_billingHistoryTable) _billingHistoryTable.ajax.reload();
        });
    }

    /* ═══════════════════════════════════════════════════════════
       PUBLIC API
       ═══════════════════════════════════════════════════════════ */

    return {
        init: function (config) {
            _cfg = config || {};
            const $root = $('#billing-kit-root');
            if (!$root.length) { console.error('BillingKit: #billing-kit-root not found.'); return; }

            $root.html(_buildHtml());
            _bindEvents();

            $('a[href="#billing-history"]').on('shown.bs.tab', function () {
                if (!_billingHistoryLoaded && _patientId) {
                    _initBillingHistory(_patientId);
                }
            });
        },

        setPatient: function (patientId) {
            _patientId = patientId;
            _billingHistoryLoaded = false;
            _billingHistoryTable = null;
            _staged = {};
            _mixOpenKeys = {};
            _productTypeFilter = 'all';
            $('#bk-product-type-filter').val('all');
            _extraSearchItems = [];
            _sheet = null;
            _sheetDate = null;
            _bedBilling = null;
            _bedHistoryExpanded = false;
            _bedPausePromptOpen = false;
            _renderBedBillingCard();

            if (_isSheetMode()) {
                _loadSheet(patientId);
            } else {
                _loadBedStatus(patientId);
            }
            if ($('#billing-history').hasClass('active')) {
                _initBillingHistory(patientId);
            }
        },

        refresh: function () {
            if (_patientId) {
                if (_isSheetMode()) _loadSheet(_patientId, _sheetDate);
                else _loadBedStatus(_patientId);
                if (_billingHistoryLoaded && _billingHistoryTable) _billingHistoryTable.ajax.reload(null, false);
            }
        }
    };

})(jQuery);

/* Shared Receipt Preview Modal Handlers */
$(document).on('click', '.receipt-modal-tab', function (e) {
    e.preventDefault();
    const format = $(this).data('format');

    $('.receipt-modal-tab').removeClass('active');
    $(this).addClass('active');

    if (format === 'a4') {
        $('#modal-receipt-a4').show();
        $('#modal-receipt-thermal').hide();
    } else {
        $('#modal-receipt-a4').hide();
        $('#modal-receipt-thermal').show();
    }
});

$(document).on('click', '#modal-print-a4', function (e) {
    e.preventDefault();
    printSharedReceiptContent('modal-receipt-a4');
});

$(document).on('click', '#modal-print-thermal', function (e) {
    e.preventDefault();
    printSharedReceiptContent('modal-receipt-thermal');
});

function printSharedReceiptContent(elementId) {
    const $el = $(`#${elementId}`);
    if (!$el.length) return;
    const content = $el.html();
    if (!content || !content.trim()) return;

    const printWindow = window.open('', '_blank', 'height=700,width=480');
    if (!printWindow) {
        alert('Please allow popups to print receipt');
        return;
    }
    printWindow.document.open();
    if (content.indexOf('<!DOCTYPE') !== -1 || content.indexOf('<html') !== -1) {
        printWindow.document.write(content);
    } else {
        printWindow.document.write('<!DOCTYPE html><html><head><title>Receipt</title>');
        printWindow.document.write('<style>');
        printWindow.document.write('* { box-sizing: border-box; }');
        printWindow.document.write('@page { margin: 0; size: auto; }');
        printWindow.document.write('html, body { font-family: "Consolas", "Liberation Mono", monospace, Arial, sans-serif; padding: 2mm 3mm; margin: 0; width: 100%; }');
        printWindow.document.write('table { width: 100%; border-collapse: collapse; }');
        printWindow.document.write('th, td { padding: 6px 8px; text-align: left; border-bottom: 1px solid #ddd; }');
        printWindow.document.write('.text-center { text-align: center; }');
        printWindow.document.write('.text-right, .text-end { text-align: right; }');
        printWindow.document.write('.font-weight-bold, .fw-bold { font-weight: bold; }');
        printWindow.document.write('@media print { body { padding: 2mm 3mm !important; margin: 0 !important; width: 100% !important; } }');
        printWindow.document.write('</style>');
        printWindow.document.write('</head><body>');
        printWindow.document.write(content);
        printWindow.document.write('</body></html>');
    }
    printWindow.document.close();
    printWindow.focus();
    setTimeout(function () {
        printWindow.print();
        setTimeout(function () { printWindow.close(); }, 500);
    }, 250);
}
