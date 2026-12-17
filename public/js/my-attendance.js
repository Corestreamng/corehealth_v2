/* ESS — My Attendance (fingerprint-enforced WebUSB clock in/out when enrolled, monthly history, correction request). */
(function () {
    'use strict';

    var cfg = window.MY_ATTENDANCE_CONFIG || {};
    var usb = window.ZktecoWebUsb || null;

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

    document.addEventListener('DOMContentLoaded', function () {
        var clockInBtn = document.getElementById('my-att-clock-in');
        var clockOutBtn = document.getElementById('my-att-clock-out');
        var manualBox = document.getElementById('my-att-manual-actions');
        var manualNote = document.getElementById('my-att-manual-note');

        var bioBox = document.getElementById('my-att-biometric-box');
        var bioInBtn = document.getElementById('my-att-bio-clock-in');
        var bioOutBtn = document.getElementById('my-att-bio-clock-out');
        var bioCancelBtn = document.getElementById('my-att-bio-cancel');

        var dotEl = document.getElementById('ess-usb-dot');
        var titleEl = document.getElementById('ess-usb-status-title');
        var detailEl = document.getElementById('ess-usb-status-detail');
        var selectEl = document.getElementById('ess-usb-device-select');
        var detectBtn = document.getElementById('ess-usb-detect');
        var connectBtn = document.getElementById('ess-usb-connect');
        var disconnectBtn = document.getElementById('ess-usb-disconnect');
        var canvasEl = document.getElementById('ess-fp-canvas');
        var guidanceEl = document.getElementById('ess-scan-guidance');
        var qualityLabel = document.getElementById('ess-fp-quality-label');
        var qualityBar = document.getElementById('ess-fp-quality-bar');

        var monthInput = document.getElementById('my-att-month');
        var correctionForm = document.getElementById('my-att-correction-form');
        var refreshBtn = document.getElementById('my-att-refresh');

        var authorizedDevices = [];
        var hasFingerprint = !!cfg.hasFingerprint;
        var isClockedIn = false;
        var scanning = false;

        function updateQuality(q) {
            var val = Math.max(0, Math.min(100, Number(q) || 0));
            if (qualityLabel) qualityLabel.textContent = val + '%';
            if (qualityBar) qualityBar.style.width = val + '%';
        }

        function setUsbUiStatus(state, message) {
            if (dotEl) {
                dotEl.classList.remove('is-connected', 'is-busy', 'is-error');
                if (state === 'connected') dotEl.classList.add('is-connected');
                else if (state === 'connecting' || state === 'capturing') dotEl.classList.add('is-busy');
                else if (state === 'error') dotEl.classList.add('is-error');
            }
            if (titleEl) {
                var map = {
                    unsupported: 'WebUSB Not Supported',
                    disconnected: 'No USB Scanner Connected',
                    connecting: 'Connecting Scanner…',
                    connected: 'USB Scanner Ready',
                    capturing: 'Place Finger on Scanner…',
                    error: 'Scanner Error'
                };
                titleEl.textContent = map[state] || 'USB Scanner';
            }
            if (detailEl && message) detailEl.textContent = message;

            var isConnected = state === 'connected' || state === 'capturing';
            if (connectBtn) connectBtn.classList.toggle('d-none', isConnected || authorizedDevices.length === 0);
            if (disconnectBtn) disconnectBtn.classList.toggle('d-none', !isConnected);
            if (bioInBtn) bioInBtn.disabled = !isConnected || scanning || isClockedIn;
            if (bioOutBtn) bioOutBtn.disabled = !isConnected || scanning || !isClockedIn;
        }

        function populateDevices(devices, activeKey) {
            authorizedDevices = devices || [];
            if (!selectEl) return;
            selectEl.innerHTML = '';
            if (authorizedDevices.length === 0) {
                selectEl.classList.add('d-none');
                if (!session || !session.device) {
                    setUsbUiStatus('disconnected', 'Plug in your ZKTeco USB scanner and click Detect USB Scanner.');
                }
                return;
            }
            selectEl.classList.remove('d-none');
            authorizedDevices.forEach(function (dev, idx) {
                var opt = document.createElement('option');
                opt.value = String(idx);
                opt.textContent = usb.deviceLabel(dev);
                if (activeKey && usb.deviceKey(dev) === activeKey) opt.selected = true;
                selectEl.appendChild(opt);
            });
            if (connectBtn && (!session || !session.device)) {
                connectBtn.classList.remove('d-none');
            }
        }

        var session = (usb && usb.isSupported()) ? new usb.Session({
            onStatus: setUsbUiStatus,
            onDevicesChanged: populateDevices
        }) : null;

        function syncPunchMode() {
            if (manualBox) manualBox.classList.toggle('d-none', hasFingerprint);
            if (manualNote) manualNote.classList.toggle('d-none', hasFingerprint);
            if (bioBox) bioBox.classList.toggle('d-none', !hasFingerprint);
            if (bioInBtn) bioInBtn.classList.toggle('d-none', isClockedIn);
            if (bioOutBtn) bioOutBtn.classList.toggle('d-none', !isClockedIn);

            var ready = !!(session && session.device);
            if (bioInBtn) bioInBtn.disabled = !ready || scanning || isClockedIn;
            if (bioOutBtn) bioOutBtn.disabled = !ready || scanning || !isClockedIn;
            if (clockInBtn) clockInBtn.disabled = hasFingerprint || isClockedIn;
            if (clockOutBtn) clockOutBtn.disabled = hasFingerprint || !isClockedIn;
        }

        function renderToday(data) {
            var statusEl = document.getElementById('my-att-status');
            var labelEl = document.getElementById('my-att-status-label');
            var sinceEl = document.getElementById('my-att-since');
            var totalEl = document.getElementById('my-att-total');

            if (typeof data.has_fingerprint === 'boolean') {
                hasFingerprint = data.has_fingerprint;
            }
            isClockedIn = data.status === 'clocked_in';

            if (statusEl) { statusEl.innerHTML = badge(data.status, data.status_label); }
            if (labelEl) { labelEl.textContent = data.status_label || '—'; }
            if (sinceEl) {
                sinceEl.textContent = isClockedIn
                    ? 'Since ' + (data.clocked_in_since || data.first_in_at || '—')
                    : (data.first_in_at ? 'First in ' + data.first_in_at + (data.last_out_at ? ' · Last out ' + data.last_out_at : '') : 'Not clocked in yet');
            }
            if (totalEl) {
                var mins = data.total_minutes || 0;
                totalEl.textContent = mins ? Math.floor(mins / 60) + 'h ' + (mins % 60) + 'm' : '—';
            }
            syncPunchMode();
            if (hasFingerprint && usb && usb.isSupported() && session && !session.device) {
                initScanner();
            }
        }

        function initScanner() {
            if (!session) {
                setUsbUiStatus('unsupported', 'WebUSB requires Chrome or Edge over HTTPS / localhost, or use the Native CoreHealth Staff app.');
                if (detectBtn) detectBtn.disabled = true;
                return;
            }
            session.listAuthorizedDevices().then(function (devices) {
                populateDevices(devices, '');
                if (devices.length > 0 && !session.device) {
                    return session.connect(devices[0]).catch(function () {});
                }
            });
        }

        function loadToday() {
            request(cfg.todayUrl).then(renderToday).catch(function (error) {
                showMessage(error.message || 'Unable to load today’s attendance.', true);
            });
        }

        function loadMonth() {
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

        function punch(url, payload) {
            return request(url, { method: 'POST', body: payload || {} }).then(function (result) {
                showMessage(result.message || 'Attendance recorded.', false);
                loadToday();
                loadMonth();
                return result;
            }).catch(function (error) {
                showMessage(error.message || 'Unable to record attendance.', true);
                throw error;
            });
        }

        function runBiometricPunch(clockIn) {
            if (!session || !session.device || scanning) return;
            scanning = true;
            syncPunchMode();
            if (bioCancelBtn) bioCancelBtn.classList.remove('d-none');
            if (usb && canvasEl) usb.renderGrayscaleToCanvas(canvasEl, null, 300, 375);
            updateQuality(0);
            if (guidanceEl) guidanceEl.textContent = 'Place your enrolled finger flat on the scanner glass…';
            setUsbUiStatus('capturing', 'Place your finger on the scanner to verify & punch…');

            var url = clockIn ? cfg.clockInUrl : cfg.clockOutUrl;
            session.waitForFingerCapture({
                minQuality: 25,
                timeoutMs: 45000,
                onFrame: function (frame) {
                    usb.renderGrayscaleToCanvas(canvasEl, frame.grayscale, frame.width, frame.height);
                    updateQuality(frame.quality);
                }
            }).then(function (frame) {
                if (guidanceEl) guidanceEl.textContent = 'Verifying fingerprint & recording ' + (clockIn ? 'clock-in…' : 'clock-out…');
                return punch(url, {
                    image_base64: frame.imageBase64,
                    width: frame.width,
                    height: frame.height
                });
            }).then(function () {
                if (guidanceEl) guidanceEl.textContent = 'Verified! Lift finger from the scanner.';
                return session.waitForFingerLift({ timeoutMs: 5000 });
            }).catch(function (err) {
                if (guidanceEl) guidanceEl.textContent = err.message || 'Verification cancelled.';
            }).finally(function () {
                scanning = false;
                if (bioCancelBtn) bioCancelBtn.classList.add('d-none');
                if (session && session.device) {
                    setUsbUiStatus('connected', 'USB scanner ready for next scan.');
                }
                syncPunchMode();
            });
        }

        if (clockInBtn) { clockInBtn.addEventListener('click', function () { if (!hasFingerprint) punch(cfg.clockInUrl, {}); }); }
        if (clockOutBtn) { clockOutBtn.addEventListener('click', function () { if (!hasFingerprint) punch(cfg.clockOutUrl, {}); }); }
        if (bioInBtn) { bioInBtn.addEventListener('click', function () { runBiometricPunch(true); }); }
        if (bioOutBtn) { bioOutBtn.addEventListener('click', function () { runBiometricPunch(false); }); }
        if (bioCancelBtn) {
            bioCancelBtn.addEventListener('click', function () {
                scanning = false;
                if (session) session.stopPolling();
            });
        }

        if (detectBtn) {
            detectBtn.addEventListener('click', function () {
                if (!session) return;
                session.requestDevice(false).then(function (dev) {
                    return session.connect(dev);
                }).catch(function (err) {
                    if (!/No scanner selected/i.test(err.message || '')) {
                        showMessage(usb.explainUsbError(err), true);
                    }
                });
            });
        }
        if (connectBtn) {
            connectBtn.addEventListener('click', function () {
                if (!session || authorizedDevices.length === 0) return;
                var idx = selectEl ? (parseInt(selectEl.value, 10) || 0) : 0;
                session.connect(authorizedDevices[idx]).catch(function (err) {
                    showMessage(err.message || 'Could not open scanner.', true);
                });
            });
        }
        if (disconnectBtn) {
            disconnectBtn.addEventListener('click', function () {
                if (session) session.disconnect();
            });
        }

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

        syncPunchMode();
        if (hasFingerprint) initScanner();
        loadToday();
        loadMonth();
    });
})();
