window.WORKBENCH_CONFIG = window.WORKBENCH_CONFIG || {
    csrf: document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '',
    baseUrl: '',
    routes: {}
};

window.wbUrl = function(path) {
    var base = (window.WORKBENCH_CONFIG && window.WORKBENCH_CONFIG.baseUrl) ? window.WORKBENCH_CONFIG.baseUrl : '';
    base = base.replace(/\/$/, '');
    var cleanPath = (path || '').replace(/^\//, '');
    return base ? (base + '/' + cleanPath) : ('/' + cleanPath);
};

window.wbRoute = function(name, fallbackPath) {
    if (window.WORKBENCH_CONFIG && window.WORKBENCH_CONFIG.routes) {
        if (window.WORKBENCH_CONFIG.routes[name]) {
            return window.WORKBENCH_CONFIG.routes[name];
        }
        var dotKey = name.replace(/_/g, '.');
        if (window.WORKBENCH_CONFIG.routes[dotKey]) {
            return window.WORKBENCH_CONFIG.routes[dotKey];
        }
        var underscoreKey = name.replace(/\./g, '_');
        if (window.WORKBENCH_CONFIG.routes[underscoreKey]) {
            return window.WORKBENCH_CONFIG.routes[underscoreKey];
        }
    }
    return window.wbUrl(fallbackPath || '');
};

window.openModalSafely = function(target) {
    var $el = $(target);
    if (!$el.length) return;
    var el = $el[0];

    if (typeof bootstrap !== 'undefined' && bootstrap && typeof bootstrap.Modal === 'function' && typeof bootstrap.Modal.getInstance === 'function') {
        try {
            var bsInst = bootstrap.Modal.getInstance(el) || new bootstrap.Modal(el);
            if (bsInst && typeof bsInst.show === 'function') {
                bsInst.show();
                return;
            }
        } catch (e) {
            console.warn('BS5 modal show failed, falling back to jQuery:', e);
        }
    }

    if (typeof $.fn.modal === 'function') {
        try {
            $el.modal('show');
            return;
        } catch (e) {
            console.warn('jQuery modal show failed:', e);
        }
    }
};

window.closeModalSafely = function(target) {
    var $el = $(target);
    if (!$el.length) return;
    var el = $el[0];

    if (typeof bootstrap !== 'undefined' && bootstrap && typeof bootstrap.Modal === 'function' && typeof bootstrap.Modal.getInstance === 'function') {
        try {
            var bsInst = bootstrap.Modal.getInstance(el);
            if (bsInst && typeof bsInst.hide === 'function') {
                bsInst.hide();
                return;
            }
        } catch (e) {}
    }

    if (typeof $.fn.modal === 'function') {
        try {
            $el.modal('hide');
            return;
        } catch (e) {}
    }
};

window.escapeHtml = window.escapeHtml || function(str) {
    if (str === null || str === undefined) return '';
    return String(str)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#039;');
};

window.CoreHealth = window.CoreHealth || {};

window.CoreHealth.paymentMethodLabels = {
    'CASH': 'Cash',
    'POS': 'POS',
    'TRANSFER': 'Bank Transfer',
    'BANK_TRANSFER': 'Bank Transfer',
    'MOBILE': 'Mobile Money',
    'BILL_TO_STAFF': 'Bill to Staff',
    'BILL_TO_ORGANIZATION': 'Bill to Organization',
    'ACCOUNT': 'Patient Account',
    'DEPOSIT': 'Patient Deposit',
    'ACC_DEPOSIT': 'Account Deposit',
    'ACC_WITHDRAW': 'Patient Account',
    'ACC_ADJUSTMENT': 'Account Adjustment',
    'SPLIT': 'Split Payment',
    'CHEQUE': 'Cheque',
    'TELLER': 'Teller'
};

window.CoreHealth.formatMethodName = function(method) {
    if (!method) return 'Unknown';
    var upper = String(method).toUpperCase().trim();
    if (window.CoreHealth.paymentMethodLabels[upper]) {
        return window.CoreHealth.paymentMethodLabels[upper];
    }
    return upper.replace(/_/g, ' ').toLowerCase().replace(/\b\w/g, function(l) { return l.toUpperCase(); });
};

window.CoreHealth.formatPaymentMethod = function(tx) {
    if (!tx) return 'Unknown';
    if (tx.is_split_payment && tx.splits && tx.splits.length) {
        return 'Split: ' + tx.splits.map(function(s) {
            var m = window.CoreHealth.formatMethodName(s.payment_method);
            var bank = (s.bank_name && !['CASH', 'DEPOSIT', 'ACCOUNT', 'ACC_DEPOSIT', 'ACC_WITHDRAW'].includes(String(s.payment_method || '').toUpperCase()))
                ? ' (' + s.bank_name + ')'
                : '';
            var amt = parseFloat(s.amount || 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
            return m + bank + ' ₦' + amt;
        }).join(' + ');
    }
    var m = tx.payment_method || tx.payment_type || 'Unknown';
    var display = window.CoreHealth.formatMethodName(m);
    if (tx.bank_name && !['CASH', 'DEPOSIT', 'ACCOUNT', 'ACC_DEPOSIT', 'ACC_WITHDRAW'].includes(String(m).toUpperCase())) {
        display += ' - ' + tx.bank_name;
    }
    return display;
};

window.CoreHealth.getItemDisplayName = function(item) {
    if (!item) return 'Unknown Item';
    if (item.is_free_form && item.free_form_name) {
        return item.free_form_name;
    }
    if (item.service && item.service.service_name) {
        return item.service.service_name;
    }
    if (item.product && item.product.product_name) {
        return item.product.product_name;
    }
    return item.service_name || item.product_name || item.name || 'Custom Item';
};

// =========================================================================
// UNIVERSAL WORKBENCH DRAWER CLOSE CONTROLLER
// Handles close buttons on all queue, reports, and overlay drawers across all workbenches:
// Reception, Maternity, Nursing, Pharmacy, Billing, Lab, Imaging, Surgery.
// =========================================================================
$(function() {
    $(document).on('click', '.btn-close-queue, #btn-close-queue, #btn-close-reports, #btn-close-pharmacy-reports, #btn-close-nursing-reports, #btn-close-ward-dashboard, #btn-close-appointments-view, #btn-close-hmo-validation, [data-dismiss="queue-view"]', function(e) {
        var $btn = $(this);
        var btnId = $btn.attr('id') || '';

        // 1. Resolve target drawer
        var $pane = $btn.closest('.queue-view, .workbench-queue-view, [id$="-view"]');
        if (!$pane.length) {
            if (btnId === 'btn-close-reports' || btnId === 'btn-close-pharmacy-reports' || btnId === 'btn-close-nursing-reports') {
                $pane = $('#reports-view, #pharmacy-reports-view, #nursing-reports-view');
            } else if (btnId === 'btn-close-ward-dashboard') {
                $pane = $('#ward-dashboard-view');
            } else if (btnId === 'btn-close-hmo-validation') {
                $pane = $('#hmo-validation-view');
            } else if (btnId === 'btn-close-appointments-view') {
                $pane = $('#appointments-view, #appointments-calendar-view');
            } else {
                $pane = $('#queue-view');
            }
        }

        // 2. Hide and deactivate drawer
        if ($pane && $pane.length) {
            $pane.removeClass('active').hide().css('display', '');
        }

        // Deactivate all queue selection pills
        $('.queue-item').removeClass('active');

        // 3. Trigger module-specific teardown if available
        if (typeof window.hideQueue === 'function' && (btnId === 'btn-close-queue' || $btn.hasClass('btn-close-queue'))) {
            try { window.hideQueue(); } catch (err) {}
        }
        if (typeof window.hideReports === 'function' && (btnId === 'btn-close-reports' || btnId === 'btn-close-pharmacy-reports')) {
            try { window.hideReports(); } catch (err) {}
        }
        if (typeof window.hidePharmacyReports === 'function' && btnId === 'btn-close-pharmacy-reports') {
            try { window.hidePharmacyReports(); } catch (err) {}
        }

        // 4. Restore workspace visibility based on patient selection state
        var curPatient = window.currentPatient || window.currentPatientId;
        if (curPatient) {
            $('#patient-header').removeClass('d-none hidden').css('display', '').addClass('active').show();
            $('#workspace-content').removeClass('d-none hidden').css('display', '').addClass('active').show();
            $('#empty-state').hide();
        } else {
            $('#patient-header').removeClass('active').hide();
            $('#workspace-content').removeClass('active').hide();
            $('#empty-state').show();
        }

        // 5. Mobile responsive restore
        if (window.innerWidth < 768) {
            $('#main-workspace').removeClass('active');
            $('#left-panel').removeClass('hidden');
        }
    });
});

window.renderPatientAdmissionBadge = function(patient) {
    if (!patient || !patient.admission) return '';
    window.CoreHealth._currentPatientHeaderData = patient;
    var adm = patient.admission;
    var esc = window.escapeHtml;
    var inner = '';
    if (adm.bed_label) {
        var pauseBadge = adm.auto_bed_billing_paused ? ' <span class="text-warning fw-bold">· Paused</span>' : '';
        var daysLabel = adm.days_admitted ? (' · Day ' + adm.days_admitted) : '';
        inner = '<button type="button" id="patient-meta-bed-badge-btn" class="btn btn-sm p-0 border-0 bg-transparent text-start d-inline-flex align-items-center gap-1" style="cursor:pointer;" title="View days stayed, bills so far & bed details">' +
            '<i class="mdi mdi-bed text-success"></i>' +
            '<span class="badge bg-success text-white">' + esc(adm.bed_label) + esc(daysLabel) + '</span>' +
            pauseBadge +
            '<i class="mdi mdi-chevron-down opacity-75"></i>' +
            '</button>';
    } else {
        inner = '<button type="button" id="patient-meta-bed-badge-btn" class="btn btn-sm p-0 border-0 bg-transparent text-start d-inline-flex align-items-center gap-1" style="cursor:pointer;" title="View admission details & bills so far">' +
            '<i class="mdi mdi-bed-outline text-warning"></i>' +
            '<span class="badge bg-warning text-dark">Pending Bed' + (adm.ward_name ? (' (' + esc(adm.ward_name) + ')') : '') + '</span>' +
            '<i class="mdi mdi-chevron-down opacity-75"></i>' +
            '</button>';
    }
    return '<div class="patient-meta-item" id="patient-meta-bed-badge">' + inner + '</div>';
};

(function($) {
    var _ovPatient = null;
    var _ovOpts = {};
    var _ovData = null;

    function _money(v) {
        var n = parseFloat(v) || 0;
        return '₦' + n.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }

    function _csrf() {
        return (window.WORKBENCH_CONFIG && window.WORKBENCH_CONFIG.csrf)
            || $('meta[name="csrf-token"]').attr('content')
            || '';
    }

    function _notify(ok, msg) {
        if (typeof toastr !== 'undefined') {
            toastr[ok ? 'success' : 'error'](msg);
        } else {
            alert(msg);
        }
    }

    function _renderOverview(res) {
        _ovData = res || {};
        var adm = res.admission || (_ovPatient && _ovPatient.admission) || {};
        var stay = res.stay_summary || {};
        var bed = res.bed_billing || {};

        var status = adm.status || 'admitted';
        var statusText = 'Admitted';
        var statusCls = 'badge bg-success text-white';
        if (adm.discharged) {
            statusText = 'Discharged';
            statusCls = 'badge bg-secondary text-white';
        } else if (status === 'discharge_requested' || status === 'discharge_checklist') {
            statusText = 'Discharge Requested';
            statusCls = 'badge bg-warning text-dark';
        } else if (!adm.bed_id) {
            statusText = 'Pending Bed';
            statusCls = 'badge bg-warning text-dark';
        }

        $('#aov-status-badge').attr('class', statusCls).text(statusText);
        $('#aov-ward').text(adm.ward_name || adm.preferred_ward_name || bed.ward_name || 'Unassigned');
        var bedText = adm.bed_name || bed.bed_name || 'Pending Bed';
        if ((bed.daily_rate_payable || adm.daily_rate || 0) > 0) {
            bedText += ' · ' + _money(bed.daily_rate_payable || adm.daily_rate) + '/day';
        }
        $('#aov-bed').text(bedText);
        $('#aov-admit-date').text(adm.admitted_at_label || bed.admit_at_label || adm.admitted_date || 'N/A');
        $('#aov-doctor').text(adm.doctor_name || 'Attending Team');
        $('#aov-reason').text(adm.reason || 'N/A');

        var daysStayed = bed.days_admitted || stay.days_stayed || adm.days_admitted || 1;
        var daysBilled = bed.days_billed || 0;
        var pct = bed.progress_percent || 0;
        $('#aov-days-stayed').text(daysStayed + (daysStayed === 1 ? ' day' : ' days'));
        $('#aov-days-billed').text(daysBilled + ' / ' + daysStayed);
        $('#aov-daily-rate').text(_money(bed.daily_rate_payable || adm.daily_rate || 0));
        $('#aov-bed-progress-bar').css('width', Math.min(100, Math.max(0, pct)) + '%');
        $('#aov-next-drop').text(bed.next_drop_label || (adm.bed_id ? 'Auto-billing runs daily after midnight.' : 'Assign a bed to start daily bed billing.'));

        var $abBadge = $('#aov-autobill-badge');
        if (!adm.bed_id) {
            $abBadge.attr('class', 'badge bg-secondary text-white').text('No Bed Assigned');
        } else if (bed.is_paused || adm.auto_bed_billing_paused) {
            $abBadge.attr('class', 'badge bg-warning text-dark').text('Auto-Billing PAUSED');
        } else if (bed.today_billed) {
            $abBadge.attr('class', 'badge bg-success text-white').text('Auto-Billing ON · Today Billed');
        } else {
            $abBadge.attr('class', 'badge bg-info text-white').text(bed.status_label || 'Auto-Billing ON · Today Pending');
        }

        // Stay Folio Totals (canonical sync with HMO & Ops Audit)
        $('#aov-total-gross').text(_money(stay.gross_total || 0));
        $('#aov-total-hmo').text(_money(stay.hmo_covered || 0));
        $('#aov-total-paid').text(_money(stay.paid_total || 0));
        $('#aov-balance-due').text(_money(stay.balance_due || 0));
        $('#aov-cat-beds').text(_money(stay.bed_total || 0));
        $('#aov-cat-services').text(_money(stay.services_total || 0));
        $('#aov-cat-consumables').text(_money(stay.consumables_total || 0));
        $('#aov-cat-orders').text(_money(stay.clinical_orders_total || 0));
        var disc = parseFloat(stay.discount_total || 0) || 0;
        $('#aov-discount-chip').toggle(disc > 0);
        $('#aov-total-discount').text('-' + _money(disc));

        var itemCount = stay.total_items_count || 0;
        var unpaidCount = stay.unpaid_items_count || 0;
        $('#aov-items-count').text(itemCount + ' item(s)' + (unpaidCount > 0 ? (' · ' + unpaidCount + ' unpaid') : ''));

        var signoff = res.release_signoff || {};
        if (signoff.signed_off) {
            $('#aov-signoff-meta').text((signoff.by_name || 'Clinician') + (signoff.at_label ? (' · ' + signoff.at_label) : '') + ' — Reason: ' + (signoff.reason || 'Signed off') + (signoff.unpaid_balance !== null && signoff.unpaid_balance !== undefined ? (' (Balance at release: ' + _money(signoff.unpaid_balance) + ')') : ''));
            $('#aov-signoff-alert').show();
        } else {
            $('#aov-signoff-alert').hide();
        }

        var hc = res.hmo_claims || {};
        if (hc.total_items > 0) {
            $('#aov-hmo-strip').html(
                '<strong><i class="mdi mdi-shield-check text-success"></i> HMO Claims (' + window.escapeHtml(hc.hmo_name || 'HMO') + ', ' + hc.total_items + ' items):</strong> ' +
                '<span class="text-success ms-1">Approved ' + _money(hc.approved) + '</span> · ' +
                '<span class="text-warning ms-1">Pending ' + _money(hc.pending) + '</span> · ' +
                '<span class="text-danger ms-1">Rejected ' + _money(hc.rejected) + '</span>' +
                (hc.awaiting_code > 0 ? (' · <span class="text-primary ms-1">Awaiting Code ' + _money(hc.awaiting_code) + '</span>') : '') +
                (hc.express > 0 ? (' · <span class="text-info ms-1">Express ' + _money(hc.express) + '</span>') : '')
            ).show();
        } else {
            $('#aov-hmo-strip').hide().empty();
        }

        $('#aov-full-breakdown-wrap').hide().empty();
        $('#aov-toggle-full-breakdown-btn').toggle(!!adm.id).html('<i class="mdi mdi-format-list-bulleted"></i> Full Breakdown (Categories &amp; Day Timeline)');
        $('#aov-print-bill-btn').toggle(!!adm.id);

        // Contextual nurse/midwife controls
        var allow = !!_ovOpts.allowControls;
        $('#aov-pause-reason-box').hide();
        $('#aov-pause-reason-input').val('');
        if (allow && adm.id && !adm.discharged) {
            $('#aov-bed-billing-actions').show();
            $('#aov-toggle-pause-btn')
                .toggle(!!bed.can_toggle_pause)
                .html(bed.is_paused ? '<i class="mdi mdi-play-circle-outline"></i> Resume Auto-Bill' : '<i class="mdi mdi-pause-circle-outline"></i> Pause Auto-Bill')
                .attr('class', bed.is_paused ? 'btn btn-xs btn-outline-success' : 'btn btn-xs btn-outline-warning');
            $('#aov-bill-today-btn').toggle(!!bed.can_bill_today);
        } else {
            $('#aov-bed-billing-actions').hide();
        }

        $('#aov-open-billing-btn').toggle(!!(_ovOpts.onOpenBilling));

        var hasBed = !!adm.bed_id;
        var isDischReq = status === 'discharge_requested' || status === 'discharge_checklist';
        $('#aov-assign-bed-btn').toggle(allow && !!adm.id && !adm.discharged && !hasBed && typeof _ovOpts.onAssignBed === 'function');
        $('#aov-transfer-bed-btn').toggle(allow && !!adm.id && !adm.discharged && hasBed && typeof _ovOpts.onTransferBed === 'function');
        $('#aov-discharge-btn').toggle(allow && !!adm.id && !adm.discharged && (!!_ovOpts.canDischarge || isDischReq) && typeof _ovOpts.onDischarge === 'function');
    }

    function _fetchOverview() {
        if (!_ovPatient || !_ovPatient.id) return;
        $('#aov-loading').show();
        $('#aov-error').hide();
        $('#aov-content').hide();
        var admId = (_ovPatient.admission && _ovPatient.admission.id) ? _ovPatient.admission.id : '';
        $.get(window.wbUrl('/nursing-workbench/patient/' + _ovPatient.id + '/bed-billing-status'), { admission_id: admId }, function(res) {
            $('#aov-loading').hide();
            if (!res || !res.success) {
                $('#aov-error').text('Could not load admission details.').show();
                return;
            }
            _renderOverview(res);
            $('#aov-content').show();
        }).fail(function(xhr) {
            $('#aov-loading').hide();
            $('#aov-error').text((xhr.responseJSON && xhr.responseJSON.message) || 'Failed to load admission overview.').show();
        });
    }

    window.openAdmissionOverviewModal = function(patient, options) {
        if (!patient || !patient.id) return;
        _ovPatient = patient;
        _ovOpts = options || {};
        $('#aov-patient-name').text(patient.name || 'Admission & Stay Details');
        $('#aov-subtitle').text((patient.file_no ? ('#' + patient.file_no) : '') + (patient.hmo ? (' · ' + patient.hmo) : ''));
        $('#aov-assign-bed-btn, #aov-transfer-bed-btn, #aov-discharge-btn, #aov-open-billing-btn, #aov-bed-billing-actions').hide();
        window.openModalSafely('#admissionOverviewModal');
        _fetchOverview();
    };

    $(function() {
        $(document).on('click', '#patient-meta-bed-badge-btn', function() {
            var p = window.CoreHealth._currentPatientHeaderData || window.currentPatientData || null;
            if (p && p.id) {
                window.openAdmissionOverviewModal(p, window.CoreHealth._admissionOverviewOptions || {});
            }
        });

        $(document).on('click', '.aov-pause-preset', function() {
            $('#aov-pause-reason-input').val($(this).data('val') || '');
        });

        $(document).on('click', '#aov-cancel-pause-btn', function() {
            $('#aov-pause-reason-box').hide();
        });

        $(document).on('click', '#aov-toggle-pause-btn', function() {
            var adm = (_ovData && _ovData.admission) || (_ovPatient && _ovPatient.admission);
            var bed = (_ovData && _ovData.bed_billing) || {};
            if (!adm || !adm.id) return;

            if (!bed.is_paused) {
                $('#aov-pause-reason-box').slideToggle(120);
                return;
            }

            $.post(window.wbUrl('/nursing-workbench/admission/' + adm.id + '/bed-billing/toggle-pause'), {
                _token: _csrf(),
                paused: 0
            }, function(res) {
                _notify(true, res.message || 'Auto-billing resumed.');
                _fetchOverview();
                if (typeof _ovOpts.onBillingChanged === 'function') _ovOpts.onBillingChanged();
            }).fail(function(xhr) {
                _notify(false, (xhr.responseJSON && xhr.responseJSON.message) || 'Failed to resume auto-billing.');
            });
        });

        $(document).on('click', '#aov-confirm-pause-btn', function() {
            var adm = (_ovData && _ovData.admission) || (_ovPatient && _ovPatient.admission);
            if (!adm || !adm.id) return;
            var reason = $('#aov-pause-reason-input').val() || '';
            $.post(window.wbUrl('/nursing-workbench/admission/' + adm.id + '/bed-billing/toggle-pause'), {
                _token: _csrf(),
                paused: 1,
                reason: reason
            }, function(res) {
                _notify(true, res.message || 'Auto-billing paused.');
                _fetchOverview();
                if (typeof _ovOpts.onBillingChanged === 'function') _ovOpts.onBillingChanged();
            }).fail(function(xhr) {
                _notify(false, (xhr.responseJSON && xhr.responseJSON.message) || 'Failed to pause auto-billing.');
            });
        });

        $(document).on('click', '#aov-bill-today-btn', function() {
            var adm = (_ovData && _ovData.admission) || (_ovPatient && _ovPatient.admission);
            if (!adm || !adm.id) return;
            var $btn = $(this).prop('disabled', true);
            $.post(window.wbUrl('/nursing-workbench/admission/' + adm.id + '/bed-billing/bill-today'), {
                _token: _csrf()
            }, function(res) {
                $btn.prop('disabled', false);
                _notify(true, res.message || 'Today\'s bed charge posted.');
                _fetchOverview();
                if (typeof _ovOpts.onBillingChanged === 'function') _ovOpts.onBillingChanged();
            }).fail(function(xhr) {
                $btn.prop('disabled', false);
                _notify(false, (xhr.responseJSON && xhr.responseJSON.message) || 'Failed to post today\'s bed bill.');
            });
        });

        $(document).on('click', '#aov-open-billing-btn', function() {
            window.closeModalSafely('#admissionOverviewModal');
            if (typeof _ovOpts.onOpenBilling === 'function') _ovOpts.onOpenBilling();
        });

        $(document).on('click', '#aov-toggle-full-breakdown-btn', function() {
            var $wrap = $('#aov-full-breakdown-wrap');
            var adm = (_ovData && _ovData.admission) || (_ovPatient && _ovPatient.admission);
            if (!adm || !adm.id) return;
            if ($wrap.is(':visible')) {
                $wrap.slideUp(120);
                $(this).html('<i class="mdi mdi-format-list-bulleted"></i> Full Breakdown (Categories &amp; Day Timeline)');
                return;
            }
            if ($wrap.data('loaded-id') === adm.id) {
                $wrap.slideDown(120);
                $(this).html('<i class="mdi mdi-chevron-up"></i> Hide Full Breakdown');
                return;
            }
            $wrap.html('<div class="text-muted py-2"><i class="mdi mdi-loading mdi-spin"></i> Loading category breakdown &amp; day timeline...</div>').slideDown(120);
            $.get(window.wbUrl('/admission-module/admission/' + adm.id + '/detail'), function(detail) {
                $wrap.data('loaded-id', adm.id);
                var cats = detail.categories || [];
                var days = detail.timeline || [];
                var html = '<div class="row g-2">';
                html += '<div class="col-md-6"><div class="fw-bold mb-1">By Category</div>';
                if (!cats.length) {
                    html += '<div class="text-muted">No charges yet.</div>';
                } else {
                    cats.forEach(function(cat) {
                        html += '<div class="d-flex justify-content-between py-1 border-bottom"><span>' + window.escapeHtml(cat.name || 'Other') + ' <span class="text-muted">(' + (cat.count || 0) + ')</span></span><strong>' + _money(cat.total) + '</strong></div>';
                    });
                }
                html += '</div><div class="col-md-6"><div class="fw-bold mb-1">Day-by-Day Timeline</div>';
                if (!days.length) {
                    html += '<div class="text-muted">No timeline items yet.</div>';
                } else {
                    days.forEach(function(d) {
                        html += '<div class="mb-1 pb-1 border-bottom"><div class="d-flex justify-content-between"><strong>Day ' + d.day_number + ' · ' + window.escapeHtml(d.date) + '</strong><strong>' + _money(d.total) + '</strong></div>';
                        var cKeys = Object.keys(d.categories || {});
                        cKeys.forEach(function(ck) {
                            var cg = d.categories[ck];
                            html += '<div class="text-muted ps-2">' + window.escapeHtml(cg.name) + ': ' + _money(cg.total) + ' (' + (cg.items ? cg.items.length : 0) + ')</div>';
                        });
                        html += '</div>';
                    });
                }
                html += '</div></div>';
                $wrap.html(html);
                $('#aov-toggle-full-breakdown-btn').html('<i class="mdi mdi-chevron-up"></i> Hide Full Breakdown');
            }).fail(function() {
                $wrap.html('<div class="text-danger">Could not load detailed admission breakdown.</div>');
            });
        });

        $(document).on('click', '#aov-print-bill-btn', function(e) {
            e.preventDefault();
            var adm = (_ovData && _ovData.admission) || (_ovPatient && _ovPatient.admission);
            if (!adm || !adm.id) return;
            var $btn = $(this).addClass('disabled');
            $.get(window.wbUrl('/admission-module/admission/' + adm.id + '/print-bill'), function(resp) {
                $btn.removeClass('disabled');
                if (resp && resp.bill_a4) {
                    var w = window.open('', '_blank');
                    if (w) { w.document.write(resp.bill_a4); w.document.close(); }
                }
            }).fail(function() {
                $btn.removeClass('disabled');
                _notify(false, 'Failed to generate printable admission bill.');
            });
        });

        $(document).on('click', '#aov-assign-bed-btn', function() {
            var adm = (_ovData && _ovData.admission) || (_ovPatient && _ovPatient.admission);
            window.closeModalSafely('#admissionOverviewModal');
            if (adm && typeof _ovOpts.onAssignBed === 'function') _ovOpts.onAssignBed(adm, _ovPatient);
        });

        $(document).on('click', '#aov-transfer-bed-btn', function() {
            var adm = (_ovData && _ovData.admission) || (_ovPatient && _ovPatient.admission);
            window.closeModalSafely('#admissionOverviewModal');
            if (adm && typeof _ovOpts.onTransferBed === 'function') _ovOpts.onTransferBed(adm, _ovPatient);
        });

        $(document).on('click', '#aov-discharge-btn', function() {
            var adm = (_ovData && _ovData.admission) || (_ovPatient && _ovPatient.admission);
            window.closeModalSafely('#admissionOverviewModal');
            if (adm && typeof _ovOpts.onDischarge === 'function') _ovOpts.onDischarge(adm, _ovPatient);
        });
    });
})(jQuery);

// =========================================================================
// SHARED MULTI-LEVEL PACKAGING STEPPER (Consumables & Nurse Medication Chart)
// Mirrors Pharmacy/Clinical Orders packaging_breakdown across Web UI.
// =========================================================================
window.CoreHealth.PackStepper = (function($) {
    var _cache = {};

    function _loadPackagings(productId) {
        if (!_cache[productId]) {
            _cache[productId] = $.get(window.wbUrl('/products/' + productId + '/packagings'));
        }
        return _cache[productId];
    }

    function _esc(s) {
        return window.escapeHtml(s);
    }

    function _buildLevels(resp) {
        var base = (resp && resp.base_unit_name) ? resp.base_unit_name : 'unit';
        var levels = ((resp && resp.packagings) || [])
            .filter(function(p) { return parseFloat(p.base_unit_qty) > 1; })
            .sort(function(a, b) { return parseFloat(b.base_unit_qty) - parseFloat(a.base_unit_qty); });
        return { base: base, levels: levels, allowDecimal: !!(resp && resp.allow_decimal_qty) };
    }

    function mount($container, productId, options) {
        var opts = options || {};
        if (!$container || !$container.length) return;
        $container.removeData('pack-stepper-api');

        if (!productId) {
            $container.html('');
            return;
        }

        var render = function(resp) {
            var meta = _buildLevels(resp);
            var initialMap = {};
            var defLevel = meta.levels.find(function(l) { return !!l.is_default_dispense; }) || null;
            if (Array.isArray(opts.initialBreakdown) && opts.initialBreakdown.length) {
                opts.initialBreakdown.forEach(function(r) {
                    var k = (r.packaging_id === null || r.packaging_id === undefined || r.packaging_id === '') ? '' : String(r.packaging_id);
                    initialMap[k] = parseFloat(r.count) || 0;
                });
            } else if (opts.preferDefaultDispense) {
                initialMap[defLevel ? String(defLevel.id) : ''] = 1;
            } else if (opts.initialQty !== undefined && opts.initialQty !== null && parseFloat(opts.initialQty) > 0) {
                initialMap[''] = parseFloat(opts.initialQty);
            } else {
                initialMap[defLevel ? String(defLevel.id) : ''] = 1;
            }

            var html = '<div class="d-flex flex-wrap align-items-center gap-2 ch-ps-row">';
            var addBox = function(id, name, perUnit, val, isDefault) {
                var border = isDefault ? 'border-primary' : '';
                var step = meta.allowDecimal ? 'any' : '1';
                html += '<div class="d-inline-flex align-items-center border rounded bg-white px-1 py-1 ' + border + '" title="' + _esc(perUnit > 1 ? (perUnit + ' ' + meta.base + ' each') : 'Base unit') + '">' +
                    '<button type="button" class="btn btn-xs btn-light border px-1 ch-ps-dec" data-pkg="' + _esc(id) + '">−</button>' +
                    '<input type="number" min="0" step="' + step + '" class="form-control form-control-sm text-center border-0 ch-ps-input" style="width:52px;height:24px;padding:0 2px;" data-pkg="' + _esc(id) + '" data-name="' + _esc(name) + '" data-base="' + perUnit + '" value="' + (val || 0) + '">' +
                    '<button type="button" class="btn btn-xs btn-light border px-1 ch-ps-inc" data-pkg="' + _esc(id) + '">+</button>' +
                    '<span class="small ms-1 me-1 fw-semibold">' + _esc(name) + (perUnit > 1 ? (' <span class="text-muted">(' + perUnit + ')</span>') : '') + '</span>' +
                '</div>';
            };

            meta.levels.forEach(function(l) {
                addBox(String(l.id), l.name, parseFloat(l.base_unit_qty) || 1, initialMap[String(l.id)] || 0, l.is_default_dispense);
            });
            addBox('', meta.base, 1, initialMap[''] || 0, false);
            html += '</div><div class="small text-muted mt-1 ch-ps-total"></div>';

            $container.html(html);

            var readState = function() {
                var breakdown = [];
                var total = 0;
                var parts = [];
                $container.find('.ch-ps-input').each(function() {
                    var count = parseFloat($(this).val()) || 0;
                    if (count <= 0) return;
                    var pkgRaw = $(this).data('pkg');
                    var pkgId = (pkgRaw === '' || pkgRaw === undefined || pkgRaw === null) ? null : parseInt(pkgRaw, 10);
                    var per = parseFloat($(this).data('base')) || 1;
                    var name = String($(this).data('name') || meta.base);
                    breakdown.push({ packaging_id: pkgId, count: count, name: name, base_unit_qty: per });
                    total += count * per;
                    parts.push(count + ' ' + name);
                });
                var rounded = Math.round(total * 10000) / 10000;
                return {
                    breakdown: breakdown,
                    totalBaseQty: rounded,
                    label: parts.join(' + '),
                    baseUnitName: meta.base,
                    allowDecimalQty: meta.allowDecimal,
                    hasPackages: meta.levels.length > 0
                };
            };

            var sync = function(emit) {
                var st = readState();
                $container.find('.ch-ps-total').html(
                    st.totalBaseQty > 0
                        ? ('Base unit equivalent: <strong>= ' + st.totalBaseQty + ' ' + _esc(st.baseUnitName) + '</strong>')
                        : ('Base unit equivalent: <strong>= 0 ' + _esc(st.baseUnitName) + '</strong>')
                );
                if (emit && typeof opts.onChange === 'function') opts.onChange(st);
            };

            $container.off('click.chps input.chps change.chps');
            $container.on('click.chps', '.ch-ps-dec, .ch-ps-inc', function() {
                var pkg = String($(this).data('pkg'));
                var $inp = $container.find('.ch-ps-input').filter(function() { return String($(this).data('pkg')) === pkg; });
                var delta = $(this).hasClass('ch-ps-inc') ? 1 : -1;
                var cur = parseFloat($inp.val()) || 0;
                $inp.val(Math.max(0, cur + delta));
                sync(true);
            });
            $container.on('input.chps change.chps', '.ch-ps-input', function() {
                sync(true);
            });

            $container.data('pack-stepper-api', {
                getState: readState,
                reset: function() {
                    $container.find('.ch-ps-input').val(0);
                    $container.find('.ch-ps-input').last().val(1);
                    sync(true);
                }
            });

            sync(!!opts.emitInitial);
        };

        if (Array.isArray(opts.initialPackagings)) {
            render({
                base_unit_name: opts.baseUnitName || 'Piece',
                packagings: opts.initialPackagings,
                allow_decimal_qty: !!opts.allowDecimalQty
            });
            return;
        }

        $container.html('<span class="text-muted small"><i class="mdi mdi-loading mdi-spin"></i> Loading pack levels...</span>');
        _loadPackagings(productId).done(render).fail(function() {
            $container.html('<span class="text-muted small">Pack levels unavailable — enter base units.</span>');
        });
    }

    return { mount: mount };
})(jQuery);



