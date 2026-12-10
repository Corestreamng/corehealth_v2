/**
 * UnifiedBedFlow — Clean, single-modal scrollable bed & admission workflow for Nursing & Maternity.
 * Action buttons stay pinned in the modal footer regardless of checklist length.
 */
window.UnifiedBedFlow = (function ($) {
    'use strict';

    let _mode = 'admit'; // admit | assign | transfer | discharge
    let _patient = null;
    let _admissionId = null;
    let _selectedBedId = null;
    let _beds = [];
    let _wardsLoaded = false;
    let _wardsCache = [];
    let _onSuccess = null;
    let _canRelease = false;
    let _clearance = null;

    function _syncDischargeSubmitState() {
        if (_mode !== 'discharge') return;
        const clr = _clearance || {};
        const checked = $('#ubf-signoff-check').is(':checked');
        const reason = ($('#ubf-signoff-reason').val() || '').trim();
        const allowSignoff = !!clr.requires_pending_bill_signoff && !!clr.can_release_with_signoff && checked && reason.length >= 3;
        $('#ubf-submit-btn').prop('disabled', !(_canRelease || allowSignoff));
    }

    function _csrf() {
        return (window.WORKBENCH_CONFIG && window.WORKBENCH_CONFIG.csrf)
            || $('meta[name="csrf-token"]').attr('content')
            || '';
    }

    function _esc(s) {
        return String(s || '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }

    function _money(v) {
        const n = parseFloat(v) || 0;
        return '₦' + n.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }

    function _notify(type, msg) {
        if (typeof toastr !== 'undefined') {
            toastr[type === 'error' ? 'error' : (type === 'warning' ? 'warning' : 'success')](msg);
            return;
        }
        alert(msg);
    }

    function _showAlert(type, msg) {
        const cls = type === 'error' ? 'alert-danger' : (type === 'warning' ? 'alert-warning' : 'alert-info');
        $('#ubf-alert-slot').html('<div class="alert ' + cls + ' py-2 px-3 small mb-2">' + _esc(msg) + '</div>');
    }

    function _clearAlert() {
        $('#ubf-alert-slot').empty();
    }

    function _openModal() {
        if (typeof openModalSafely === 'function') {
            openModalSafely('#unifiedBedFlowModal');
        } else {
            $('#unifiedBedFlowModal').modal('show');
        }
    }

    function _closeModal() {
        if (typeof closeModalSafely === 'function') {
            closeModalSafely('#unifiedBedFlowModal');
        } else {
            $('#unifiedBedFlowModal').modal('hide');
        }
    }

    function _loadWards(targetSelectId, preferredWardId) {
        const apply = (wards) => {
            const $sel = $(targetSelectId);
            let opts = '<option value="">All Wards</option>';
            wards.forEach((w) => {
                const avail = w.available_beds !== undefined ? (' (' + w.available_beds + ' free)') : '';
                opts += '<option value="' + w.id + '">' + _esc(w.name) + avail + '</option>';
            });
            $sel.html(opts);
            if (preferredWardId) $sel.val(String(preferredWardId));
        };

        if (_wardsLoaded) {
            apply(_wardsCache);
            return;
        }

        $.get('/ward-availability', function (wards) {
            _wardsCache = Array.isArray(wards) ? wards : [];
            _wardsLoaded = true;
            apply(_wardsCache);
        }).fail(function () {
            $(targetSelectId).html('<option value="">All Wards</option>');
        });
    }

    function _loadBeds(gridSelector, wardId, summarySelector) {
        $(gridSelector).html('<div class="col-12 text-center py-3 text-muted small"><i class="mdi mdi-loading mdi-spin"></i> Loading available beds...</div>');
        $.get('/nursing-workbench/ward-dashboard/available-beds', { ward_id: wardId || '' }, function (beds) {
            _beds = Array.isArray(beds) ? beds : [];
            if (!_beds.length) {
                $(gridSelector).html('<div class="col-12 text-center py-3 text-muted small"><i class="mdi mdi-bed-empty mdi-24px d-block"></i>No available beds in this ward.</div>');
                return;
            }
            let html = '';
            _beds.forEach((b) => {
                const active = String(_selectedBedId) === String(b.id);
                const priceTag = b.price > 0 ? (_money(b.price) + '/day') : 'No rate set';
                html += '<div class="col-6 col-sm-4">' +
                    '<div class="p-2 border rounded ubf-bed-card ' + (active ? 'border-primary bg-primary text-white' : 'bg-white') + '" data-bed-id="' + b.id + '" data-bed-label="' + _esc(b.ward_name + ' · ' + b.name) + '" data-price="' + (b.price || 0) + '" style="cursor:pointer;">' +
                        '<div class="fw-bold small"><i class="mdi mdi-bed-empty"></i> ' + _esc(b.name) + '</div>' +
                        '<div class="' + (active ? 'text-white-50' : 'text-muted') + '" style="font-size:0.72rem;">' + _esc(b.ward_name) + (b.unit ? ' · ' + _esc(b.unit) : '') + '</div>' +
                        '<div class="fw-bold mt-1" style="font-size:0.75rem;">' + _esc(priceTag) + '</div>' +
                    '</div>' +
                '</div>';
            });
            $(gridSelector).html(html);
            if (summarySelector && !_selectedBedId) {
                $(summarySelector).text('Select a bed below');
            }
        }).fail(function () {
            $(gridSelector).html('<div class="col-12 text-danger small py-2">Failed to load beds.</div>');
        });
    }

    function _renderChecklist(containerSel, barSel, pctSel, checklist, type) {
        const pct = checklist ? (checklist.progress || 0) : 100;
        const items = checklist && Array.isArray(checklist.items) ? checklist.items : [];
        $(barSel).css('width', pct + '%');
        $(pctSel).text(pct + '%');

        if (!items.length) {
            $(containerSel).html('<div class="text-muted small py-2">No checklist items required.</div>');
            return;
        }
        let html = '';
        items.forEach((it) => {
            const done = !!(it.completed || it.waived);
            html += '<div class="d-flex align-items-center justify-content-between p-2 mb-1 border rounded ' + (done ? 'bg-light' : 'bg-white') + '">' +
                '<label class="d-flex align-items-center gap-2 mb-0 flex-grow-1 small" style="cursor:pointer;">' +
                    '<input type="checkbox" class="ubf-cl-check" data-id="' + it.id + '" data-type="' + type + '" ' + (done ? 'checked disabled' : '') + '>' +
                    '<span><strong>' + _esc(it.name) + '</strong>' + (it.waived ? ' <span class="badge bg-warning text-dark">Waived</span>' : '') + '</span>' +
                '</label>' +
                (!done && it.is_waivable ? '<button type="button" class="btn btn-xs btn-outline-warning ubf-cl-waive" data-id="' + it.id + '" data-type="' + type + '">Waive</button>' : '') +
            '</div>';
        });
        $(containerSel).html(html);
    }

    function _resetPanes() {
        _clearAlert();
        _selectedBedId = null;
        _canRelease = true;
        $('#ubf-admit-pane, #ubf-bed-pane, #ubf-discharge-pane').hide();
        $('#ubf-submit-btn').prop('disabled', false);
    }

    function openAdmit(patient, onSuccess) {
        if (!patient || !patient.id) return;
        _mode = 'admit';
        _patient = patient;
        _admissionId = null;
        _onSuccess = onSuccess || null;
        _resetPanes();

        $('#ubf-title-text').text('Admit Patient & Assign Bed');
        $('#ubf-patient-subtitle').text((patient.name || '') + (patient.file_no ? ' (#' + patient.file_no + ')' : ''));
        $('#ubf-submit-label').text('Admit Patient');
        $('#ubf-footer-hint').text('Pick a bed to assign right away, or leave empty to queue for bed assignment.');
        $('#ubf-admit-reason').val('');
        $('#ubf-admit-priority').val('routine');
        $('#ubf-admit-note').val('');
        $('#ubf-admit-bed-picked').text('No bed selected (queues for ward)');
        $('#ubf-admit-pane').show();

        _loadWards('#ubf-admit-ward-filter');
        _loadBeds('#ubf-admit-beds-grid', '', '#ubf-admit-bed-picked');
        _openModal();
    }

    function openAssignBed(admissionId, patient, onSuccess) {
        if (!admissionId) return;
        _mode = 'assign';
        _patient = patient || {};
        _admissionId = admissionId;
        _onSuccess = onSuccess || null;
        _resetPanes();

        $('#ubf-title-text').text('Assign Ward Bed');
        $('#ubf-patient-subtitle').text((_patient.name || '') + (_patient.file_no ? ' (#' + _patient.file_no + ')' : ''));
        $('#ubf-bed-left-title').text('Admission Checklist');
        $('#ubf-check-all-admit-btn').show();
        $('#ubf-transfer-reason-wrap').hide();
        $('#ubf-admit-checklist-wrap').show();
        $('#ubf-submit-label').text('Confirm Bed Assignment');
        $('#ubf-submit-btn').prop('disabled', true);
        $('#ubf-footer-hint').text('Pick an available bed on the right. Bed auto-billing activates automatically.');
        $('#ubf-bed-pane').show();

        _loadWards('#ubf-bed-ward-filter', _patient.admission && _patient.admission.ward_id);
        _loadBeds('#ubf-beds-grid', _patient.admission && _patient.admission.ward_id, '#ubf-bed-picked-summary');
        $.get('/nursing-workbench/admission/' + admissionId + '/checklist', function (cl) {
            _renderChecklist('#ubf-admit-cl-items', '#ubf-admit-cl-bar', '#ubf-admit-cl-pct', cl, 'admission');
        });
        _openModal();
    }

    function openTransferBed(admissionId, patient, onSuccess) {
        if (!admissionId) return;
        _mode = 'transfer';
        _patient = patient || {};
        _admissionId = admissionId;
        _onSuccess = onSuccess || null;
        _resetPanes();

        const curBed = _patient.admission && _patient.admission.bed_label ? _patient.admission.bed_label : 'Current bed';
        $('#ubf-title-text').text('Transfer Patient Bed');
        $('#ubf-patient-subtitle').text((_patient.name || '') + ' · Moving from ' + curBed);
        $('#ubf-bed-left-title').text('Transfer Reason');
        $('#ubf-check-all-admit-btn').hide();
        $('#ubf-admit-checklist-wrap').hide();
        $('#ubf-transfer-reason').val('');
        $('#ubf-transfer-reason-wrap').show();
        $('#ubf-submit-label').text('Confirm Bed Transfer');
        $('#ubf-submit-btn').prop('disabled', true);
        $('#ubf-footer-hint').text('Old bed releases automatically and daily bed rate updates to the new bed.');
        $('#ubf-bed-pane').show();

        _loadWards('#ubf-bed-ward-filter');
        _loadBeds('#ubf-beds-grid', '', '#ubf-bed-picked-summary');
        _openModal();
    }

    function openDischarge(admissionId, patient, onSuccess) {
        if (!admissionId) return;
        _mode = 'discharge';
        _patient = patient || {};
        _admissionId = admissionId;
        _onSuccess = onSuccess || null;
        _clearance = null;
        _canRelease = false;
        _resetPanes();

        $('#ubf-signoff-box').hide();
        $('#ubf-signoff-check').prop('checked', false);
        $('#ubf-signoff-reason').val('').prop('disabled', true);
        $('#ubf-title-text').text('Release Bed & Complete Discharge');
        $('#ubf-patient-subtitle').text((_patient.name || '') + (_patient.admission && _patient.admission.bed_label ? ' · ' + _patient.admission.bed_label : ''));
        $('#ubf-submit-label').text('Complete Discharge & Release Bed');
        $('#ubf-submit-btn').prop('disabled', true);
        $('#ubf-footer-hint').text('Checks unpaid stay/bed charges & HMO claims before releasing bed.');
        $('#ubf-clearance-body').html('<i class="mdi mdi-loading mdi-spin"></i> Checking unpaid bed bills &amp; HMO claims...');
        $('#ubf-discharge-pane').show();
        _openModal();

        $.get('/nursing-workbench/admission/' + admissionId + '/discharge-preview', function (res) {
            if (!res || !res.success) return;
            const adm = res.admission || {};
            const clr = res.clearance || {};
            _clearance = clr;
            _canRelease = !!clr.can_release_bed;

            if (adm.discharge_reason) $('#ubf-disch-reason').val(adm.discharge_reason);
            $('#ubf-disch-note').val(adm.discharge_note || '');
            $('#ubf-disch-followup').val(adm.followup_instructions || '');

            let clrHtml = '<div class="mb-1"><strong>Stay:</strong> ' + _esc(adm.ward_name) + ' · ' + _esc(adm.bed_name) + ' (' + (adm.days_admitted || 1) + ' day(s))</div>';
            clrHtml += '<div class="mb-2"><strong>Total Unpaid Stay Balance:</strong> ' + _money(clr.total_unpaid_amount || 0) + ' (' + (clr.total_unpaid_count || 0) + ' item(s))</div>';
            if (clr.block_reasons && clr.block_reasons.length) {
                clrHtml += '<div class="alert alert-warning py-2 px-2 mb-0"><i class="mdi mdi-alert-circle"></i> <strong>Pending Clearance:</strong> ' + _esc(clr.block_reasons.join(' ')) + '</div>';
            } else if (!clr.can_nurse_discharge) {
                clrHtml += '<div class="alert alert-warning py-2 px-2 mb-0"><i class="mdi mdi-lock"></i> Direct discharge is disabled in Hospital Config — a doctor must submit a discharge request first.</div>';
            } else if (clr.requires_pending_bill_signoff) {
                clrHtml += '<div class="alert alert-info py-2 px-2 mb-0"><i class="mdi mdi-information-outline"></i> Bed charges are settled; optional sign-off below documents unpaid non-bed stay items.</div>';
            } else {
                clrHtml += '<div class="alert alert-success py-2 px-2 mb-0"><i class="mdi mdi-check-circle"></i> Bed bills &amp; HMO validations are clear for bed release.</div>';
            }
            $('#ubf-clearance-body').html(clrHtml);
            $('#ubf-signoff-box').toggle(!!clr.requires_pending_bill_signoff && !!clr.can_release_with_signoff);
            _renderChecklist('#ubf-disch-cl-items', '#ubf-disch-cl-bar', '#ubf-disch-cl-pct', res.checklist || {}, 'discharge');
            _syncDischargeSubmitState();
        }).fail(function () {
            $('#ubf-clearance-body').html('<div class="text-danger">Failed to load discharge pre-flight check.</div>');
        });
    }

    function _submit() {
        const $btn = $('#ubf-submit-btn');
        const origHtml = $btn.html();

        if (_mode === 'admit') {
            const reason = $('#ubf-admit-reason').val();
            if (!reason) {
                _showAlert('warning', 'Please select an admission reason.');
                return;
            }
            $btn.prop('disabled', true).html('<i class="mdi mdi-loading mdi-spin"></i> Saving...');
            $.post('/nursing-workbench/admit-patient', {
                _token: _csrf(),
                patient_id: _patient.id,
                admission_reason: reason,
                priority: $('#ubf-admit-priority').val() || 'routine',
                note: $('#ubf-admit-note').val() || '',
                bed_id: _selectedBedId || '',
                complete_checklist: $('#ubf-admit-complete-checklist').is(':checked') ? 1 : 0,
            }, function (res) {
                $btn.prop('disabled', false).html(origHtml);
                _closeModal();
                _notify('success', res.message || 'Patient admitted');
                if (_onSuccess) _onSuccess(res);
            }).fail(function (xhr) {
                $btn.prop('disabled', false).html(origHtml);
                _showAlert('error', xhr.responseJSON?.message || 'Failed to admit patient');
            });
            return;
        }

        if (_mode === 'assign' || _mode === 'transfer') {
            if (!_selectedBedId) {
                _showAlert('warning', 'Please select a bed first.');
                return;
            }
            $btn.prop('disabled', true).html('<i class="mdi mdi-loading mdi-spin"></i> Saving...');
            const url = _mode === 'transfer'
                ? ('/nursing-workbench/admission/' + _admissionId + '/transfer-ward')
                : ('/nursing-workbench/admission/' + _admissionId + '/assign-bed');
            $.post(url, {
                _token: _csrf(),
                bed_id: _selectedBedId,
                reason: $('#ubf-transfer-reason').val() || '',
            }, function (res) {
                $btn.prop('disabled', false).html(origHtml);
                _closeModal();
                _notify('success', res.message || 'Bed updated');
                if (_onSuccess) _onSuccess(res);
            }).fail(function (xhr) {
                $btn.prop('disabled', false).html(origHtml);
                _showAlert('error', xhr.responseJSON?.message || 'Failed to assign bed');
            });
            return;
        }

        if (_mode === 'discharge') {
            const signoffChecked = $('#ubf-signoff-check').is(':checked');
            const signoffReason = ($('#ubf-signoff-reason').val() || '').trim();
            $btn.prop('disabled', true).html('<i class="mdi mdi-loading mdi-spin"></i> Releasing bed...');
            $.post('/nursing-workbench/admission/' + _admissionId + '/complete-discharge', {
                _token: _csrf(),
                discharge_reason: $('#ubf-disch-reason').val(),
                discharge_note: $('#ubf-disch-note').val(),
                followup_instructions: $('#ubf-disch-followup').val(),
                complete_checklist: 1,
                pending_bills_signoff: signoffChecked ? 1 : 0,
                pending_bills_signoff_reason: signoffReason,
            }, function (res) {
                $btn.prop('disabled', false).html(origHtml);
                _closeModal();
                _notify('success', res.message || 'Discharge completed & bed released');
                if (_onSuccess) _onSuccess(res);
            }).fail(function (xhr) {
                $btn.prop('disabled', false).html(origHtml);
                _showAlert('error', xhr.responseJSON?.message || 'Failed to complete discharge');
            });
        }
    }

    $(function () {
        $(document).on('click', '.ubf-bed-card', function () {
            const bedId = $(this).data('bed-id');
            const label = $(this).data('bed-label');
            const price = $(this).data('price');
            _selectedBedId = bedId;
            const $grid = $(this).closest('.row');
            $grid.find('.ubf-bed-card').removeClass('border-primary bg-primary text-white').addClass('bg-white')
                .find('.text-white-50').removeClass('text-white-50').addClass('text-muted');
            $(this).removeClass('bg-white').addClass('border-primary bg-primary text-white')
                .find('.text-muted').removeClass('text-muted').addClass('text-white-50');

            if (_mode === 'admit') {
                $('#ubf-admit-bed-picked').text(label + ' · ' + _money(price) + '/day');
                $('#ubf-submit-label').text('Admit & Assign Bed');
            } else {
                $('#ubf-bed-picked-summary').text(label + ' · ' + _money(price) + '/day');
                $('#ubf-submit-btn').prop('disabled', false);
            }
        });

        $(document).on('change', '#ubf-admit-ward-filter', function () {
            _loadBeds('#ubf-admit-beds-grid', $(this).val(), '#ubf-admit-bed-picked');
        });
        $(document).on('change', '#ubf-bed-ward-filter', function () {
            _loadBeds('#ubf-beds-grid', $(this).val(), '#ubf-bed-picked-summary');
        });
        $(document).on('click', '#ubf-admit-clear-bed', function () {
            _selectedBedId = null;
            $('#ubf-admit-beds-grid .ubf-bed-card').removeClass('border-primary bg-primary text-white').addClass('bg-white');
            $('#ubf-admit-bed-picked').text('No bed selected (queues for ward)');
            $('#ubf-submit-label').text('Admit Patient');
        });
        $(document).on('click', '.ubf-transfer-preset', function () {
            $('#ubf-transfer-reason').val($(this).data('val') || '');
        });

        $(document).on('change', '.ubf-cl-check', function () {
            const id = $(this).data('id');
            const type = $(this).data('type');
            const url = type === 'admission'
                ? ('/nursing-workbench/admission-checklist/item/' + id + '/complete')
                : ('/nursing-workbench/discharge-checklist/item/' + id + '/complete');
            $.post(url, { _token: _csrf(), completed: 1 }, function (res) {
                if (res.success) {
                    if (type === 'admission') {
                        $('#ubf-admit-cl-bar').css('width', res.progress + '%');
                        $('#ubf-admit-cl-pct').text(res.progress + '%');
                    } else {
                        $('#ubf-disch-cl-bar').css('width', res.progress + '%');
                        $('#ubf-disch-cl-pct').text(res.progress + '%');
                    }
                }
            });
        });

        $(document).on('click', '.ubf-cl-waive', function () {
            const $btn = $(this);
            const id = $btn.data('id');
            const type = $btn.data('type');
            const url = type === 'admission'
                ? ('/nursing-workbench/admission-checklist/item/' + id + '/waive')
                : ('/nursing-workbench/discharge-checklist/item/' + id + '/waive');
            $.post(url, { _token: _csrf(), reason: 'Waived by nursing staff' }, function (res) {
                if (res.success) {
                    $btn.closest('.border').find('.ubf-cl-check').prop('checked', true).prop('disabled', true);
                    $btn.replaceWith('<span class="badge bg-warning text-dark">Waived</span>');
                    if (type === 'admission') {
                        $('#ubf-admit-cl-bar').css('width', res.progress + '%');
                        $('#ubf-admit-cl-pct').text(res.progress + '%');
                    } else {
                        $('#ubf-disch-cl-bar').css('width', res.progress + '%');
                        $('#ubf-disch-cl-pct').text(res.progress + '%');
                    }
                }
            });
        });

        $(document).on('click', '#ubf-check-all-admit-btn', function () {
            $('#ubf-admit-cl-items .ubf-cl-check:not(:checked)').each(function () {
                $(this).prop('checked', true).trigger('change').prop('disabled', true);
            });
        });
        $(document).on('click', '#ubf-check-all-disch-btn', function () {
            $('#ubf-disch-cl-items .ubf-cl-check:not(:checked)').each(function () {
                $(this).prop('checked', true).trigger('change').prop('disabled', true);
            });
        });

        $(document).on('click', '#ubf-submit-btn', _submit);
        $(document).on('change', '#ubf-signoff-check', function () {
            const on = $(this).is(':checked');
            $('#ubf-signoff-reason').prop('disabled', !on);
            if (on && !$('#ubf-signoff-reason').val().trim()) $('#ubf-signoff-reason').focus();
            _syncDischargeSubmitState();
        });
        $(document).on('input', '#ubf-signoff-reason', _syncDischargeSubmitState);
        $(document).on('click', '.ubf-signoff-preset', function () {
            $('#ubf-signoff-check').prop('checked', true);
            $('#ubf-signoff-reason').prop('disabled', false).val($(this).data('val') || '');
            _syncDischargeSubmitState();
        });
    });

    return {
        openAdmit: openAdmit,
        openAssignBed: openAssignBed,
        openTransferBed: openTransferBed,
        openDischarge: openDischarge,
    };
})(jQuery);
