/* Attendance Clocking Module — HR workbench JS (today overview, exceptions, adjust, policies, terminals, corrections). */
(function () {
    'use strict';

    var cfg = window.ATTENDANCE_CONFIG || {};

    function csrf() {
        var meta = document.querySelector('meta[name="csrf-token"]');
        return meta ? meta.getAttribute('content') : (cfg.csrf || '');
    }

    function escapeHtml(value) {
        return String(value == null ? '' : value)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    function statusBadge(status, label) {
        var text = label || String(status || '').replace(/_/g, ' ');
        return '<span class="att-badge att-badge-' + escapeHtml(status || 'weekend') + '">' + escapeHtml(text) + '</span>';
    }

    function request(url, options) {
        options = options || {};
        var headers = {
            'Accept': 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            'X-CSRF-TOKEN': csrf()
        };
        if (options.body && !(options.body instanceof FormData)) {
            headers['Content-Type'] = 'application/json';
            options.body = JSON.stringify(options.body);
        }
        return fetch(url, {
            method: options.method || 'GET',
            headers: headers,
            body: options.body,
            credentials: 'same-origin'
        }).then(function (response) {
            return response.json().catch(function () { return {}; }).then(function (json) {
                if (!response.ok) {
                    var err = new Error(json.message || 'Request failed.');
                    err.payload = json;
                    throw err;
                }
                return json;
            });
        });
    }

    function showMessage(message, isError) {
        var box = document.getElementById('att-message');
        if (!box) {
            if (isError) { window.alert(message); } else { window.alert(message); }
            return;
        }
        box.className = 'alert ' + (isError ? 'alert-danger' : 'alert-success');
        box.textContent = message;
        box.classList.remove('d-none');
        window.setTimeout(function () { box.classList.add('d-none'); }, 6000);
    }

    function placeholder(url, id) {
        return String(url || '').replace(/__ID__/g, encodeURIComponent(id)).replace(/:id/g, encodeURIComponent(id));
    }

    // ---------------------------------------------------------------------
    // TODAY DASHBOARD
    // ---------------------------------------------------------------------
    function initDashboard() {
        var root = document.getElementById('attendance-dashboard');
        if (!root) { return; }

        var dateInput = document.getElementById('att-date');
        var refreshBtn = document.getElementById('att-refresh');
        var tableBody = document.getElementById('att-exceptions-body');
        var countBadge = document.getElementById('att-exceptions-count');

        function renderOverview(overview) {
            if (!overview) { return; }
            Object.keys(overview).forEach(function (key) {
                var el = document.querySelector('[data-att-overview="' + key + '"]');
                if (el) { el.textContent = overview[key] == null ? '0' : overview[key]; }
            });
        }

        function renderExceptions(rows) {
            if (!tableBody) { return; }
            if (!rows.length) {
                tableBody.innerHTML = '<tr><td colspan="7" class="att-empty">No attendance exceptions for this date.</td></tr>';
                if (countBadge) { countBadge.textContent = '0'; }
                return;
            }
            if (countBadge) { countBadge.textContent = String(rows.length); }
            tableBody.innerHTML = rows.map(function (row) {
                return '<tr>' +
                    '<td><strong>' + escapeHtml(row.name) + '</strong><div class="text-muted small">' + escapeHtml(row.employee_id || '') + '</div></td>' +
                    '<td>' + escapeHtml(row.unit || '—') + '</td>' +
                    '<td>' + statusBadge(row.status, row.status_label) + '</td>' +
                    '<td>' + escapeHtml(row.first_in_at || '—') + '</td>' +
                    '<td>' + escapeHtml(row.last_out_at || '—') + '</td>' +
                    '<td>' + escapeHtml(row.late_minutes || 0) + ' min</td>' +
                    '<td><button type="button" class="btn btn-sm btn-outline-primary att-open-detail" data-staff="' + escapeHtml(row.staff_id) + '" data-name="' + escapeHtml(row.name) + '"><i class="mdi mdi-eye-outline mr-1"></i>Detail</button></td>' +
                    '</tr>';
            }).join('');
        }

        function load(date) {
            var url = cfg.overviewUrl + '?date=' + encodeURIComponent(date);
            var exceptionsUrl = cfg.exceptionsUrl + '?date=' + encodeURIComponent(date);
            Promise.all([request(url), request(exceptionsUrl)]).then(function (results) {
                renderOverview(results[0].overview);
                var pending = document.querySelector('[data-att-pending-corrections]');
                if (pending && results[0].pending_corrections != null) {
                    pending.textContent = results[0].pending_corrections;
                }
                renderExceptions(results[1].data || []);
            }).catch(function (error) {
                showMessage(error.message || 'Unable to load attendance data.', true);
            });
        }

        if (dateInput) {
            dateInput.addEventListener('change', function () { load(this.value); });
        }
        if (refreshBtn) {
            refreshBtn.addEventListener('click', function () { load(dateInput ? dateInput.value : cfg.date); });
        }

        if (tableBody) {
            tableBody.addEventListener('click', function (event) {
                var button = event.target.closest('.att-open-detail');
                if (!button) { return; }
                openDetailModal(button.getAttribute('data-staff'), button.getAttribute('data-name'), dateInput ? dateInput.value : cfg.date);
            });
        }

        load(dateInput ? dateInput.value : cfg.date);
    }

    // ---------------------------------------------------------------------
    // STAFF DETAIL + ADJUSTMENT MODAL
    // ---------------------------------------------------------------------
    function openDetailModal(staffId, staffName, date) {
        var modalEl = document.getElementById('att-detail-modal');
        if (!modalEl || !window.bootstrap) { return; }
        var modal = window.bootstrap.Modal.getOrCreateInstance(modalEl);
        var title = document.getElementById('att-detail-title');
        var eventsBody = document.getElementById('att-detail-events');
        var summaryBox = document.getElementById('att-detail-summary');
        var adjustForm = document.getElementById('att-adjust-form');

        if (title) { title.textContent = (staffName || 'Staff') + ' — ' + (date || ''); }
        if (eventsBody) { eventsBody.innerHTML = '<tr><td colspan="5" class="att-empty">Loading…</td></tr>'; }
        if (summaryBox) { summaryBox.innerHTML = ''; }
        if (adjustForm) {
            adjustForm.reset();
            adjustForm.dataset.staffId = staffId;
            adjustForm.dataset.workDate = date;
        }
        modal.show();

        var url = placeholder(cfg.staffEventsUrl, staffId) + '?date=' + encodeURIComponent(date || '');
        request(url).then(function (data) {
            var summary = data.summary || {};
            if (summaryBox) {
                summaryBox.innerHTML =
                    '<div class="att-stat-row"><span>Status</span><span>' + statusBadge(summary.status, summary.status_label) + '</span></div>' +
                    '<div class="att-stat-row"><span>First in</span><span>' + escapeHtml(summary.first_in_at || '—') + '</span></div>' +
                    '<div class="att-stat-row"><span>Last out</span><span>' + escapeHtml(summary.last_out_at || '—') + '</span></div>' +
                    '<div class="att-stat-row"><span>Total</span><span>' + escapeHtml(summary.total_formatted || (summary.total_minutes || 0) + ' min') + '</span></div>' +
                    '<div class="att-stat-row"><span>Late</span><span>' + escapeHtml(summary.late_minutes || 0) + ' min</span></div>';
            }
            var events = data.events || [];
            if (!eventsBody) { return; }
            if (!events.length) {
                eventsBody.innerHTML = '<tr><td colspan="5" class="att-empty">No raw events recorded for this date.</td></tr>';
                return;
            }
            eventsBody.innerHTML = events.map(function (ev) {
                return '<tr' + (ev.is_voided ? ' style="opacity:.55;"' : '') + '>' +
                    '<td>' + escapeHtml(ev.time) + '</td>' +
                    '<td>' + escapeHtml(ev.label) + '</td>' +
                    '<td>' + escapeHtml(ev.source) + '</td>' +
                    '<td>' + escapeHtml(ev.terminal || ev.verification_method || '—') + '</td>' +
                    '<td>' + (ev.is_voided ? 'Voided' + (ev.void_reason ? ': ' + escapeHtml(ev.void_reason) : '') : 'Active') + '</td>' +
                    '</tr>';
            }).join('');
        }).catch(function (error) {
            if (eventsBody) {
                eventsBody.innerHTML = '<tr><td colspan="5" class="att-empty text-danger">' + escapeHtml(error.message || 'Unable to load events.') + '</td></tr>';
            }
        });
    }

    function initAdjustForm() {
        var form = document.getElementById('att-adjust-form');
        if (!form) { return; }
        form.addEventListener('submit', function (event) {
            event.preventDefault();
            var staffId = form.dataset.staffId;
            var workDate = form.dataset.workDate;
            var reason = (form.querySelector('[name="reason"]') || {}).value || '';
            var body = {
                staff_id: Number(staffId),
                work_date: workDate,
                reason: reason,
                replacement_events: []
            };
            var addIn = form.querySelector('[name="replacement_in"]');
            var addOut = form.querySelector('[name="replacement_out"]');
            if (addIn && addIn.value) { body.replacement_events.push({ type: 'clock_in', time: addIn.value }); }
            if (addOut && addOut.value) { body.replacement_events.push({ type: 'clock_out', time: addOut.value }); }

            request(cfg.adjustUrl, { method: 'POST', body: body }).then(function (result) {
                showMessage(result.message || 'Attendance adjusted.', false);
                var modalEl = document.getElementById('att-detail-modal');
                if (modalEl && window.bootstrap) {
                    var modal = window.bootstrap.Modal.getOrCreateInstance(modalEl);
                    modal.hide();
                }
                if (typeof cfg.reload === 'function') { cfg.reload(); }
                var dateInput = document.getElementById('att-date');
                if (dateInput && dateInput.value) {
                    var url = cfg.overviewUrl + '?date=' + encodeURIComponent(dateInput.value);
                    var exceptionsUrl = cfg.exceptionsUrl + '?date=' + encodeURIComponent(dateInput.value);
                    Promise.all([request(url), request(exceptionsUrl)]).then(function (results) {
                        var overview = results[0].overview || {};
                        Object.keys(overview).forEach(function (key) {
                            var el = document.querySelector('[data-att-overview="' + key + '"]');
                            if (el) { el.textContent = overview[key] == null ? '0' : overview[key]; }
                        });
                        var tableBody = document.getElementById('att-exceptions-body');
                        if (tableBody) {
                            var rebuild = document.createElement('table');
                            var rows = results[1].data || [];
                            if (!rows.length) {
                                tableBody.innerHTML = '<tr><td colspan="7" class="att-empty">No attendance exceptions for this date.</td></tr>';
                            } else {
                                tableBody.innerHTML = rows.map(function (row) {
                                    return '<tr>' +
                                        '<td><strong>' + escapeHtml(row.name) + '</strong><div class="text-muted small">' + escapeHtml(row.employee_id || '') + '</div></td>' +
                                        '<td>' + escapeHtml(row.unit || '—') + '</td>' +
                                        '<td>' + statusBadge(row.status, row.status_label) + '</td>' +
                                        '<td>' + escapeHtml(row.first_in_at || '—') + '</td>' +
                                        '<td>' + escapeHtml(row.last_out_at || '—') + '</td>' +
                                        '<td>' + escapeHtml(row.late_minutes || 0) + ' min</td>' +
                                        '<td><button type="button" class="btn btn-sm btn-outline-primary att-open-detail" data-staff="' + escapeHtml(row.staff_id) + '" data-name="' + escapeHtml(row.name) + '"><i class="mdi mdi-eye-outline mr-1"></i>Detail</button></td>' +
                                        '</tr>';
                                }).join('');
                            }
                            void rebuild;
                        }
                    });
                }
            }).catch(function (error) {
                showMessage(error.message || 'Unable to adjust attendance.', true);
            });
        });
    }

    // ---------------------------------------------------------------------
    // STAFF MONTHLY
    // ---------------------------------------------------------------------
    function initStaffMonthly() {
        var root = document.getElementById('attendance-staff-monthly');
        if (!root) { return; }
        var monthInput = document.getElementById('att-month');
        var statusInput = document.getElementById('att-status');
        var unitInput = document.getElementById('att-unit');
        var cadreInput = document.getElementById('att-cadre');
        var body = document.getElementById('att-monthly-body');
        var countEl = document.getElementById('att-monthly-count');
        var exportLink = document.getElementById('att-monthly-export');
        var loadBtn = document.getElementById('att-monthly-load');

        function load() {
            var params = new URLSearchParams();
            if (monthInput) { params.set('month', monthInput.value); }
            if (statusInput && statusInput.value) { params.set('status', statusInput.value); }
            if (unitInput && unitInput.value) { params.set('unit_id', unitInput.value); }
            if (cadreInput && cadreInput.value) { params.set('cadre_id', cadreInput.value); }
            if (exportLink) {
                exportLink.href = cfg.staffMonthlyExport + '?' + params.toString();
            }
            if (body) { body.innerHTML = '<tr><td colspan="12" class="att-empty">Loading…</td></tr>'; }
            request(cfg.staffMonthlyData + '?' + params.toString()).then(function (result) {
                var rows = result.data || [];
                if (countEl) { countEl.textContent = String(rows.length); }
                if (!body) { return; }
                if (!rows.length) {
                    body.innerHTML = '<tr><td colspan="12" class="att-empty">No attendance records for this month.</td></tr>';
                    return;
                }
                body.innerHTML = rows.map(function (row) {
                    return '<tr>' +
                        '<td>' + escapeHtml(row.employee_id || '—') + '</td>' +
                        '<td><strong>' + escapeHtml(row.name) + '</strong></td>' +
                        '<td>' + escapeHtml(row.unit || '—') + '</td>' +
                        '<td>' + escapeHtml(row.days_present || 0) + '</td>' +
                        '<td>' + escapeHtml(row.days_late || 0) + '</td>' +
                        '<td>' + escapeHtml(row.days_half || 0) + '</td>' +
                        '<td>' + escapeHtml(row.days_incomplete || 0) + '</td>' +
                        '<td>' + escapeHtml(row.days_absent || 0) + '</td>' +
                        '<td>' + escapeHtml(row.days_on_leave || 0) + '</td>' +
                        '<td>' + escapeHtml(row.total_minutes || 0) + '</td>' +
                        '<td>' + escapeHtml(row.total_attended_hours || 0) + '</td>' +
                        '<td><button type="button" class="btn btn-sm btn-outline-secondary att-monthly-detail" data-staff="' + escapeHtml(row.staff_id) + '" data-name="' + escapeHtml(row.name) + '"><i class="mdi mdi-eye-outline"></i></button></td>' +
                        '</tr>';
                }).join('');
            }).catch(function (error) {
                if (body) { body.innerHTML = '<tr><td colspan="12" class="att-empty text-danger">' + escapeHtml(error.message || 'Unable to load data.') + '</td></tr>'; }
            });
        }

        if (loadBtn) { loadBtn.addEventListener('click', load); }
        [monthInput, statusInput, unitInput, cadreInput].forEach(function (el) {
            if (el) { el.addEventListener('change', load); }
        });
        if (body) {
            body.addEventListener('click', function (event) {
                var button = event.target.closest('.att-monthly-detail');
                if (!button) { return; }
                var month = monthInput ? monthInput.value : '';
                // Use first day of the selected month, or today if no month selected
                var date = month ? month + '-01' : new Date().toISOString().slice(0, 10);
                openDetailModal(button.getAttribute('data-staff'), button.getAttribute('data-name'), date);
                void month;
            });
        }
        load();
    }

    // ---------------------------------------------------------------------
    // POLICY FORM
    // ---------------------------------------------------------------------
    function initPolicy() {
        var form = document.getElementById('att-policy-form');
        if (!form) { return; }
        form.addEventListener('submit', function (event) {
            event.preventDefault();
            var fd = new FormData(form);
            var body = {
                name: fd.get('name'),
                expected_in_time: fd.get('expected_in_time'),
                expected_out_time: fd.get('expected_out_time'),
                grace_period_minutes: Number(fd.get('grace_period_minutes')),
                min_half_day_minutes: Number(fd.get('min_half_day_minutes'))
            };
            request(cfg.policyUrl, { method: 'PUT', body: body }).then(function (result) {
                showMessage(result.message || 'Policy updated.', false);
            }).catch(function (error) {
                showMessage(error.message || 'Unable to update policy.', true);
            });
        });
    }

    // ---------------------------------------------------------------------
    // TERMINALS
    // ---------------------------------------------------------------------
    function initTerminals() {
        var root = document.getElementById('attendance-terminals');
        if (!root) { return; }
        var form = document.getElementById('att-terminal-form');
        var tableBody = document.getElementById('att-terminals-body');

        function showTokenModal(title, terminalCode, token) {
            var modalEl = document.getElementById('att-token-modal');
            if (!modalEl || !window.bootstrap) { return; }
            var titleEl = document.getElementById('att-token-modal-title');
            var bodyEl = document.getElementById('att-token-modal-body');
            if (titleEl) { titleEl.textContent = title || 'Terminal credentials'; }
            if (bodyEl) {
                bodyEl.innerHTML =
                    '<p class="mb-2">Copy these credentials now. The token is shown only once.</p>' +
                    '<div class="mb-2"><strong>Terminal code:</strong></div>' +
                    '<div class="att-token-box mb-3">' + escapeHtml(terminalCode) + '</div>' +
                    '<div class="mb-2"><strong>Bearer token:</strong></div>' +
                    '<div class="att-token-box">' + escapeHtml(token) + '</div>';
            }
            window.bootstrap.Modal.getOrCreateInstance(modalEl).show();
        }

        function reloadTable() {
            request(cfg.terminalsUrl).then(function (result) {
                var rows = result.data || [];
                if (!tableBody) { return; }
                if (!rows.length) {
                    tableBody.innerHTML = '<tr><td colspan="6" class="att-empty">No terminals registered yet.</td></tr>';
                    return;
                }
                tableBody.innerHTML = rows.map(function (t) {
                    return '<tr>' +
                        '<td><strong>' + escapeHtml(t.name) + '</strong><div class="text-muted small">' + escapeHtml(t.location_note || '') + '</div></td>' +
                        '<td><code>' + escapeHtml(t.terminal_code) + '</code></td>' +
                        '<td>' + escapeHtml(t.platform_label || t.platform || '—') + '</td>' +
                        '<td>' + (t.is_active ? '<span class="att-badge att-badge-active">Active</span>' : '<span class="att-badge att-badge-revoked">Revoked</span>') + '</td>' +
                        '<td>' + escapeHtml(t.last_seen_at || '—') + '</td>' +
                        '<td class="text-nowrap">' +
                        (t.is_active
                            ? '<button type="button" class="btn btn-sm btn-outline-primary att-reissue-terminal mr-1" data-id="' + escapeHtml(t.id) + '">Reissue</button>' +
                              '<button type="button" class="btn btn-sm btn-outline-danger att-revoke-terminal" data-id="' + escapeHtml(t.id) + '">Revoke</button>'
                            : '<button type="button" class="btn btn-sm btn-outline-primary att-reissue-terminal" data-id="' + escapeHtml(t.id) + '">Reissue</button>') +
                        '</td>' +
                        '</tr>';
                }).join('');
            }).catch(function (error) {
                showMessage(error.message || 'Unable to load terminals.', true);
            });
        }

        if (form) {
            form.addEventListener('submit', function (event) {
                event.preventDefault();
                var fd = new FormData(form);
                var body = {
                    name: fd.get('name'),
                    platform: fd.get('platform'),
                    location_note: fd.get('location_note')
                };
                request(cfg.terminalsStore, { method: 'POST', body: body }).then(function (result) {
                    form.reset();
                    showTokenModal('Terminal registered', result.terminal_code, result.token);
                    reloadTable();
                }).catch(function (error) {
                    showMessage(error.message || 'Unable to register terminal.', true);
                });
            });
        }

        if (tableBody) {
            tableBody.addEventListener('click', function (event) {
                var reissue = event.target.closest('.att-reissue-terminal');
                if (reissue) {
                    var id = reissue.getAttribute('data-id');
                    request(placeholder(cfg.terminalReissue, id), { method: 'POST', body: {} }).then(function (result) {
                        showTokenModal('Token reissued', result.terminal_code, result.token);
                        reloadTable();
                    }).catch(function (error) { showMessage(error.message || 'Unable to reissue token.', true); });
                    return;
                }
                var revoke = event.target.closest('.att-revoke-terminal');
                if (revoke) {
                    if (!window.confirm('Revoke this terminal? Its current token will stop working.')) { return; }
                    request(placeholder(cfg.terminalRevoke, revoke.getAttribute('data-id')), { method: 'POST', body: {} }).then(function (result) {
                        showMessage(result.message || 'Terminal revoked.', false);
                        reloadTable();
                    }).catch(function (error) { showMessage(error.message || 'Unable to revoke terminal.', true); });
                }
            });
        }
    }

    // ---------------------------------------------------------------------
    // CORRECTIONS REVIEW
    // ---------------------------------------------------------------------
    function initCorrections() {
        var root = document.getElementById('attendance-corrections');
        if (!root) { return; }
        var modalEl = document.getElementById('att-correction-modal');
        if (!modalEl || !window.bootstrap) { return; }
        var modal = window.bootstrap.Modal.getOrCreateInstance(modalEl);
        var form = document.getElementById('att-correction-form');
        var info = document.getElementById('att-correction-info');

        root.addEventListener('click', function (event) {
            var review = event.target.closest('.att-review-correction');
            if (!review) { return; }
            var id = review.getAttribute('data-id');
            if (form) {
                form.reset();
                form.dataset.correctionId = id;
            }
            if (info) {
                info.innerHTML =
                    '<div class="att-stat-row"><span>Staff</span><span>' + escapeHtml(review.getAttribute('data-staff')) + '</span></div>' +
                    '<div class="att-stat-row"><span>Date</span><span>' + escapeHtml(review.getAttribute('data-date')) + '</span></div>' +
                    '<div class="att-stat-row"><span>Type</span><span>' + escapeHtml(review.getAttribute('data-type')) + '</span></div>' +
                    '<div class="att-stat-row"><span>Proposed</span><span>' + escapeHtml(review.getAttribute('data-proposed') || '—') + '</span></div>' +
                    '<div class="att-stat-row"><span>Reason</span><span>' + escapeHtml(review.getAttribute('data-reason')) + '</span></div>';
            }
            modal.show();
        });

        if (form) {
            form.addEventListener('submit', function (event) {
                event.preventDefault();
                var fd = new FormData(form);
                var body = {
                    decision: fd.get('decision'),
                    review_notes: fd.get('review_notes')
                };
                request(placeholder(cfg.correctionReview, form.dataset.correctionId), { method: 'POST', body: body }).then(function (result) {
                    showMessage(result.message || 'Correction reviewed.', false);
                    modal.hide();
                    window.setTimeout(function () { window.location.reload(); }, 500);
                }).catch(function (error) {
                    showMessage(error.message || 'Unable to review correction.', true);
                });
            });
        }
    }

    document.addEventListener('DOMContentLoaded', function () {
        initDashboard();
        initAdjustForm();
        initStaffMonthly();
        initPolicy();
        initTerminals();
        initCorrections();
    });
})();
