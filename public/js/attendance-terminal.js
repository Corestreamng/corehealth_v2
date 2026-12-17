/* Web Attendance Terminal — WebUSB biometric clocking + staff lookup & punch fallback. */
(function () {
    'use strict';

    var cfg = window.ATTENDANCE_TERMINAL_CONFIG || {};
    var usb = window.ZktecoWebUsb || null;

    function csrf() {
        var meta = document.querySelector('meta[name="csrf-token"]');
        return meta ? meta.getAttribute('content') : '';
    }

    function api(url, options) {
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
        }).then(function (resp) {
            return resp.json().catch(function () { return {}; }).then(function (json) {
                if (!resp.ok) {
                    var err = new Error(json.message || 'Request failed.');
                    err.payload = json;
                    throw err;
                }
                return json;
            });
        });
    }

    document.addEventListener('DOMContentLoaded', function () {
        var metaEl = document.getElementById('term-facility-meta');
        var terminalSelect = document.getElementById('term-terminal-select');
        var clockEl = document.getElementById('term-live-clock');
        var dotEl = document.getElementById('term-usb-dot');
        var titleEl = document.getElementById('term-usb-status-title');
        var detailEl = document.getElementById('term-usb-status-detail');
        var deviceSelect = document.getElementById('term-usb-device-select');
        var detectBtn = document.getElementById('term-usb-detect');
        var connectBtn = document.getElementById('term-usb-connect');
        var disconnectBtn = document.getElementById('term-usb-disconnect');

        var autoScanCheck = document.getElementById('term-auto-scan');
        var stageEl = document.getElementById('term-fp-stage');
        var canvasEl = document.getElementById('term-fp-canvas');
        var qualityLabel = document.getElementById('term-fp-quality-label');
        var qualityBar = document.getElementById('term-fp-quality-bar');
        var scanFeedback = document.getElementById('term-scan-feedback');
        var scanBtn = document.getElementById('term-scan-btn');
        var cancelBtn = document.getElementById('term-scan-cancel');

        var searchInput = document.getElementById('term-staff-search');
        var clearBtn = document.getElementById('term-staff-clear');
        var resultsBox = document.getElementById('term-search-results');
        var selectedCard = document.getElementById('term-selected-staff');
        var staffNameEl = document.getElementById('term-staff-name');
        var staffMetaEl = document.getElementById('term-staff-meta');
        var staffStatusEl = document.getElementById('term-staff-status');
        var staffBioNoteEl = document.getElementById('term-staff-bio-note');
        var clockInBtn = document.getElementById('term-clock-in-btn');
        var clockOutBtn = document.getElementById('term-clock-out-btn');
        var verifyBtn = document.getElementById('term-verify-btn');
        var punchBanner = document.getElementById('term-punch-banner');
        var recentBody = document.getElementById('term-recent-body');
        var refreshBtn = document.getElementById('term-refresh-btn');

        var authorizedDevices = [];
        var selectedStaff = null;
        var scanning = false;
        var searchTimer = null;

        function updateClock() {
            if (!clockEl) return;
            var now = new Date();
            clockEl.textContent = now.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit', second: '2-digit' });
        }
        updateClock();
        window.setInterval(updateClock, 1000);

        function setScanFeedback(html, tone) {
            if (!scanFeedback) return;
            scanFeedback.className = 'alert py-2 px-3 small mb-3 alert-' + (tone || 'info');
            scanFeedback.innerHTML = html;
        }

        function setPunchBanner(msg, isError) {
            if (!punchBanner) return;
            punchBanner.className = 'alert mb-0 ' + (isError ? 'alert-danger' : 'alert-success');
            punchBanner.textContent = msg;
            punchBanner.classList.remove('d-none');
        }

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
                    disconnected: 'No Scanner Connected',
                    connecting: 'Connecting Scanner…',
                    connected: 'USB Scanner Ready',
                    capturing: 'Waiting for Finger…',
                    error: 'Scanner Error'
                };
                titleEl.textContent = map[state] || 'USB Scanner';
            }
            if (detailEl && message) detailEl.textContent = message;

            var isConnected = state === 'connected' || state === 'capturing';
            if (connectBtn) connectBtn.classList.toggle('d-none', isConnected || authorizedDevices.length === 0);
            if (disconnectBtn) disconnectBtn.classList.toggle('d-none', !isConnected);
            if (scanBtn) scanBtn.disabled = !isConnected || scanning;
        }

        function populateDevices(devices, activeKey) {
            authorizedDevices = devices || [];
            if (!deviceSelect) return;
            deviceSelect.innerHTML = '';
            if (authorizedDevices.length === 0) {
                deviceSelect.classList.add('d-none');
                if (!session || !session.device) {
                    setUsbUiStatus('disconnected', 'No authorized ZKTeco scanner found. Plug in your scanner and click Detect USB Scanner.');
                }
                return;
            }
            deviceSelect.classList.remove('d-none');
            authorizedDevices.forEach(function (dev, idx) {
                var opt = document.createElement('option');
                opt.value = String(idx);
                opt.textContent = usb.deviceLabel(dev);
                if (activeKey && usb.deviceKey(dev) === activeKey) opt.selected = true;
                deviceSelect.appendChild(opt);
            });
            if (connectBtn && (!session || !session.device)) {
                connectBtn.classList.remove('d-none');
            }
        }

        var session = (usb && usb.isSupported()) ? new usb.Session({
            onStatus: setUsbUiStatus,
            onDevicesChanged: populateDevices
        }) : null;

        function renderSelectedStaff() {
            if (!selectedCard) return;
            if (!selectedStaff) {
                selectedCard.classList.add('d-none');
                return;
            }
            selectedCard.classList.remove('d-none');
            staffNameEl.textContent = selectedStaff.name;
            staffMetaEl.textContent = (selectedStaff.employee_id || 'No ID') + (selectedStaff.unit ? ' · ' + selectedStaff.unit : '');
            var isIn = selectedStaff.current_status === 'clocked_in';
            staffStatusEl.className = 'badge ' + (isIn ? 'bg-success' : 'bg-secondary');
            staffStatusEl.textContent = isIn ? ('Clocked in since ' + (selectedStaff.clocked_in_since || '')) : 'Clocked out';
            staffBioNoteEl.innerHTML = selectedStaff.has_fingerprint
                ? '<span class="text-success"><i class="mdi mdi-check-circle mr-1"></i>Fingerprint enrolled — verify finger or use ID override.</span>'
                : '<span class="text-warning"><i class="mdi mdi-alert-outline mr-1"></i>No fingerprint enrolled — using ID lookup fallback.</span>';
            if (verifyBtn) {
                verifyBtn.classList.toggle('d-none', !selectedStaff.has_fingerprint);
                verifyBtn.disabled = !(session && session.device) || scanning;
                verifyBtn.innerHTML = '<i class="mdi mdi-fingerprint mr-1"></i>' + (isIn ? 'Verify Finger & Clock Out' : 'Verify Finger & Clock In');
            }
            clockInBtn.disabled = isIn;
            clockOutBtn.disabled = !isIn;
        }

        function renderRecent(rows) {
            if (!recentBody) return;
            if (!rows || rows.length === 0) {
                recentBody.innerHTML = '<tr><td colspan="6" class="att-empty">No terminal punches recorded today yet.</td></tr>';
                return;
            }
            recentBody.innerHTML = rows.map(function (r) {
                var badge = r.event_type === 'clock_in'
                    ? '<span class="badge bg-success">Clock In</span>'
                    : '<span class="badge bg-danger">Clock Out</span>';
                return '<tr>'
                    + '<td>' + (r.time || '') + '</td>'
                    + '<td class="fw-semibold">' + (r.staff_name || '') + '</td>'
                    + '<td>' + (r.employee_id || '—') + '</td>'
                    + '<td>' + badge + '</td>'
                    + '<td>' + (r.verification_method || '') + '</td>'
                    + '<td>' + (r.terminal || '') + '</td>'
                    + '</tr>';
            }).join('');
        }

        function loadOverview() {
            api(cfg.infoUrl).then(function (data) {
                if (metaEl) {
                    var sdkLabel = (data.sdk_info && data.sdk_info.sdk_mode === 'native_zkfinger10') ? 'ZKTeco FFI Active' : 'Fallback Matcher';
                    metaEl.textContent = (data.facility_name || 'CoreHealth') + ' · Policy '
                        + (data.policy ? (data.policy.work_start_time + '–' + data.policy.work_end_time) : '')
                        + ' · ' + (data.enrolled_count || 0) + ' enrolled · ' + sdkLabel;
                }
                if (terminalSelect && Array.isArray(data.terminals)) {
                    var prev = terminalSelect.value;
                    terminalSelect.innerHTML = '<option value="">Web Terminal (Auto)</option>';
                    data.terminals.forEach(function (t) {
                        var opt = document.createElement('option');
                        opt.value = String(t.id);
                        opt.textContent = t.name + ' (' + t.terminal_code + ')';
                        terminalSelect.appendChild(opt);
                    });
                    if (prev) terminalSelect.value = prev;
                }
                renderRecent(data.recent_events || []);
            }).catch(function () {});
        }

        function performPunch(staffObj, method) {
            var isIn = staffObj.current_status === 'clocked_in';
            var url = isIn ? cfg.clockOutUrl : cfg.clockInUrl;
            var termId = terminalSelect && terminalSelect.value ? parseInt(terminalSelect.value, 10) : null;
            return api(url, {
                method: 'POST',
                body: {
                    staff_id: staffObj.staff_id,
                    terminal_id: termId,
                    verification_method: method || 'password',
                    verification_passed: true
                }
            }).then(function (res) {
                setPunchBanner(res.message || 'Punch recorded.', false);
                staffObj.current_status = isIn ? 'clocked_out' : 'clocked_in';
                if (selectedStaff && selectedStaff.staff_id === staffObj.staff_id) {
                    selectedStaff = staffObj;
                    renderSelectedStaff();
                }
                loadOverview();
                return res;
            }).catch(function (err) {
                setPunchBanner(err.message || 'Unable to record punch.', true);
                throw err;
            });
        }

        function runScanCycle() {
            if (!session || !session.device || scanning) return;
            scanning = true;
            if (usb && canvasEl) usb.renderGrayscaleToCanvas(canvasEl, null, 300, 375);
            updateQuality(0);
            if (stageEl) stageEl.classList.add('is-active');
            if (cancelBtn) cancelBtn.classList.remove('d-none');
            if (scanBtn) scanBtn.disabled = true;
            setUsbUiStatus('capturing', 'Place finger on scanner…');
            setScanFeedback(selectedStaff
                ? ('<strong>Verifying ' + selectedStaff.name + ':</strong> Place finger on scanner…')
                : '<strong>1:N Identification:</strong> Place any enrolled finger on the scanner…', 'primary');

            session.waitForFingerCapture({
                minQuality: 25,
                timeoutMs: 25000,
                onFrame: function (frame) {
                    usb.renderGrayscaleToCanvas(canvasEl, frame.grayscale, frame.width, frame.height);
                    updateQuality(frame.quality);
                }
            }).then(function (frame) {
                setScanFeedback('Matching fingerprint against server records…', 'info');
                if (selectedStaff && selectedStaff.has_fingerprint) {
                    return api(cfg.verifyUrl, {
                        method: 'POST',
                        body: {
                            staff_id: selectedStaff.staff_id,
                            image_base64: frame.imageBase64,
                            width: frame.width,
                            height: frame.height
                        }
                    }).then(function (v) {
                        return { matchedStaff: selectedStaff, confidence: v.confidence };
                    });
                }
                return api(cfg.identifyUrl, {
                    method: 'POST',
                    body: {
                        image_base64: frame.imageBase64,
                        width: frame.width,
                        height: frame.height
                    }
                }).then(function (idRes) {
                    selectedStaff = {
                        staff_id: idRes.staff_id,
                        name: idRes.staff_name,
                        employee_id: idRes.employee_id,
                        unit: idRes.unit,
                        has_fingerprint: true,
                        current_status: idRes.current_status,
                        clocked_in_since: idRes.clocked_in_since
                    };
                    renderSelectedStaff();
                    return { matchedStaff: selectedStaff, confidence: idRes.confidence };
                });
            }).then(function (res) {
                setScanFeedback('Verified <strong>' + res.matchedStaff.name + '</strong> (' + res.confidence + '% match) — recording punch…', 'success');
                return performPunch(res.matchedStaff, 'fingerprint');
            }).then(function (punchRes) {
                setScanFeedback('<strong>Done:</strong> ' + (punchRes.message || 'Recorded.'), 'success');
                return session.waitForFingerLift({ timeoutMs: 8000 });
            }).catch(function (err) {
                setScanFeedback(err.message || 'Fingerprint verification failed.', 'warning');
            }).finally(function () {
                scanning = false;
                if (stageEl) stageEl.classList.remove('is-active');
                if (cancelBtn) cancelBtn.classList.add('d-none');
                if (session && session.device) {
                    setUsbUiStatus('connected', 'Ready for next scan.');
                    if (autoScanCheck && autoScanCheck.checked) {
                        window.setTimeout(runScanCycle, 700);
                    }
                }
            });
        }

        if (detectBtn) {
            detectBtn.addEventListener('click', function () {
                if (!session) return;
                session.requestDevice(false).then(function (dev) {
                    return session.connect(dev);
                }).catch(function (err) {
                    if (!/No scanner selected/i.test(err.message || '')) {
                        setScanFeedback(usb.explainUsbError(err), 'danger');
                    }
                });
            });
        }
        if (connectBtn) {
            connectBtn.addEventListener('click', function () {
                if (!session || authorizedDevices.length === 0) return;
                var idx = deviceSelect ? (parseInt(deviceSelect.value, 10) || 0) : 0;
                session.connect(authorizedDevices[idx]).catch(function (err) {
                    setScanFeedback(err.message || 'Failed to connect.', 'danger');
                });
            });
        }
        if (disconnectBtn) disconnectBtn.addEventListener('click', function () { if (session) session.disconnect(); });
        if (scanBtn) scanBtn.addEventListener('click', runScanCycle);
        if (cancelBtn) {
            cancelBtn.addEventListener('click', function () {
                if (autoScanCheck) autoScanCheck.checked = false;
                if (session) session.stopPolling();
                scanning = false;
            });
        }
        if (autoScanCheck) {
            autoScanCheck.addEventListener('change', function () {
                if (autoScanCheck.checked && session && session.device && !scanning) {
                    runScanCycle();
                }
            });
        }

        if (searchInput) {
            searchInput.addEventListener('input', function () {
                window.clearTimeout(searchTimer);
                var q = searchInput.value.trim();
                if (!q) {
                    resultsBox.classList.add('d-none');
                    resultsBox.innerHTML = '';
                    return;
                }
                searchTimer = window.setTimeout(function () {
                    api(cfg.lookupUrl + '?q=' + encodeURIComponent(q)).then(function (res) {
                        var list = res.results || [];
                        if (list.length === 0) {
                            resultsBox.innerHTML = '<div class="list-group-item small text-muted">No matching staff found.</div>';
                            resultsBox.classList.remove('d-none');
                            return;
                        }
                        resultsBox.innerHTML = '';
                        list.forEach(function (item) {
                            var btn = document.createElement('button');
                            btn.type = 'button';
                            btn.className = 'list-group-item list-group-item-action d-flex justify-content-between align-items-center';
                            btn.innerHTML = '<div><div class="fw-semibold small">' + item.name + '</div>'
                                + '<div class="text-muted" style="font-size:0.75rem;">' + (item.employee_id || '') + (item.unit ? ' · ' + item.unit : '') + '</div></div>'
                                + '<span class="badge ' + (item.current_status === 'clocked_in' ? 'bg-success' : 'bg-secondary') + '">'
                                + (item.current_status === 'clocked_in' ? 'In' : 'Out') + '</span>';
                            btn.addEventListener('click', function () {
                                selectedStaff = item;
                                resultsBox.classList.add('d-none');
                                renderSelectedStaff();
                            });
                            resultsBox.appendChild(btn);
                        });
                        resultsBox.classList.remove('d-none');
                    }).catch(function () {});
                }, 250);
            });
        }

        if (clearBtn) {
            clearBtn.addEventListener('click', function () {
                if (searchInput) searchInput.value = '';
                selectedStaff = null;
                resultsBox.classList.add('d-none');
                renderSelectedStaff();
                if (punchBanner) punchBanner.classList.add('d-none');
            });
        }

        if (verifyBtn) verifyBtn.addEventListener('click', function () { if (selectedStaff) runScanCycle(); });
        if (clockInBtn) clockInBtn.addEventListener('click', function () { if (selectedStaff) performPunch(selectedStaff, 'password'); });
        if (clockOutBtn) clockOutBtn.addEventListener('click', function () { if (selectedStaff) performPunch(selectedStaff, 'password'); });
        if (refreshBtn) refreshBtn.addEventListener('click', loadOverview);

        loadOverview();
        if (usb && usb.isSupported()) {
            session.listAuthorizedDevices().then(function (devices) {
                populateDevices(devices, '');
                if (devices.length > 0) return session.connect(devices[0]).catch(function () {});
            });
        } else {
            setUsbUiStatus('unsupported', 'WebUSB requires Chrome or Edge over HTTPS / localhost. You can still use Employee ID lookup on the right.');
        }
    });
})();
