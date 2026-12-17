/* ESS — My Attendance (today status, clock in/out, monthly history, correction request). */
(function () {
    'use strict';

    var cfg = window.MY_ATTENDANCE_CONFIG || {};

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

    function badge(status, label) {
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
        if (options.body) {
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
        var box = document.getElementById('my-att-message');
        if (!box) {
            window.alert(message);
            return;
        }
        box.className = 'alert ' + (isError ? 'alert-danger' : 'alert-success');
        box.textContent = message;
        box.classList.remove('d-none');
        window.setTimeout(function () { box.classList.add('d-none'); }, 6000);
    }

    function renderToday(data) {
        var statusEl = document.getElementById('my-att-status');
        var labelEl = document.getElementById('my-att-status-label');
        var sinceEl = document.getElementById('my-att-since');
        var totalEl = document.getElementById('my-att-total');
        var clockInBtn = document.getElementById('my-att-clock-in');
        var clockOutBtn = document.getElementById('my-att-clock-out');

        if (statusEl) { statusEl.innerHTML = badge(data.status, data.status_label); }
        if (labelEl) { labelEl.textContent = data.status_label || '—'; }
        if (sinceEl) {
            sinceEl.textContent = data.status === 'clocked_in'
                ? 'Since ' + (data.clocked_in_since || data.first_in_at || '—')
                : (data.first_in_at ? 'First in ' + data.first_in_at + (data.last_out_at ? ' · Last out ' + data.last_out_at : '') : 'Not clocked in yet');
        }
        if (totalEl) {
            var mins = data.total_minutes || 0;
            totalEl.textContent = mins ? Math.floor(mins / 60) + 'h ' + (mins % 60) + 'm' : '—';
        }
        var isIn = data.status === 'clocked_in';
        if (clockInBtn) { clockInBtn.disabled = isIn; }
        if (clockOutBtn) { clockOutBtn.disabled = !isIn; }
    }

    function loadToday() {
        request(cfg.todayUrl).then(renderToday).catch(function (error) {
            showMessage(error.message || 'Unable to load today’s attendance.', true);
        });
    }

    function loadMonth() {
        var monthInput = document.getElementById('my-att-month');
        var body = document.getElementById('my-att-records');
        var month = monthInput ? monthInput.value : cfg.month;
        if (body) { body.innerHTML = '<tr><td colspan="7" class="att-empty">Loading…</td></tr>'; }
        request(cfg.dataUrl + '?month=' + encodeURIComponent(month)).then(function (result) {
            var setText = function (id, value) {
                var el = document.getElementById(id);
                if (el) { el.textContent = value; }
            };
            setText('my-att-days-present', result.days_present || 0);
            setText('my-att-days-late', result.days_late || 0);
            setText('my-att-days-absent', result.days_absent || 0);
            setText('my-att-days-leave', result.days_on_leave || 0);
            var mins = result.total_minutes || 0;
            setText('my-att-total-hours', Math.floor(mins / 60) + 'h ' + (mins % 60) + 'm');
            var records = result.records || [];
            if (!body) { return; }
            if (!records.length) {
                body.innerHTML = '<tr><td colspan="7" class="att-empty">No attendance records for this month.</td></tr>';
                return;
            }
            body.innerHTML = records.map(function (record) {
                return '<tr>' +
                    '<td>' + escapeHtml(record.date) + '</td>' +
                    '<td>' + badge(record.status, record.status_label) + '</td>' +
                    '<td>' + escapeHtml(record.first_in_at || '—') + '</td>' +
                    '<td>' + escapeHtml(record.last_out_at || '—') + '</td>' +
                    '<td>' + escapeHtml(record.total_formatted || '—') + '</td>' +
                    '<td>' + escapeHtml(record.late_minutes || 0) + ' min</td>' +
                    '<td>' + escapeHtml(record.date) + '</td>' +
                    '</tr>';
            }).join('');
        }).catch(function (error) {
            if (body) { body.innerHTML = '<tr><td colspan="7" class="att-empty text-danger">' + escapeHtml(error.message || 'Unable to load attendance history.') + '</td></tr>'; }
        });
    }

    function punch(url) {
        return request(url, { method: 'POST', body: {} }).then(function (result) {
            showMessage(result.message || 'Attendance recorded.', false);
            loadToday();
            loadMonth();
        }).catch(function (error) {
            showMessage(error.message || 'Unable to record attendance.', true);
        });
    }

    document.addEventListener('DOMContentLoaded', function () {
        var clockInBtn = document.getElementById('my-att-clock-in');
        var clockOutBtn = document.getElementById('my-att-clock-out');
        var monthInput = document.getElementById('my-att-month');
        var correctionForm = document.getElementById('my-att-correction-form');
        var refreshBtn = document.getElementById('my-att-refresh');

        if (clockInBtn) { clockInBtn.addEventListener('click', function () { punch(cfg.clockInUrl); }); }
        if (clockOutBtn) { clockOutBtn.addEventListener('click', function () { punch(cfg.clockOutUrl); }); }
        if (monthInput) { monthInput.addEventListener('change', loadMonth); }
        if (refreshBtn) { refreshBtn.addEventListener('click', function () { loadToday(); loadMonth(); }); }

        if (correctionForm) {
            correctionForm.addEventListener('submit', function (event) {
                event.preventDefault();
                var fd = new FormData(correctionForm);
                var body = {
                    work_date: fd.get('work_date'),
                    correction_type: fd.get('correction_type'),
                    proposed_value: fd.get('proposed_value'),
                    reason: fd.get('reason')
                };
                request(cfg.correctionUrl, { method: 'POST', body: body }).then(function (result) {
                    showMessage(result.message || 'Correction request submitted.', false);
                    correctionForm.reset();
                    window.setTimeout(function () { window.location.reload(); }, 600);
                }).catch(function (error) {
                    showMessage(error.message || 'Unable to submit correction request.', true);
                });
            });
        }

        loadToday();
        loadMonth();
    });
})();
