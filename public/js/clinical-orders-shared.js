/**
 * ClinicalOrdersKit — Shared module for Doctor Encounter + Nursing Workbench
 *
 * Ref: CLINICAL_ORDERS_PLAN.md §2.1 (Shared JS Module)
 *
 * Selector convention:
 *   Doctor  → prefix '' : .dose-amount, .dose-unit, .dose-route, .dose-frequency,
 *             .dose-duration, .dose-duration-unit, .dose-qty, .structured-dose-value,
 *             input[name="consult_presc_dose[]"], input[name="consult_presc_id[]"]
 *   Nurse   → prefix 'cr-' : .cr-dose-amount, .cr-dose-unit, .cr-dose-route,
 *             .cr-dose-freq, .cr-dose-dur, .cr-dose-dur-unit, .cr-dose-qty,
 *             .cr-structured-dose-value, input[name="cr_presc_dose[]"], input[name="cr_presc_id[]"]
 *
 * Each view passes a config object to specify its prefix, selectors, and endpoints.
 */
window.ClinicalOrdersKit = jQuery.extend(window.ClinicalOrdersKit || {}, (function ($) {
    'use strict';

    /* ═══════════════════════════════════════════
       TREATMENT PLANS MODULE (Plan Upgrade v2)
       ═══════════════════════════════════════════ */

    /**
     * Render the active plan context bar on all 6 ordering tabs.
     * Also updates the hidden notes widget selector if applicable.
     */
    function renderActivePlanContextBar() {
        var tp = window._activeTreatmentPlan;
        var $bars = $('.tp-active-context-bar');

        if (!tp) {
            $bars.addClass('d-none');
            // Reset borders
            $('.tp-context-borderable').removeClass('tp-plan-active-border');
            // Reset notes widget if present
            var $ns = $('#tp-notes-plan-selector');
            if ($ns.length) {
                $ns.val('');
                $('#tp-notes-mini-progress').addClass('d-none');
                $('#tp-notes-view-plan-link').addClass('d-none');
                $('#tp-notes-helper-text').addClass('d-none');
                $('#notes_treatment_plan_id').val('');
            }
            return;
        }

        // Show and populate bars
        $bars.removeClass('d-none');
        $('.tp-context-borderable').addClass('tp-plan-active-border');

        $bars.each(function() {
            var $b = $(this);
            $b.find('.tp-ctx-plan-name').text(tp.name);
            $b.find('.tp-ctx-progress-bar').css('width', tp.progress + '%');
            $b.find('.tp-ctx-progress-text').text(tp.progress + '%');
            $b.find('.tp-ctx-doctor').text(tp.doctor ? 'Dr. ' + tp.doctor : '');
            $b.find('.tp-ctx-view-link').attr('onclick', 'ClinicalOrdersKit.viewTreatmentPlan(' + tp.id + ')');

            var diagText = 'No Diagnosis Linked';
            if (tp.diagnosis_data) {
                var dList = [];
                try { dList = typeof tp.diagnosis_data === 'string' ? JSON.parse(tp.diagnosis_data) : tp.diagnosis_data; } catch(e){}
                if (dList && dList.length > 0) {
                    diagText = dList.map(function(d) { return d.name || d.display; }).join(', ');
                } else if (tp.problem_text) {
                    diagText = tp.problem_text;
                }
            } else if (tp.problem_text) {
                diagText = tp.problem_text;
            }
            $b.find('.tp-ctx-diagnosis span').text(diagText);

            var $badge = $b.find('.tp-ctx-priority-badge');
            $badge.text(tp.priority).removeClass('tp-priority-low tp-priority-medium tp-priority-high tp-priority-urgent');
            $badge.addClass('tp-priority-' + (tp.priority || 'medium'));
        });

        // Update notes widget selector if present
        var $ns = $('#tp-notes-plan-selector');
        if ($ns.length) {
            // Check if option exists, if not add it (active plan is always selectable)
            if ($ns.find('option[value="' + tp.id + '"]').length === 0) {
                $ns.append('<option value="' + tp.id + '">' + escapeHtml(tp.name) + '</option>');
            }
            $ns.val(tp.id);
            onNotesPlanSelected($ns[0]);
        }
    }

    /**
     * Clear the active treatment plan state.
     */
    function clearActivePlan() {
        window._activeTreatmentPlan = null;
        renderActivePlanContextBar();
        // Re-render plan cards if the tab object is available
        if (window.TreatmentPlansTab) {
            window.TreatmentPlansTab.loadPatientPlans();
        }
    }

    /**
     * Render the DataTables column for treatment plans.
     */
    function renderPlanCol(data, type, row) {
        if (!row.treatment_plan_id) return '<span class="text-muted small">—</span>';
        var name = row.treatment_plan_name || 'View Plan';
        return '<a href="#" class="tp-view-link" onclick="ClinicalOrdersKit.viewTreatmentPlan(' + row.treatment_plan_id + ')">' +
               '<i class="fa fa-clipboard-list me-1"></i>' + escapeHtml(name) + '</a>';
    }

    var _tpvActiveXhr = null;

    function safeEscape(str) {
        if (str === null || str === undefined) return '';
        if (typeof str === 'object') {
            try { str = str.name || str.display || str.label || JSON.stringify(str); } catch(e) { str = String(str); }
        }
        return String(str).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;').replace(/'/g, '&#039;');
    }

    /**
     * Fetch and render treatment plan data into the shared modal.
     */
    function loadTreatmentPlanData(planId, force) {
        console.log('[TPV Debug] loadTreatmentPlanData called for planId:', planId, 'force:', !!force);
        if (!planId) {
            console.warn('[TPV Debug] Aborting loadTreatmentPlanData - planId is falsy:', planId);
            return;
        }

        // If an AJAX request is currently in-flight for this planId, do NOT reset DOM or issue duplicate request!
        if (_tpvActiveXhr && window._tpvLoadingPlanId === planId) {
            console.log('[TPV Debug] AJAX request already in-flight for planId:', planId, '- skipping duplicate request.');
            return;
        }

        // Abort previous lingering request if fetching a different planId
        if (_tpvActiveXhr) {
            try { _tpvActiveXhr.abort(); } catch(e) {}
            _tpvActiveXhr = null;
        }

        window._tpvLoadingPlanId = planId;

        $('#tpv-plan-name').text('Loading...');
        $('#tpv-details-content').html('<div class="text-center py-5"><div class="spinner-border text-teal" role="status"></div></div>');
        $('#tpv-timeline-items').html('Loading...');

        var role = window.currentWorkbenchRole || '';
        var reqUrl = (typeof window.wbUrl === 'function') ? window.wbUrl('treatment-plans/' + planId + '/linked-items') : ('/treatment-plans/' + planId + '/linked-items');
        console.log('[TPV Debug] Fetching treatment plan data from URL:', reqUrl, 'with role:', role);
        
        _tpvActiveXhr = $.get(reqUrl, { role: role }, function(response) {
            _tpvActiveXhr = null;
            window._tpvLoadingPlanId = null;
            console.log('[TPV Debug] AJAX response received for planId:', planId, response);
            try {
                if (!response || !response.success) {
                    console.warn('[TPV Debug] Response success is false:', response);
                    $('#tpv-details-content').html('<div class="alert alert-danger">' + (response && response.message ? response.message : 'Failed to load plan details') + '</div>');
                    $('#tpv-timeline-items').html('<div class="text-muted small">No activity timeline available.</div>');
                    return;
                }

                var plan = response.plan || {};
                var progress = response.progress_percent || 0;
                var doctor = plan.creator ? ((plan.creator.surname || '') + ' ' + (plan.creator.firstname || '')) : 'Unknown';
                var clinic = plan.clinic ? plan.clinic.name : 'Unknown';

                if (plan.status !== 'active') {
                    $('#tpv-set-active-btn').hide();
                    $('#tpv-retire-btn').hide();
                } else {
                    $('#tpv-set-active-btn').show();
                    $('#tpv-retire-btn').show();
                }

                $('#tpv-plan-name').text(plan.name || 'Treatment Plan');

                var visHtml = '';
                if (plan.visibility && Array.isArray(plan.visibility) && plan.visibility.length > 0 && !plan.visibility.includes('all')) {
                    plan.visibility.forEach(function(v) {
                        visHtml += '<span class="badge me-1" style="background-color: #00796b; color: #ffffff; font-weight: 600; font-size: 0.65rem; text-transform: uppercase; letter-spacing: 0.5px; padding: 4px 8px; border-radius: 6px;"><i class="fa fa-shield-alt me-1"></i>' + escapeHtml(v) + '</span>';
                    });
                } else {
                    visHtml = '<span class="badge me-1" style="background-color: #0288d1; color: #ffffff; font-weight: 600; font-size: 0.65rem; text-transform: uppercase; letter-spacing: 0.5px; padding: 4px 8px; border-radius: 6px;"><i class="fa fa-globe me-1"></i>ALL DEPARTMENTS</span>';
                }

                // Render details
                var html = '<div class="d-flex justify-content-between align-items-start mb-4">';
                html += '<div>';
                html += '<p class="text-muted mb-2"><i class="fa fa-user-md me-1"></i> Dr. ' + escapeHtml(doctor) + ' | <i class="fa fa-hospital me-1"></i> ' + escapeHtml(clinic) + ' | <span class="ms-1">Visibility:</span> ' + visHtml + '</p>';
                
                // Diagnosis Data rendering
                if (plan.diagnosis_data && plan.diagnosis_data.length > 0) {
                    var diagnoses = [];
                    try {
                        diagnoses = typeof plan.diagnosis_data === 'string' ? JSON.parse(plan.diagnosis_data) : plan.diagnosis_data;
                    } catch(e) {}
                    
                    if (diagnoses.length > 0) {
                        html += '<div class="mb-2"><p class="mb-1"><strong><i class="fa fa-stethoscope me-1"></i>Diagnoses:</strong></p>';
                        html += '<ul class="mb-1" style="font-size: 0.9rem; padding-left: 20px;">';
                        diagnoses.forEach(function(d) {
                            var diagName = d.name || d.display || 'Unknown Diagnosis';
                            html += '<li>' + escapeHtml(diagName);
                            if (d.comment_1 && d.comment_1 !== 'NA') {
                                html += ' <span class="badge bg-secondary ms-1" style="font-size: 0.75rem;">' + escapeHtml(d.comment_1) + '</span>';
                            }
                            if (d.comment_2 && d.comment_2 !== 'NA') {
                                html += ' <span class="badge bg-info ms-1" style="font-size: 0.75rem;">' + escapeHtml(d.comment_2) + '</span>';
                            }
                            html += '</li>';
                        });
                        html += '</ul></div>';
                    }
                } else if (plan.problem_text) {
                    html += '<p class="mb-1"><strong><i class="fa fa-stethoscope me-1"></i>Problem:</strong> ' + escapeHtml(plan.problem_text) + (plan.icd_code ? ' (' + escapeHtml(plan.icd_code) + ')' : '') + '</p>';
                }

                if (plan.goal) html += '<p class="mb-1 mt-2"><strong>Goal:</strong> ' + escapeHtml(plan.goal) + '</p>';
                if (plan.description) html += '<p class="text-muted small mt-2">' + escapeHtml(plan.description) + '</p>';
                html += '</div>';
                // Progress ring
                html += '<div class="text-center"><div class="tp-progress-ring" style="--progress: ' + progress + '%; width: 60px; height: 60px;">';
                html += '<div class="tp-progress-ring-inner" style="width: 48px; height: 48px; font-size: 0.8rem;">' + progress + '%</div></div>';
                html += '<small class="text-muted d-block mt-1">Progress</small></div>';
                html += '</div>';

                // Linked Items groups
                var types = [
                    {key: 'labs', label: 'Labs', icon: 'fa-flask text-primary'},
                    {key: 'imaging', label: 'Imaging', icon: 'fa-x-ray text-info'},
                    {key: 'medications', label: 'Medications', icon: 'fa-pills text-warning'},
                    {key: 'procedures', label: 'Procedures', icon: 'fa-user-md text-danger'},
                    {key: 'non_pharm', label: 'Care Plan', icon: 'fa-heartbeat text-success'},
                    {key: 'referrals', label: 'Referrals', icon: 'mdi mdi-account-switch text-purple'},
                    {key: 'admissions', label: 'Admissions', icon: 'fa-bed text-secondary'}
                ];

                html += '<h6 class="border-bottom pb-2 mb-3">Linked Orders & Progress</h6>';
                
                var hasItems = false;
                var linked = response.linked_items || {};
                types.forEach(function(t) {
                    var items = linked[t.key] || [];
                    if (items.length > 0) {
                        hasItems = true;
                        html += '<div class="mb-3">';
                        html += '<h6 class="small fw-bold mb-2"><i class="' + t.icon + ' me-1"></i>' + t.label + ' <span class="badge bg-light text-dark ms-1">' + items.length + '</span></h6>';
                        html += '<div class="list-group list-group-flush border rounded">';
                        items.forEach(function(item) {
                            var name = item._order_name || item.service_name || item.item_name || item.free_form_name || item.instructions || item.reason || item.admission_reason || 'Unknown Order';
                            var isDone = ['Completed', 'Dispensed', 'Discharged'].includes(item._status_label);
                            var itemProgress = item._item_progress_percent !== undefined ? item._item_progress_percent : (isDone ? 100 : 25);
                            
                            var badgeClass = 'bg-secondary';
                            var barClass = 'bg-info';
                            if (itemProgress >= 100) {
                                badgeClass = 'bg-success';
                                barClass = 'bg-success';
                            } else if (itemProgress >= 75) {
                                badgeClass = 'bg-info text-white';
                                barClass = 'bg-info';
                            } else if (itemProgress >= 50) {
                                badgeClass = 'bg-warning text-dark';
                                barClass = 'bg-warning';
                            } else if (itemProgress > 0) {
                                badgeClass = 'bg-light text-dark border';
                                barClass = 'bg-secondary';
                            } else {
                                badgeClass = 'bg-danger text-white';
                                barClass = 'bg-danger';
                            }

                            html += '<div class="list-group-item list-group-item-action py-2 px-3">';
                            html += '<div class="d-flex justify-content-between align-items-center mb-1">';
                            html += '<span style="font-size: 0.85rem;" class="' + (isDone ? 'text-muted text-decoration-line-through' : 'fw-semibold text-dark') + '">' + escapeHtml(name) + '</span>';
                            html += '<div class="d-flex align-items-center gap-1">';
                            html += '<span class="badge ' + badgeClass + '" style="font-size: 0.68rem;">' + escapeHtml(item._status_label || 'Pending') + '</span>';
                            html += '<span class="badge bg-teal rounded-pill text-white" style="font-size: 0.68rem; font-weight: 700;">' + itemProgress + '%</span>';
                            html += '<button class="btn btn-sm btn-outline-danger py-0 px-2 btn-delink-tp-item ms-1" data-plan-id="' + plan.id + '" data-type="' + t.key + '" data-id="' + item.id + '" title="Unlink order from treatment plan" style="font-size: 0.65rem; border-radius: 4px;"><i class="fa fa-unlink me-1"></i>Delink</button>';
                            html += '</div>';
                            html += '</div>';
                            html += '<div class="progress" style="height: 5px; border-radius: 4px; background: #e0f2f1;">';
                            html += '<div class="progress-bar ' + barClass + '" role="progressbar" style="width: ' + itemProgress + '%;" aria-valuenow="' + itemProgress + '" aria-valuemin="0" aria-valuemax="100"></div>';
                            html += '</div>';
                            html += '</div>';
                        });
                        html += '</div></div>';
                    }
                });

                if (!hasItems) {
                    html += '<div class="alert alert-light text-center text-muted">No linked orders found. Apply this template to start tracking progress.</div>';
                }

                $('#tpv-details-content').html(html);

                // Simple timeline
                var timelineHtml = '';
                var tlItems = [];
                
                // Add plan creation
                if (plan.created_at) {
                    tlItems.push({ date: plan.created_at, label: 'Plan Created', icon: 'fa-plus-circle text-teal' });
                }
                
                // Extract dates from linked items
                ['labs','imaging','medications','procedures','non_pharm','referrals','admissions'].forEach(function(k) {
                    var arr = linked[k] || [];
                    arr.forEach(function(itm) {
                        if (itm.created_at) tlItems.push({ date: itm.created_at, label: 'Order: ' + (itm.service_name || itm.item_name || k), icon: 'fa-arrow-right text-muted' });
                        if (itm.completed_at || itm.result_date || itm.dispense_date || itm.discharged_at) {
                            var dt = itm.completed_at || itm.result_date || itm.dispense_date || itm.discharged_at;
                            tlItems.push({ date: dt, label: 'Completed: ' + (itm.service_name || itm.item_name || k), icon: 'fa-check-circle text-success' });
                        }
                    });
                });

                tlItems.sort(function(a,b) { return new Date(b.date) - new Date(a.date); });
                tlItems = tlItems.slice(0, 10); // show last 10
                
                if (tlItems.length === 0) {
                    timelineHtml = '<div class="text-muted small">No activity yet.</div>';
                } else {
                    tlItems.forEach(function(t) {
                        var d = new Date(t.date).toLocaleString();
                        timelineHtml += '<div class="d-flex mb-2">';
                        timelineHtml += '<div class="me-2"><i class="fa ' + t.icon + '"></i></div>';
                        timelineHtml += '<div><div class="fw-semibold">' + escapeHtml(t.label) + '</div><div class="text-muted" style="font-size:0.7rem;">' + d + '</div></div>';
                        timelineHtml += '</div>';
                    });
                }
                $('#tpv-timeline-items').html(timelineHtml);
            } catch (err) {
                console.error('[TPV Debug] Error rendering treatment plan viewer:', err);
                $('#tpv-details-content').html('<div class="alert alert-warning p-4"><i class="fa fa-exclamation-triangle me-2"></i> Unable to display treatment plan details. Please click Refresh.</div>');
                $('#tpv-timeline-items').html('<div class="text-muted small">No activity timeline available.</div>');
            }
        }).fail(function(xhr) {
            window._tpvLoadingPlanId = null;
            console.error('[TPV Debug] AJAX request failed for planId:', planId, xhr.status, xhr.responseText);
            var msg = xhr.responseJSON ? xhr.responseJSON.message : 'Error communicating with server';
            $('#tpv-plan-name').text('Access Restricted');
            $('#tpv-details-content').html('<div class="alert alert-warning p-4"><i class="fa fa-lock me-2"></i> ' + escapeHtml(msg) + '</div>');
            $('#tpv-timeline-items').html('<div class="text-muted small">No activity timeline available.</div>');
        });
    }

    /**
     * View a treatment plan in the shared modal.
     */
    function viewTreatmentPlan(planId) {
        console.log('[TPV Debug] viewTreatmentPlan invoked with planId:', planId);
        window._tpvCurrentPlanId = planId;
        $('#treatmentPlanViewerModal').data('plan-id', planId);

        // 1) Reset DOM to spinner BEFORE showing the modal so it's clean
        $('#tpv-plan-name').text('Loading...');
        $('#tpv-details-content').html('<div class="text-center py-5"><div class="spinner-border text-teal" role="status"><span class="visually-hidden">Loading...</span></div></div>');
        $('#tpv-timeline-items').html('Loading...');

        // 2) Start XHR immediately so data arrives while modal is animating open
        loadTreatmentPlanData(planId, true);

        // 3) Show the modal AFTER kicking off the request
        console.log('[TPV Debug] Opening #treatmentPlanViewerModal');
        if (typeof window.openModalSafely === 'function') {
            window.openModalSafely('#treatmentPlanViewerModal');
        } else {
            $('#treatmentPlanViewerModal').modal('show');
        }
    }

    /**
     * Open treatment plan edit modal from the viewer modal.
     */
    function openEditModalFromViewer() {
        $('#treatmentPlanViewerModal').modal('hide');
        if (window.TreatmentPlansTab && typeof window.TreatmentPlansTab.openEditModal === 'function') {
            window.TreatmentPlansTab.openEditModal(window._tpvCurrentPlanId);
        } else {
            toastr.info('Editing treatment plan from this view is available on the Treatment Plans tab.');
        }
    }

    /**
     * Open treatment plan retire modal from the viewer modal.
     */
    function openRetireModalFromViewer() {
        $('#treatmentPlanViewerModal').modal('hide');
        if (window.TreatmentPlansTab && typeof window.TreatmentPlansTab.openRetireModal === 'function') {
            window.TreatmentPlansTab.openRetireModal(window._tpvCurrentPlanId);
        } else {
            toastr.info('Retiring treatment plan from this view is available on the Treatment Plans tab.');
        }
    }

    // Delink item click delegate
    $(document).on('click', '.btn-delink-tp-item', function(e) {
        e.preventDefault();
        var planId = $(this).data('plan-id');
        var type = $(this).data('type');
        var itemId = $(this).data('id');

        if (!confirm('Are you sure you want to unlink this order request from the treatment plan?')) return;

        var $btn = $(this);
        $btn.prop('disabled', true).html('<i class="fa fa-spinner fa-spin"></i>');

        $.ajax({
            url: '/treatment-plans/' + planId + '/delink-item',
            method: 'POST',
            data: {
                _token: $('meta[name="csrf-token"]').attr('content'),
                item_type: type,
                item_id: itemId
            },
            success: function(res) {
                if (res.success) {
                    toastr.success(res.message || 'Order unlinked successfully');
                    viewTreatmentPlan(planId);
                    if (window.TreatmentPlansTab && typeof window.TreatmentPlansTab.loadPatientPlans === 'function') {
                        window.TreatmentPlansTab.loadPatientPlans();
                    }
                } else {
                    toastr.error(res.message || 'Failed to unlink order');
                    $btn.prop('disabled', false).html('<i class="fa fa-unlink me-1"></i>Delink');
                }
            },
            error: function(xhr) {
                toastr.error(xhr.responseJSON ? xhr.responseJSON.message : 'Server error');
                $btn.prop('disabled', false).html('<i class="fa fa-unlink me-1"></i>Delink');
            }
        });
    });

    /**
     * Handle plan selection in the Clinical Notes context widget.
     */
    function onNotesPlanSelected(selectEl) {
        var val = $(selectEl).val();
        $('#notes_treatment_plan_id').val(val);
        
        if (!val) {
            $('#tp-notes-mini-progress').addClass('d-none');
            $('#tp-notes-view-plan-link').addClass('d-none');
            $('#tp-notes-helper-text').addClass('d-none');
            return;
        }

        // If the selected plan is the active plan, sync the progress
        if (window._activeTreatmentPlan && window._activeTreatmentPlan.id == val) {
            var prog = window._activeTreatmentPlan.progress;
            $('#tp-notes-progress-bar').css('width', prog + '%');
            $('#tp-notes-progress-text').text(prog + '%');
        }

        $('#tp-notes-mini-progress').removeClass('d-none');
        $('#tp-notes-view-plan-link').removeClass('d-none').attr('onclick', 'ClinicalOrdersKit.viewTreatmentPlan(' + val + ')');
        $('#tp-notes-helper-text').removeClass('d-none');
    }

    /* ═══════════════════════════════════════════
       CONSTANTS  (Plan §2.1 — FREQ_MULTIPLIER_MAP / DUR_UNIT_MULTIPLIER_MAP)
       ═══════════════════════════════════════════ */
    var FREQ_MULTIPLIER_MAP = {
        'OD': 1, 'BD': 2, 'TDS': 3, 'QID': 4,
        'Q4H': 6, 'Q6H': 4, 'Q8H': 3, 'Q12H': 2,
        'PRN': 1, 'STAT': 1
    };

    var DUR_UNIT_MULTIPLIER_MAP = {
        'days': 1, 'weeks': 7, 'months': 30
    };

    /* ═══════════════════════════════════════════
       UTILITY
       ═══════════════════════════════════════════ */

    /**
     * Escape HTML helper
     */
    function escapeHtml(str) {
        if (!str) return '';
        var div = document.createElement('div');
        div.appendChild(document.createTextNode(str));
        return div.innerHTML;
    }

    /**
     * Debounce helper (Plan §2.1 — new, for auto-save)
     */
    function debounce(fn, ms) {
        let timer;
        return function () {
            const ctx = this, args = arguments;
            clearTimeout(timer);
            timer = setTimeout(function () { fn.apply(ctx, args); }, ms);
        };
    }

    /**
     * Show inline alert message in a container (Plan §2.1 — replaces showMessage in both views)
     * @param {string} containerId  - DOM id of the message container
     * @param {string} msg          - Message text
     * @param {string} type         - 'success' | 'error' | 'warning' | 'info'
     * @param {number} autoClose    - ms before auto-dismiss (default 5000, 0 = no auto-close)
     */
    function showInlineMessage(containerId, msg, type, autoClose) {
        autoClose = autoClose !== undefined ? autoClose : 5000;
        var alertType = type === 'error' ? 'danger' : type;
        var $container = $('#' + containerId);
        $container.html(
            '<div class="alert alert-' + alertType + ' alert-dismissible fade show">' +
            msg +
            '<button type="button" class="btn-close" data-bs-dismiss="alert"></button>' +
            '</div>'
        );
        try { document.getElementById(containerId).scrollIntoView({ behavior: 'smooth', block: 'nearest' }); } catch (e) { /* noop */ }
        if (autoClose > 0) {
            setTimeout(function () {
                $container.find('.alert').alert('close');
            }, autoClose);
        }
    }

    /**
     * Render HMO / cash coverage badge inline (Plan §2.1 — replaces 8+ inline duplications)
     */
    function renderCoverageBadge(mode, payable, claims) {
        if (!mode || mode === 'null' || mode === 'undefined') return '';
        return '<div class="small mt-1">' +
            '<span class="badge bg-info">' + mode.toUpperCase() + '</span> ' +
            '<span class="text-danger">Pay: ' + (payable || 0) + '</span> ' +
            '<span class="text-success">Claims: ' + (claims || 0) + '</span>' +
            '</div>';
    }

    function toNumber(val, fallback) {
        var n = parseFloat(val);
        return Number.isFinite(n) ? n : (fallback || 0);
    }

    function formatAmount(val) {
        return toNumber(val, 0).toLocaleString();
    }

    function renderSearchResultItem(cfg) {
        ensureSearchStyles();
        cfg = cfg || {};
        var id = cfg.id || '';
        var category = cfg.category || '';
        var name = cfg.name || 'Unknown';
        var code = cfg.code || '';
        var qty = cfg.qty;
        var price = toNumber(cfg.price, 0);
        var payable = toNumber(cfg.payable, price);
        var claims = toNumber(cfg.claims, 0);
        var mode = (cfg.mode || '').toString();
        var modeLc = mode.toLowerCase();
        var alreadyAdded = !!cfg.alreadyAdded;
        var alreadyLabel = cfg.alreadyLabel || 'Already Added';
        var onClick = cfg.onClick || '';
        var isCombo = !!cfg.isCombo;
        var bundleItems = cfg.bundleItems || [];

        var showCoverage = !!mode || claims > 0 || payable !== price;
        var modeClass = modeLc ? ' mode-' + modeLc.replace(/[^a-z0-9_-]/g, '') : '';
        var itemClass = alreadyAdded ? 'list-group-item co-already-added' : 'list-group-item list-group-item-action';
        var display = code ? (name + '[' + code + ']') : name;
        var lead = category ? '[' + category + '] ' : '';
        var stockHtml = (qty !== undefined && qty !== null)
            ? '<span class="co-search-stock text-muted">' + qty + ' avail.</span>'
            : '';
        var clickAttr = (!alreadyAdded && onClick) ? ' onclick="' + onClick.replace(/"/g, "&quot;") + '"' : '';
        
        // Add combo badge if this is a combo
        var comboBadge = isCombo ? '<span class="badge bg-info ms-2" style="font-size:0.7rem;font-weight:600;">[COMBO]</span>' : '';

        // Build bundle items HTML if this is a combo
        var bundleItemsHtml = '';
        if (isCombo && bundleItems && bundleItems.length > 0) {
            bundleItemsHtml = '<div class="co-combo-items" style="margin-top:8px;padding:8px;background:#f8f9fa;border-left:3px solid #0d6efd;border-radius:3px;">' +
                '<small style="color:#666;font-weight:600;">Includes:</small>' +
                '<ul style="margin:6px 0 0 16px;list-style:disc;font-size:0.8rem;color:#555;">';
            for (var i = 0; i < bundleItems.length; i++) {
                var item = bundleItems[i];
                var itemName = item.name || 'Unknown';
                var itemQty = item.qty && item.qty !== 1 ? ' (' + item.qty + ')' : '';
                bundleItemsHtml += '<li>' + itemName + itemQty + '</li>';
            }
            bundleItemsHtml += '</ul></div>';
        }

        return '<li class="' + itemClass + '" data-item-id="' + id + '"' + clickAttr + '>' +
            '<div class="co-search-title">' + lead + '<b>' + display + '</b>' + comboBadge + '</div>' +
            '<div class="co-search-meta">' +
                '<span class="co-search-price">' + (showCoverage ? '<s style="color:#999;font-weight:400">NGN ' + formatAmount(price) + '</s>' : 'NGN ' + formatAmount(price)) + '</span>' +
                stockHtml +
            '</div>' +
            (showCoverage ? '<div class="co-search-coverage">' +
                '<span class="co-search-coverage-label">Coverage:</span>' +
                '<span class="co-search-pay">Pay: NGN ' + formatAmount(payable) + '</span>' +
                '<span class="co-search-claim">Claim: NGN ' + formatAmount(claims) + '</span>' +
                (mode ? '<span class="co-search-mode' + modeClass + '">' + mode.toUpperCase() + '</span>' : '') +
            '</div>' : '') +
            bundleItemsHtml +
            (alreadyAdded ? '<span class="badge bg-warning ms-2">' + alreadyLabel + '</span>' : '') +
        '</li>';
    }

    function ensureSearchStyles() {
        if (document.getElementById('co-search-rich-styles')) return;
        var style = document.createElement('style');
        style.id = 'co-search-rich-styles';
        style.textContent = '\n.co-search-dropdown{z-index:1060;max-height:320px;overflow-y:auto;overflow-x:hidden;background:#fff;border:1px solid #dee2e6;box-shadow:0 8px 20px rgba(0,0,0,.14);border-radius:0 0 8px 8px;padding:0;list-style:none;}\n.co-search-dropdown .list-group-item{cursor:pointer;border-left:3px solid transparent;transition:all .15s ease;padding:10px 12px;}\n.co-search-dropdown .list-group-item:hover{background:#f0f8ff;border-left-color:#0d6efd;}\n.co-search-dropdown .co-already-added{cursor:not-allowed;background:#fff8e1 !important;opacity:.9;}\n.co-search-title{font-weight:600;color:#2c3e50;font-size:.9rem;}\n.co-search-meta{display:flex;align-items:center;gap:8px;margin-top:4px;}\n.co-search-price{font-weight:600;color:#1b8f4f;font-size:.84rem;}\n.co-search-stock{font-size:.76rem;margin-left:auto;}\n.co-search-coverage{display:flex;flex-wrap:wrap;align-items:center;gap:8px;margin-top:5px;padding-top:5px;border-top:1px dashed #e0e0e0;font-size:.78rem;}\n.co-search-coverage-label{font-size:.72rem;color:#888;}\n.co-search-pay{color:#e67e22;font-weight:600;}\n.co-search-claim{color:#1b8f4f;font-weight:600;}\n.co-search-mode{font-size:.68rem;padding:1px 6px;border-radius:4px;font-weight:700;letter-spacing:.2px;}\n.co-search-mode.mode-express{background:#d4edda;color:#155724;}\n.co-search-mode.mode-primary{background:#cce5ff;color:#004085;}\n.co-search-mode.mode-secondary{background:#fff3cd;color:#856404;}\n.co-search-mode.mode-hmo{background:#d1ecf1;color:#0c5460;}\n.co-search-mode.mode-cash{background:#f1f3f5;color:#495057;}\n.co-search-empty,.co-search-loading{text-align:center;color:#6c757d;font-style:italic;}\n';
        document.head.appendChild(style);
    }

    /* ═══════════════════════════════════════════
       STRUCTURED DOSE BUILDER  (Plan §2.1 — buildStructuredDoseHtml)
       Exact selectors match current codebase:
         Doctor: .dose-amount, .dose-unit, .dose-route, .dose-frequency, .dose-duration,
                 .dose-duration-unit, .dose-qty, .structured-dose-value
         Nurse:  .cr-dose-amount, .cr-dose-unit, .cr-dose-route, .cr-dose-freq,
                 .cr-dose-dur, .cr-dose-dur-unit, .cr-dose-qty, .cr-structured-dose-value
       ═══════════════════════════════════════════ */

    /**
     * Build structured dose HTML for a single drug row.
     * @param {object} cfg
     *   cfg.prefix        - '' for doctor, 'cr-' for nurse
     *   cfg.cssPrefix     - class prefix: '' → '.dose-amount', 'cr-' → '.cr-dose-amount'
     *   cfg.hiddenName    - hidden input name: 'consult_presc_dose[]' or 'cr_presc_dose[]'
     *   cfg.wrapperClass  - 'structured-dose' or 'cr-structured-dose'
     *   cfg.hiddenClass   - 'structured-dose-value' or 'cr-structured-dose-value'
     *   cfg.onchange      - JS string for onchange handler
     *   cfg.drugName      - (optional) product name for inline calculator
     *   cfg.rowId         - (optional) unique row id for inline calculator targeting
     * @returns {string} HTML string
     */
    function buildStructuredDoseHtml(cfg) {
        var p = cfg.cssPrefix || '';
        var oc = cfg.onchange || '';
        var wrapCls = cfg.wrapperClass || (p ? 'cr-structured-dose' : 'structured-dose');
        var hiddenCls = cfg.hiddenClass || (p ? 'cr-structured-dose-value' : 'structured-dose-value');
        var hiddenName = cfg.hiddenName || (p ? 'cr_presc_dose[]' : 'consult_presc_dose[]');

        // Selector class names — must exactly match existing codebase selectors
        var amtCls   = p ? 'cr-dose-amount' : 'dose-amount';
        var unitCls  = p ? 'cr-dose-unit' : 'dose-unit';
        var routeCls = p ? 'cr-dose-route' : 'dose-route';
        var freqCls  = p ? 'cr-dose-freq' : 'dose-frequency';
        var durCls   = p ? 'cr-dose-dur' : 'dose-duration';
        var durUCls  = p ? 'cr-dose-dur-unit' : 'dose-duration-unit';
        var qtyCls   = p ? 'cr-dose-qty' : 'dose-qty';

        var rowIdAttr = cfg.rowId ? ' data-row-id="' + cfg.rowId + '"' : '';

        // focus = start periodic save; blur = immediate save + stop periodic; input = 3s idle save
        var focusAttr = 'onfocus="ClinicalOrdersKit.startPeriodicSave(this)"';
        var blurAttr  = 'onblur="ClinicalOrdersKit.stopPeriodicSave(this); ClinicalOrdersKit.cancelIdleTimer(this); ' + oc + '"';
        var idleAttr  = 'oninput="ClinicalOrdersKit.scheduleIdleUpdate(this, function(){ ' + oc + ' }, 3000)"';
        // selects fire on change (no typing), treat like blur
        var selAttr   = 'onchange="ClinicalOrdersKit.cancelIdleTimer(this); ' + oc + '"';

        return '<div class="' + wrapCls + '"' + rowIdAttr + '>' +
            '<div class="row g-1 mb-1">' +
                '<div class="col-4" style="min-width:90px;">' +
                    '<span class="co-field-label">Amount</span>' +
                    '<input type="number" class="form-control form-control-sm ' + amtCls + '" placeholder="e.g. 500" min="0" step="0.01" style="min-width:80px;" ' + focusAttr + ' ' + blurAttr + ' ' + idleAttr + '>' +
                    '<span class="co-field-hint">e.g. 500, 1.5</span>' +
                '</div>' +
                '<div class="col-4" style="min-width:90px;">' +
                    '<span class="co-field-label">Unit</span>' +
                    '<select class="form-select form-select-sm ' + unitCls + '" style="min-width:80px;" ' + selAttr + '>' +
                        '<option value="mg">mg</option><option value="g">g</option><option value="ml">ml</option>' +
                        '<option value="IU">IU</option><option value="mcg">mcg</option><option value="units">units</option>' +
                        '<option value="drops">drops</option><option value="puffs">puffs</option>' +
                    '</select>' +
                '</div>' +
                '<div class="col-4" style="min-width:110px;">' +
                    '<span class="co-field-label">Route</span>' +
                    '<select class="form-select form-select-sm ' + routeCls + '" style="min-width:100px;" ' + selAttr + '>' +
                        '<option value="PO">PO (Oral)</option><option value="IV">IV</option><option value="IM">IM</option>' +
                        '<option value="SC">SC</option><option value="SL">SL</option><option value="PR">PR</option>' +
                        '<option value="INH">INH (Inhaled)</option><option value="TOP">Topical</option>' +
                        '<option value="OPTH">Ophthalmic</option><option value="OT">Otic</option><option value="NGT">NGT</option>' +
                        '<option value="PV">PV (Per Vagina)</option><option value="OTHERS">OTHERS</option>' +
                    '</select>' +
                '</div>' +
            '</div>' +
            '<div class="row g-1">' +
                '<div class="col-4" style="min-width:110px;">' +
                    '<span class="co-field-label">Frequency</span>' +
                    '<select class="form-select form-select-sm ' + freqCls + '" style="min-width:100px;" ' + selAttr + '>' +
                        '<option value="OD">OD (once daily)</option><option value="BD">BD (twice daily)</option>' +
                        '<option value="TDS">TDS (3x daily)</option><option value="QID">QID (4x daily)</option>' +
                        '<option value="Q4H">Q4H</option><option value="Q6H">Q6H</option><option value="Q8H">Q8H</option>' +
                        '<option value="Q12H">Q12H</option><option value="PRN">PRN (as needed)</option><option value="STAT">STAT (once)</option>' +
                    '</select>' +
                '</div>' +
                '<div class="col-4" style="min-width:120px;">' +
                    '<span class="co-field-label">Duration</span>' +
                    '<div class="input-group input-group-sm">' +
                        '<input type="number" class="form-control ' + durCls + '" placeholder="e.g. 5" min="1" style="min-width:52px;" ' + focusAttr + ' ' + blurAttr + ' ' + idleAttr + '>' +
                        '<select class="form-select ' + durUCls + '" style="min-width:50px; max-width:70px;" ' + selAttr + '>' +
                            '<option value="days">d</option><option value="weeks">w</option><option value="months">m</option>' +
                        '</select>' +
                    '</div>' +
                    '<span class="co-field-hint">e.g. 5 days</span>' +
                '</div>' +
                '<div class="col-4" style="min-width:90px;">' +
                    '<span class="co-field-label">Qty to dispense</span>' +
                    '<div class="input-group input-group-sm">' +
                        '<input type="number" class="form-control ' + qtyCls + '" placeholder="e.g. 10" min="1" style="min-width:75px;" ' + focusAttr + ' ' + blurAttr + ' ' + idleAttr + '>' +
                    '</div>' +
                    '<span class="co-field-hint">auto-calculated</span>' +
                '</div>' +
            '</div>' +
            // Per-drug calculator button (Plan §2.3)
            (cfg.drugName ? '<button type="button" class="btn btn-sm btn-outline-info mt-1 w-100 calc-toggle-btn" ' +
                'onclick="ClinicalOrdersKit.toggleRowCalc(this, \'' + cfg.drugName.replace(/'/g, "\\'") + '\', \'' + (cfg.rowId || '') + '\', \'' + (p || '') + '\')">' +
                '<i class="fa fa-calculator"></i> Calculator</button>' : '') +
            '<input type="hidden" name="' + hiddenName + '" class="' + hiddenCls + '" value="">' +
        '</div>';
    }

    /* ─── Idle-timer helpers (blur = immediate, idle 3s = auto-save) ─── */
    var _idleTimers = {};

    /**
     * Schedule a callback after `ms` milliseconds of idle on a field.
     * Each element gets its own timer key so they don't clobber each other.
     */
    function scheduleIdleUpdate(el, fn, ms) {
        var key = _idleKey(el);
        if (_idleTimers[key]) clearTimeout(_idleTimers[key]);
        _idleTimers[key] = setTimeout(function () {
            delete _idleTimers[key];
            fn.call(el);
        }, ms || 3000);
    }

    /* ─── Periodic save while focused (Plan §4.3 extension) ─── */
    var _periodicTimers = {};

    /**
     * Start a periodic timer to trigger updateDoseValue every 5 seconds while a field is focused.
     */
    function startPeriodicSave(el) {
        var key = _idleKey(el);
        if (_periodicTimers[key]) clearInterval(_periodicTimers[key]);
        
        // Detect prefix from name attribute (e.g. cr_presc_dose[] -> cr-)
        var name = el.name || '';
        var p = '';
        if (name.indexOf('cr_') === 0) p = 'cr-';
        else if (name.indexOf('mco_') === 0) p = 'mco-';
        
        _periodicTimers[key] = setInterval(function() {
            updateDoseValue(el, p);
        }, 5000);
    }

    /**
     * Stop the periodic timer for an element.
     */
    function stopPeriodicSave(el) {
        var key = _idleKey(el);
        if (_periodicTimers[key]) {
            clearInterval(_periodicTimers[key]);
            delete _periodicTimers[key];
        }
    }

    /**
     * Cancel any pending idle timer for an element (called on blur before immediate fire).
     */
    function cancelIdleTimer(el) {
        var key = _idleKey(el);
        if (_idleTimers[key]) {
            clearTimeout(_idleTimers[key]);
            delete _idleTimers[key];
        }
    }

    function _idleKey(el) {
        // Use the closest tr's record-id + field class for uniqueness
        var $el = $(el);
        var rowId = $el.closest('tr').attr('data-record-id') || '0';
        var cls = (el.className || '').split(/\s+/).filter(function(c) {
            return /dose|freq|dur|route|unit|amt|qty|note/.test(c);
        })[0] || el.name || 'field';
        return rowId + ':' + cls;
    }

    /**
     * Auto-calculate Qty from frequency × duration (Plan §2.1)
     * Works for both doctor and nurse by reading the correct class selectors.
     */
    function autoCalculateQty($row, cssPrefix) {
        var p = cssPrefix || '';
        var freqSel = p ? '.cr-dose-freq' : '.dose-frequency';
        var durSel  = p ? '.cr-dose-dur' : '.dose-duration';
        var durUSel = p ? '.cr-dose-dur-unit' : '.dose-duration-unit';
        var qtySel  = p ? '.cr-dose-qty' : '.dose-qty';

        var freq = $row.find(freqSel).val() || 'OD';
        var dur = parseFloat($row.find(durSel).val()) || 0;
        var durUnit = $row.find(durUSel).val() || 'days';

        if (dur > 0 && freq !== 'PRN') {
            var totalDays = dur * (DUR_UNIT_MULTIPLIER_MAP[durUnit] || 1);
            var perDay = FREQ_MULTIPLIER_MAP[freq] || 1;
            var qty = Math.ceil(totalDays * perDay);
            $row.find(qtySel).val(qty);
            // Hospital Config "Default Pharmacy Quantity to 1": the calculated Qty stays in the
            // dose string; the real dispense quantity (pack steppers) is kept at its own value.
            if (!pharmacyDefaultQtyToOne()) {
                fitPacksToQty($row.closest('tr'), qty);
            }
        }
    }


    /* ═══════════════════════════════════════════
       PACK QUANTITY  (prescriber sets qty across packaging levels)
       ═══════════════════════════════════════════
       A strip of steppers under each prescription's dose: one per packaging level (largest first)
       plus the base unit, e.g. [2] Box [3] Strip [4] Tablet = 64 Tablets. It is sent as
       packaging_breakdown with the debounced dose save; the server recomputes the base units.
       With Hospital Config "Prescriptions require billing" off, the first quantity bills the
       prescription and it goes straight to Dispense. */

    var _packCache = {};

    function _url(path) {
        return (typeof window.wbUrl === 'function') ? window.wbUrl(path) : path;
    }

    function pharmacyBillsAtOrdering() {
        var cfg = window.WORKBENCH_CONFIG || {};
        return cfg.pharmacyRequiresBilling === false;
    }

    /** Hospital Config "Default Pharmacy Quantity to 1" (on unless explicitly switched off). */
    function pharmacyDefaultQtyToOne() {
        var cfg = window.WORKBENCH_CONFIG || {};
        return cfg.pharmacyDefaultQtyToOne !== false;
    }

    function loadPackagings(productId) {
        if (!_packCache[productId]) {
            _packCache[productId] = $.get(_url('/products/' + productId + '/packagings'));
        }
        return _packCache[productId];
    }

    /** Prefix of the dose handler this row belongs to ('' doctor, 'cr-' nurse, 'mco-' maternity). */
    function _rowPrefix($tr) {
        var name = $tr.find('input[name$="_presc_dose[]"]').attr('name') || '';
        if (name.indexOf('cr_') === 0) return 'cr-';
        if (name.indexOf('mco_') === 0) return 'mco-';
        return '';
    }

    function attachPackQty($tr, item) {
        if (!$tr || !$tr.length || $tr.find('.co-pack-qty').length) return;
        var $doseInput = $tr.find('input[name$="_presc_dose[]"]').first();
        var $cell = $doseInput.length ? $doseInput.closest('td') : $tr.children('td').eq(1);
        var required = pharmacyBillsAtOrdering();
        var $strip = $(
            '<div class="co-pack-qty' + (required ? ' co-pack-required' : '') + '" data-product-id="' + item.product_id + '">' +
                '<span class="co-field-label">Quantity' + (required ? ' <em>(required)</em>' : ' <em>(optional)</em>') + '</span>' +
                '<div class="co-pack-steppers"><span class="text-muted small">Loading packs…</span></div>' +
                '<span class="co-pack-total"></span>' +
                '<span class="co-pack-status"></span>' +
            '</div>'
        );
        $cell.append($strip);

        loadPackagings(item.product_id).done(function (resp) {
            var levels = (resp.packagings || []).slice().sort(function (a, b) { return b.base_unit_qty - a.base_unit_qty; })
                .filter(function (l) { return l.base_unit_qty > 1; });
            var base = resp.base_unit_name || 'unit';
            var initial = {};
            (item.packaging_breakdown || []).forEach(function (r) { initial[r.packaging_id || ''] = r.count; });
            if (!item.packaging_breakdown && item.qty && item.status && item.status > 1) initial[''] = item.qty;
            // Default Pharmacy Quantity to 1: a new prescription's real quantity starts at 1 base
            // unit, regardless of any quantity calculated inside the dose string.
            if (!(item.packaging_breakdown || []).length && pharmacyDefaultQtyToOne()) {
                var defaultQty = parseFloat(item.qty) > 0 ? parseFloat(item.qty) : 1;
                initial = {};
                initial[''] = defaultQty;
            }

            var html = '';
            levels.forEach(function (l) {
                html += _stepHtml(l.id, l.name, l.base_unit_qty, initial[l.id] || 0, l.is_default_dispense);
            });
            html += _stepHtml('', base, 1, initial[''] || 0, false);
            $strip.data('base-name', base).find('.co-pack-steppers').html(html);
            _renderPackTotal($strip);
            if (item.status) _showPackStatus($tr, item.status);
        }).fail(function () {
            $strip.find('.co-pack-steppers').html('<span class="text-muted small">Packs unavailable</span>');
        });

        $strip.on('input change', '.co-pack-count', function () {
            _renderPackTotal($strip);
            if (!pharmacyDefaultQtyToOne()) _syncQtyField($tr, $strip);
            if ($tr.hasClass('co-draft-row')) {
                _placeDraftMedication($tr);
            } else {
                _savePackQty($tr);
            }
        });
        $strip.on('click', '.co-pack-btn', function () {
            var $in = $(this).siblings('.co-pack-count');
            var v = Math.max(0, (parseFloat($in.val()) || 0) + ($(this).data('step') || 0));
            $in.val(v).trigger('change');
        });
    }

    function _stepHtml(pkgId, name, perUnit, value, isDefault) {
        return '<div class="co-pack-step' + (isDefault ? ' co-pack-default' : '') + '" title="' + (perUnit > 1 ? perUnit + ' units each' : '') + '">' +
            '<button type="button" class="co-pack-btn" data-step="-1" aria-label="Fewer ' + name + '">−</button>' +
            '<input type="number" inputmode="numeric" min="0" step="1" class="co-pack-count" data-packaging-id="' + pkgId + '" data-base="' + perUnit + '" value="' + value + '" aria-label="' + name + '">' +
            '<button type="button" class="co-pack-btn" data-step="1" aria-label="More ' + name + '">+</button>' +
            '<span class="co-pack-name">' + name + '</span>' +
        '</div>';
    }

    function _packTotal($strip) {
        var total = 0;
        $strip.find('.co-pack-count').each(function () {
            total += (parseFloat(this.value) || 0) * (parseFloat($(this).data('base')) || 1);
        });
        return Math.ceil(total);
    }

    function _renderPackTotal($strip) {
        var total = _packTotal($strip);
        $strip.find('.co-pack-total').text(total > 0 ? '= ' + total + ' ' + ($strip.data('base-name') || 'units') : '');
        $strip.toggleClass('co-pack-missing', total <= 0);
    }

    /** Structured mode keeps "Qty to dispense" equal to the pack total (unless the setting decouples them). */
    function _syncQtyField($tr, $strip) {
        if (pharmacyDefaultQtyToOne()) return;
        var total = _packTotal($strip);
        $tr.find('.dose-qty, .cr-dose-qty').val(total > 0 ? total : '');
    }

    /** Fill the steppers from a base-unit quantity: whole default-dispense packs, rounded up. */
    function fitPacksToQty($tr, qty) {
        if (pharmacyDefaultQtyToOne()) return;
        var $strip = $tr.find('.co-pack-qty');
        if (!$strip.length || !qty) return;
        var $inputs = $strip.find('.co-pack-count');
        if (!$inputs.length) return;
        var $target = $strip.find('.co-pack-default .co-pack-count');
        if (!$target.length) $target = $inputs.last(); // base unit
        $inputs.val(0);
        var per = parseFloat($target.data('base')) || 1;
        $target.val(Math.ceil(qty / per));
        _renderPackTotal($strip);
        if ($tr.hasClass('co-draft-row')) _placeDraftMedication($tr);
    }

    function packPayload($tr) {
        var $strip = $tr ? $tr.find('.co-pack-qty') : $();
        if (!$strip.length || _packTotal($strip) <= 0) return {};
        var rows = [];
        $strip.find('.co-pack-count').each(function () {
            var c = parseFloat(this.value) || 0;
            if (c > 0) rows.push({ packaging_id: $(this).data('packaging-id') || '', count: c });
        });
        return { packaging_breakdown: rows };
    }

    /** Push a pack change through the same debounced dose save. */
    function _savePackQty($tr) {
        var p = _rowPrefix($tr);
        var $qty = $tr.find('.dose-qty, .cr-dose-qty').first();
        var $dose = $tr.find('input[name$="_presc_dose[]"]').first();
        var el = $qty.length ? $qty[0] : $dose[0];
        $tr.data('pack-driven', true); // the steppers changed: keep their exact mix
        if (el) updateDoseValue(el, p);
    }

    /** Draft prescription row: shown at once, placed (POST) when the first quantity is entered. */
    function _addDraftMedication(config) {
        var $table = $(config.tableSelector);
        var productId = config.payload.product_id;
        var $row = $(config.buildRowHtml({ success: true, id: '', item: { product_id: productId } })).filter('tr').first();
        $row.attr('data-record-id', '').addClass('co-draft-row').data('draft-config', config);
        $table.append($row);
        attachPackQty($row, { product_id: productId });
        $row.find('.co-pack-status').html('<span class="badge bg-warning text-dark">Not ordered yet · set the quantity</span>');
        updateStatusLine(config.tableSelector, config.type);
        // Lets the view fill an initial dose (e.g. from the AI scribe) into the draft row
        if (config.onDraft) config.onDraft($row);
    }

    function _placeDraftMedication($tr) {
        var config = $tr.data('draft-config');
        var qty = packPayload($tr);
        if (!config || !qty.packaging_breakdown || $tr.data('placing')) return;
        $tr.data('placing', true);
        var dose = $tr.find('.structured-dose-value, .cr-structured-dose-value').val() ||
            $tr.find('input[name$="_presc_dose[]"]').first().val() || '';
        var payload = $.extend({}, config.payload, { dose: dose }, qty, { _token: config.csrfToken });
        if (window._activeTreatmentPlan && window._activeTreatmentPlan.id) {
            payload.treatment_plan_id = window._activeTreatmentPlan.id;
            payload.treatment_plan_name = window._activeTreatmentPlan.name;
        }
        $tr.find('.co-pack-status').html('<span class="badge bg-light text-dark">Ordering…</span>');
        $.ajax({ url: config.url, method: 'POST', data: payload })
            .done(function (response) {
                if (!response || !response.success) {
                    $tr.data('placing', false);
                    $tr.find('.co-pack-status').html('<span class="badge bg-danger">' + ((response && response.message) || 'Not ordered') + '</span>');
                    return;
                }
                $tr.attr('data-record-id', response.id).removeClass('co-draft-row').removeData('draft-config');
                _showPackStatus($tr, response.item ? response.item.status : 1);
                $(document).trigger('co:prescription-placed', [response]);
                // Changes made while the order was being placed are sent with the normal save
                if (JSON.stringify(packPayload($tr)) !== JSON.stringify(qty)) _savePackQty($tr);
            })
            .fail(function (xhr) {
                $tr.data('placing', false);
                var msg = xhr.responseJSON ? (xhr.responseJSON.message || 'Server error') : 'Server error';
                $tr.find('.co-pack-status').html('<span class="badge bg-danger">' + msg + '</span>');
            });
    }

    function _showPackStatus($tr, status) {
        var $s = $tr.find('.co-pack-status');
        if (!$s.length) return;
        status = parseInt(status, 10);
        if (status === 2) $s.html('<span class="badge bg-success">Billed · ready to dispense</span>');
        else if (status === 3) $s.html('<span class="badge bg-secondary">Dispensed</span>');
        else $s.html('');
    }

    /**
     * Compose pipe-delimited dose value from structured fields and write to hidden input.
     * (Plan §2.1 — replaces updateStructuredDoseValue / updateDoseVal)
     *
     * @param {HTMLElement} el        - The changed element (any field in the structured-dose row)
     * @param {string}      cssPrefix - '' for doctor, 'cr-' for nurse
     */
    function updateDoseValue(el, cssPrefix) {
        var p = cssPrefix || '';
        var wrapSel = p ? '.cr-structured-dose' : '.structured-dose';
        var $row = $(el).closest(wrapSel);

        var doseValue = '';
        var flashEl = null;

        if ($row.length > 0) {
            // --- Structured Case ---
            // Only auto-calc qty when the changed field is NOT the qty field itself
            var qtySel  = p ? '.cr-dose-qty' : '.dose-qty';
            var $trRow = $(el).closest('tr');
            if (!$(el).hasClass(qtySel.substring(1))) {
                autoCalculateQty($row, p);
            } else if (!$trRow.data('pack-driven')) {
                // Typed straight into "Qty to dispense": mirror it in the pack steppers
                fitPacksToQty($trRow, parseFloat($(el).val()) || 0);
            }
            $trRow.removeData('pack-driven');

            var amtSel     = p ? '.cr-dose-amount' : '.dose-amount';
            var unitSel    = p ? '.cr-dose-unit' : '.dose-unit';
            var routeSel   = p ? '.cr-dose-route' : '.dose-route';
            var freqSel    = p ? '.cr-dose-freq' : '.dose-frequency';
            var durSel     = p ? '.cr-dose-dur' : '.dose-duration';
            var durUSel    = p ? '.cr-dose-dur-unit' : '.dose-duration-unit';
            var qtySel     = p ? '.cr-dose-qty' : '.dose-qty';
            var hiddenSel  = p ? '.cr-structured-dose-value' : '.structured-dose-value';

            var amount  = $row.find(amtSel).val() || '';
            var unit    = $row.find(unitSel).val() || '';
            var route   = $row.find(routeSel).val() || '';
            var freq    = $row.find(freqSel).val() || '';
            var dur     = $row.find(durSel).val() || '';
            var durUnit = $row.find(durUSel).val() || '';
            var qty     = $row.find(qtySel).val() || '';

            var parts = [];
            if (amount) parts.push(amount + unit);
            if (route) parts.push(route);
            if (freq) parts.push(freq);
            if (dur) parts.push(dur + ' ' + durUnit);
            if (qty) parts.push('Qty: ' + qty);

            doseValue = parts.join(' | ');
            $row.find(hiddenSel).val(doseValue);
            flashEl = $row[0];
        } else {
            // --- Simple Case (Mode Toggle fallback) ---
            doseValue = $(el).val() || '';
            flashEl = el.closest('td');
        }

        // Trigger auto-save debounce if a record ID exists on the row (Phase 2)
        var $tr = $(el).closest('tr');
        var recordId = $tr.attr('data-record-id');
        if (recordId && _doseUpdateHandlers[p]) {
            // 4th argument: the prescriber's pack quantity (merged into the PUT payload by each view)
            _doseUpdateHandlers[p](recordId, doseValue, flashEl, packPayload($tr));
        }
    }

    // Registered per-prefix dose update callbacks for auto-save (Phase 2)
    var _doseUpdateHandlers = {};

    /**
     * Register a debounced handler for dose field changes.
     * Called by each view during initialization.
     */
    function onDoseUpdate(cssPrefix, handler) {
        // Fix: Removed double-debounce (handler itself calls debouncedUpdate which handles the 800ms delay)
        _doseUpdateHandlers[cssPrefix || ''] = handler;
    }

    /**
     * Collapse structured dose back to text value (for mode toggle)
     */
    function collapseStructuredDose($td, cssPrefix) {
        var hiddenSel = (cssPrefix || '') ? '.cr-structured-dose-value' : '.structured-dose-value';
        return $td.find(hiddenSel).val() || '';
    }

    /* ═══════════════════════════════════════════
       DOSE MODE TOGGLE  (Plan §2.2 — initDoseModeToggle)
       ═══════════════════════════════════════════ */

    /**
     * Initialize the segmented dose mode toggle (Plan §2.2).
     * @param {object} config
     *   config.prefix         - '' or 'cr_' (radio input name/id prefix)
     *   config.cssPrefix      - '' or 'cr-' (CSS class prefix for dose fields)
     *   config.tableSelector  - e.g. '#selected-products' or '#cr-selected-products'
     *   config.idInputName    - e.g. 'consult_presc_id[]' or 'cr_presc_id[]'
     *   config.doseInputName  - e.g. 'consult_presc_dose[]' or 'cr_presc_dose[]'
     *   config.onchange       - JS string for field onchange (e.g. "updateStructuredDoseValue(this)")
     *   config.onToggle       - optional callback(isStructured)
     * @returns { isStructured: boolean }
     */
    function initDoseModeToggle(config) {
        var simpleRadio = document.getElementById(config.prefix + 'dose_mode_simple');
        var structuredRadio = document.getElementById(config.prefix + 'dose_mode_structured');
        var state = { isStructured: false };

        if (!simpleRadio || !structuredRadio) {
            var hiddenInput = document.querySelector('input[name="' + config.prefix + 'dose_mode"]');
            if (hiddenInput) {
                state.isStructured = (hiddenInput.value === 'structured');
            } else {
                var checkbox = document.getElementById(config.prefix + 'dose_mode_toggle');
                if (checkbox) {
                    state.isStructured = checkbox.checked;
                }
            }
            return state;
        }

        state.isStructured = !!(structuredRadio && structuredRadio.checked);

        function convertRows(isStructured) {
            $(config.tableSelector + ' tr').each(function () {
                var $row = $(this);
                var $td = $row.find('input[name="' + config.doseInputName + '"]').closest('td');
                if (!$td.length) {
                    $td = $row.find('.structured-dose, .cr-structured-dose').closest('td');
                }
                if (!$td.length) {
                    $td = $row.find('td:eq(1)');
                }
                if (!$td.length) return;

                // Keep the pack-quantity strip (and its handlers) across the dose-mode rebuild
                var $pack = $td.children('.co-pack-qty').detach();
                var hiddenId = $td.find('input[name="' + config.idInputName + '"]').prop('outerHTML') || '';
                if (isStructured) {
                    var val = $td.find('input[name="' + config.doseInputName + '"]').val() || '';
                    $td.html(buildStructuredDoseHtml({
                        cssPrefix: config.cssPrefix,
                        hiddenName: config.doseInputName,
                        onchange: config.onchange,
                        drugName: $row.attr('data-drug-name') || '',
                        rowId: $row.attr('data-row-id') || ''
                    }) + hiddenId);

                    if (val) {
                        var parts = val.split('|');
                        var amtSel    = (config.cssPrefix || '') ? '.cr-dose-amount' : '.dose-amount';
                        var unitSel   = (config.cssPrefix || '') ? '.cr-dose-unit' : '.dose-unit';
                        var routeSel  = (config.cssPrefix || '') ? '.cr-dose-route' : '.dose-route';
                        var freqSel   = (config.cssPrefix || '') ? '.cr-dose-freq' : '.dose-frequency';
                        var durSel    = (config.cssPrefix || '') ? '.cr-dose-dur' : '.dose-duration';
                        var durUSel   = (config.cssPrefix || '') ? '.cr-dose-dur-unit' : '.dose-duration-unit';
                        var qtySel    = (config.cssPrefix || '') ? '.cr-dose-qty' : '.dose-qty';
                        var hiddenSel = (config.cssPrefix || '') ? '.cr-structured-dose-value' : '.structured-dose-value';

                        if (parts.length >= 7) {
                            $td.find(amtSel).val(parts[0]);
                            $td.find(unitSel).val(parts[1]);
                            $td.find(routeSel).val(parts[2]);
                            $td.find(freqSel).val(parts[3]);
                            $td.find(durSel).val(parts[4]);
                            $td.find(durUSel).val(parts[5]);
                            $td.find(qtySel).val(parts[6]);
                            $td.find(hiddenSel).val(val);
                        } else {
                            $td.find(hiddenSel).val(val);
                        }
                    }
                } else {
                    var collapsed = collapseStructuredDose($td, config.cssPrefix);
                    if (!collapsed) {
                        collapsed = $td.find('input[name="' + config.doseInputName + '"]').val() || '';
                    }
                    var oc = config.onchange;
                    var focusAttr = 'onfocus="ClinicalOrdersKit.startPeriodicSave(this)"';
                    var blurAttr  = 'onblur="ClinicalOrdersKit.stopPeriodicSave(this); ClinicalOrdersKit.cancelIdleTimer(this); ' + oc + '"';
                    var idleAttr  = 'oninput="ClinicalOrdersKit.scheduleIdleUpdate(this, function(){ ' + oc + ' }, 3000)"';

                    $td.html('<input type="text" class="form-control form-control-sm" name="' +
                        config.doseInputName + '" value="' + collapsed + '" placeholder="e.g. 500mg BD x 5days" ' + focusAttr + ' ' + blurAttr + ' ' + idleAttr + ' required>' + hiddenId);
                }
                if ($pack.length) {
                    $td.append($pack);
                    // Structured mode: "Qty to dispense" mirrors the pack total (unless decoupled)
                    if (!pharmacyDefaultQtyToOne()) {
                        var t = _packTotal($pack);
                        if (t > 0) $td.find('.dose-qty, .cr-dose-qty').val(t);
                    }
                }
            });
        }

        simpleRadio.addEventListener('change', function () {
            state.isStructured = false;
            convertRows(false);
            if (config.onToggle) config.onToggle(false);
        });
        structuredRadio.addEventListener('change', function () {
            state.isStructured = true;
            convertRows(true);
            if (config.onToggle) config.onToggle(true);
        });

        return state;
    }

    /* ═══════════════════════════════════════════
       PER-DRUG INLINE CALCULATOR  (Plan §2.3)
       ═══════════════════════════════════════════ */

    /**
     * Parse strength + unit from a drug product name (Plan §2.3).
     * Examples:
     *   "Amoxicillin 500mg Capsules" → { amount: 500, unit: 'mg' }
     *   "Paracetamol Syrup"          → null
     */
    function parseStrengthFromName(name) {
        var match = (name || '').match(/(\d+(?:\.\d+)?)\s*(mg|g|ml|mcg|iu|units?)\b/i);
        if (match) {
            return {
                amount: parseFloat(match[1]),
                unit: match[2].toLowerCase().replace(/^unit$/, 'units')
            };
        }
        return null;
    }

    /**
     * Build the inline calculator row HTML for a drug (Plan §2.3).
     */
    function buildInlineCalculatorHtml(drugName, rowId, cssPrefix) {
        var strength = parseStrengthFromName(drugName);
        var strengthVal = strength ? strength.amount : '';
        var strengthUnit = strength ? strength.unit : 'mg';
        var strengthBadge = strength ? '<span class="badge bg-success ms-1" style="font-size:0.7em;">auto-detected</span>' : '';
        var weight = window.patientWeight || '';
        var id = 'calc_' + (rowId || Date.now());

        return '<tr class="calc-row calc-enter" data-calc-for="' + rowId + '">' +
            '<td colspan="4" class="p-2">' +
                '<div class="dose-calc-inline border rounded p-2 bg-light">' +
                    '<div class="d-flex justify-content-between align-items-center mb-2">' +
                        '<strong><i class="fa fa-calculator text-info"></i> Calculator for ' + $('<span>').text(drugName).html() + '</strong>' +
                        '<button type="button" class="btn-close btn-sm" onclick="ClinicalOrdersKit.closeCalc(\'' + rowId + '\')"></button>' +
                    '</div>' +
                    '<div class="row g-2">' +
                        '<div class="col-6 col-md-3">' +
                            '<label class="form-label small">Weight (kg)</label>' +
                            '<input type="number" class="form-control form-control-sm calc-weight" id="' + id + '_weight" ' +
                                'step="0.1" min="0" value="' + weight + '" oninput="ClinicalOrdersKit.liveCalc(\'' + rowId + '\',\'' + (cssPrefix || '') + '\')">' +
                        '</div>' +
                        '<div class="col-6 col-md-3">' +
                            '<label class="form-label small">Dose/kg (mg/kg)</label>' +
                            '<input type="number" class="form-control form-control-sm calc-dose-per-kg" id="' + id + '_dpk" ' +
                                'step="0.01" min="0" oninput="ClinicalOrdersKit.liveCalc(\'' + rowId + '\',\'' + (cssPrefix || '') + '\')">' +
                        '</div>' +
                        '<div class="col-6 col-md-3">' +
                            '<label class="form-label small">Frequency</label>' +
                            '<select class="form-select form-select-sm calc-freq" id="' + id + '_freq" onchange="ClinicalOrdersKit.liveCalc(\'' + rowId + '\',\'' + (cssPrefix || '') + '\')">' +
                                '<option value="1">OD (once daily)</option><option value="2">BD (twice daily)</option>' +
                                '<option value="3">TDS (three times)</option><option value="4">QID (four times)</option>' +
                                '<option value="6">Q4H (every 4 hrs)</option>' +
                            '</select>' +
                        '</div>' +
                        '<div class="col-6 col-md-3">' +
                            '<label class="form-label small">Duration (days)</label>' +
                            '<input type="number" class="form-control form-control-sm calc-duration" id="' + id + '_dur" ' +
                                'min="1" value="5" oninput="ClinicalOrdersKit.liveCalc(\'' + rowId + '\',\'' + (cssPrefix || '') + '\')">' +
                        '</div>' +
                    '</div>' +
                    '<div class="row g-2 mt-1">' +
                        '<div class="col-6 col-md-3">' +
                            '<label class="form-label small">Strength ' + strengthBadge + '</label>' +
                            '<div class="input-group input-group-sm">' +
                                '<input type="number" class="form-control calc-tab-strength" id="' + id + '_str" ' +
                                    'step="0.01" min="0" value="' + strengthVal + '" oninput="ClinicalOrdersKit.liveCalc(\'' + rowId + '\',\'' + (cssPrefix || '') + '\')">' +
                                '<input type="hidden" class="calc-tab-strength-unit" value="' + strengthUnit + '">' +
                                '<span class="input-group-text">' + strengthUnit + '</span>' +
                            '</div>' +
                        '</div>' +
                        '<div class="col-12 col-md-6">' +
                            '<div class="calc-results mt-2 small" id="' + id + '_results">' +
                                '<span class="text-muted">Enter weight and dose/kg to calculate...</span>' +
                            '</div>' +
                        '</div>' +
                        '<div class="col-12 col-md-3 d-flex align-items-end gap-1">' +
                            '<button type="button" class="btn btn-sm btn-primary flex-grow-1" ' +
                                'onclick="ClinicalOrdersKit.applyCalcToRow(\'' + rowId + '\',\'' + (cssPrefix || '') + '\')">' +
                                '<i class="fa fa-check"></i> Apply</button>' +
                            '<button type="button" class="btn btn-sm btn-outline-secondary" ' +
                                'onclick="ClinicalOrdersKit.closeCalc(\'' + rowId + '\')">' +
                                '<i class="fa fa-times"></i></button>' +
                        '</div>' +
                    '</div>' +
                '</div>' +
            '</td>' +
        '</tr>';
    }

    /**
     * Toggle inline calculator for a drug row (Plan §2.3).
     */
    function toggleRowCalc(btn, drugName, rowId, cssPrefix) {
        var $existing = $('tr.calc-row[data-calc-for="' + rowId + '"]');
        if ($existing.length) {
            $existing.remove();
            return;
        }
        // Close any other open calculators
        $('tr.calc-row').remove();

        var $drugRow = $(btn).closest('tr');
        var calcHtml = buildInlineCalculatorHtml(drugName, rowId, cssPrefix);
        $drugRow.after(calcHtml);
    }

    /**
     * Close an inline calculator row.
     */
    function closeCalc(rowId) {
        $('tr.calc-row[data-calc-for="' + rowId + '"]').remove();
    }

    /**
     * Live-calculate dose results in the inline calculator (Plan §2.3).
     */
    function liveCalc(rowId, cssPrefix) {
        var $calcRow = $('tr.calc-row[data-calc-for="' + rowId + '"]');
        if (!$calcRow.length) return;

        var weight = parseFloat($calcRow.find('.calc-weight').val()) || 0;
        var dosePerKg = parseFloat($calcRow.find('.calc-dose-per-kg').val()) || 0;
        var freqPerDay = parseInt($calcRow.find('.calc-freq').val()) || 1;
        var duration = parseInt($calcRow.find('.calc-duration').val()) || 1;
        var tabStrength = parseFloat($calcRow.find('.calc-tab-strength').val()) || 1;

        // Update global patientWeight if user changes it (Plan §2.3 — weight persistence)
        if (weight > 0) {
            window.patientWeight = weight;
        }

        var $results = $calcRow.find('.calc-results');

        if (weight <= 0 || dosePerKg <= 0) {
            $results.html('<span class="text-muted">Enter weight and dose/kg to calculate...</span>');
            return;
        }

        var singleDose = weight * dosePerKg;
        var dailyDose = singleDose * freqPerDay;
        var totalCourse = dailyDose * duration;
        var totalUnits = Math.ceil(totalCourse / tabStrength);

        // Read the actual unit from the strength field (or default to 'mg')
        var calcUnit = ($calcRow.find('.calc-tab-strength-unit').val() || 'mg').trim();

        $results.html(
            '<div class="d-flex flex-wrap gap-3">' +
                '<span><strong>Single:</strong> <span class="text-primary">' + singleDose.toFixed(1) + ' ' + calcUnit + '</span></span>' +
                '<span><strong>Daily:</strong> <span class="text-info">' + dailyDose.toFixed(1) + ' ' + calcUnit + '</span></span>' +
                '<span><strong>Course:</strong> <span class="text-warning">' + totalCourse.toFixed(1) + ' ' + calcUnit + '</span></span>' +
                '<span><strong>Qty:</strong> <span class="badge bg-success">' + totalUnits + '</span> × ' + tabStrength + calcUnit + '</span>' +
            '</div>'
        );
    }

    /**
     * Apply calculator results to the parent drug row (Plan §2.3).
     */
    function applyCalcToRow(rowId, cssPrefix) {
        var $calcRow = $('tr.calc-row[data-calc-for="' + rowId + '"]');
        if (!$calcRow.length) return;

        var weight = parseFloat($calcRow.find('.calc-weight').val()) || 0;
        var dosePerKg = parseFloat($calcRow.find('.calc-dose-per-kg').val()) || 0;
        var tabStrength = parseFloat($calcRow.find('.calc-tab-strength').val()) || 1;
        var freqPerDay = parseInt($calcRow.find('.calc-freq').val()) || 1;
        var duration = parseInt($calcRow.find('.calc-duration').val()) || 1;

        if (weight <= 0 || dosePerKg <= 0) {
            if (typeof toastr !== 'undefined') toastr.warning('Enter weight and dose/kg first.');
            return;
        }

        var singleDose = weight * dosePerKg;
        var totalTablets = Math.ceil((singleDose * freqPerDay * duration) / tabStrength);

        // Map freqPerDay → frequency code
        var freqReverseMap = { 1: 'OD', 2: 'BD', 3: 'TDS', 4: 'QID', 6: 'Q4H' };
        var freqCode = freqReverseMap[freqPerDay] || 'OD';

        // Find the drug row (the row before this calc row)
        var p = cssPrefix || '';
        var wrapSel  = p ? '.cr-structured-dose' : '.structured-dose';
        var amtSel   = p ? '.cr-dose-amount' : '.dose-amount';
        var unitSel  = p ? '.cr-dose-unit' : '.dose-unit';
        var freqSel  = p ? '.cr-dose-freq' : '.dose-frequency';
        var durSel   = p ? '.cr-dose-dur' : '.dose-duration';
        var durUSel  = p ? '.cr-dose-dur-unit' : '.dose-duration-unit';
        var qtySel   = p ? '.cr-dose-qty' : '.dose-qty';

        var $drugRow = $calcRow.prev('tr');
        var $dose = $drugRow.find(wrapSel);

        if ($dose.length) {
            // Structured mode — fill individual fields
            $dose.find(amtSel).val(singleDose.toFixed(1));
            $dose.find(unitSel).val('mg');
            $dose.find(freqSel).val(freqCode);
            $dose.find(durSel).val(duration);
            $dose.find(durUSel).val('days');
            $dose.find(qtySel).val(totalTablets);
            updateDoseValue($dose.find(amtSel)[0], p);
        } else {
            // Simple mode — compose pipe-delimited string
            var doseInputName = p ? 'cr_presc_dose[]' : 'consult_presc_dose[]';
            var composed = singleDose.toFixed(1) + 'mg | PO | ' + freqCode + ' | ' + duration + ' days | Qty: ' + totalTablets;
            $drugRow.find('input[name="' + doseInputName + '"]').val(composed);
        }

        // Flash green on the drug row
        $drugRow.css('background-color', '#d4edda');
        setTimeout(function () { $drugRow.css('background-color', ''); }, 1200);

        // Close calculator
        closeCalc(rowId);

        if (typeof toastr !== 'undefined') {
            toastr.success('Calculator applied');
        }
    }

    /* ═══════════════════════════════════════════
       AUTO-SAVE: addItem / removeItem  (Plan §4.2)
       ═══════════════════════════════════════════ */

    /**
     * Tracks added reference IDs for duplicate filtering (Plan §4.4).
     */
    var addedIds = {
        labs: new Set(),
        imaging: new Set(),
        meds: new Set(),
        procedures: new Set()
    };

    /**
     * Instant add & auto-save a clinical order item (Plan §4.2).
     * @param {object} config
     *   config.url           - POST endpoint
     *   config.payload       - { service_id, note } or { product_id, dose } etc.
     *   config.csrfToken     - CSRF token string
     *   config.tableSelector - e.g. '#selected-services'
     *   config.buildRowHtml  - function(serverItem) → HTML string for the <tr>
     *   config.type          - 'labs' | 'imaging' | 'meds' | 'procedures'
     *   config.referenceId   - the service_id or product_id being added
     *   config.onSuccess     - optional callback after success
     */
    function addItem(config) {
        // Check for duplicate
        if (config.type && config.referenceId && addedIds[config.type]) {
            if (addedIds[config.type].has(config.referenceId)) {
                if (typeof toastr !== 'undefined') toastr.warning('Already added');
                return;
            }
        }

        // Optimistic: add to Set BEFORE the AJAX call to prevent double-click race (E2)
        if (config.type && config.referenceId && addedIds[config.type]) {
            addedIds[config.type].add(config.referenceId);
        }

        // Prescriptions billed at ordering need the quantity first: start a draft row and place the
        // order only once the prescriber enters a pack quantity (the server rejects it without one).
        if (config.type === 'meds' && pharmacyBillsAtOrdering() && !pharmacyDefaultQtyToOne() && config.payload &&
            String(config.payload.product_id).indexOf('FF_') !== 0 &&
            !config.payload.qty && !config.payload.packaging_breakdown) {
            _addDraftMedication(config);
            return;
        }

        // Show placeholder row with spinner
        var tempId = 'temp_' + Date.now();
        var $table = $(config.tableSelector);
        var colCount = $table.closest('table').find('thead th').length || 4;
        $table.append(
            '<tr id="' + tempId + '">' +
            '<td colspan="' + colCount + '" class="text-center text-muted">' +
            '<i class="fa fa-spinner fa-spin"></i> Adding...</td></tr>'
        );

        config.payload._token = config.csrfToken;

        // Append active treatment plan if context is active
        if (window._activeTreatmentPlan && window._activeTreatmentPlan.id) {
            config.payload.treatment_plan_id = window._activeTreatmentPlan.id;
            config.payload.treatment_plan_name = window._activeTreatmentPlan.name;
        }

        $.ajax({
            url: config.url,
            method: 'POST',
            data: config.payload,
            success: function (response) {
                $('#' + tempId).remove();
                if (response.success) {
                    var rowHtml = config.buildRowHtml(response);
                    var $newRow = $(rowHtml);
                    $table.append($newRow);
                    if (config.type === 'meds' && response.item && response.item.product_id) {
                        attachPackQty($newRow.filter('tr').first(), response.item);
                    }
                    // ID already tracked optimistically
                    // Update status line
                    updateStatusLine(config.tableSelector, config.type);
                    if (config.onSuccess) config.onSuccess(response);
                } else {
                    // Rollback optimistic add on failure
                    if (config.type && config.referenceId && addedIds[config.type]) {
                        addedIds[config.type].delete(config.referenceId);
                    }
                    if (typeof toastr !== 'undefined') toastr.error(response.message || 'Failed to add item');
                }
            },
            error: function (xhr) {
                $('#' + tempId).remove();
                // Rollback optimistic add on error
                if (config.type && config.referenceId && addedIds[config.type]) {
                    addedIds[config.type].delete(config.referenceId);
                }
                var msg = xhr.responseJSON ? (xhr.responseJSON.message || 'Server error') : 'Server error';
                if (typeof toastr !== 'undefined') toastr.error(msg);
            }
        });
    }

    /**
     * Remove a clinical order item via DELETE (Plan §4.2).
     * @param {object} config
     *   config.url           - DELETE endpoint  e.g. '/encounters/5/remove-lab/42'
     *   config.csrfToken     - CSRF token
     *   config.rowSelector   - jQuery selector for the <tr> to remove
     *   config.type          - 'labs' | 'imaging' | 'meds' | 'procedures'
     *   config.referenceId   - the service_id or product_id being removed
     *   config.onSuccess     - optional callback
     */
    function ensureDeleteModal() {
        if ($('#clinicalOrdersDeleteModal').length > 0) {
            return;
        }

        var modalHtml = 
            '<div class="modal fade" id="clinicalOrdersDeleteModal" tabindex="-1" role="dialog" aria-hidden="true" style="z-index: 1060;">' +
            '    <div class="modal-dialog modal-dialog-centered" role="document">' +
            '        <div class="modal-content border-0 shadow-lg" style="border-radius: 12px; overflow: hidden;">' +
            '            <div class="modal-header bg-danger text-white py-3 border-0">' +
            '                <h5 class="modal-title font-weight-bold m-0 d-flex align-items-center" style="font-size: 1.15rem; letter-spacing: 0.3px;">' +
            '                    <i class="fa fa-exclamation-triangle me-2" style="font-size: 1.25rem;"></i> Confirm Deletion' +
            '                </h5>' +
            '                <button type="button" class="btn-close btn-close-white ms-auto border-0 bg-transparent text-white fs-4" data-bs-dismiss="modal" aria-label="Close" style="cursor: pointer; line-height: 1;">&times;</button>' +
            '            </div>' +
            '            <div class="modal-body p-4 bg-white">' +
            '                <div class="alert alert-warning border-0 d-flex align-items-start mb-3" style="background-color: #fffbeb; color: #b45309; border-radius: 8px; font-size: 0.9rem; padding: 12px 16px; border-left: 4px solid #f59e0b;">' +
            '                    <i class="fa fa-info-circle me-2 mt-1" style="font-size: 1.1rem; flex-shrink: 0;"></i>' +
            '                    <div>You are about to soft-delete this clinical request. A reason for this deletion is required for audit history.</div>' +
            '                </div>' +
            '                <div class="mb-3 p-3 rounded" id="coDeleteModalItemInfo" style="background-color: #f8fafc; border: 1px solid #e2e8f0; font-size: 0.9rem; color: #334155; border-radius: 8px;"></div>' +
            '                <div class="form-group mb-0">' +
            '                    <label class="form-label font-weight-semibold text-dark mb-2" style="font-size: 0.9rem; font-weight: 600; color: #1e293b;">Reason for Deletion <span class="text-danger">*</span></label>' +
            '                    <select class="form-select form-control mb-3" id="coDeleteReasonSelect" style="border-radius: 8px; border: 1px solid #cbd5e1; font-size: 0.9rem; padding: 8px 12px; height: auto;">' +
            '                        <option value="">-- Select a reason --</option>' +
            '                        <option value="Duplicate request">Duplicate request</option>' +
            '                        <option value="Entered in error">Entered in error</option>' +
            '                        <option value="Patient refused">Patient refused</option>' +
            '                        <option value="No longer needed">No longer needed</option>' +
            '                        <option value="Doctor changed order">Doctor changed order</option>' +
            '                        <option value="Other">Other (specify below)</option>' +
            '                    </select>' +
            '                    <textarea class="form-control d-none mb-0" id="coDeleteReasonOther" rows="3" placeholder="Please specify the custom reason..." style="border-radius: 8px; border: 1px solid #cbd5e1; font-size: 0.9rem; padding: 8px 12px; resize: none;"></textarea>' +
            '                </div>' +
            '            </div>' +
            '            <div class="modal-footer bg-light border-0 py-3 px-4 d-flex justify-content-end" style="gap: 8px;">' +
            '                <button type="button" class="btn btn-secondary px-4 py-2 border-0" data-bs-dismiss="modal" style="border-radius: 8px; font-weight: 500; font-size: 0.875rem; background-color: #64748b; color: #ffffff; cursor: pointer; transition: all 0.2s;">' +
            '                    <i class="fa fa-times me-1"></i> Cancel' +
            '                </button>' +
            '                <button type="button" class="btn btn-danger px-4 py-2 border-0" id="coConfirmDeleteBtn" style="border-radius: 8px; font-weight: 500; font-size: 0.875rem; background-color: #ef4444; color: #ffffff; cursor: pointer; transition: all 0.2s;">' +
            '                    <i class="fa fa-trash-alt me-1"></i> Confirm Delete' +
            '                </button>' +
            '            </div>' +
            '        </div>' +
            '    </div>' +
            '</div>';

        $('body').append(modalHtml);

        // Bind events
        $('#coDeleteReasonSelect').on('change', function() {
            if ($(this).val() === 'Other') {
                $('#coDeleteReasonOther').removeClass('d-none').focus();
            } else {
                $('#coDeleteReasonOther').addClass('d-none').val('');
            }
        });
    }

    function showDeleteConfirmation(config) {
        ensureDeleteModal();

        // Populate item info
        var typeLabels = {
            lab:          'Laboratory Test',
            imaging:      'Imaging/Radiology',
            prescription: 'Prescription',
            procedure:    'Procedure',
            encounter:    'Clinical Encounter Note'
        };
        var typeLabel = typeLabels[config.type] || config.type.charAt(0).toUpperCase() + config.type.slice(1);
        $('#coDeleteModalItemInfo').html(
            '<strong>Item:</strong> ' + (config.itemName || 'Selected Clinical Request') + '<br>' +
            '<strong>Type:</strong> ' + typeLabel
        );

        // Reset inputs
        $('#coDeleteReasonSelect').val('');
        $('#coDeleteReasonOther').addClass('d-none').val('');
        $('#coConfirmDeleteBtn').prop('disabled', false).html('<i class="fa fa-trash-alt me-1"></i> Confirm Delete');

        // Show modal using jQuery-based bootstrap 4 syntax
        $('#clinicalOrdersDeleteModal').modal('show');

        // Unbind previous handler and bind the new one
        $('#coConfirmDeleteBtn').off('click').on('click', function () {
            var reasonSelect = $('#coDeleteReasonSelect').val();
            var reasonOther = $('#coDeleteReasonOther').val();

            if (!reasonSelect) {
                if (typeof toastr !== 'undefined') {
                    toastr.warning('Please select a reason for deletion');
                } else {
                    alert('Please select a reason for deletion');
                }
                return;
            }

            if (reasonSelect === 'Other' && !reasonOther) {
                if (typeof toastr !== 'undefined') {
                    toastr.warning('Please specify the reason');
                } else {
                    alert('Please specify the reason');
                }
                return;
            }

            var finalReason = reasonSelect === 'Other' ? reasonOther : reasonSelect;

            // Disable button
            $('#coConfirmDeleteBtn').prop('disabled', true).html('<i class="fa fa-spinner fa-spin me-1"></i> Deleting...');

            if (config.onConfirm) {
                config.onConfirm(finalReason, function (success) {
                    $('#coConfirmDeleteBtn').prop('disabled', false).html('<i class="fa fa-trash-alt me-1"></i> Confirm Delete');
                    if (success) {
                        $('#clinicalOrdersDeleteModal').modal('hide');
                    }
                });
            }
        });
    }

    function triggerHistoryDelete(type, id, encounterId, name) {
        var pathMap = {
            lab:          'labs',
            imaging:      'imaging',
            prescription: 'prescriptions',
            procedure:    'procedures'
        };

        var url = '';
        if (type === 'encounter') {
            url = (window.wbUrl ? window.wbUrl('/encounters/' + id) : ('/encounters/' + id));
        } else {
            var isNurseRoute = (encounterId === null || encounterId === undefined);

            if (isNurseRoute) {
                // Determine workbench route
                if (window.maternityEnrollmentId !== undefined) {
                    var enrollmentId = window.maternityEnrollmentId || $('#mat-partograph-enrollment-id').val();
                    url = '/maternity-workbench/enrollment/' + enrollmentId + '/' + pathMap[type] + '/' + id;
                } else {
                    url = '/nursing-workbench/clinical-requests/' + pathMap[type] + '/' + id;
                }
            } else {
                // Encounter-specific route
                url = '/encounters/' + encounterId + '/' + pathMap[type] + '/' + id;
            }
        }

        showDeleteConfirmation({
            type: type,
            itemName: name,
            onConfirm: function (reason, callback) {
                $.ajax({
                    url: url,
                    type: 'DELETE',
                    headers: {
                        'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
                    },
                    data: {
                        reason: reason
                    },
                    success: function (response) {
                        callback(true);
                        if (response.success) {
                            if (typeof toastr !== 'undefined') toastr.success(response.message || 'Request deleted successfully');

                            // Reload standard DataTables on all workbenches
                            var tables = [
                                '#presc_history_list', '#cr_presc_history_list', '#mco_presc_history_list',
                                '#investigation_history_list', '#cr_lab_history_list', '#mco_lab_history_list',
                                '#imaging_history_list', '#cr_imaging_history_list', '#mco_imaging_history_list',
                                '#procedure_history_list', '#cr_proc_history_list', '#mco_proc_history_list',
                                '#encounter_history_list'
                            ];
                            tables.forEach(function (t) {
                                if ($.fn.DataTable.isDataTable(t)) {
                                    $(t).DataTable().ajax.reload(null, false);
                                }
                            });
                        }
                    },
                    error: function (xhr) {
                        callback(false);
                        var msg = xhr.responseJSON ? (xhr.responseJSON.message || 'Error deleting item') : 'Error deleting item';
                        if (typeof toastr !== 'undefined') toastr.error(msg);
                    }
                });
            }
        });
    }

    // Expose global window history delete functions
    window.deletePrescription = function (id, encounterId, name) {
        triggerHistoryDelete('prescription', id, encounterId, name);
    };

    window.deleteLabRequest = function (id, encounterId, name) {
        triggerHistoryDelete('lab', id, encounterId, name);
    };

    window.deleteImagingRequest = function (id, encounterId, name) {
        triggerHistoryDelete('imaging', id, encounterId, name);
    };

    window.deleteProcedureRequest = function (id, encounterId, name) {
        triggerHistoryDelete('procedure', id, encounterId, name);
    };

    window.deleteNurseClinicalRequest = function (type, id, name) {
        triggerHistoryDelete(type, id, null, name);
    };

    window.deleteEncounter = function (id, encounterDate) {
        var encName = encounterDate ? ('Encounter from ' + encounterDate) : ('Encounter #' + id);
        triggerHistoryDelete('encounter', id, null, encName);
    };

    function removeItem(config) {
        var $row = $(config.rowSelector);
        
        // Retrieve name of drug/item from data-drug-name or from the first td text
        var itemName = $row.attr('data-drug-name') || $row.find('td:first').text() || 'Selected Item';
        // strip any HTML/coverage badges from first td text to keep it clean
        itemName = itemName.replace(/Pay:.*Claims:.*/i, '').replace(/cash|hmo/i, '').trim();

        // Convert addedIds mapping keys to labels for showDeleteConfirmation
        var itemTypeMap = {
            labs: 'lab',
            imaging: 'imaging',
            meds: 'prescription',
            procedures: 'procedure'
        };
        var resolvedType = itemTypeMap[config.type] || config.type || 'request';

        showDeleteConfirmation({
            type: resolvedType,
            itemName: itemName,
            onConfirm: function (reason, callback) {
                $row.css('opacity', '0.5');
                $.ajax({
                    url: config.url,
                    method: 'DELETE',
                    data: { 
                        _token: config.csrfToken,
                        reason: reason
                    },
                    success: function (response) {
                        callback(true);
                        $row.fadeOut(300, function () { $(this).remove(); });
                        if (config.type && config.referenceId && addedIds[config.type]) {
                            addedIds[config.type].delete(config.referenceId);
                        }
                        updateStatusLine(config.tableSelector, config.type);
                        if (config.onSuccess) config.onSuccess(response);
                        if (typeof toastr !== 'undefined') toastr.success('Request deleted successfully');
                    },
                    error: function (xhr) {
                        callback(false);
                        $row.css('opacity', '1');
                        var msg = xhr.responseJSON ? (xhr.responseJSON.message || 'Error removing item') : 'Error removing item';
                        if (typeof toastr !== 'undefined') toastr.error(msg);
                    }
                });
            }
        });
    }

    /**
     * Update auto-save status line below selection table (Plan §4.5).
     */
    function updateStatusLine(tableSelector, type) {
        var count = $(tableSelector + ' tr[data-record-id]').length;
        var $status = $(tableSelector).closest('.table-responsive').find('.auto-save-status');
        if ($status.length === 0) {
            $(tableSelector).closest('.table-responsive').after(
                '<div class="auto-save-status text-muted small mt-1"></div>'
            );
            $status = $(tableSelector).closest('.table-responsive').next('.auto-save-status');
        }
        if (count > 0) {
            $status.html('<i class="fa fa-check-circle text-success"></i> ' + count + ' item' + (count > 1 ? 's' : '') + ' added (auto-saved)');
        } else {
            $status.html('');
        }
    }

    /**
     * Check if a reference ID is already added for a given type (Plan §4.4 — duplicate filtering).
     * Used by search result renderers.
     */
    function isAlreadyAdded(type, referenceId) {
        return addedIds[type] ? addedIds[type].has(referenceId) : false;
    }

    /**
     * Manually mark an ID as added (for pre-loading existing items).
     */
    function markAdded(type, referenceId) {
        if (addedIds[type]) addedIds[type].add(referenceId);
    }

    /**
     * Scan existing rows in a selection table and populate addedIds (E7).
     * Call after page load to sync duplicate tracking with server-rendered or pre-existing items.
     * @param {string} tableSelector  e.g. '#selected-services'
     * @param {string} type           addedIds key: 'labs' | 'imaging' | 'meds' | 'procedures'
     */
    function scanExistingRows(tableSelector, type) {
        $(tableSelector + ' tr[data-record-id]').each(function () {
            var refId = parseInt($(this).data('service-id') || $(this).data('product-id') || 0);
            if (refId && addedIds[type]) addedIds[type].add(refId);
        });
    }

    /**
     * Clear all tracked IDs (e.g. when switching patients in nurse workbench).
     */
    function clearAddedIds() {
        addedIds.labs.clear();
        addedIds.imaging.clear();
        addedIds.meds.clear();
        addedIds.procedures.clear();
    }

    /**
     * Debounced note/field update via PUT (for lab notes, imaging notes, dose).
     * @param {object} config
     *   config.url       - PUT endpoint
     *   config.payload   - { note: '...' } or { dose: '...' }
     *   config.csrfToken - CSRF token
     *   config.onSuccess - optional callback
     */
    var _noteTimers = {};
    function debouncedUpdate(config) {
        var key = config.url;
        if (_noteTimers[key]) clearTimeout(_noteTimers[key]);
        _noteTimers[key] = setTimeout(function () {
            if (config.flashTarget) _showSaveState(config.flashTarget, 'saving');
            config.payload._token = config.csrfToken;
            config.payload._method = 'PUT';
            $.ajax({
                url: config.url,
                method: 'POST', // laravel method spoofing
                data: config.payload,
                success: function (response) {
                    if (config.flashTarget) _showSaveState(config.flashTarget, 'saved');
                    if (config.flashTarget && response && response.status !== undefined) {
                        _showPackStatus($(config.flashTarget).closest('tr'), response.status);
                    }
                    if (config.onSuccess) config.onSuccess(response);
                },
                error: function () {
                    if (config.flashTarget) _showSaveState(config.flashTarget, 'error');
                }
            });
        }, 800);
    }

    /**
     * Show a subtle save-state indicator inside a target element.
     * @param {HTMLElement|jQuery|string} target
     * @param {'saving'|'saved'|'error'} state
     */
    function _showSaveState(target, state) {
        var $t = $(target);
        if (!$t.length) return;
        var $ind = $t.children('.co-save-indicator');
        if (!$ind.length) {
            $ind = $('<span class="co-save-indicator"></span>').appendTo($t);
        }
        $ind.stop(true, true).removeClass('co-saving co-saved co-error');
        if (state === 'saving') {
            $ind.addClass('co-saving').html('\u23F3 Saving\u2026');
        } else if (state === 'saved') {
            $ind.addClass('co-saved').html('\u2713 Saved');
            setTimeout(function () { $ind.removeClass('co-saved'); }, 2000);
        } else if (state === 'error') {
            $ind.addClass('co-error').html('\u26A0 Save failed');
            setTimeout(function () { $ind.removeClass('co-error'); }, 3000);
        }
    }

    /* ═══════════════════════════════════════════
       TREATMENT PLANS  (Plan §6.4)
       ═══════════════════════════════════════════ */

    var _tpCurrentPlanId = null;
    var _tpApplyConfig = null; // { url, csrfToken, extraPayload, onSuccess }

    /**
     * Initialize the treatment plans module.
     * @param {object} config
     *   config.applyUrl    - POST endpoint (doctor or nurse)
     *   config.csrfToken   - CSRF token
     *   config.extraPayload - e.g. { patient_id: ... } for nurse
     *   config.onApplySuccess - callback after items are applied
     *   config.currentItemsGatherer - function() → items[] for "save as template"
     */
    function initTreatmentPlans(config) {
        _tpApplyConfig = config;

        // Browse: search input
        var _tpSearchTimer;
        $('#tp-search-input').off('keyup.tp').on('keyup.tp', function () {
            clearTimeout(_tpSearchTimer);
            var q = $(this).val();
            _tpSearchTimer = setTimeout(function () { _tpBrowsePlans(q); }, 400);
        });

        // Browse: specialty filter
        $('#tp-specialty-filter').off('change.tp').on('change.tp', function () {
            _tpBrowsePlans($('#tp-search-input').val());
        });

        // Apply button
        $('#tp-apply-btn').off('click.tp').on('click.tp', function () {
            _tpApplyPlan();
        });

        // Save template confirm button
        $('#save-tpl-confirm-btn').off('click.tp').on('click.tp', function () {
            _tpSaveAsTemplate();
        });

        // On modal show, load plans
        $('#treatmentPlanModal').off('shown.bs.modal.tp').on('shown.bs.modal.tp', function () {
            _tpBrowsePlans('');
        });
    }

    /**
     * Browse/search treatment plans.
     */
    var _tpTypeLabels = { lab: 'Lab Tests', imaging: 'Imaging', medication: 'Medications', procedure: 'Procedures' };
    var _tpTypeIcons  = { lab: 'mdi-test-tube', imaging: 'mdi-radioactive', medication: 'mdi-pill', procedure: 'mdi-hospital' };

    function _tpBuildItemPreviewHtml(items) {
        var groups = { lab: [], imaging: [], medication: [], procedure: [] };
        (items || []).forEach(function (item) {
            if (groups[item.item_type]) groups[item.item_type].push(item);
        });

        var html = '';
        Object.keys(groups).forEach(function (type) {
            var list = groups[type];
            if (list.length === 0) return;
            html += '<div class="mb-1"><small class="fw-bold text-muted"><i class="mdi ' + _tpTypeIcons[type] + '"></i> ' + _tpTypeLabels[type] + '</small>';
            html += '<ul class="list-unstyled ms-3 mb-0">';
            list.forEach(function (item) {
                var name = $('<span>').text(item.display_name || 'Unknown').html();
                var extra = '';
                if (item.item_type === 'medication' && item.dose) extra = ' <small class="text-muted">(' + $('<span>').text(item.dose).html() + ')</small>';
                html += '<li class="py-0"><small>' + name + extra + '</small></li>';
            });
            html += '</ul></div>';
        });
        return html || '<small class="text-muted">No items</small>';
    }

    function _tpBrowsePlans(search) {
        var specialty = $('#tp-specialty-filter').val() || '';
        var params = { search: search || '', specialty: specialty };
        var url = '/treatment-plans?' + $.param(params);

        $('#tp-plan-list').html('<div class="text-center text-muted py-3"><i class="fa fa-spinner fa-spin"></i> Loading...</div>');

        $.get(url, function (response) {
            var plans = response.data || [];
            if (plans.length === 0) {
                $('#tp-plan-list').html('<div class="text-center text-muted py-3">No plans found</div>');
                return;
            }

            var html = '';
            plans.forEach(function (plan) {
                var itemCount = plan.items_count || (plan.items ? plan.items.length : 0);
                var badge = plan.is_global ? '<span class="badge bg-info ms-1">Global</span>' : '';
                var previewHtml = _tpBuildItemPreviewHtml(plan.items || []);

                html += '<div class="list-group-item list-group-item-action tp-plan-row" data-plan-id="' + plan.id + '" style="cursor:pointer;">' +
                    '<div class="d-flex justify-content-between align-items-center">' +
                        '<div><strong>' + $('<span>').text(plan.name).html() + '</strong>' + badge +
                            (plan.specialty ? ' <small class="text-muted">(' + $('<span>').text(plan.specialty).html() + ')</small>' : '') +
                        '</div>' +
                        '<div>' +
                            '<span class="badge bg-secondary">' + itemCount + ' items</span>' +
                            ' <i class="fa fa-chevron-down tp-expand-icon text-muted" style="font-size:0.7rem; transition:transform 0.2s;"></i>' +
                        '</div>' +
                    '</div>' +
                    (plan.description ? '<small class="text-muted d-block">' + $('<span>').text(plan.description).html() + '</small>' : '') +
                    '<div class="tp-inline-preview mt-1 pt-1 border-top" style="display:none;">' +
                        previewHtml +
                        '<div class="text-end mt-2"><button type="button" class="btn btn-primary btn-sm tp-select-plan-btn" data-plan-id="' + plan.id + '">' +
                            '<i class="fa fa-check-circle"></i> Select &amp; Apply</button></div>' +
                    '</div>' +
                '</div>';
            });
            $('#tp-plan-list').html('<div class="list-group">' + html + '</div>');

            // Single click to expand/collapse inline preview
            $('.tp-plan-row').off('click.expand').on('click.expand', function (e) {
                // Don't toggle if clicking the Select & Apply button
                if ($(e.target).closest('.tp-select-plan-btn').length) return;

                var $row = $(this);
                var $preview = $row.find('.tp-inline-preview');
                var $icon = $row.find('.tp-expand-icon');
                var isOpen = $preview.is(':visible');

                // Collapse other open previews
                $('.tp-inline-preview:visible').not($preview).slideUp(150);
                $('.tp-expand-icon').css('transform', 'rotate(0deg)');

                if (isOpen) {
                    $preview.slideUp(150);
                    $icon.css('transform', 'rotate(0deg)');
                } else {
                    $preview.slideDown(150);
                    $icon.css('transform', 'rotate(180deg)');
                }
            });

            // "Select & Apply" button → opens full preview tab with checkboxes + Apply button
            $(document).off('click.tpselect').on('click.tpselect', '.tp-select-plan-btn', function (e) {
                e.stopPropagation();
                _tpPreviewPlan($(this).data('plan-id'));
            });
        }).fail(function () {
            $('#tp-plan-list').html('<div class="text-center text-danger py-3">Failed to load plans</div>');
        });
    }

    /**
     * Preview a treatment plan — load items, show checkboxes.
     */
    function _tpPreviewPlan(planId) {
        _tpCurrentPlanId = planId;
        // Switch to preview tab
        var triggerEl = document.querySelector('#tp-preview-tab');
        if (triggerEl) new bootstrap.Tab(triggerEl).show();

        $('#tp-preview-content').html('<div class="text-center py-3"><i class="fa fa-spinner fa-spin"></i></div>');
        $('#tp-modal-footer').show();
        $('#tp-apply-btn').prop('disabled', true);

        $.get('/treatment-plans/' + planId, function (response) {
            if (!response.success) {
                $('#tp-preview-content').html('<div class="text-danger">Failed to load plan</div>');
                return;
            }

            var plan = response.plan;
            var html = '<h6>' + $('<span>').text(plan.name).html() + '</h6>';
            if (plan.description) html += '<p class="text-muted small">' + $('<span>').text(plan.description).html() + '</p>';

            // Group by type
            var groups = { lab: [], imaging: [], medication: [], procedure: [] };
            (plan.items || []).forEach(function (item) {
                if (groups[item.item_type]) groups[item.item_type].push(item);
            });

            Object.keys(groups).forEach(function (type) {
                var items = groups[type];
                if (items.length === 0) return;

                html += '<div class="mb-2">';
                html += '<strong><i class="mdi ' + _tpTypeIcons[type] + '"></i> ' + _tpTypeLabels[type] + '</strong>';
                html += '<div class="list-group list-group-flush">';
                items.forEach(function (item) {
                    var extra = '';
                    if (item.item_type === 'medication' && item.dose) extra = ' <small class="text-muted">Dose: ' + $('<span>').text(item.dose).html() + '</small>';
                    if (item.price) extra += ' <small class="text-muted">₦' + Number(item.price).toLocaleString() + '</small>';

                    html += '<label class="list-group-item list-group-item-sm py-1">' +
                        '<input type="checkbox" class="form-check-input me-2 tp-item-check" value="' + item.id + '" checked> ' +
                        $('<span>').text(item.display_name || 'Unknown').html() + extra +
                    '</label>';
                });
                html += '</div></div>';
            });

            $('#tp-preview-content').html(html);
            $('#tp-apply-btn').prop('disabled', false);

            // Enable/disable apply based on checkboxes
            $(document).off('change.tpcheck').on('change.tpcheck', '.tp-item-check', function () {
                var anyChecked = $('.tp-item-check:checked').length > 0;
                $('#tp-apply-btn').prop('disabled', !anyChecked);
            });
        }).fail(function () {
            $('#tp-preview-content').html('<div class="text-danger">Failed to load plan</div>');
        });
    }

    /**
     * Apply the previewed treatment plan.
     */
    function _tpApplyPlan() {
        if (!_tpCurrentPlanId || !_tpApplyConfig) return;

        var selectedIds = [];
        $('.tp-item-check:checked').each(function () {
            selectedIds.push(parseInt($(this).val()));
        });

        if (selectedIds.length === 0) {
            if (typeof toastr !== 'undefined') toastr.warning('No items selected');
            return;
        }

        var $btn = $('#tp-apply-btn');
        $btn.prop('disabled', true).html('<i class="fa fa-spinner fa-spin"></i> Applying...');

        var payload = $.extend({}, _tpApplyConfig.extraPayload || {}, {
            _token: _tpApplyConfig.csrfToken,
            treatment_plan_id: _tpCurrentPlanId,
            selected_item_ids: selectedIds
        });

        $.ajax({
            url: _tpApplyConfig.applyUrl,
            method: 'POST',
            data: payload,
            success: function (response) {
                if (response.success) {
                    if (typeof toastr !== 'undefined') toastr.success(response.message || 'Treatment plan applied');
                    $('#treatmentPlanModal').modal('hide');
                    if (_tpApplyConfig.onApplySuccess) _tpApplyConfig.onApplySuccess(response);
                } else {
                    if (typeof toastr !== 'undefined') toastr.error(response.message || 'Failed to apply plan');
                }
                $btn.prop('disabled', false).html('<i class="fa fa-check"></i> Apply Selected Items');
            },
            error: function (xhr) {
                var msg = xhr.responseJSON ? (xhr.responseJSON.message || 'Server error') : 'Server error';
                if (typeof toastr !== 'undefined') toastr.error(msg);
                $btn.prop('disabled', false).html('<i class="fa fa-check"></i> Apply Selected Items');
            }
        });
    }

    /**
     * Open the "Save as template" modal.
     * Gathers current items from the view and saves as a new plan.
     */
    function openSaveTemplateModal() {
        // Reset form
        $('#save-tpl-name').val('');
        $('#save-tpl-desc').val('');
        $('#save-tpl-specialty').val('');
        $('#save-tpl-global').prop('checked', false);

        // Populate items preview
        var previewHtml = '<div class="text-center text-muted py-3">No items to save</div>';
        if (_tpApplyConfig && _tpApplyConfig.currentItemsGatherer) {
            var items = _tpApplyConfig.currentItemsGatherer();
            if (items && items.length > 0) {
                var groups = { lab: [], imaging: [], medication: [], procedure: [] };
                items.forEach(function (item) {
                    if (groups[item.item_type]) groups[item.item_type].push(item);
                });

                previewHtml = '';
                Object.keys(groups).forEach(function (type) {
                    var list = groups[type];
                    if (list.length === 0) return;
                    previewHtml += '<div class="mb-2"><strong class="text-muted"><i class="mdi ' + _tpTypeIcons[type] + '"></i> ' + _tpTypeLabels[type] + ' (' + list.length + ')</strong>';
                    previewHtml += '<ul class="list-unstyled ms-3 mb-0">';
                    list.forEach(function (item) {
                        var name = item.display_name || item.name || ('ID: ' + item.reference_id);
                        var extra = '';
                        if (item.item_type === 'medication' && item.dose) extra = ' <small class="text-muted">(' + $('<span>').text(item.dose).html() + ')</small>';
                        previewHtml += '<li class="py-0"><i class="fa fa-check-circle text-success" style="font-size:0.7rem;"></i> <small>' + $('<span>').text(name).html() + extra + '</small></li>';
                    });
                    previewHtml += '</ul></div>';
                });
                previewHtml += '<div class="border-top pt-1 mt-1"><small class="text-muted fw-bold">Total: ' + items.length + ' item(s)</small></div>';
            }
        }
        $('#save-tpl-preview').html(previewHtml);

        var modal = new bootstrap.Modal(document.getElementById('saveTemplateModal'));
        modal.show();
    }

    function _tpSaveAsTemplate() {
        var name = $('#save-tpl-name').val().trim();
        if (!name) {
            if (typeof toastr !== 'undefined') toastr.warning('Please enter a template name');
            return;
        }

        if (!_tpApplyConfig || !_tpApplyConfig.currentItemsGatherer) {
            if (typeof toastr !== 'undefined') toastr.error('Cannot gather current items');
            return;
        }

        var items = _tpApplyConfig.currentItemsGatherer();
        if (!items || items.length === 0) {
            if (typeof toastr !== 'undefined') toastr.warning('No items to save. Add some orders first.');
            return;
        }

        var $btn = $('#save-tpl-confirm-btn');
        $btn.prop('disabled', true).html('<i class="fa fa-spinner fa-spin"></i> Saving...');

        $.ajax({
            url: '/treatment-plans/from-current',
            method: 'POST',
            data: {
                _token: _tpApplyConfig.csrfToken,
                name: name,
                description: $('#save-tpl-desc').val().trim(),
                specialty: $('#save-tpl-specialty').val().trim(),
                is_global: $('#save-tpl-global').is(':checked') ? 1 : 0,
                items: items
            },
            success: function (response) {
                if (response.success) {
                    if (typeof toastr !== 'undefined') toastr.success(response.message || 'Template saved');
                    $('#saveTemplateModal').modal('hide');
                } else {
                    if (typeof toastr !== 'undefined') toastr.error(response.message || 'Failed to save template');
                }
                $btn.prop('disabled', false).html('<i class="fa fa-save"></i> Save Template');
            },
            error: function (xhr) {
                var msg = xhr.responseJSON ? (xhr.responseJSON.message || 'Server error') : 'Server error';
                if (typeof toastr !== 'undefined') toastr.error(msg);
                $btn.prop('disabled', false).html('<i class="fa fa-save"></i> Save Template');
            }
        });
    }

    /**
     * Update treatment plan config (e.g. on nurse patient switch) without re-binding events.
     * Fixes A5: keeps extraPayload.patient_id current when nurse changes patients.
     * @param {Object} overrides - keys to merge into existing _tpApplyConfig
     */
    function updateTreatmentPlanConfig(overrides) {
        if (_tpApplyConfig) {
            $.extend(true, _tpApplyConfig, overrides);
        }
    }

    /* ═══════════════════════════════════════════
       RE-PRESCRIBE FROM ENCOUNTER (Plan §5.3)
       ═══════════════════════════════════════════ */

    var _rpConfig = {};

    /**
     * Initialize re-prescribe from encounter feature.
     * @param {Object} config
     *   - recentUrl:       URL to GET recent encounters list
     *   - encounterItemsUrl: URL template with {id} placeholder, e.g. '/encounters/5/encounter-items/{id}'
     *   - rePrescribeUrl:  URL to POST re-prescribe
     *   - csrfToken:       CSRF token
     *   - extraPayload:    Extra payload fields (e.g. { patient_id: 123 } for nurse)
     *   - onRePrescribed:  Callback after re-prescribe success (receives { type, count })
     *   - dropdownSelector: CSS selector for dropdown container
     */
    function initRePrescribeFromEncounter(config) {
        _rpConfig = config;
        _rpLoadRecentEncounters();
    }

    /**
     * Update re-prescribe config and reload encounters (e.g. on nurse patient switch).
     * Fixes A5: keeps extraPayload.patient_id current and refreshes encounter list.
     * @param {Object} overrides - keys to merge into existing _rpConfig
     */
    function updateRePrescribeConfig(overrides) {
        if (_rpConfig) {
            $.extend(true, _rpConfig, overrides);
            _rpLoadRecentEncounters();
        }
    }

    /**
     * Load recent encounters into the dropdown.
     */
    function _rpLoadRecentEncounters() {
        var $dropdown = $(_rpConfig.dropdownSelector);
        if (!$dropdown.length) return;

        var $menu = $dropdown.find('.rp-encounter-menu');
        $menu.html('<li class="dropdown-item text-muted"><i class="fa fa-spinner fa-spin"></i> Loading...</li>');

        var url = _rpConfig.recentUrl;
        if (_rpConfig.extraPayload && _rpConfig.extraPayload.patient_id) {
            url += (url.indexOf('?') !== -1 ? '&' : '?') + 'patient_id=' + _rpConfig.extraPayload.patient_id;
        }

        $.get(url, function (response) {
            $menu.empty();
            if (!response.success || !response.encounters || response.encounters.length === 0) {
                $menu.html('<li class="dropdown-item text-muted">No recent encounters</li>');
                return;
            }

            response.encounters.forEach(function (enc) {
                var totalItems = (enc.lab_count || 0) + (enc.imaging_count || 0) + (enc.rx_count || 0) + (enc.proc_count || 0);
                var badges = [];
                if (enc.lab_count > 0) badges.push('<span class="badge bg-info me-1">' + enc.lab_count + ' Labs</span>');
                if (enc.imaging_count > 0) badges.push('<span class="badge bg-warning text-dark me-1">' + enc.imaging_count + ' Imaging</span>');
                if (enc.rx_count > 0) badges.push('<span class="badge bg-success me-1">' + enc.rx_count + ' Rx</span>');
                if (enc.proc_count > 0) badges.push('<span class="badge bg-secondary me-1">' + enc.proc_count + ' Proc</span>');

                if (totalItems === 0) return; // Skip empty encounters

                $menu.append(
                    '<li><a class="dropdown-item rp-encounter-item" href="javascript:;" data-encounter-id="' + enc.id + '">' +
                        '<div><strong>' + enc.date + '</strong> &mdash; ' + enc.doctor + '</div>' +
                        '<div class="mt-1">' + badges.join('') + '</div>' +
                    '</a></li>'
                );
            });

            if ($menu.children().length === 0) {
                $menu.html('<li class="dropdown-item text-muted">No encounters with items</li>');
            }

            // Bind click handlers
            $menu.find('.rp-encounter-item').off('click').on('click', function () {
                var encId = $(this).data('encounter-id');
                _rpPreviewEncounter(encId);
            });
        }).fail(function () {
            $menu.html('<li class="dropdown-item text-danger">Error loading encounters</li>');
        });
    }

    /**
     * Preview items from a selected encounter in a modal.
     */
    function _rpPreviewEncounter(encounterId) {
        var url = _rpConfig.encounterItemsUrl.replace('{id}', encounterId);
        var $modal = $('#rePrescribeEncounterModal');

        // Show modal with loading state
        $modal.find('.rp-preview-body').html('<div class="text-center py-3"><i class="fa fa-spinner fa-spin fa-2x"></i><br>Loading items...</div>');
        try { new bootstrap.Modal($modal[0]).show(); } catch(e) { $modal.modal('show'); }

        $.get(url, function (response) {
            if (!response.success || !response.items) {
                $modal.find('.rp-preview-body').html('<div class="alert alert-warning">Could not load encounter items</div>');
                return;
            }

            var html = '';
            var items = response.items;

            // Labs
            if (items.labs && items.labs.length > 0) {
                html += '<h6 class="mt-2"><i class="fa fa-flask text-info"></i> Labs (' + items.labs.length + ')</h6>';
                html += '<div class="list-group list-group-flush mb-2">';
                items.labs.forEach(function (l) {
                    var alreadyAdded = isAlreadyAdded('labs', l.service_id);
                    html += '<label class="list-group-item d-flex align-items-center">' +
                        '<input type="checkbox" class="form-check-input me-2 rp-item-check" ' +
                            'data-type="labs" data-id="' + l.id + '" data-ref-id="' + l.service_id + '" ' +
                            (alreadyAdded ? 'disabled' : 'checked') + '> ' +
                        '<span>' + l.name + (l.note ? ' <small class="text-muted">(' + l.note + ')</small>' : '') + '</span>' +
                        (alreadyAdded ? ' <span class="badge bg-warning ms-auto">Already Added</span>' : '') +
                    '</label>';
                });
                html += '</div>';
            }

            // Imaging
            if (items.imaging && items.imaging.length > 0) {
                html += '<h6 class="mt-2"><i class="fa fa-x-ray text-warning"></i> Imaging (' + items.imaging.length + ')</h6>';
                html += '<div class="list-group list-group-flush mb-2">';
                items.imaging.forEach(function (i) {
                    var alreadyAdded = isAlreadyAdded('imaging', i.service_id);
                    html += '<label class="list-group-item d-flex align-items-center">' +
                        '<input type="checkbox" class="form-check-input me-2 rp-item-check" ' +
                            'data-type="imaging" data-id="' + i.id + '" data-ref-id="' + i.service_id + '" ' +
                            (alreadyAdded ? 'disabled' : 'checked') + '> ' +
                        '<span>' + i.name + (i.note ? ' <small class="text-muted">(' + i.note + ')</small>' : '') + '</span>' +
                        (alreadyAdded ? ' <span class="badge bg-warning ms-auto">Already Added</span>' : '') +
                    '</label>';
                });
                html += '</div>';
            }

            // Prescriptions
            if (items.prescriptions && items.prescriptions.length > 0) {
                html += '<h6 class="mt-2"><i class="fa fa-pills text-success"></i> Medications (' + items.prescriptions.length + ')</h6>';
                html += '<div class="list-group list-group-flush mb-2">';
                items.prescriptions.forEach(function (p) {
                    var alreadyAdded = isAlreadyAdded('meds', p.product_id);
                    html += '<label class="list-group-item d-flex align-items-center">' +
                        '<input type="checkbox" class="form-check-input me-2 rp-item-check" ' +
                            'data-type="prescriptions" data-id="' + p.id + '" data-ref-id="' + p.product_id + '" ' +
                            (alreadyAdded ? 'disabled' : 'checked') + '> ' +
                        '<span>' + p.name + (p.dose ? ' <small class="text-muted">(' + p.dose + ')</small>' : '') + '</span>' +
                        (alreadyAdded ? ' <span class="badge bg-warning ms-auto">Already Added</span>' : '') +
                    '</label>';
                });
                html += '</div>';
            }

            // Procedures
            if (items.procedures && items.procedures.length > 0) {
                html += '<h6 class="mt-2"><i class="fa fa-procedures text-danger"></i> Procedures (' + items.procedures.length + ')</h6>';
                html += '<div class="list-group list-group-flush mb-2">';
                items.procedures.forEach(function (proc) {
                    var alreadyAdded = isAlreadyAdded('procedures', proc.service_id);
                    html += '<label class="list-group-item d-flex align-items-center">' +
                        '<input type="checkbox" class="form-check-input me-2 rp-item-check" ' +
                            'data-type="procedures" data-id="' + proc.id + '" data-ref-id="' + proc.service_id + '" ' +
                            (alreadyAdded ? 'disabled' : 'checked') + '> ' +
                        '<span>' + proc.name +
                            (proc.priority ? ' <span class="badge bg-secondary ms-1">' + proc.priority + '</span>' : '') +
                            (proc.note ? ' <small class="text-muted">(' + proc.note + ')</small>' : '') +
                        '</span>' +
                        (alreadyAdded ? ' <span class="badge bg-warning ms-auto">Already Added</span>' : '') +
                    '</label>';
                });
                html += '</div>';
            }

            if (!html) {
                html = '<div class="alert alert-info">No items found in this encounter</div>';
            }

            $modal.find('.rp-preview-body').html(html);
            $modal.find('.rp-enc-id').val(encounterId);

        }).fail(function () {
            $modal.find('.rp-preview-body').html('<div class="alert alert-danger">Error loading items</div>');
        });
    }

    /**
     * Re-prescribe selected items from the preview modal.
     */
    function _rpApplySelected() {
        var $modal = $('#rePrescribeEncounterModal');
        var $checked = $modal.find('.rp-item-check:checked:not(:disabled)');

        if ($checked.length === 0) {
            if (typeof toastr !== 'undefined') toastr.warning('No items selected');
            return;
        }

        // Group checked items by type
        var byType = {};
        $checked.each(function () {
            var type = $(this).data('type');
            var id = $(this).data('id');
            if (!byType[type]) byType[type] = [];
            byType[type].push(id);
        });

        var $applyBtn = $modal.find('.rp-apply-btn');
        $applyBtn.prop('disabled', true).html('<i class="fa fa-spinner fa-spin"></i> Re-prescribing...');

        var promises = [];

        // For each type that has selected items, POST to re-prescribe
        Object.keys(byType).forEach(function (type) {
            var payload = $.extend({
                _token: _rpConfig.csrfToken,
                source_type: type,
                source_ids: byType[type]
            }, _rpConfig.extraPayload || {});

            promises.push(
                $.ajax({
                    url: _rpConfig.rePrescribeUrl,
                    method: 'POST',
                    data: payload
                })
            );
        });

        $.when.apply($, promises).done(function () {
            // Collect total counts
            var total = 0;
            var args = promises.length === 1 ? [arguments] : Array.prototype.slice.call(arguments);
            args.forEach(function (a) {
                var data = a[0] || a;
                if (data && data.count) total += data.count;
            });

            if (typeof toastr !== 'undefined') toastr.success(total + ' item(s) re-prescribed from previous encounter');
            try { bootstrap.Modal.getInstance($modal[0]).hide(); } catch(e) { $modal.modal('hide'); }
            $applyBtn.prop('disabled', false).html('<i class="fa fa-redo"></i> Re-prescribe Selected');

            if (_rpConfig.onRePrescribed) _rpConfig.onRePrescribed({ total: total });

        }).fail(function () {
            if (typeof toastr !== 'undefined') toastr.error('Error re-prescribing items');
            $applyBtn.prop('disabled', false).html('<i class="fa fa-redo"></i> Re-prescribe Selected');
        });
    }

    /**
     * Refresh the encounter dropdown (call after patient change in nurse view).
     */
    function refreshRecentEncounters() {
        if (_rpConfig.recentUrl) _rpLoadRecentEncounters();
    }

    /* ═══════════════════════════════════════════
       FLOATING SEARCH DROPDOWN  (position: fixed to escape overflow: hidden)
       ═══════════════════════════════════════════ */

    /**
     * Position a search results dropdown using position:fixed, based on the
     * bounding rect of the associated <input>.  Escapes any number of
     * overflow:hidden / overflow:auto ancestors.
     *
     * @param {string|jQuery} inputSel  - the search <input>
     * @param {string|jQuery} dropSel   - the <ul> results list (should have class 'co-search-dropdown')
     */
    function positionDropdown(inputSel, dropSel) {
        var $input = $(inputSel);
        var $drop  = $(dropSel);
        if (!$input.length || !$drop.length) return;

        var rect = $input[0].getBoundingClientRect();
        $drop.css({
            top:   rect.bottom + 'px',
            left:  rect.left   + 'px',
            width: rect.width  + 'px'
        });
    }

    /**
     * Show the loading spinner inside a search dropdown.
     */
    function showSearchLoading(dropSel) {
        var $drop = $(dropSel);
        $drop.html(
            '<li class="list-group-item co-search-loading">' +
            '<span class="spinner-border spinner-border-sm text-primary"></span> Searching\u2026' +
            '</li>'
        ).show();
    }

    /**
     * Appends a unified "Add Free-form" list item to search results and wires up the prompt.
     * @param {jQuery} $container The results container (e.g. $('#cr_presc_results'))
     * @param {string} query The user's search query string
     * @param {string} promptTitle Title of the SweetAlert prompt
     * @param {string} promptText Text of the SweetAlert prompt
     * @param {string} inputSel The input selector to clear after adding
     * @param {function} onConfirm Callback that receives the free-form string entered by the user
     */
    function appendFreeFormLink($container, query, promptTitle, promptText, inputSel, onConfirm) {
        var $li = $('<li class="list-group-item list-group-item-action text-primary" style="cursor:pointer;"><i class="mdi mdi-plus-circle"></i> Not listed? Add free-form \'' + query + '\'</li>');
        $li.on('click', function() {
            var $modal = $container.closest('.modal');
            var cleanQuery = (query || '').replace(/"/g, '&quot;');
            var swalOpts = {
                title: promptTitle,
                html:
                    '<div class="text-left" style="text-align:left;">' +
                    '  <p class="text-muted" style="font-size:12px; margin-bottom:10px;">' + (promptText || 'Enter item details:') + '</p>' +
                    '  <label style="font-weight:600; font-size:12px; margin-bottom:4px; display:block;">Item Name *</label>' +
                    '  <input id="swal-ff-name" class="form-control mb-2" style="font-size:13px;" value="' + cleanQuery + '" placeholder="Item or service name">' +
                    '  <label style="font-weight:600; font-size:12px; margin-bottom:4px; display:block;">Price (₦) <span class="text-muted fw-normal">(Optional)</span></label>' +
                    '  <input id="swal-ff-price" type="number" step="0.01" min="0" class="form-control mb-2" style="font-size:13px;" placeholder="0.00">' +
                    '  <div class="form-check mt-2" style="padding-left:1.5rem;">' +
                    '    <input class="form-check-input" type="checkbox" id="swal-ff-billable" checked style="cursor:pointer;">' +
                    '    <label class="form-check-label" for="swal-ff-billable" style="cursor:pointer; font-size:13px; font-weight:600;">Is Billable</label>' +
                    '    <div class="text-muted" style="font-size:11px;">If checked, this item is queued for cashier payment.</div>' +
                    '  </div>' +
                    '</div>',
                showCancelButton: true,
                confirmButtonText: 'Add Item',
                focusConfirm: false,
                preConfirm: function() {
                    var nameEl = document.getElementById('swal-ff-name');
                    var name = nameEl ? nameEl.value.trim() : '';
                    if (!name) {
                        Swal.showValidationMessage('Item name is required!');
                        return false;
                    }
                    var priceEl = document.getElementById('swal-ff-price');
                    var price = priceEl ? (parseFloat(priceEl.value) || 0) : 0;
                    var billableEl = document.getElementById('swal-ff-billable');
                    var isBillable = billableEl ? billableEl.checked : true;

                    return {
                        name: name,
                        price: price,
                        is_billable: isBillable ? 1 : 0
                    };
                }
            };
            if ($modal.length) {
                swalOpts.target = $modal[0];
            }
            Swal.fire(swalOpts).then(function(result) {
                if (result.isConfirmed && result.value) {
                    onConfirm(result.value.name, result.value);
                    if (inputSel) $(inputSel).val('');
                    $container.hide();
                }
            });
        });
        $container.prepend($li);
    }

    /**
     * Show "no results" inside a search dropdown.
     * @param {string} dropSel
     * @param {string} [label]  e.g. 'products', 'lab services'
     */
    function showSearchEmpty(dropSel, label) {
        label = label || 'items';
        $(dropSel).append(
            '<li class="list-group-item co-search-empty text-muted text-center">' +
            '<i class="mdi mdi-magnify-close"></i> ' +
            'No ' + label + ' found' +
            '</li>'
        ).show();
    }

    /**
     * SearchManager Utility
     * Handles robust debouncing and aborting of stale AJAX requests for live searches.
     */
    var SearchManager = (function() {
        var _timer = null;
        var _xhr = null;
        
        return {
            /**
             * Execute a debounced and abortable search.
             * @param {Object} options 
             *   - inputVal: string, the query
             *   - minLength: number (default 2)
             *   - delay: number (default 300ms)
             *   - url: string
             *   - data: object
             *   - onStart: function() (e.g. show loading)
             *   - onSuccess: function(results)
             *   - onError: function(err)
             *   - onEmptyQuery: function() (e.g. hide results)
             */
            execute: function(options) {
                var query = options.inputVal.trim();
                var minLen = options.minLength || 2;
                var delay = options.delay || 300;
                
                if (_timer) clearTimeout(_timer);
                if (_xhr) { _xhr.abort(); _xhr = null; }
                
                if (query.length < minLen) {
                    if (typeof options.onEmptyQuery === 'function') options.onEmptyQuery();
                    return;
                }
                
                _timer = setTimeout(function() {
                    if (typeof options.onStart === 'function') options.onStart();
                    
                    _xhr = $.ajax({
                        url: options.url,
                        method: options.method || 'GET',
                        data: options.data || { term: query },
                        success: function(res) {
                            _xhr = null;
                            if (typeof options.onSuccess === 'function') options.onSuccess(res);
                        },
                        error: function(xhr, status, error) {
                            if (status !== 'abort') {
                                _xhr = null;
                                if (typeof options.onError === 'function') options.onError(xhr, status, error);
                            }
                        }
                    });
                }, delay);
            }
        };
    })();

    // Make SearchManager globally available for backwards compatibility with older views
    window.SearchManager = SearchManager;

    /**
     * Bind a search input to auto-position its dropdown, and
     * close it on outside click.
     *
     * @param {string} inputSel  - e.g. '#mco_presc_search'
     * @param {string} dropSel   - e.g. '#mco_presc_results'
     */
    function initSearchDropdown(inputSel, dropSel) {
        var $input = $(inputSel);
        var $drop  = $(dropSel);
        if (!$input.length || !$drop.length) return;

        ensureSearchStyles();

        // Ensure dropdown class
        $drop.addClass('co-search-dropdown');

        // Append dropdown to body so it escapes all overflow containers
        if (!$drop.data('co-moved')) {
            $drop.detach().appendTo('body');
            $drop.data('co-moved', true);
        }

        // Reposition on focus / input
        $input.on('focus.coSearch input.coSearch', function () {
            positionDropdown(inputSel, dropSel);
        });

        // Reposition on scroll of any scrollable ancestor
        $input.parents().filter(function () {
            var ov = $(this).css('overflow-y');
            return ov === 'auto' || ov === 'scroll';
        }).on('scroll.coSearch', function () {
            if ($drop.is(':visible')) positionDropdown(inputSel, dropSel);
        });

        // Close on outside click
        $(document).on('mousedown.coSearch', function (e) {
            if (!$(e.target).closest(inputSel + ', ' + dropSel).length) {
                $drop.hide();
            }
        });
    }

    /* ═══════════════════════════════════════════
       PUBLIC API
       ═══════════════════════════════════════════ */
    return {
        // Constants
        FREQ_MULTIPLIER_MAP: FREQ_MULTIPLIER_MAP,
        DUR_UNIT_MULTIPLIER_MAP: DUR_UNIT_MULTIPLIER_MAP,

        // Utilities
        debounce: debounce,
        showInlineMessage: showInlineMessage,
        renderCoverageBadge: renderCoverageBadge,
        renderSearchResultItem: renderSearchResultItem,

        // Structured dose
        buildStructuredDoseHtml: buildStructuredDoseHtml,
        updateDoseValue: updateDoseValue,
        autoCalculateQty: autoCalculateQty,
        attachPackQty: attachPackQty,
        packPayload: packPayload,
        fitPacksToQty: fitPacksToQty,
        pharmacyDefaultQtyToOne: pharmacyDefaultQtyToOne,
        collapseStructuredDose: collapseStructuredDose,
        onDoseUpdate: onDoseUpdate,
        scheduleIdleUpdate: scheduleIdleUpdate,
        cancelIdleTimer: cancelIdleTimer,
        startPeriodicSave: startPeriodicSave,
        stopPeriodicSave: stopPeriodicSave,

        // Dose mode toggle
        initDoseModeToggle: initDoseModeToggle,

        // Per-drug calculator
        parseStrengthFromName: parseStrengthFromName,
        buildInlineCalculatorHtml: buildInlineCalculatorHtml,
        toggleRowCalc: toggleRowCalc,
        closeCalc: closeCalc,
        liveCalc: liveCalc,
        applyCalcToRow: applyCalcToRow,

        // Auto-save
        addItem: addItem,
        removeItem: removeItem,
        debouncedUpdate: debouncedUpdate,
        updateStatusLine: updateStatusLine,

        // Duplicate filtering
        addedIds: addedIds,
        isAlreadyAdded: isAlreadyAdded,
        markAdded: markAdded,
        clearAddedIds: clearAddedIds,
        scanExistingRows: scanExistingRows,

        // Treatment plans (Plan §6.4)
        initTreatmentPlans: initTreatmentPlans,
        updateTreatmentPlanConfig: updateTreatmentPlanConfig,
        openSaveTemplateModal: openSaveTemplateModal,

        // Re-prescribe from encounter (Plan §5.3)
        initRePrescribeFromEncounter: initRePrescribeFromEncounter,
        updateRePrescribeConfig: updateRePrescribeConfig,
        refreshRecentEncounters: refreshRecentEncounters,
        _rpApplySelected: _rpApplySelected,

        // Floating search dropdown
        initSearchDropdown: initSearchDropdown,
        positionDropdown: positionDropdown,
        showSearchLoading: showSearchLoading,
        showSearchEmpty: showSearchEmpty,
        appendFreeFormLink: appendFreeFormLink,
        SearchManager: SearchManager,

        // Unified deletion confirmation
        showDeleteConfirmation: showDeleteConfirmation,

        // Treatment Plans additions
        renderActivePlanContextBar: renderActivePlanContextBar,
        clearActivePlan: clearActivePlan,
        renderPlanCol: renderPlanCol,
        loadTreatmentPlanData: loadTreatmentPlanData,
        viewTreatmentPlan: viewTreatmentPlan,
        openEditModalFromViewer: openEditModalFromViewer,
        openRetireModalFromViewer: openRetireModalFromViewer,
        onNotesPlanSelected: onNotesPlanSelected
    };

})(jQuery));

/**
 * window.NonPharmManager — Unified Non-Pharmacological Care Plan & Bedside Care Orders Manager
 * Features presets, category filters, and bedside checklist completion handlers
 */
window.NonPharmManager = (function($) {
    'use strict';

    var currentPatientId = null;
    var currentEncounterId = null;
    var currentMaternityEnrollmentId = null;
    var currentContainerId = null;
    var isNurseView = false;
    var loadedOrdersCache = [];
    var currentSubTab = 'active';

    // Standard Preset Database
    var PRESETS = {
        'Diet': [
            'Low sodium diet (less than 2g daily)',
            'Diabetic-friendly low carbohydrate diet',
            'NPO (Nothing by mouth) except medications',
            'Clear liquid diet only',
            'High protein, high fiber diet',
            'Soft/puréed mechanical diet to prevent aspiration',
            'Low fat, low cholesterol diet (cardiac diet)',
            'Renal diet (low potassium, low sodium, restricted fluid)',
            'Fluid restriction to 1.5L total daily intake',
            'Encourage oral fluids (minimum 2.5L daily)'
        ],
        'Activity': [
            'Strict bed rest with passive range of motion',
            'Ambulate assisted 3 times daily',
            'Elevate lower extremities above heart level',
            'Deep breathing and coughing exercises every 2 hours',
            'Out of bed to chair for all meals',
            'Weight-bearing as tolerated (WBAT)',
            'Non-weight-bearing (NWB) on affected limb',
            'Active range of motion (AROM) exercises twice daily',
            'Dangle legs at bedside for 5 mins before ambulating'
        ],
        'Counseling': [
            'Smoking cessation counseling and lifestyle guidance',
            'Anxiety management and relaxation techniques guidance',
            'Post-operative care and mobility transition education',
            'Lactation support, positioning, and latch techniques guidance',
            'Dietary choices and glycaemic index education',
            'Hypertension management and home pressure tracking education',
            'Medication adherence support and calendar setup education',
            'Newborn care education and thermal regulation guidance',
            'Signs of clinical worsening and red flags education'
        ],
        'Hygiene': [
            'Maintain strict dry sterile dressing on wound site',
            'Warm saline gargles 3-4 times daily',
            'Cleanse surgical site daily with mild antiseptic',
            'Daily skin integrity checks and moisturizing',
            'Assist with bed bath daily and perianal care',
            'Oral hygiene twice daily (soft toothbrush, alcohol-free rinse)',
            'Foley catheter site cleaning with soap and water every shift',
            'Apply protective barrier cream to sacrum every 8 hours',
            'Trim fingernails and keep clean to prevent scratching'
        ],
        'Bedside Care': [
            'Reposition/turn patient every 2 hours to prevent pressure ulcers',
            'Strict intake and output charting (I/O)',
            'Apply cold compress to forehead every 4 hours for hyperthermia',
            'Catheter care and bag emptying every shift',
            'Check peripheral pulse and capillary refill in affected limb Q4H',
            'Keep head of bed (HOB) elevated to 30-45 degrees',
            'Apply sequential compression devices (SCDs) while in bed',
            'Perform neurological checks (GCS, pupil reaction) Q4H',
            'Seizure precautions (padded side rails, suction set up)'
        ]
    };

    function init(config) {
        currentPatientId = config.patientId;
        currentEncounterId = config.encounterId || null;
        currentMaternityEnrollmentId = config.maternityEnrollmentId || null;
        currentContainerId = config.containerId;
        isNurseView = !!config.isNurseView;

        renderFormAndTable();
        loadOrders();
        setupEventHandlers();
    }

    function renderFormAndTable() {
        if ($('#np-preset-styles').length === 0) {
            $('head').append(
                '<style id="np-preset-styles">' +
                    '.np-preset-item { transition: all 0.2s ease-in-out !important; }' +
                    '.np-preset-item:hover { background-color: #e2e8f0 !important; border-color: #94a3b8 !important; color: #0f172a !important; transform: translateY(-1px); box-shadow: 0 2px 4px rgba(0,0,0,0.05) !important; }' +
                '</style>'
            );
        }
        var $container = $(currentContainerId);
        if (!$container.length) return;

        var executorToggleHtml = '';
        if (!isNurseView) {
            executorToggleHtml = 
                '<div class="card-modern border-0 shadow-sm mb-4" style="border-radius: 12px; overflow: hidden; background: linear-gradient(145deg, #ffffff, #fdfdfd); border: 1px solid rgba(0,0,0,0.05);">' +
                    '<div class="card-header bg-light border-0 py-3 d-flex justify-content-between align-items-center" style="background-color: #f8fafc !important;">' +
                        '<div class="d-flex align-items-center gap-2">' +
                            '<div class="bg-primary text-white d-flex align-items-center justify-content-center" style="width: 32px; height: 32px; border-radius: 8px;">' +
                                '<i class="fa fa-heartbeat" style="font-size: 1.1rem;"></i>' +
                            '</div>' +
                            '<div>' +
                                '<h5 class="m-0 text-dark fw-bold" style="font-size: 0.95rem; letter-spacing: -0.2px;">Add Non-Pharmacological Care Order</h5>' +
                                '<small class="text-muted" style="font-size: 0.75rem;">Formulate home guidance or ward nursing instructions</small>' +
                            '</div>' +
                        '</div>' +
                    '</div>' +
                    '<div class="card-body p-3">' +
                        '<form id="non-pharm-add-form" class="row g-3">' +
                            '<div class="col-md-3">' +
                                '<label class="form-label text-secondary fw-semibold mb-1" style="font-size: 0.78rem;">Category</label>' +
                                '<select class="form-select form-select-sm" id="np-category" required style="border-radius: 8px; padding: 0.45rem 0.75rem; border: 1px solid #cbd5e1; font-size: 0.85rem;">' +
                                    '<option value="Diet">Diet / Nutrition</option>' +
                                    '<option value="Activity">Physical Activity / Physio</option>' +
                                    '<option value="Counseling">Counseling & Education</option>' +
                                    '<option value="Hygiene">Lifestyle & Hygiene</option>' +
                                    '<option value="Bedside Care">Nursing Bedside Care Plan</option>' +
                                '</select>' +
                            '</div>' +
                            '<div class="col-md-3">' +
                                '<label class="form-label text-secondary fw-semibold mb-1" style="font-size: 0.78rem;">Target Executor</label>' +
                                '<select class="form-select form-select-sm" id="np-executor" required style="border-radius: 8px; padding: 0.45rem 0.75rem; border: 1px solid #cbd5e1; font-size: 0.85rem;">' +
                                    '<option value="patient">Patient (Home Guidance / Diet)</option>' +
                                    '<option value="nurse">Nurse (Active Bedside Ward Care)</option>' +
                                '</select>' +
                            '</div>' +
                            '<div class="col-md-3">' +
                                '<label class="form-label text-secondary fw-semibold mb-1" style="font-size: 0.78rem;">Frequency (Optional)</label>' +
                                '<input type="text" class="form-control form-control-sm" id="np-frequency" placeholder="e.g. Q2H, 3x daily" style="border-radius: 8px; padding: 0.45rem 0.75rem; border: 1px solid #cbd5e1; font-size: 0.85rem;">' +
                            '</div>' +
                            '<div class="col-md-3">' +
                                '<label class="form-label text-secondary fw-semibold mb-1" style="font-size: 0.78rem;">Duration (Optional)</label>' +
                                '<input type="text" class="form-control form-control-sm" id="np-duration" placeholder="e.g. 5 days, lifetime" style="border-radius: 8px; padding: 0.45rem 0.75rem; border: 1px solid #cbd5e1; font-size: 0.85rem;">' +
                            '</div>' +
                            '<div class="col-md-12">' +
                                '<label class="form-label text-secondary fw-semibold d-flex justify-content-between align-items-center mb-1" style="font-size: 0.78rem;">' +
                                    '<span>Detailed Instructions / Presets</span>' +
                                    '<span class="badge bg-light text-secondary border" id="np-presets-badge" style="cursor: pointer; font-size: 0.7rem; padding: 3px 8px; border-radius: 6px;">Hide presets</span>' +
                                '</label>' +
                                '<div id="np-presets-container" class="mb-2 p-3 border rounded shadow-inner" style="max-height: 200px; overflow-y: auto; background-color: #f8fafc; border-color: #cbd5e1 !important; border-radius: 10px;"></div>' +
                                '<textarea class="form-control form-control-sm" id="np-instructions" placeholder="Enter detailed guidelines or clinical directives..." rows="3" required style="border-radius: 8px; border: 1px solid #cbd5e1; font-size: 0.85rem;"></textarea>' +
                            '</div>' +
                            '<div class="col-md-12 text-end">' +
                                '<button type="submit" class="btn btn-sm btn-primary px-4 fw-bold" style="border-radius: 8px; padding: 0.5rem 1.25rem; font-size: 0.8rem; background: linear-gradient(135deg, #0d6efd, #0b5ed7); border: none; box-shadow: 0 4px 6px rgba(13,110,253,0.15);">' +
                                    '<i class="fa fa-plus-circle me-1"></i> Add to Care Plan' +
                                '</button>' +
                            '</div>' +
                        '</form>' +
                    '</div>' +
                '</div>';
        }

        var tableHtml = 
            '<div class="card-modern border-0 shadow-sm" style="border-radius: 12px; border: 1px solid rgba(0,0,0,0.05);">' +
                '<div class="card-header bg-light border-0 py-3" style="background-color: #f8fafc !important;">' +
                    '<div class="d-flex justify-content-between align-items-center flex-wrap gap-2">' +
                        '<div>' +
                            '<h5 class="m-0 text-dark fw-bold" style="font-size: 0.95rem; letter-spacing: -0.2px;">Care Plan & Non-Pharmacological Orders</h5>' +
                            '<small class="text-muted" style="font-size: 0.75rem;">Ongoing lifestyle adjustments and nursing duties</small>' +
                        '</div>' +
                        '<button type="button" class="btn btn-sm btn-outline-secondary" id="np-refresh-btn" style="border-radius: 8px; padding: 0.35rem 0.75rem; font-size: 0.78rem;">' +
                            '<i class="fa fa-refresh me-1"></i> Refresh' +
                        '</button>' +
                    '</div>' +
                '</div>' +
                '<div class="card-body p-3">' +
                    '<ul class="nav nav-pills mb-3 bg-light p-1 rounded-3" id="cp-sub-tabs" style="max-width: 320px; font-size: 0.8rem; font-weight: 600; border: 1px solid #cbd5e1; display: flex;">' +
                        '<li class="nav-item flex-fill text-center" style="list-style: none;">' +
                            '<a class="nav-link active py-1 px-3" href="#" id="cp-tab-active" style="border-radius: 6px; transition: all 0.2s;" onclick="window.NonPharmManager.switchCpSubTab(event, \'active\')">Active Plan</a>' +
                        '</li>' +
                        '<li class="nav-item flex-fill text-center" style="list-style: none;">' +
                            '<a class="nav-link text-secondary py-1 px-3" href="#" id="cp-tab-history" style="border-radius: 6px; transition: all 0.2s;" onclick="window.NonPharmManager.switchCpSubTab(event, \'history\')">Plan History</a>' +
                        '</li>' +
                    '</ul>' +
                    '<div id="np-alert-container" class="mb-3" style="display:none;"></div>' +
                    '<div class="table-responsive">' +
                        '<table class="table table-hover align-middle mb-0" id="np-orders-table" style="font-size: 0.85rem;">' +
                            '<thead class="table-light text-uppercase text-secondary fw-bold" style="font-size: 0.72rem; letter-spacing: 0.5px;">' +
                                '<tr>' +
                                    '<th class="px-3" style="width: 15%;">Category</th>' +
                                    '<th style="width: 15%;">Target Executor</th>' +
                                    '<th style="width: 35%;">Instructions</th>' +
                                    '<th style="width: 15%;">Schedule</th>' +
                                    '<th style="width: 10%;">Ordered By</th>' +
                                    '<th class="text-center px-3" style="width: 10%;">Action</th>' +
                                '</tr>' +
                            '</thead>' +
                            '<tbody id="np-orders-body">' +
                                '<tr>' +
                                    '<td colspan="6" class="text-center text-muted py-4">' +
                                        '<div class="spinner-border spinner-border-sm text-primary me-2"></div>Loading care plan...' +
                                    '</td>' +
                                '</tr>' +
                            '</tbody>' +
                        '</table>' +
                    '</div>' +
                '</div>' +
            '</div>';

        $container.html(executorToggleHtml + tableHtml);

        if (!isNurseView) {
            updatePresetsList();
        }
    }

    function updatePresetsList() {
        var category = $('#np-category').val();
        var presets = PRESETS[category] || [];
        var $presetsContainer = $('#np-presets-container');
        
        var presetsHtml = '<div class="d-flex flex-wrap gap-2">';
        presets.forEach(function(p) {
            presetsHtml += '<span class="badge bg-white text-secondary border np-preset-item" style="cursor: pointer; padding: 6px 12px; border-radius: 8px; font-size: 0.78rem; font-weight: 500; border-color: #cbd5e1 !important; display: inline-flex; align-items: center; box-shadow: 0 1px 2px rgba(0,0,0,0.02);" onclick="window.NonPharmManager.applyPreset(\'' + p.replace(/'/g, "\\'") + '\')">' + p + '</span>';
        });
        presetsHtml += '</div>';
        $presetsContainer.html(presetsHtml);
    }

    function applyPreset(text) {
        var currentVal = $('#np-instructions').val();
        if (currentVal) {
            $('#np-instructions').val(currentVal + '\n' + text);
        } else {
            $('#np-instructions').val(text);
        }
    }

    function setupEventHandlers() {
        $(document).off('click', '#np-presets-badge').on('click', '#np-presets-badge', function() {
            var $presetsContainer = $('#np-presets-container');
            if ($presetsContainer.is(':visible')) {
                $presetsContainer.slideUp();
                $(this).text('Show presets');
            } else {
                $presetsContainer.slideDown();
                $(this).text('Hide presets');
            }
        });

        $(document).off('change', '#np-category').on('change', '#np-category', function() {
            updatePresetsList();
            
            var cat = $(this).val();
            if (cat === 'Bedside Care') {
                $('#np-executor').val('nurse');
            } else if (cat === 'Diet' || cat === 'Counseling' || cat === 'Hygiene') {
                $('#np-executor').val('patient');
            }
        });

        $(document).off('submit', '#non-pharm-add-form').on('submit', '#non-pharm-add-form', function(e) {
            e.preventDefault();
            
            var payload = {
                patient_id: currentPatientId,
                encounter_id: currentEncounterId,
                maternity_enrollment_id: currentMaternityEnrollmentId,
                category: $('#np-category').val(),
                target_executor: $('#np-executor').val(),
                instructions: $('#np-instructions').val(),
                frequency: $('#np-frequency').val(),
                duration: $('#np-duration').val()
            };

            $.ajax({
                url: '/non-pharm-orders',
                method: 'POST',
                data: $.extend({ _token: $('meta[name="csrf-token"]').attr('content') }, payload),
                success: function(res) {
                    if (res.success) {
                        $('#np-instructions').val('');
                        $('#np-frequency').val('');
                        $('#np-duration').val('');
                        loadOrders();
                    } else {
                        alert('Error: ' + res.message);
                    }
                },
                error: function(xhr) {
                    alert('Error adding order: ' + (xhr.responseJSON?.message || 'Server error'));
                }
            });
        });

        $(document).off('click', '#np-refresh-btn').on('click', '#np-refresh-btn', function() {
            loadOrders();
        });
    }

    function switchCpSubTab(e, tabName) {
        if (e) e.preventDefault();
        currentSubTab = tabName;
        $('#cp-sub-tabs .nav-link').removeClass('active text-white bg-primary bg-secondary').addClass('text-secondary bg-transparent');
        if (tabName === 'active') {
            $('#cp-tab-active').addClass('active text-white bg-primary').removeClass('text-secondary bg-transparent');
        } else {
            $('#cp-tab-history').addClass('active text-white bg-secondary').removeClass('text-secondary bg-transparent');
        }
        renderOrders(loadedOrdersCache);
    }

    function loadOrders() {
        var $body = $('#np-orders-body');
        if (!$body.length) return;

        $.ajax({
            url: '/non-pharm-orders/patient/' + currentPatientId,
            method: 'GET',
            success: function(res) {
                if (res.success) {
                    loadedOrdersCache = res.orders;
                    renderOrders(res.orders);
                } else {
                    $body.html('<tr><td colspan="6" class="text-center text-danger">Failed to fetch care plan.</td></tr>');
                }
            },
            error: function() {
                $body.html('<tr><td colspan="6" class="text-center text-danger">Error loading care plan.</td></tr>');
            }
        });
    }

    function renderOrders(orders) {
        var $body = $('#np-orders-body');
        if (!$body.length) return;

        var filteredOrders = [];
        if (currentSubTab === 'active') {
            filteredOrders = (orders || []).filter(function(o) { return o.status === 'active'; });
        } else {
            filteredOrders = (orders || []).filter(function(o) { return o.status === 'completed' || o.status === 'discontinued'; });
        }

        if (!filteredOrders || filteredOrders.length === 0) {
            var msg = currentSubTab === 'active' 
                ? 'No active non-pharmacological care orders defined for this patient.'
                : 'No care plan history found for this patient.';
            $body.html('<tr><td colspan="6" class="text-center text-muted py-4">' + msg + '</td></tr>');
            return;
        }

        var html = '';
        filteredOrders.forEach(function(o) {
            var categoryBadge = '';
            var catColors = {
                'Diet': 'bg-success',
                'Activity': 'bg-info text-dark',
                'Counseling': 'bg-primary',
                'Hygiene': 'bg-secondary',
                'Bedside Care': 'bg-warning text-dark'
            };
            var color = catColors[o.category] || 'bg-dark';
            categoryBadge = '<span class="badge ' + color + ' px-2 py-1" style="font-size: 0.75rem; border-radius: 6px;">' + o.category + '</span>';

            var executorBadge = o.target_executor === 'nurse' 
                ? '<span class="badge bg-danger px-2 py-1" style="font-size: 0.75rem; border-radius: 6px;"><i class="fa fa-user-md me-1"></i> Nurse</span>'
                : '<span class="badge bg-info text-dark px-2 py-1" style="font-size: 0.75rem; border-radius: 6px;"><i class="fa fa-home me-1"></i> Patient</span>';

            var orderedBy = o.requested_by_user 
                ? (o.requested_by_user.surname + ' ' + (o.requested_by_user.firstname ? o.requested_by_user.firstname.substring(0, 1) + '.' : '')) 
                : 'Dr. Admin';

            var schedule = '';
            if (o.frequency || o.duration) {
                schedule = '<div class="fw-semibold text-dark">' + (o.frequency || 'N/A') + '</div>' +
                           '<div class="text-muted small" style="font-size: 0.7rem;">Duration: ' + (o.duration || 'N/A') + '</div>';
            } else {
                schedule = '<span class="text-muted">Routine</span>';
            }

            var instructionsHtml = '<div>' + o.instructions.replace(/\n/g, '<br>') + '</div>';
            if (o.status === 'completed') {
                var compBy = o.completed_by_user 
                    ? (o.completed_by_user.surname + ' ' + (o.completed_by_user.firstname ? o.completed_by_user.firstname.substring(0, 1) + '.' : ''))
                    : 'Nurse';
                instructionsHtml += '<div class="mt-2 text-success small fw-bold"><i class="fa fa-check-circle"></i> Performed/Completed by ' + compBy + ' at ' + new Date(o.completed_at).toLocaleString() + '</div>';
                if (o.completed_notes) {
                    instructionsHtml += '<div class="mt-1 text-muted small border-start border-success ps-2" style="font-style: italic;"><i class="fa fa-commenting me-1"></i> ' + o.completed_notes.replace(/\n/g, '<br>') + '</div>';
                }
            } else if (o.status === 'discontinued') {
                var discBy = o.discontinued_by_user
                    ? (o.discontinued_by_user.surname + ' ' + (o.discontinued_by_user.firstname ? o.discontinued_by_user.firstname.substring(0, 1) + '.' : ''))
                    : 'Clinician';
                instructionsHtml += '<div class="mt-2 text-danger small fw-bold">' +
                                        '<i class="fa fa-ban"></i> Discontinued by ' + discBy + ' at ' + new Date(o.discontinued_at).toLocaleString() +
                                        '<br><span class="text-muted fw-normal">Reason: ' + (o.discontinue_reason || 'N/A') + '</span>' +
                                     '</div>';
            }

            var actionHtml = '';
            if (o.status === 'active') {
                if (isNurseView && o.target_executor === 'nurse') {
                    actionHtml += '<button type="button" class="btn btn-xs btn-success me-1 px-2 py-1 fw-bold" onclick="window.NonPharmManager.completeOrder(' + o.id + ')" title="Mark completed" style="font-size: 0.72rem; border-radius: 6px;">' +
                                    '<i class="fa fa-check"></i> Complete' +
                                  '</button>';
                }
                
                actionHtml += '<button type="button" class="btn btn-xs btn-outline-danger px-2 py-1 fw-bold" onclick="window.NonPharmManager.discontinueOrder(' + o.id + ')" title="Discontinue order" style="font-size: 0.72rem; border-radius: 6px;">' +
                                '<i class="fa fa-times-circle"></i> Stop' +
                              '</button>';
            } else {
                actionHtml = '<span class="text-uppercase small fw-bold ' + (o.status === 'completed' ? 'text-success' : 'text-danger') + '" style="font-size: 0.75rem;">' + o.status + '</span>';
            }

            html += '<tr class="' + (o.status === 'discontinued' ? 'table-light text-muted opacity-75' : '') + '">' +
                        '<td class="px-3">' + categoryBadge + '</td>' +
                        '<td>' + executorBadge + '</td>' +
                        '<td style="white-space: normal; word-break: break-word;">' + instructionsHtml + '</td>' +
                        '<td>' + schedule + '</td>' +
                        '<td>' + orderedBy + '</td>' +
                        '<td class="text-center px-3">' + actionHtml + '</td>' +
                    '</tr>';
        });

        $body.html(html);
    }

    function ensureCarePlanModals() {
        if ($('#carePlanCompleteModal').length > 0) return;

        // Complete Modal HTML
        var completeModalHtml = 
            '<div class="modal fade" id="carePlanCompleteModal" tabindex="-1" role="dialog" aria-hidden="true">' +
                '<div class="modal-dialog modal-dialog-centered" role="document">' +
                    '<div class="modal-content border-0 shadow-lg" style="border-radius: 16px; overflow: hidden;">' +
                        '<div class="modal-header border-0 bg-success text-white py-3">' +
                            '<h5 class="modal-title fw-bold" style="font-size: 1.05rem;"><i class="fa fa-check-circle me-2"></i>Perform &amp; Complete Bedside Task</h5>' +
                            '<button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close" style="background: none; border: none; color: white; font-size: 1.25rem; opacity: 0.8; cursor: pointer;">&times;</button>' +
                        '</div>' +
                        '<div class="modal-body p-4">' +
                            '<div class="alert alert-success border-0 bg-light-success text-success py-2 mb-3" style="border-radius: 8px; font-size: 0.82rem; background-color: #e8f5e9 !important; border-left: 4px solid #2e7d32 !important;">' +
                                '<i class="fa fa-info-circle me-1"></i> You are marking this active bedside order as performed/completed.' +
                            '</div>' +
                            '<div class="form-group mb-3">' +
                                '<label class="form-label text-muted small fw-semibold">Task Instructions</label>' +
                                '<div id="cpc-instructions-display" class="p-3 bg-light rounded text-dark small" style="font-size: 0.8rem; line-height: 1.4; border-left: 3px solid #198754; background-color: #f8fafc !important;"></div>' +
                            '</div>' +
                            '<div class="form-group mb-0">' +
                                '<label for="cpc-notes" class="form-label text-dark fw-bold small"><i class="fa fa-pencil me-1"></i>Execution / Observation Notes (Optional)</label>' +
                                '<textarea class="form-control" id="cpc-notes" rows="3" placeholder="Enter dressing details, patient tolerance, or vitals observation..." style="border-radius: 8px; font-size: 0.85rem; border: 1px solid #cbd5e1;"></textarea>' +
                                '<small class="text-muted" style="font-size: 0.72rem; display: block; margin-top: 5px;"><i class="fa fa-question-circle me-1"></i> Notes will be appended directly to the patient\'s care plan audit trail.</small>' +
                            '</div>' +
                        '</div>' +
                        '<div class="modal-footer border-0 bg-light px-4 py-3 d-flex justify-content-end gap-2" style="background-color: #f8fafc !important;">' +
                            '<button type="button" class="btn btn-outline-secondary px-3" data-bs-dismiss="modal" style="border-radius: 8px; font-size: 0.85rem; border: 1px solid #cbd5e1;">Cancel</button>' +
                            '<button type="button" class="btn btn-success px-4" id="cpc-submit-btn" style="border-radius: 8px; font-size: 0.85rem; font-weight: 600; background-color: #198754 !important; border-color: #198754 !important;">' +
                                '<i class="fa fa-check me-1"></i> Confirm Performance' +
                            '</button>' +
                        '</div>' +
                    '</div>' +
                '</div>' +
            '</div>';

        // Discontinue Modal HTML
        var discontinueModalHtml = 
            '<div class="modal fade" id="carePlanDiscontinueModal" tabindex="-1" role="dialog" aria-hidden="true">' +
                '<div class="modal-dialog modal-dialog-centered" role="document">' +
                    '<div class="modal-content border-0 shadow-lg" style="border-radius: 16px; overflow: hidden;">' +
                        '<div class="modal-header border-0 bg-danger text-white py-3">' +
                            '<h5 class="modal-title fw-bold" style="font-size: 1.05rem;"><i class="fa fa-ban me-2"></i>Stop Care Plan / Non-Pharm Order</h5>' +
                            '<button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close" style="background: none; border: none; color: white; font-size: 1.25rem; opacity: 0.8; cursor: pointer;">&times;</button>' +
                        '</div>' +
                        '<div class="modal-body p-4">' +
                            '<div class="alert alert-warning border-0 bg-light-warning text-warning py-2 mb-3" style="border-radius: 8px; font-size: 0.82rem; background-color: #fff3e0 !important; border-left: 4px solid #ef6c00 !important; color: #ef6c00 !important;">' +
                                '<i class="fa fa-exclamation-triangle me-1"></i> Stop instructions immediately. Order status will be updated to "Discontinued".' +
                            '</div>' +
                            '<div class="form-group mb-3">' +
                                '<label for="cpd-reason-select" class="form-label text-dark fw-bold small">Discontinuation Reason</label>' +
                                '<select class="form-control" id="cpd-reason-select" style="border-radius: 8px; font-size: 0.85rem; border: 1px solid #cbd5e1;">' +
                                    '<option value="Treatment plan changed / updated">Treatment plan changed / updated</option>' +
                                    '<option value="Patient transferred / discharged">Patient transferred / discharged</option>' +
                                    '<option value="Ineffective or replaced by alternative">Ineffective or replaced by alternative</option>' +
                                    '<option value="Patient request / refusal">Patient request / refusal</option>' +
                                    '<option value="Other clinical reason">Other clinical reason</option>' +
                                '</select>' +
                            '</div>' +
                            '<div class="form-group mb-0">' +
                                '<label for="cpd-custom-notes" class="form-label text-muted small fw-semibold">Optional Explanatory Notes</label>' +
                                '<textarea class="form-control" id="cpd-custom-notes" rows="2" placeholder="Provide extra clinical context or doctor signature note..." style="border-radius: 8px; font-size: 0.85rem; border: 1px solid #cbd5e1;"></textarea>' +
                            '</div>' +
                        '</div>' +
                        '<div class="modal-footer border-0 bg-light px-4 py-3 d-flex justify-content-end gap-2" style="background-color: #f8fafc !important;">' +
                            '<button type="button" class="btn btn-outline-secondary px-3" data-bs-dismiss="modal" style="border-radius: 8px; font-size: 0.85rem; border: 1px solid #cbd5e1;">Cancel</button>' +
                            '<button type="button" class="btn btn-danger px-4" id="cpd-submit-btn" style="border-radius: 8px; font-size: 0.85rem; font-weight: 600; background-color: #dc3545 !important; border-color: #dc3545 !important;">' +
                                '<i class="fa fa-times-circle me-1"></i> Discontinue Order' +
                            '</button>' +
                        '</div>' +
                    '</div>' +
                '</div>' +
            '</div>';

        $('body').append(completeModalHtml + discontinueModalHtml);
        
        // Add direct listener to close buttons just in case bootstrap event is bypassed in old versions
        $('.btn-close[data-bs-dismiss="modal"], button[data-bs-dismiss="modal"]').off('click').on('click', function() {
            $(this).closest('.modal').modal('hide');
        });
    }

    function completeOrder(id) {
        ensureCarePlanModals();
        
        var order = loadedOrdersCache.find(function(o) { return o.id === id; });
        var instrText = order ? order.instructions : 'Dressing/Activity bedside task';
        $('#cpc-instructions-display').html(instrText.replace(/\n/g, '<br>'));
        
        // Reset notes input
        $('#cpc-notes').val('');

        $('#cpc-submit-btn').off('click').on('click', function() {
            var notes = $('#cpc-notes').val().trim();
            var $btn = $(this);
            $btn.prop('disabled', true).html('<i class="fa fa-spinner fa-spin me-1"></i> Saving...');

            $.ajax({
                url: '/non-pharm-orders/' + id + '/complete',
                method: 'POST',
                data: { 
                    _token: $('meta[name="csrf-token"]').attr('content'),
                    notes: notes
                },
                success: function(res) {
                    $btn.prop('disabled', false).html('<i class="fa fa-check me-1"></i> Confirm Performance');
                    $('#carePlanCompleteModal').modal('hide');
                    if (res.success) {
                        loadOrders();
                    } else {
                        alert('Error: ' + res.message);
                    }
                },
                error: function(xhr) {
                    $btn.prop('disabled', false).html('<i class="fa fa-check me-1"></i> Confirm Performance');
                    $('#carePlanCompleteModal').modal('hide');
                    alert('Error completing task: ' + (xhr.responseJSON?.message || 'Server error'));
                }
            });
        });

        $('#carePlanCompleteModal').modal('show');
    }

    function discontinueOrder(id) {
        ensureCarePlanModals();
        
        // Reset fields
        $('#cpd-reason-select').val('Treatment plan changed / updated');
        $('#cpd-custom-notes').val('');

        $('#cpd-submit-btn').off('click').on('click', function() {
            var reason = $('#cpd-reason-select').val();
            var customNotes = $('#cpd-custom-notes').val().trim();
            if (customNotes) {
                reason += ' - ' + customNotes;
            }
            
            var $btn = $(this);
            $btn.prop('disabled', true).html('<i class="fa fa-spinner fa-spin me-1"></i> Stopping...');

            $.ajax({
                url: '/non-pharm-orders/' + id,
                method: 'DELETE',
                data: {
                    _token: $('meta[name="csrf-token"]').attr('content'),
                    action: 'discontinue',
                    reason: reason
                },
                success: function(res) {
                    $btn.prop('disabled', false).html('<i class="fa fa-times-circle me-1"></i> Discontinue Order');
                    $('#carePlanDiscontinueModal').modal('hide');
                    if (res.success) {
                        loadOrders();
                    } else {
                        alert('Error: ' + res.message);
                    }
                },
                error: function(xhr) {
                    $btn.prop('disabled', false).html('<i class="fa fa-times-circle me-1"></i> Discontinue Order');
                    $('#carePlanDiscontinueModal').modal('hide');
                    alert('Error discontinuing order: ' + (xhr.responseJSON?.message || 'Server error'));
                }
            });
        });

        $('#carePlanDiscontinueModal').modal('show');
    }

    function loadUnviewedCounts(patientId) {
        if (!patientId) return;
        $.ajax({
            url: '/result-views/unviewed-counts/' + patientId,
            type: 'GET',
            success: function(response) {
                if (response.success) {
                    updateUnviewedBadge('#lab-unviewed-badge', response.lab_unviewed);
                    updateUnviewedBadge('#imaging-unviewed-badge', response.imaging_unviewed);
                    updateUnviewedBadge('.lab-unviewed-badge', response.lab_unviewed);
                    updateUnviewedBadge('.imaging-unviewed-badge', response.imaging_unviewed);
                }
            },
            error: function(err) {
                console.error('Error loading unviewed result counts:', err);
            }
        });
    }

    function updateUnviewedBadge(selector, count) {
        var $badge = $(selector);
        if ($badge.length) {
            if (count > 0) {
                $badge.text(count).show();
            } else {
                $badge.text('').hide();
            }
        }
    }

    // Expose globally on window
    window.loadUnviewedCounts = loadUnviewedCounts;

    return {
        init: init,
        loadOrders: loadOrders,
        applyPreset: applyPreset,
        completeOrder: completeOrder,
        discontinueOrder: discontinueOrder,
        loadUnviewedCounts: loadUnviewedCounts,
        switchCpSubTab: switchCpSubTab
    };

})(jQuery);

// Universal Global Listeners for Search Dropdowns
$(document).ready(function() {
    // 1. Click away to hide results
    $(document).on('click.globalSearchClickAway', function(e) {
        if (!$(e.target).closest('input[type="text"], ul.list-group').length) {
            $('[id$="-results"], [id$="_res"], [id$="_results"]').filter('ul.list-group').hide();
        }
    });

    // 2. Escape to hide & Enter to select first item
    $(document).on('keydown.globalSearchKeys', 'input[type="text"]', function(e) {
        if (e.key === 'Escape' || e.key === 'Enter') {
            var $input = $(this);
            var $dropdown = null;
            var inputId = $input.attr('id');
            
            if (inputId) {
                if (inputId === 'service-search-input') {
                    $dropdown = $('#service-search-results');
                } else if (inputId.endsWith('_search')) {
                    var base = inputId.replace('_search', '');
                    $dropdown = $('#' + base + '_res');
                    if (!$dropdown.length) $dropdown = $('#' + base + '_results');
                }
            }

            if (!$dropdown || !$dropdown.length) {
                $dropdown = $input.siblings('ul.list-group');
                if (!$dropdown.length) $dropdown = $input.parent().find('ul.list-group');
            }

            if ($dropdown && $dropdown.length && $dropdown.is(':visible')) {
                if (e.key === 'Escape') {
                    $dropdown.hide();
                } else if (e.key === 'Enter') {
                    e.preventDefault(); // Prevent form submission
                    var $firstItem = $dropdown.find('li.list-group-item:not(.text-muted)').first();
                    if ($firstItem.length) {
                        $firstItem.click(); // Trigger selection
                    }
                }
            }
        }
    });
});

/**
 * Global dispense function for free-form meds (Plan §5.2)
 * Exposed globally because it's called from server-rendered action buttons
 * in the prescription history datatable.
 */
window.dispenseFreeFormMed = function(requestId) {
    if (typeof Swal === 'undefined') {
        console.error('SweetAlert2 is required for dispenseFreeFormMed');
        return;
    }
    Swal.fire({
        title: 'Mark as Dispensed',
        text: 'Enter the quantity dispensed:',
        input: 'number',
        inputValue: 1,
        inputAttributes: {
            min: 1,
            step: 1
        },
        showCancelButton: true,
        confirmButtonText: 'Record as Dispensed',
        showLoaderOnConfirm: true,
        preConfirm: (qty) => {
            return $.ajax({
                url: '/pharmacy-workbench/dispense-free-form',
                method: 'POST',
                data: {
                    _token: $('meta[name="csrf-token"]').attr('content'),
                    request_id: requestId,
                    qty_dispensed: qty
                }
            }).catch(error => {
                Swal.showValidationMessage(
                    `Request failed: ${error.responseJSON?.message || error.statusText}`
                );
            });
        },
        allowOutsideClick: () => !Swal.isLoading()
    }).then((result) => {
        if (result.isConfirmed) {
            Swal.fire('Success', 'Medication marked as dispensed.', 'success');
            // Reload all known prescription tables if they exist
            ['#presc_history_list', '#cr_presc_history_list', '#mco_presc_history_list', '#drug_history_list'].forEach(function(tableId) {
                if ($.fn.DataTable.isDataTable(tableId)) {
                    $(tableId).DataTable().ajax.reload(null, false);
                }
            });
        }
    });
};

/**
 * Global fallback delete functions (Plan §5.2)
 * These ensure that deleting requests from any workbench (Nursing, Maternity)
 * works correctly even if the view-specific scripts.blade.php isn't included.
 */
window.deleteLabRequest = window.deleteLabRequest || function(labId, encounterId, serviceName) {
    if (!window.ClinicalOrdersKit) return;
    ClinicalOrdersKit.showDeleteConfirmation({
        type: 'lab',
        itemName: serviceName,
        onConfirm: function (reason, callback) {
            $.ajax({
                url: `/encounters/${encounterId}/labs/${labId}`,
                type: 'DELETE',
                headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') },
                data: { reason: reason },
                success: function(response) {
                    callback(true);
                    if (response.success) {
                        if (typeof toastr !== 'undefined') toastr.success('Request deleted successfully');
                        ['#investigation_history_list', '#cr_lab_history_list', '#mco_lab_history_list'].forEach(function(id) {
                            if ($.fn.DataTable.isDataTable(id)) $(id).DataTable().ajax.reload(null, false);
                        });
                    }
                },
                error: function(xhr) {
                    callback(false);
                    var msg = xhr.responseJSON ? (xhr.responseJSON.message || 'Error deleting') : 'Error deleting';
                    if (typeof toastr !== 'undefined') toastr.error(msg);
                }
            });
        }
    });
};

window.deleteImagingRequest = window.deleteImagingRequest || function(imagingId, encounterId, serviceName) {
    if (!window.ClinicalOrdersKit) return;
    ClinicalOrdersKit.showDeleteConfirmation({
        type: 'imaging',
        itemName: serviceName,
        onConfirm: function (reason, callback) {
            $.ajax({
                url: `/encounters/${encounterId}/imaging/${imagingId}`,
                type: 'DELETE',
                headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') },
                data: { reason: reason },
                success: function(response) {
                    callback(true);
                    if (response.success) {
                        if (typeof toastr !== 'undefined') toastr.success('Request deleted successfully');
                        ['#imaging_history_list', '#cr_imaging_history_list', '#mco_imaging_history_list'].forEach(function(id) {
                            if ($.fn.DataTable.isDataTable(id)) $(id).DataTable().ajax.reload(null, false);
                        });
                    }
                },
                error: function(xhr) {
                    callback(false);
                    var msg = xhr.responseJSON ? (xhr.responseJSON.message || 'Error deleting') : 'Error deleting';
                    if (typeof toastr !== 'undefined') toastr.error(msg);
                }
            });
        }
    });
};

window.deletePrescription = window.deletePrescription || function(prescriptionId, encounterId, productName) {
    if (!window.ClinicalOrdersKit) return;
    ClinicalOrdersKit.showDeleteConfirmation({
        type: 'prescription',
        itemName: productName,
        onConfirm: function (reason, callback) {
            $.ajax({
                url: `/encounters/${encounterId}/prescriptions/${prescriptionId}`,
                type: 'DELETE',
                headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') },
                data: { reason: reason },
                success: function(response) {
                    callback(true);
                    if (response.success) {
                        if (typeof toastr !== 'undefined') toastr.success('Request deleted successfully');
                        ['#presc_history_list', '#cr_presc_history_list', '#mco_presc_history_list'].forEach(function(id) {
                            if ($.fn.DataTable.isDataTable(id)) $(id).DataTable().ajax.reload(null, false);
                        });
                    }
                },
                error: function(xhr) {
                    callback(false);
                    var msg = xhr.responseJSON ? (xhr.responseJSON.message || 'Error deleting') : 'Error deleting';
                    if (typeof toastr !== 'undefined') toastr.error(msg);
                }
            });
        }
    });
};

window.deleteProcedureRequest = window.deleteProcedureRequest || function(procedureId, encounterId, procedureName) {
    if (!window.ClinicalOrdersKit) return;
    ClinicalOrdersKit.showDeleteConfirmation({
        type: 'procedure',
        itemName: procedureName,
        onConfirm: function (reason, callback) {
            $.ajax({
                url: `/encounters/${encounterId}/procedures/${procedureId}`,
                type: 'DELETE',
                headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') },
                data: { reason: reason },
                success: function(response) {
                    callback(true);
                    if (response.success) {
                        if (typeof toastr !== 'undefined') toastr.success('Request deleted successfully');
                        ['#procedure_history_list', '#cr_proc_history_list', '#mco_proc_history_list'].forEach(function(id) {
                            if ($.fn.DataTable.isDataTable(id)) $(id).DataTable().ajax.reload(null, false);
                        });
                    }
                },
                error: function(xhr) {
                    callback(false);
                    var msg = xhr.responseJSON ? (xhr.responseJSON.message || 'Error deleting') : 'Error deleting';
                    if (typeof toastr !== 'undefined') toastr.error(msg);
                }
            });
        }
    });
};

window.deleteNurseClinicalRequest = window.deleteNurseClinicalRequest || function(type, id, name) {
    if (!window.ClinicalOrdersKit) return;
    var pathMap = {
        lab:          'labs',
        imaging:      'imaging',
        prescription: 'prescriptions',
        procedure:    'procedures'
    };
    ClinicalOrdersKit.showDeleteConfirmation({
        type: type,
        itemName: name,
        onConfirm: function (reason, callback) {
            $.ajax({
                url: '/nursing-workbench/clinical-requests/' + pathMap[type] + '/' + id,
                type: 'DELETE',
                headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') },
                data: { reason: reason },
                success: function(response) {
                    callback(true);
                    if (response.success) {
                        if (typeof toastr !== 'undefined') toastr.success('Request deleted successfully');
                        var tableMap = {
                            lab:          ['#cr_lab_history_list', '#mco_lab_history_list', '#investigation_history_list'],
                            imaging:      ['#cr_imaging_history_list', '#mco_imaging_history_list', '#imaging_history_list'],
                            prescription: ['#cr_presc_history_list', '#mco_presc_history_list', '#presc_history_list'],
                            procedure:    ['#cr_proc_history_list', '#mco_proc_history_list', '#procedure_history_list']
                        };
                        var tables = tableMap[type] || [];
                        tables.forEach(function(tableId) {
                            if ($.fn.DataTable.isDataTable(tableId)) $(tableId).DataTable().ajax.reload(null, false);
                        });
                    }
                },
                error: function(xhr) {
                    callback(false);
                    var msg = xhr.responseJSON ? (xhr.responseJSON.message || 'Error deleting') : 'Error deleting';
                    if (typeof toastr !== 'undefined') toastr.error(msg);
                }
            });
        }
    });
};

// =========================================================================
// REUSABLE PROCEDURE BOOKING CONFIGURATOR (Shared Inline Flow)
// Used across Doctor, Nurse, Maternity, and Surgery Workbenches
// =========================================================================
window.ClinicalOrdersKit = window.ClinicalOrdersKit || {};
window.ClinicalOrdersKit._procConfigs = window.ClinicalOrdersKit._procConfigs || {};

/**
 * Generate standard HTML markup for Procedure Booking Configurator Card
 * Used in dynamic JS workbenches (e.g., Maternity ANC) for complete consistency with Blade partial.
 */
ClinicalOrdersKit.renderProcedureConfiguratorHtml = function(prefix, options) {
    prefix = prefix || 'proc_';
    options = options || {};
    var cancelHandler = options.cancelHandler || ("ClinicalOrdersKit.cancelProcedureConfig('" + prefix + "')");
    var submitHandler = options.submitHandler || ("ClinicalOrdersKit.submitProcedureConfig('" + prefix + "')");
    var submitLabel = options.submitLabel || 'Add Procedure';
    var customPriceEnabled = options.customPriceEnabled !== undefined 
        ? Boolean(options.customPriceEnabled) 
        : Boolean(window.WORKBENCH_CONFIG && window.WORKBENCH_CONFIG.allowDoctorSetPrice);

    var customModeBadge = customPriceEnabled 
        ? '<span class="badge bg-warning text-dark border border-warning-subtle"><i class="fa fa-clock me-1"></i> Custom Pricing Mode</span>' 
        : '';

    var billingAlert = customPriceEnabled
        ? '<div class="alert alert-info py-2 px-3 mb-3 small rounded d-flex align-items-center justify-content-between">' +
          '  <div><i class="fa fa-info-circle me-2 text-info"></i>' +
          '  <strong>Base Fee Billing Deferred:</strong> Custom procedure pricing is active for this facility. Procedure base fee and consumable itemizations will be billed in the <strong>Procedure Workbench</strong> upon execution.</div>' +
          '  <span class="badge bg-warning text-dark"><i class="fa fa-clock me-1"></i> Deferred Billing</span>' +
          '</div><input type="hidden" id="' + prefix + 'defer_billing" value="1">'
        : '<div class="alert alert-light py-2 px-3 mb-3 small rounded border d-flex align-items-center justify-content-between">' +
          '  <div><i class="fa fa-tag me-2 text-secondary"></i>' +
          '  <strong>Standard Tariff Billing:</strong> Procedure will be billed according to the standard hospital catalog / HMO tariff.</div>' +
          '  <span class="badge bg-secondary"><i class="fa fa-receipt me-1"></i> Standard Tariff</span>' +
          '</div><input type="hidden" id="' + prefix + 'defer_billing" value="0">';

    return '<div id="' + prefix + 'config_card" class="proc-config-card mb-4 shadow-sm border rounded bg-white" style="display: none;">' +
        '<div class="proc-config-header p-3 bg-light border-bottom d-flex justify-content-between align-items-center rounded-top">' +
            '<div class="d-flex align-items-center gap-2 flex-wrap">' +
                '<span class="badge bg-primary text-uppercase" id="' + prefix + 'config_category">Procedure</span>' +
                '<span id="' + prefix + 'config_surgical_badge" class="badge bg-danger" style="display: none;"><i class="fa fa-cut me-1"></i> Surgical (OR)</span>' +
                '<span id="' + prefix + 'config_clinical_badge" class="badge bg-info text-dark" style="display: none;"><i class="fa fa-stethoscope me-1"></i> Bedside / Minor</span>' +
                '<h5 class="mb-0 fw-bold text-dark" id="' + prefix + 'config_title">Selected Procedure</h5>' +
                '<small class="text-muted fw-normal" id="' + prefix + 'config_code"></small>' +
            '</div>' +
            '<div class="d-flex align-items-center gap-2">' +
                customModeBadge +
                '<button type="button" class="btn-close ms-2" aria-label="Close" onclick="' + cancelHandler + '"></button>' +
            '</div>' +
        '</div>' +
        '<div class="p-3">' +
            billingAlert +
            '<input type="hidden" id="' + prefix + 'total_price" value="0">' +
            '<input type="hidden" id="' + prefix + 'coverage_mode" value="cash">' +
            '<input type="hidden" id="' + prefix + 'payable_amount" value="0">' +
            '<input type="hidden" id="' + prefix + 'claims_amount" value="0">' +
            '<div class="row g-3 mb-3">' +
                '<div class="col-md-6">' +
                    '<div class="border rounded p-3 h-100 bg-light-subtle">' +
                        '<div class="fw-bold small text-secondary mb-2"><i class="fa fa-calendar-check text-primary me-1"></i> Scheduling &amp; Location</div>' +
                        '<div class="row g-2">' +
                            '<div class="col-12 mb-2">' +
                                '<label for="' + prefix + 'priority" class="form-label small fw-bold mb-1">Priority</label>' +
                                '<select class="form-select form-select-sm" id="' + prefix + 'priority">' +
                                    '<option value="routine">Routine</option>' +
                                    '<option value="urgent">Urgent</option>' +
                                    '<option value="emergency">Emergency</option>' +
                                '</select>' +
                            '</div>' +
                            '<div class="col-6">' +
                                '<label for="' + prefix + 'scheduled_date" class="form-label small fw-semibold mb-1">Date (Optional)</label>' +
                                '<input type="date" class="form-control form-control-sm" id="' + prefix + 'scheduled_date">' +
                            '</div>' +
                            '<div class="col-6">' +
                                '<label for="' + prefix + 'scheduled_time" class="form-label small fw-semibold mb-1">Time (Optional)</label>' +
                                '<input type="time" class="form-control form-control-sm" id="' + prefix + 'scheduled_time">' +
                            '</div>' +
                            '<div class="col-12 mt-2">' +
                                '<label for="' + prefix + 'operating_room" class="form-label small fw-semibold mb-1" id="' + prefix + 'operating_room_label">Theatre / Room (Optional)</label>' +
                                '<input type="text" class="form-control form-control-sm" id="' + prefix + 'operating_room" placeholder="e.g. Main OR 1 / Minor Procedure Room / Ward Bedside">' +
                            '</div>' +
                        '</div>' +
                    '</div>' +
                '</div>' +
                '<div class="col-md-6">' +
                    '<div class="border rounded p-3 h-100 bg-light-subtle d-flex flex-column">' +
                        '<div class="fw-bold small text-secondary mb-2"><i class="fa fa-notes-medical text-info me-1"></i> Clinical Indications &amp; Notes</div>' +
                        '<textarea class="form-control form-control-sm flex-grow-1" id="' + prefix + 'pre_notes" rows="5" placeholder="Clinical indications, procedure notes, diagnostic findings, special patient instructions..."></textarea>' +
                    '</div>' +
                '</div>' +
            '</div>' +
            '<div id="' + prefix + 'surgical_prep_box" class="border border-danger-subtle bg-danger-subtle bg-opacity-10 rounded p-3 mb-3" style="display: none;">' +
                '<div class="d-flex justify-content-between align-items-center mb-2 pb-1 border-bottom border-danger-subtle">' +
                    '<div class="fw-bold small text-danger"><i class="fa fa-cut me-1"></i> Surgical Preparation &amp; Anesthesia Plan (Pre-Op)</div>' +
                    '<span class="badge bg-danger">Theatre Protocol</span>' +
                '</div>' +
                '<div class="row g-2">' +
                    '<div class="col-md-3">' +
                        '<label for="' + prefix + 'npo_status" class="form-label small fw-bold mb-1">Fasting (NPO) Status</label>' +
                        '<select class="form-select form-select-sm" id="' + prefix + 'npo_status">' +
                            '<option value="npo_midnight">NPO from Midnight (Standard)</option>' +
                            '<option value="6_hours_fast">Fasting 6h Pre-Op</option>' +
                            '<option value="clear_fluids_2h">Clear Fluids Up to 2h</option>' +
                            '<option value="emergency_none">Emergency (No Fasting)</option>' +
                        '</select>' +
                    '</div>' +
                    '<div class="col-md-3">' +
                        '<label for="' + prefix + 'anesthesia_type" class="form-label small fw-bold mb-1">Anesthesia Plan</label>' +
                        '<select class="form-select form-select-sm" id="' + prefix + 'anesthesia_type">' +
                            '<option value="general">General Anesthesia (GA)</option>' +
                            '<option value="spinal">Spinal / Subarachnoid Block</option>' +
                            '<option value="epidural">Epidural Anesthesia</option>' +
                            '<option value="regional_block">Regional / Nerve Block</option>' +
                            '<option value="sedation_local">Local Anesthesia + IV Sedation</option>' +
                            '<option value="local_only">Local Anesthesia Only</option>' +
                        '</select>' +
                    '</div>' +
                    '<div class="col-md-3">' +
                        '<label for="' + prefix + 'surgical_consent" class="form-label small fw-bold mb-1">Surgical Consent</label>' +
                        '<select class="form-select form-select-sm" id="' + prefix + 'surgical_consent">' +
                            '<option value="required">Required (Form to be Signed)</option>' +
                            '<option value="already_signed">Consent Form Signed &amp; Attached</option>' +
                            '<option value="emergency_implied">Emergency Implied Consent</option>' +
                        '</select>' +
                    '</div>' +
                    '<div class="col-md-3 d-flex align-items-center pt-3">' +
                        '<div class="form-check form-switch mb-0">' +
                            '<input class="form-check-input" type="checkbox" id="' + prefix + 'blood_required" style="cursor: pointer;">' +
                            '<label class="form-check-label small fw-bold text-danger" for="' + prefix + 'blood_required" style="cursor: pointer;">' +
                                '<i class="fa fa-tint me-1"></i> G&amp;X / Blood on Standby' +
                            '</label>' +
                        '</div>' +
                    '</div>' +
                    '<div class="col-12 mt-2">' +
                        '<input type="text" class="form-control form-control-sm" id="' + prefix + 'surgical_prep_notes" placeholder="Pre-Op Instructions: e.g. Pre-medication, surgical site prep, prophylactic antibiotics, special implants/staplers...">' +
                    '</div>' +
                '</div>' +
            '</div>' +
            '<div id="' + prefix + 'clinical_prep_box" class="border border-info-subtle bg-info-subtle bg-opacity-10 rounded p-3 mb-3" style="display: none;">' +
                '<div class="d-flex justify-content-between align-items-center mb-2 pb-1 border-bottom border-info-subtle">' +
                    '<div class="fw-bold small text-dark"><i class="fa fa-stethoscope text-info me-1"></i> Bedside Preparation &amp; Clinical Consumables</div>' +
                    '<span class="badge bg-info text-dark">Bedside Protocol</span>' +
                '</div>' +
                '<div class="row g-2">' +
                    '<div class="col-md-4">' +
                        '<label for="' + prefix + 'clinical_pack" class="form-label small fw-bold mb-1">Procedure Pack / Kit</label>' +
                        '<select class="form-select form-select-sm" id="' + prefix + 'clinical_pack">' +
                            '<option value="routine_pack">Standard Treatment Pack</option>' +
                            '<option value="sterile_dressing_kit">Sterile Dressing Kit</option>' +
                            '<option value="biopsy_pack">Biopsy Pack &amp; Formalin Container</option>' +
                            '<option value="catheter_kit">Catheterization Kit</option>' +
                            '<option value="suture_pack">Suture Pack &amp; Instrument Tray</option>' +
                        '</select>' +
                    '</div>' +
                    '<div class="col-md-4">' +
                        '<label for="' + prefix + 'clinical_consent" class="form-label small fw-bold mb-1">Informed Consent</label>' +
                        '<select class="form-select form-select-sm" id="' + prefix + 'clinical_consent">' +
                            '<option value="routine_explained">Routine Clinical Explanation Given</option>' +
                            '<option value="written_form">Written Minor Consent Form</option>' +
                            '<option value="not_required">Not Required</option>' +
                        '</select>' +
                    '</div>' +
                    '<div class="col-md-4">' +
                        '<label for="' + prefix + 'observation_plan" class="form-label small fw-bold mb-1">Post-Procedure Observation</label>' +
                        '<select class="form-select form-select-sm" id="' + prefix + 'observation_plan">' +
                            '<option value="immediate">Immediate Outpatient Discharge</option>' +
                            '<option value="30_min">30 Minutes Bedside Observation</option>' +
                            '<option value="extended">Extended Observation / Ward Transfer</option>' +
                        '</select>' +
                    '</div>' +
                    '<div class="col-12 mt-2">' +
                        '<input type="text" class="form-control form-control-sm" id="' + prefix + 'clinical_prep_notes" placeholder="Specific consumables or wound instructions (e.g. Chlorhexidine scrub, 1% Lignocaine local, Aquacel dressing)...">' +
                    '</div>' +
                '</div>' +
            '</div>' +
            '<div class="d-flex justify-content-between align-items-center pt-2 border-top">' +
                '<div class="text-muted small" id="' + prefix + 'summary_text">Ready to add procedure</div>' +
                '<div class="d-flex gap-2">' +
                    '<button type="button" class="btn btn-secondary btn-sm" onclick="' + cancelHandler + '"><i class="fa fa-times"></i> Cancel</button>' +
                    '<button type="button" class="btn btn-primary btn-sm" id="' + prefix + 'add_btn" onclick="' + submitHandler + '"><i class="fa fa-plus-circle"></i> ' + submitLabel + '</button>' +
                '</div>' +
            '</div>' +
        '</div>' +
    '</div>';
};

ClinicalOrdersKit.bindProcedureConfigurator = function(config) {
    if (!config || !config.prefix) return;
    ClinicalOrdersKit._procConfigs[config.prefix] = config;

    $('#' + config.prefix + 'priority').off('change.procCfg').on('change.procCfg', function() {
        ClinicalOrdersKit.updateProcedureSummary(config.prefix);
    });
};

ClinicalOrdersKit.updateProcedureSummary = function(prefix) {
    var cfg = ClinicalOrdersKit._procConfigs[prefix] || {};
    var proc = cfg.selectedProc;
    if (!proc) {
        $('#' + prefix + 'summary_text').text('Ready to add procedure');
        return;
    }
    var priority = $('#' + prefix + 'priority').val() || 'routine';
    var priorityLabel = priority.charAt(0).toUpperCase() + priority.slice(1);
    var isSurg = Boolean(proc.is_surgical);
    var typeBadge = isSurg
        ? '<span class="badge bg-danger me-1"><i class="fa fa-cut"></i> Surgical</span>'
        : '<span class="badge bg-info text-dark me-1"><i class="fa fa-stethoscope"></i> Bedside</span>';

    var deferVal = parseInt($('#' + prefix + 'defer_billing').val()) || 0;
    var billingText = deferVal === 1
        ? '<span class="text-warning fw-semibold"><i class="fa fa-clock"></i> Fee Deferred</span>'
        : '<span class="text-success"><i class="fa fa-receipt"></i> Standard Tariff</span>';

    $('#' + prefix + 'summary_text').html(typeBadge + ' ' + billingText + ' &bull; <span class="text-secondary">Priority: ' + priorityLabel + '</span>');
};

ClinicalOrdersKit.selectProcedureForBooking = function(prefix, procedure) {
    var cfg = ClinicalOrdersKit._procConfigs[prefix];
    if (!cfg) {
        ClinicalOrdersKit._procConfigs[prefix] = { prefix: prefix };
        cfg = ClinicalOrdersKit._procConfigs[prefix];
    }
    cfg.selectedProc = procedure;

    var isFreeForm = String(procedure.id).startsWith('FF_');
    var category = procedure.procedure_category
        || (typeof procedure.category === 'object' ? procedure.category?.category_name : procedure.category)
        || (isFreeForm ? 'Free-form' : 'Procedures');

    $('#' + prefix + 'config_title').text(procedure.service_name || 'Procedure');
    $('#' + prefix + 'config_code').text(procedure.service_code || (isFreeForm ? 'Free-form Request' : ''));
    $('#' + prefix + 'config_category').text(category);

    var isSurgical = Boolean(procedure.is_surgical);
    if (isSurgical) {
        $('#' + prefix + 'config_surgical_badge').show();
        $('#' + prefix + 'config_clinical_badge').hide();
        $('#' + prefix + 'operating_room_label').html('<i class="fa fa-cut text-danger me-1"></i> Operating Theatre / OR Suite (Optional)');
        $('#' + prefix + 'operating_room').attr('placeholder', 'e.g. Main OR 1 / Theatre 2');
        $('#' + prefix + 'surgical_prep_box').slideDown(200);
        $('#' + prefix + 'clinical_prep_box').slideUp(200);
        $('#' + prefix + 'pre_notes').attr('placeholder', 'Pre-op diagnosis, surgical approach, implant/stapler requirements, theatre prep notes...');
    } else {
        $('#' + prefix + 'config_surgical_badge').hide();
        $('#' + prefix + 'config_clinical_badge').show();
        $('#' + prefix + 'operating_room_label').html('<i class="fa fa-stethoscope text-primary me-1"></i> Procedure Room / Bedside (Optional)');
        $('#' + prefix + 'operating_room').attr('placeholder', 'e.g. Minor Procedure Room / Ward Bedside');
        $('#' + prefix + 'surgical_prep_box').slideUp(200);
        $('#' + prefix + 'clinical_prep_box').slideDown(200);
        $('#' + prefix + 'pre_notes').attr('placeholder', 'Clinical indications, dressing type / consumables needed, patient instructions...');
    }

    if (!$('#' + prefix + 'scheduled_date').val()) {
        try {
            var today = new Date().toISOString().split('T')[0];
            $('#' + prefix + 'scheduled_date').val(today);
        } catch(e){}
    }

    ClinicalOrdersKit.updateProcedureSummary(prefix);

    $('#' + prefix + 'config_card').slideDown(250);
    var cardEl = document.getElementById(prefix + 'config_card');
    if (cardEl) {
        cardEl.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    }
};

ClinicalOrdersKit.cancelProcedureConfig = function(prefix) {
    var cfg = ClinicalOrdersKit._procConfigs[prefix];
    if (cfg) {
        cfg.selectedProc = null;
    }
    $('#' + prefix + 'config_card').slideUp(200);
};

ClinicalOrdersKit.submitProcedureConfig = function(prefix) {
    var cfg = ClinicalOrdersKit._procConfigs[prefix];
    if (!cfg || !cfg.selectedProc) {
        if (typeof toastr !== 'undefined') toastr.warning('Please select a procedure first.');
        return;
    }
    var proc = cfg.selectedProc;
    var procId = proc.id;

    if (ClinicalOrdersKit.isAlreadyAdded('procedures', procId)) {
        if (typeof toastr !== 'undefined') toastr.warning('This procedure is already added.');
        return;
    }

    var patientId = typeof cfg.getPatientId === 'function' ? cfg.getPatientId() : cfg.patientId;
    if (!patientId && ClinicalOrdersKit.currentPatientId) {
        patientId = ClinicalOrdersKit.currentPatientId;
    }

    var priority = $('#' + prefix + 'priority').val() || 'routine';
    var scheduledDate = $('#' + prefix + 'scheduled_date').val() || null;
    var scheduledTime = $('#' + prefix + 'scheduled_time').val() || null;
    var operatingRoom = $('#' + prefix + 'operating_room').val() || null;
    var preNotes = $('#' + prefix + 'pre_notes').val() || '';
    var deferBilling = parseInt($('#' + prefix + 'defer_billing').val()) || 0;

    var isSurgical = Boolean(proc.is_surgical);
    var prepDetails = {
        is_surgical: isSurgical,
        operating_room: operatingRoom
    };

    if (isSurgical) {
        prepDetails.npo_status = $('#' + prefix + 'npo_status').val() || 'npo_midnight';
        prepDetails.anesthesia_type = $('#' + prefix + 'anesthesia_type').val() || 'general';
        prepDetails.consent_req = $('#' + prefix + 'surgical_consent').val() || 'required';
        prepDetails.blood_required = $('#' + prefix + 'blood_required').is(':checked');
        prepDetails.prep_notes = $('#' + prefix + 'surgical_prep_notes').val() || '';
    } else {
        prepDetails.procedure_pack = $('#' + prefix + 'clinical_pack').val() || 'routine_pack';
        prepDetails.consent_req = $('#' + prefix + 'clinical_consent').val() || 'routine_explained';
        prepDetails.observation_plan = $('#' + prefix + 'observation_plan').val() || 'immediate';
        prepDetails.prep_notes = $('#' + prefix + 'clinical_prep_notes').val() || '';
    }

    var csrfToken = $('meta[name="csrf-token"]').attr('content');
    var payload = {
        service_id: procId,
        patient_id: patientId,
        priority: priority,
        scheduled_date: scheduledDate,
        scheduled_time: scheduledTime,
        operating_room: operatingRoom,
        pre_notes: preNotes,
        defer_billing: deferBilling,
        prep_details: prepDetails
    };

    var priorityClass = { routine: 'bg-success', urgent: 'bg-warning text-dark', emergency: 'bg-danger' }[priority] || 'bg-secondary';
    var priorityLabel = priority.charAt(0).toUpperCase() + priority.slice(1);
    var isFreeForm = String(procId).startsWith('FF_');
    var payable = proc.payable_amount !== undefined && proc.payable_amount !== null ? proc.payable_amount : (proc.price && proc.price.sale_price !== undefined ? proc.price.sale_price : 0);

    ClinicalOrdersKit.addItem({
        url: cfg.submitUrl,
        payload: payload,
        csrfToken: csrfToken,
        tableSelector: cfg.tableSelector || ('#' + prefix + 'selected-procedures'),
        type: 'procedures',
        referenceId: procId,
        buildRowHtml: function(resp) {
            var rowRecordId = resp.id || resp.item?.id || procId;
            var nameHtml = isFreeForm
                ? '<h6 class="mb-0"><span class="badge bg-info text-dark">' + (proc.service_name || 'N/A').replace(' [Free-form]', '') + '</span></h6>'
                : '<strong>' + (proc.service_name || 'N/A') + '</strong><br><small class="text-muted">' + (proc.service_code || '') + '</small>';

            var typeBadge = isSurgical
                ? '<span class="badge bg-danger-subtle text-danger border border-danger-subtle ms-1"><i class="fa fa-cut"></i> SURGICAL</span>'
                : '<span class="badge bg-info-subtle text-info border border-info-subtle ms-1"><i class="fa fa-stethoscope"></i> BEDSIDE</span>';

            var schedHtml = '<span class="badge ' + priorityClass + '">' + priorityLabel + '</span>';
            if (scheduledDate) schedHtml += '<br><small><i class="fa fa-calendar-alt"></i> ' + scheduledDate + (scheduledTime ? ' ' + scheduledTime : '') + '</small>';
            if (operatingRoom) schedHtml += '<br><small class="text-muted"><i class="fa fa-map-marker-alt"></i> ' + operatingRoom + '</small>';

            var prepPill = '';
            if (isSurgical) {
                var npo = prepDetails.npo_status ? prepDetails.npo_status.replace(/_/g, ' ') : '';
                prepPill = '<br><small class="badge bg-danger-subtle text-danger border border-danger-subtle">NPO: ' + npo + '</small>';
            } else if (prepDetails.procedure_pack) {
                prepPill = '<br><small class="badge bg-info-subtle text-info border border-info-subtle">Pack: ' + prepDetails.procedure_pack.replace(/_/g, ' ') + '</small>';
            }

            var priceHtml = deferBilling ? '<span class="badge bg-warning text-dark"><i class="fa fa-clock"></i> Fee Deferred</span>' : ('NGN ' + payable);

            var removeFn = cfg.removeHandler ? (cfg.removeHandler + '(this, ' + rowRecordId + ', ' + procId + ')') : ('ClinicalOrdersKit.removeConfiguredRow(this, \'' + prefix + '\', ' + rowRecordId + ', ' + procId + ')');

            return '<tr data-record-id="' + rowRecordId + '" data-record-type="procedure" data-service-id="' + procId + '">' +
                '<td>' + nameHtml + typeBadge + prepPill +
                (preNotes ? '<br><small class="text-info"><i class="fa fa-sticky-note"></i> ' + preNotes.substring(0, 60) + '</small>' : '') + '</td>' +
                '<td>' + priceHtml + '</td>' +
                '<td>' + schedHtml + '</td>' +
                '<td><button class="btn btn-sm btn-danger" onclick="' + removeFn + '"><span class="co-remove-btn"><i class="fa fa-times"></i></span></button></td>' +
            '</tr>';
        },
        onSuccess: function(resp) {
            ClinicalOrdersKit.cancelProcedureConfig(prefix);
            if (typeof cfg.onSuccess === 'function') {
                cfg.onSuccess(resp);
            }
        }
    });
};

ClinicalOrdersKit.removeConfiguredRow = function(btn, prefix, recordId, serviceId) {
    var cfg = ClinicalOrdersKit._procConfigs[prefix] || {};
    var deleteUrl = cfg.deleteUrlBase ? (cfg.deleteUrlBase + '/' + recordId) : ('/nursing-workbench/clinical-requests/procedures/' + recordId);
    ClinicalOrdersKit.showDeleteConfirmation({
        type: 'procedure',
        itemName: 'Procedure Request',
        onConfirm: function(reason, callback) {
            $.ajax({
                url: deleteUrl,
                type: 'DELETE',
                headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') },
                data: { reason: reason },
                success: function(response) {
                    callback(true);
                    if (response.success) {
                        $(btn).closest('tr').remove();
                        ClinicalOrdersKit.untrackId('procedures', serviceId);
                        toastr.success('Deleted successfully');
                        if (typeof cfg.onSuccess === 'function') {
                            cfg.onSuccess();
                        }
                    }
                },
                error: function() {
                    callback(false);
                    toastr.error('Delete failed');
                }
            });
        }
    });
};

/**
 * Shared combo application handler across ALL workbenches
 * (new_encounter, nurse, maternity, lab, imaging, pharmacy).
 *
 * @param {number|string} comboId - ID of the combo Service
 * @param {object} [opts] - Options:
 *   - patientId: Patient ID (falls back to workbench config / DOM)
 *   - encounterId: Encounter ID (falls back to workbench config / DOM)
 *   - enrollmentId: Maternity enrollment ID
 *   - treatmentPlanId: Treatment plan ID (falls back to active plan)
 *   - treatmentPlanName: Treatment plan name (falls back to active plan)
 *   - url / route: Apply URL override
 *   - note: Optional clinical note
 *   - onSuccess: Custom success callback
 *   - onError: Custom error callback
 */
ClinicalOrdersKit.applyCombo = function(comboId, opts) {
    opts = opts || {};
    var comboData = (window.comboDataMap || {})[comboId] || opts.comboData || {};
    var name = opts.name || comboData.service_name || comboData.product_name || 'Combo';
    var bundleItems = opts.bundleItems || comboData.bundle_items || [];
    var price = parseFloat(opts.price != null ? opts.price : (comboData.base_price || comboData.price || 0));
    var payable = parseFloat(opts.payable != null ? opts.payable : (comboData.payable_amount != null ? comboData.payable_amount : price));
    var claims = parseFloat(opts.claims != null ? opts.claims : (comboData.claims_amount || 0));
    var mode = opts.mode || comboData.coverage_mode || null;

    // Dismiss common search dropdowns & inputs across all workbenches
    $(
        '#consult_invest_res, #consult_imaging_res, #consult_presc_res, ' +
        '#cr_lab_results, #cr_presc_results, #mco_lab_results, #mco_imaging_results, ' +
        '#service-search-results, #product-search-results, #pharmacy_product_search_results'
    ).html('').hide();

    $(
        '#consult_invest_search, #consult_imaging_search, #consult_presc_search, ' +
        '#cr_lab_search, #cr_presc_search, #mco_lab_search, #mco_imaging_search, ' +
        '#service-search-input, #product-search-input, #pharmacy_product_search_input'
    ).val('');

    // Resolve context IDs
    var patientId = opts.patientId ||
        (window.WORKBENCH_CONFIG && window.WORKBENCH_CONFIG.patientId) ||
        window.patientId ||
        window.currentPatient ||
        $('#patient_id').val() ||
        '';

    var encounterId = opts.encounterId ||
        (window.WORKBENCH_CONFIG && window.WORKBENCH_CONFIG.encounterId) ||
        window.encounterId ||
        $('#encounter_id').val() ||
        null;

    var enrollmentId = opts.enrollmentId ||
        window.enrollmentId ||
        (window.WORKBENCH_CONFIG && window.WORKBENCH_CONFIG.enrollmentId) ||
        null;

    var activePlan = window._activeTreatmentPlan || null;
    var treatmentPlanId = opts.treatmentPlanId || (activePlan ? activePlan.id : null) || $('#treatment_plan_id').val() || null;
    var treatmentPlanName = opts.treatmentPlanName || (activePlan ? activePlan.name : null) || $('#treatment_plan_name').val() || null;

    // Auto-resolve destination URL based on workbench context if not provided
    var targetUrl = opts.url || opts.route;
    if (!targetUrl || targetUrl === '/encounters/applyCombo') {
        if (window.INVEST_RES_SOURCE === 'imaging_workbench' || window.currentWorkbenchRole === 'imaging') {
            targetUrl = (typeof wbRoute === 'function' ? wbRoute('imaging.applyCombo', '/imaging-workbench/clinical-requests/apply-combo') : '/imaging-workbench/clinical-requests/apply-combo');
        } else if (window.INVEST_RES_SOURCE === 'lab_workbench' || (typeof LabWorkbench !== 'undefined')) {
            targetUrl = (typeof wbRoute === 'function' ? wbRoute('lab.applyCombo', '/lab-workbench/apply-combo') : '/lab-workbench/apply-combo');
        } else if (enrollmentId || (window.location && window.location.pathname.indexOf('/maternity-workbench') !== -1)) {
            targetUrl = '/maternity-workbench/enrollment/' + (enrollmentId || '0') + '/apply-combo';
        } else if (window.currentWorkbenchRole === 'nurse' || (window.location && window.location.pathname.indexOf('/nursing-workbench') !== -1)) {
            targetUrl = (typeof wbRoute === 'function' ? wbRoute('nursing-workbench.clinical-requests.applyCombo', '/nursing-workbench/clinical-requests/apply-combo') : '/nursing-workbench/clinical-requests/apply-combo');
        } else if (window.currentWorkbenchRole === 'pharmacy' || (window.location && window.location.pathname.indexOf('/pharmacy-workbench') !== -1)) {
            targetUrl = (typeof wbRoute === 'function' ? wbRoute('pharmacy.applyCombo', '/pharmacy-workbench/apply-combo') : '/pharmacy-workbench/apply-combo');
        } else {
            // Doctor Encounter context
            if (encounterId) {
                targetUrl = '/encounters/' + encounterId + '/apply-combo';
            } else if (typeof wbRoute === 'function') {
                targetUrl = wbRoute('encounters.applyCombo', '/encounters/apply-combo');
            } else {
                targetUrl = '/encounters/apply-combo';
            }
        }
    }

    var postData = {
        service_id: comboId,
        patient_id: patientId || undefined,
        encounter_id: encounterId || undefined,
        treatment_plan_id: treatmentPlanId,
        treatment_plan_name: treatmentPlanName,
        note: opts.note || ''
    };

    function doApply() {
        var csrfToken = $('meta[name="csrf-token"]').attr('content') ||
            (window.WORKBENCH_CONFIG && window.WORKBENCH_CONFIG.csrf) ||
            '';

        $.ajax({
            type: 'POST',
            url: targetUrl,
            headers: {
                'X-CSRF-TOKEN': csrfToken,
                'Accept': 'application/json'
            },
            data: JSON.stringify(postData),
            contentType: 'application/json',
            dataType: 'json',
            success: function(response) {
                if (response.success) {
                    toastr.success(response.message || 'Combo applied — all items added.', 'Combo Applied', { timeOut: 5000 });

                    // Automatic refresh triggers across workbenches
                    if ($.fn.DataTable) {
                        if ($.fn.DataTable.isDataTable('#investigation_history_list')) {
                            $('#investigation_history_list').DataTable().ajax.reload(null, false);
                        }
                        if ($.fn.DataTable.isDataTable('#imaging_history_list')) {
                            $('#imaging_history_list').DataTable().ajax.reload(null, false);
                        }
                        if ($.fn.DataTable.isDataTable('#presc_history_list')) {
                            $('#presc_history_list').DataTable().ajax.reload(null, false);
                        }
                        if ($.fn.DataTable.isDataTable('#presc_history_table')) {
                            $('#presc_history_table').DataTable().ajax.reload(null, false);
                        }
                        if ($.fn.DataTable.isDataTable('#procedure_history_list')) {
                            $('#procedure_history_list').DataTable().ajax.reload(null, false);
                        }
                    }

                    if (typeof refreshProceduresList === 'function') { refreshProceduresList(); }
                    if (typeof initPrescHistory === 'function') { initPrescHistory(); }
                    if (typeof initLabHistory === 'function') { initLabHistory(); }
                    if (typeof loadLabServices === 'function') { loadLabServices(); }
                    if (typeof loadImagingServices === 'function') { loadImagingServices(); }
                    if (typeof initMaternityLabsHistory === 'function') { initMaternityLabsHistory(); }
                    if (typeof initMaternityImagingHistory === 'function') { initMaternityImagingHistory(); }
                    if (typeof loadClinicalOrdersTab === 'function') { loadClinicalOrdersTab(); }
                    if (typeof LabWorkbench !== 'undefined' && typeof LabWorkbench.refreshPendingQueue === 'function') {
                        LabWorkbench.refreshPendingQueue();
                    }
                    if (typeof PharmacyWorkbench !== 'undefined' && typeof PharmacyWorkbench.loadQueue === 'function') {
                        PharmacyWorkbench.loadQueue();
                    }

                    if (typeof opts.onSuccess === 'function') {
                        opts.onSuccess(response);
                    }
                } else {
                    var err = response.message || 'Failed to apply combo';
                    toastr.error(err, 'Error');
                    if (typeof opts.onError === 'function') { opts.onError(response); }
                }
            },
            error: function(xhr) {
                var msg = (xhr.responseJSON && xhr.responseJSON.message) ? xhr.responseJSON.message : ('Network error: ' + xhr.statusText);
                toastr.error(msg, 'Error', { timeOut: 5000 });
                if (typeof opts.onError === 'function') { opts.onError(xhr); }
            }
        });
    }

    if (typeof ComboConfirmModal !== 'undefined' && ComboConfirmModal.show) {
        ComboConfirmModal.show({
            name        : name,
            bundleItems : bundleItems,
            price       : price,
            payable     : payable,
            claims      : claims,
            mode        : mode,
            onConfirm   : doApply
        });
    } else {
        // Fallback if modal HTML is not present on the page
        if (confirm('Apply combo bundle "' + name + '"?')) {
            doApply();
        }
    }
};

/**
 * Global Combo View & Remove Modals — Shared across all workbenches
 */
window.BundleViewModal = window.BundleViewModal || (function() {
    function ensureModal() {
        if (!document.getElementById('bundleViewModal')) {
            var modalHtml = '<div class="modal fade" id="bundleViewModal" tabindex="-1" role="dialog" aria-labelledby="bundleViewModalLabel" aria-hidden="true" style="z-index: 10650;">' +
                '<div class="modal-dialog modal-lg" role="document">' +
                    '<div class="modal-content">' +
                        '<div class="modal-header bg-light">' +
                            '<h5 class="modal-title" id="bundleViewModalLabel">' +
                                '<i class="fa fa-cube text-primary me-2"></i> Combo Details' +
                            '</h5>' +
                            '<button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>' +
                        '</div>' +
                        '<div class="modal-body">' +
                            '<div id="bundleViewContent">' +
                                '<div class="spinner-border spinner-border-sm" role="status">' +
                                    '<span class="visually-hidden">Loading...</span>' +
                                '</div>' +
                            '</div>' +
                        '</div>' +
                        '<div class="modal-footer bg-light">' +
                            '<button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>' +
                        '</div>' +
                    '</div>' +
                '</div>' +
            '</div>';
            $('body').append(modalHtml);
        }
    }

    function show(bundleData) {
        ensureModal();
        bundleData = bundleData || {};
        var rawItems = bundleData.items || bundleData.bundle_items || [];
        var items = rawItems.map(function(item) {
            return {
                name: item.name || item.service_name || item.product_name || 'Item',
                code: item.code || item.service_code || item.product_code || null,
                qty: item.qty || 1,
                price: item.price || item.payable_amount || item.amount || 0
            };
        });

        var payable = parseFloat(bundleData.payable_amount || 0);
        var claims = parseFloat(bundleData.claims_amount || 0);

        var rowsHtml = '';
        if (items.length > 0) {
            rowsHtml = items.map(function(item) {
                var codeText = item.code ? '<br><small class="text-muted">Code: ' + item.code + '</small>' : '';
                return '<tr>' +
                    '<td><strong>' + (item.name || 'Item') + '</strong>' + codeText + '</td>' +
                    '<td class="text-center">' + (item.qty || 1) + '</td>' +
                    '<td class="text-end">₦' + parseFloat(item.price || 0).toLocaleString('en-NG', {minimumFractionDigits: 2}) + '</td>' +
                '</tr>';
            }).join('');
        }

        var coverageHtml = bundleData.coverage_mode ? '<div class="alert alert-info alert-sm py-2 mb-3"><small><strong>Coverage:</strong> ' + String(bundleData.coverage_mode).toUpperCase() + '</small></div>' : '';

        var html = '<div class="card-modern border-0">' +
            '<div class="card-body">' +
                '<h6 class="card-title text-primary fw-bold mb-1">' + (bundleData.name || bundleData.service_name || 'Combo') + '</h6>' +
                '<small class="text-muted d-block mb-3">Code: <code>' + (bundleData.service_code || 'N/A') + '</code></small>' +
                '<div class="row mb-3">' +
                    '<div class="col-sm-6">' +
                        '<div class="bg-light p-2 rounded">' +
                            '<small class="text-muted">Patient Payable</small>' +
                            '<div class="text-success fw-bold">₦' + payable.toLocaleString('en-NG', {minimumFractionDigits: 2}) + '</div>' +
                        '</div>' +
                    '</div>' +
                    '<div class="col-sm-6">' +
                        '<div class="bg-light p-2 rounded">' +
                            '<small class="text-muted">HMO Claims</small>' +
                            '<div class="text-info fw-bold">₦' + claims.toLocaleString('en-NG', {minimumFractionDigits: 2}) + '</div>' +
                        '</div>' +
                    '</div>' +
                '</div>' +
                coverageHtml +
                '<hr>' +
                '<h6 class="text-secondary mb-2">Combo Items (' + items.length + ')</h6>' +
                (items.length > 0 ?
                    '<div class="table-responsive">' +
                        '<table class="table table-sm table-hover mb-0">' +
                            '<thead class="table-light">' +
                                '<tr>' +
                                    '<th>Item</th>' +
                                    '<th class="text-center" style="width: 60px">Qty</th>' +
                                    '<th class="text-end" style="width: 100px">Price</th>' +
                                '</tr>' +
                            '</thead>' +
                            '<tbody>' + rowsHtml + '</tbody>' +
                        '</table>' +
                    '</div>' : '<p class="text-muted mb-0">No items in combo</p>') +
            '</div>' +
        '</div>';

        var contentEl = document.getElementById('bundleViewContent');
        if (contentEl) {
            contentEl.innerHTML = html;
        }

        var $modal = $('#bundleViewModal');
        if (typeof $ !== 'undefined' && $.fn && $.fn.modal) {
            $modal.modal({ keyboard: true, backdrop: 'static' });
            $modal.modal('show');
        } else if (typeof bootstrap !== 'undefined' && typeof bootstrap.Modal === 'function') {
            var inst = (typeof bootstrap.Modal.getInstance === 'function' ? bootstrap.Modal.getInstance(document.getElementById('bundleViewModal')) : null)
                || (typeof bootstrap.Modal.getOrCreateInstance === 'function' ? bootstrap.Modal.getOrCreateInstance(document.getElementById('bundleViewModal'), { keyboard: true, backdrop: 'static' }) : null)
                || new bootstrap.Modal(document.getElementById('bundleViewModal'), { keyboard: true, backdrop: 'static' });
            if (inst && typeof inst.show === 'function') inst.show();
        }
    }

    return { show: show };
})();

window.BundleRemoveModal = window.BundleRemoveModal || (function() {
    var currentOptions = {};

    function ensureModal() {
        if (!document.getElementById('bundleRemoveModal')) {
            var modalHtml = '<div class="modal fade" id="bundleRemoveModal" tabindex="-1" role="dialog" aria-labelledby="bundleRemoveModalLabel" aria-hidden="true" style="z-index: 10650;">' +
                '<div class="modal-dialog modal-lg" role="document">' +
                    '<div class="modal-content">' +
                        '<div class="modal-header bg-danger text-white">' +
                            '<h5 class="modal-title" id="bundleRemoveModalLabel">' +
                                '<i class="fa fa-trash me-2"></i> Remove Combo' +
                            '</h5>' +
                            '<button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>' +
                        '</div>' +
                        '<div class="modal-body">' +
                            '<div id="bundleRemoveContent">' +
                                '<div class="spinner-border spinner-border-sm" role="status">' +
                                    '<span class="visually-hidden">Loading...</span>' +
                                '</div>' +
                            '</div>' +
                        '</div>' +
                        '<div class="modal-footer bg-light">' +
                            '<button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>' +
                            '<button type="button" class="btn btn-danger" id="bundleRemoveConfirmBtn">' +
                                '<span id="bundleRemoveSpinner" style="display: none;">' +
                                    '<span class="spinner-border spinner-border-sm me-2" role="status" aria-hidden="true"></span>' +
                                '</span>' +
                                '<span id="bundleRemoveIcon"><i class="fa fa-trash me-1"></i></span>' +
                                '<span id="bundleRemoveText">Remove Combo</span>' +
                            '</button>' +
                        '</div>' +
                    '</div>' +
                '</div>' +
            '</div>';
            $('body').append(modalHtml);
        }
    }

    function show(options) {
        ensureModal();
        currentOptions = options || {};
        var items = currentOptions.items || [];
        var itemsListHtml = '';
        if (items.length > 0) {
            itemsListHtml = '<div class="list-group list-group-flush">' +
                items.map(function(item, idx) {
                    var codeText = item.code ? '<br><small class="text-muted">' + item.code + '</small>' : '';
                    var childId = item.id || item.child_id;
                    var removeBtnHtml = '';
                    if (childId) {
                        var safeItemName = (item.name || 'Item').replace(/'/g, "\\'");
                        removeBtnHtml = '<button type="button" class="btn btn-outline-danger btn-sm py-0 px-2 ms-auto" ' +
                            'onclick="window.BundleRemoveModal.removeItem(' + childId + ', \'' + safeItemName + '\')" ' +
                            'title="Remove only this item">' +
                            '<i class="fa fa-times me-1"></i> Remove Item' +
                            '</button>';
                    }
                    return '<div class="list-group-item ps-0 border-0 py-1" id="bundle-item-row-' + (childId || idx) + '">' +
                        '<div class="d-flex align-items-center justify-content-between">' +
                            '<div class="d-flex align-items-start">' +
                                '<span class="badge bg-danger me-2 mt-1">' + (idx + 1) + '</span>' +
                                '<div><strong>' + (item.name || 'Item') + '</strong>' + codeText + '</div>' +
                            '</div>' +
                            removeBtnHtml +
                        '</div>' +
                    '</div>';
                }).join('') +
            '</div>';
        } else {
            itemsListHtml = '<p class="text-muted mb-0">No items in combo</p>';
        }

        var html = '<div class="alert alert-warning alert-sm mb-3">' +
                '<i class="fa fa-exclamation-triangle me-1"></i>' +
                '<strong>Remove Combo?</strong> You can remove individual items below, or remove the entire combo.' +
            '</div>' +
            '<div class="card-modern border-0 bg-light mb-3">' +
                '<div class="card-body">' +
                    '<h6 class="text-danger fw-bold mb-2">' + (currentOptions.bundleName || 'Combo') + '</h6>' +
                    '<p class="mb-2 text-muted"><small>Combo Items:</small></p>' +
                    itemsListHtml +
                    '<hr class="my-2">' +
                    '<small class="text-muted d-block">' +
                        '<i class="fa fa-info-circle me-1"></i> Removing an item will cancel it while keeping the rest of the combo active.' +
                    '</small>' +
                '</div>' +
            '</div>';

        var contentEl = document.getElementById('bundleRemoveContent');
        if (contentEl) {
            contentEl.innerHTML = html;
        }

        var confirmBtn = document.getElementById('bundleRemoveConfirmBtn');
        if (confirmBtn) {
            confirmBtn.onclick = confirmRemoval;
        }

        var $modal = $('#bundleRemoveModal');
        if (typeof $ !== 'undefined' && $.fn && $.fn.modal) {
            $modal.modal({ keyboard: false, backdrop: 'static' });
            $modal.modal('show');
        } else if (typeof bootstrap !== 'undefined' && typeof bootstrap.Modal === 'function') {
            var inst = (typeof bootstrap.Modal.getInstance === 'function' ? bootstrap.Modal.getInstance(document.getElementById('bundleRemoveModal')) : null)
                || (typeof bootstrap.Modal.getOrCreateInstance === 'function' ? bootstrap.Modal.getOrCreateInstance(document.getElementById('bundleRemoveModal'), { keyboard: false, backdrop: 'static' }) : null)
                || new bootstrap.Modal(document.getElementById('bundleRemoveModal'), { keyboard: false, backdrop: 'static' });
            if (inst && typeof inst.show === 'function') inst.show();
        }
    }

    function removeItem(childId, itemName) {
        if (!confirm('Are you sure you want to remove "' + itemName + '" from this combo?')) {
            return;
        }

        var removeItemUrl = currentOptions.removeItemUrl || '/service-combo/remove-item';
        var csrfToken = $('meta[name="csrf-token"]').attr('content') ||
            (window.WORKBENCH_CONFIG && window.WORKBENCH_CONFIG.csrf) ||
            '';

        $.ajax({
            url: removeItemUrl,
            method: 'POST',
            headers: {
                'X-CSRF-TOKEN': csrfToken,
                'Accept': 'application/json'
            },
            contentType: 'application/json',
            dataType: 'json',
            data: JSON.stringify({ child_request_id: childId }),
            success: function(r) {
                if (r.success) {
                    if (typeof toastr !== 'undefined') {
                        toastr.success(r.message || 'Item removed from combo');
                    }
                    if (currentOptions.items) {
                        currentOptions.items = currentOptions.items.filter(function(it) {
                            return (it.id != childId && it.child_id != childId);
                        });
                        if (currentOptions.items.length === 0) {
                            var $modal = $('#bundleRemoveModal');
                            if (typeof $ !== 'undefined' && $.fn && $.fn.modal) {
                                $modal.modal('hide');
                            }
                        } else {
                            show(currentOptions);
                        }
                    }
                    [
                        '#investigation_history_list',
                        '#imaging_history_list',
                        '#presc_history_list',
                        '#presc_history_table',
                        '#cr_presc_history_list',
                        '#cr_lab_history_list',
                        '#cr_imaging_history_list',
                        '#mco_presc_history_list',
                        '#mco_lab_history_list',
                        '#mco_imaging_history_list',
                        '#procedure_history_list',
                        '#cr_proc_history_list'
                    ].forEach(function(selector) {
                        if ($.fn.DataTable && $.fn.DataTable.isDataTable(selector)) {
                            $(selector).DataTable().ajax.reload(null, false);
                        }
                    });
                    if (typeof initPrescHistory === 'function') { initPrescHistory(); }
                    if (typeof initLabHistory === 'function') { initLabHistory(); }
                    if (typeof initImagingHistory === 'function') { initImagingHistory(); }
                    if (typeof loadLabServices === 'function') { loadLabServices(); }
                    if (typeof loadImagingServices === 'function') { loadImagingServices(); }
                } else {
                    if (typeof toastr !== 'undefined') {
                        toastr.error(r.message || 'Failed to remove item');
                    }
                }
            },
            error: function(xhr) {
                var msg = (xhr.responseJSON && xhr.responseJSON.message) ? xhr.responseJSON.message : 'Error removing item';
                if (typeof toastr !== 'undefined') {
                    toastr.error(msg);
                }
            }
        });
    }

    function confirmRemoval() {
        if (!currentOptions.onConfirm) return;

        var btn = document.getElementById('bundleRemoveConfirmBtn');
        var spinner = document.getElementById('bundleRemoveSpinner');
        var icon = document.getElementById('bundleRemoveIcon');
        var text = document.getElementById('bundleRemoveText');

        if (btn) btn.disabled = true;
        if (spinner) spinner.style.display = 'inline';
        if (icon) icon.style.display = 'none';
        if (text) text.innerText = 'Removing...';

        currentOptions.onConfirm(function(error) {
            if (btn) btn.disabled = false;
            if (spinner) spinner.style.display = 'none';
            if (icon) icon.style.display = 'inline';
            if (text) text.innerText = 'Remove Combo';

            if (!error) {
                var $modal = $('#bundleRemoveModal');
                if (typeof $ !== 'undefined' && $.fn && $.fn.modal) {
                    $modal.modal('hide');
                } else if (typeof bootstrap !== 'undefined' && typeof bootstrap.Modal === 'function') {
                    var inst = (typeof bootstrap.Modal.getInstance === 'function' ? bootstrap.Modal.getInstance(document.getElementById('bundleRemoveModal')) : null)
                        || (typeof bootstrap.Modal.getOrCreateInstance === 'function' ? bootstrap.Modal.getOrCreateInstance(document.getElementById('bundleRemoveModal')) : null);
                    if (inst && typeof inst.hide === 'function') inst.hide();
                }
            }
        });
    }

    return { show: show, removeItem: removeItem };
})();

window.showBundleItemRemove = window.showBundleItemRemove || function(btn) {
    var childId = btn.dataset.childId;
    var itemName = btn.dataset.itemName || 'Item';
    var removeItemUrl = btn.dataset.removeItemUrl || '/service-combo/remove-item';
    var csrfToken = $('meta[name="csrf-token"]').attr('content') ||
        (window.WORKBENCH_CONFIG && window.WORKBENCH_CONFIG.csrf) ||
        '';

    if (!childId) return;

    if (!confirm('Are you sure you want to remove "' + itemName + '" from this combo?')) {
        return;
    }

    var $btn = $(btn);
    $btn.prop('disabled', true);

    $.ajax({
        url: removeItemUrl,
        method: 'POST',
        headers: {
            'X-CSRF-TOKEN': csrfToken,
            'Accept': 'application/json'
        },
        contentType: 'application/json',
        dataType: 'json',
        data: JSON.stringify({ child_request_id: childId }),
        success: function(r) {
            $btn.prop('disabled', false);
            if (r.success) {
                if (typeof toastr !== 'undefined') {
                    toastr.success(r.message || 'Item removed from combo');
                }
                [
                    '#investigation_history_list',
                    '#imaging_history_list',
                    '#presc_history_list',
                    '#presc_history_table',
                    '#cr_presc_history_list',
                    '#cr_lab_history_list',
                    '#cr_imaging_history_list',
                    '#mco_presc_history_list',
                    '#mco_lab_history_list',
                    '#mco_imaging_history_list',
                    '#procedure_history_list',
                    '#cr_proc_history_list'
                ].forEach(function(selector) {
                    if ($.fn.DataTable && $.fn.DataTable.isDataTable(selector)) {
                        $(selector).DataTable().ajax.reload(null, false);
                    }
                });
                if (typeof initPrescHistory === 'function') { initPrescHistory(); }
                if (typeof initLabHistory === 'function') { initLabHistory(); }
                if (typeof initImagingHistory === 'function') { initImagingHistory(); }
                if (typeof loadLabServices === 'function') { loadLabServices(); }
                if (typeof loadImagingServices === 'function') { loadImagingServices(); }
            } else {
                if (typeof toastr !== 'undefined') {
                    toastr.error(r.message || 'Failed to remove item');
                }
            }
        },
        error: function(xhr) {
            $btn.prop('disabled', false);
            var msg = (xhr.responseJSON && xhr.responseJSON.message) ? xhr.responseJSON.message : 'Error removing item';
            if (typeof toastr !== 'undefined') {
                toastr.error(msg);
            }
        }
    });
};

window.showBundleRemove = window.showBundleRemove || function(btn) {
    var parentId = btn.dataset.parentId;
    var bundleName = btn.dataset.bundleName;
    var items = [];
    try {
        items = JSON.parse(btn.dataset.items || '[]');
    } catch (e) {
        items = [];
    }
    var removeUrl = btn.dataset.removeUrl || '/service-combo/remove-bundle';
    var removeItemUrl = btn.dataset.removeItemUrl || '/service-combo/remove-item';
    var csrfToken = $('meta[name="csrf-token"]').attr('content') ||
        (window.WORKBENCH_CONFIG && window.WORKBENCH_CONFIG.csrf) ||
        '';

    BundleRemoveModal.show({
        bundleId: parentId,
        bundleName: bundleName,
        items: items,
        removeItemUrl: removeItemUrl,
        onConfirm: function(callback) {
            $.ajax({
                url: removeUrl,
                method: 'POST',
                headers: {
                    'X-CSRF-TOKEN': csrfToken,
                    'Accept': 'application/json'
                },
                contentType: 'application/json',
                dataType: 'json',
                data: JSON.stringify({ parent_request_id: parentId }),
                success: function(r) {
                    if (r.success) {
                        if (typeof toastr !== 'undefined') {
                            toastr.success(r.message || 'Combo removed');
                        }
                        callback(false);
                        [
                            '#investigation_history_list',
                            '#imaging_history_list',
                            '#presc_history_list',
                            '#presc_history_table',
                            '#cr_presc_history_list',
                            '#cr_lab_history_list',
                            '#cr_imaging_history_list',
                            '#mco_presc_history_list',
                            '#mco_lab_history_list',
                            '#mco_imaging_history_list',
                            '#procedure_history_list',
                            '#cr_proc_history_list'
                        ].forEach(function(selector) {
                            if ($.fn.DataTable && $.fn.DataTable.isDataTable(selector)) {
                                $(selector).DataTable().ajax.reload(null, false);
                            }
                        });
                        if (typeof initPrescHistory === 'function') { initPrescHistory(); }
                        if (typeof initLabHistory === 'function') { initLabHistory(); }
                        if (typeof initImagingHistory === 'function') { initImagingHistory(); }
                        if (typeof loadLabServices === 'function') { loadLabServices(); }
                        if (typeof loadImagingServices === 'function') { loadImagingServices(); }
                    } else {
                        if (typeof toastr !== 'undefined') {
                            toastr.error(r.message || 'Failed to remove combo');
                        }
                        callback(true);
                    }
                },
                error: function(xhr) {
                    var msg = (xhr.responseJSON && xhr.responseJSON.message) ? xhr.responseJSON.message : 'Error removing combo';
                    if (typeof toastr !== 'undefined') {
                        toastr.error(msg);
                    }
                    callback(true);
                }
            });
        }
    });
};



