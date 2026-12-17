/* Staff profile Biometrics tab — WebUSB 3-step guided enrollment + manual template fallback. */
(function () {
    'use strict';

    var cfg = window.STAFF_BIOMETRICS_CONFIG || {};
    var usb = window.ZktecoWebUsb || null;

    function csrf() {
        var meta = document.querySelector('meta[name="csrf-token"]');
        return meta ? meta.getAttribute('content') : '';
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
                    throw new Error(json.message || 'Request failed.');
                }
                return json;
            });
        });
    }

    function showMessage(message, isError) {
        var box = document.getElementById('staff-biometric-message');
        if (!box) { window.alert(message); return; }
        box.className = 'alert mt-3 mb-0 ' + (isError ? 'alert-danger' : 'alert-success');
        box.textContent = message;
        box.classList.remove('d-none');
    }

    function clearMessage() {
        var box = document.getElementById('staff-biometric-message');
        if (box) box.classList.add('d-none');
    }

    document.addEventListener('DOMContentLoaded', function () {
        var enrollBtn = document.getElementById('staff-biometrics-enroll');
        var removeBtn = document.getElementById('staff-biometrics-remove');
        var form = document.getElementById('staff-biometric-form');
        var modalEl = document.getElementById('staff-biometric-modal');
        var modalTitleEl = document.getElementById('bio-modal-title');
        var hubBody = document.getElementById('bio-hub-body');
        var hubSearchInput = document.getElementById('bio-hub-search');
        var hubSearchBtn = document.getElementById('bio-hub-search-btn');
        var hubFilterBtns = document.querySelectorAll('[data-bio-filter]');
        var activeStaffId = cfg.staffId || null;
        var activeEnrollUrl = cfg.enrollUrl || '';
        var hubFilter = 'all';

        function resolveStaffUrl(templateUrl, staffId) {
            return String(templateUrl || '').replace(/\/0(\/|$)/, '/' + staffId + '$1');
        }

        var dotEl = document.getElementById('bio-usb-dot');
        var titleEl = document.getElementById('bio-usb-status-title');
        var detailEl = document.getElementById('bio-usb-status-detail');
        var selectEl = document.getElementById('bio-usb-device-select');
        var detectBtn = document.getElementById('bio-usb-detect');
        var connectBtn = document.getElementById('bio-usb-connect');
        var disconnectBtn = document.getElementById('bio-usb-disconnect');

        var stageEl = document.getElementById('bio-fp-stage');
        var canvasEl = document.getElementById('bio-fp-canvas');
        var qualityLabel = document.getElementById('bio-fp-quality-label');
        var qualityBar = document.getElementById('bio-fp-quality-bar');
        var guidanceEl = document.getElementById('bio-enroll-guidance');
        var startBtn = document.getElementById('bio-start-capture');
        var cancelBtn = document.getElementById('bio-cancel-capture');
        var resetBtn = document.getElementById('bio-reset-capture');
        var tplInput = document.getElementById('staff-biometric-template');
        var sdkInput = document.getElementById('staff-biometric-sdk');

        var stepEls = [
            document.getElementById('bio-step-1'),
            document.getElementById('bio-step-2'),
            document.getElementById('bio-step-3')
        ];

        var authorizedDevices = [];
        var stepTemplates = [];
        var capturing = false;

        function setStepState(activeIdx, completedCount) {
            stepEls.forEach(function (el, idx) {
                if (!el) return;
                el.classList.remove('is-active', 'is-done');
                if (idx < completedCount) {
                    el.classList.add('is-done');
                } else if (idx === activeIdx) {
                    el.classList.add('is-active');
                }
            });
        }

        function setGuidance(html, tone) {
            if (!guidanceEl) return;
            guidanceEl.className = 'alert py-2 px-3 small mb-3 alert-' + (tone || 'info');
            guidanceEl.innerHTML = html;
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
                var titles = {
                    unsupported: 'WebUSB Not Supported',
                    disconnected: 'No Scanner Connected',
                    connecting: 'Connecting Scanner…',
                    connected: 'USB Scanner Ready',
                    capturing: 'Scanning Fingerprint…',
                    error: 'Scanner Error'
                };
                titleEl.textContent = titles[state] || 'USB Scanner';
            }
            if (detailEl && message) detailEl.textContent = message;

            var isConnected = state === 'connected' || state === 'capturing';
            if (connectBtn) connectBtn.classList.toggle('d-none', isConnected || authorizedDevices.length === 0);
            if (disconnectBtn) disconnectBtn.classList.toggle('d-none', !isConnected);
            if (startBtn) startBtn.disabled = !isConnected || capturing;
        }

        function populateDevices(devices, activeKey) {
            authorizedDevices = devices || [];
            if (!selectEl) return;
            selectEl.innerHTML = '';
            if (authorizedDevices.length === 0) {
                selectEl.classList.add('d-none');
                if (!session || !session.device) {
                    setUsbUiStatus('disconnected', 'No authorized ZKTeco USB scanner found. Plug in your scanner and click Detect USB Scanner.');
                }
                return;
            }
            selectEl.classList.remove('d-none');
            authorizedDevices.forEach(function (dev, idx) {
                var opt = document.createElement('option');
                opt.value = String(idx);
                opt.textContent = usb.deviceLabel(dev);
                if (activeKey && usb.deviceKey(dev) === activeKey) {
                    opt.selected = true;
                }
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

        function initDeviceCheck() {
            if (!usb || !usb.isSupported()) {
                setUsbUiStatus('unsupported', 'WebUSB requires Chrome or Edge over HTTPS (or localhost). You can still use the Native app or Manual Template fallback below.');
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

        function resetEnrollmentWizard() {
            if (session) session.stopPolling();
            capturing = false;
            stepTemplates = [];
            setStepState(-1, 0);
            updateQuality(0);
            if (usb && canvasEl) usb.renderGrayscaleToCanvas(canvasEl, null, 300, 375);
            if (tplInput) tplInput.value = '';
            if (stageEl) stageEl.classList.remove('is-active');
            if (cancelBtn) cancelBtn.classList.add('d-none');
            if (resetBtn) resetBtn.classList.add('d-none');
            if (startBtn) startBtn.disabled = !(session && session.device);
            setGuidance('Connect a ZKTeco scanner above, then click <strong>Start 3-Step Capture</strong>. Staff will press the same finger 3 times.', 'info');
            clearMessage();
        }

        function saveEnrolledTemplate(tpl, sdkVersion) {
            var submitBtn = document.getElementById('staff-biometric-submit');
            var targetUrl = activeEnrollUrl || (activeStaffId && cfg.enrollUrlTemplate ? resolveStaffUrl(cfg.enrollUrlTemplate, activeStaffId) : cfg.enrollUrl);
            if (!targetUrl) {
                return Promise.reject(new Error('No staff member selected for enrollment.'));
            }
            if (submitBtn) submitBtn.disabled = true;
            return request(targetUrl, {
                method: 'POST',
                body: {
                    template: tpl,
                    sdk_version: sdkVersion || (sdkInput ? sdkInput.value : '10.0')
                }
            }).then(function (result) {
                showMessage(result.message || 'Fingerprint enrolled.', false);
                setGuidance('<strong>Enrollment saved!</strong> Updating biometric directory…', 'success');
                if (hubBody && cfg.staffListUrl) {
                    if (submitBtn) submitBtn.disabled = false;
                    loadHubDirectory();
                    window.setTimeout(hideModal, 650);
                } else {
                    window.setTimeout(function () { window.location.reload(); }, 600);
                }
                return result;
            }).catch(function (error) {
                if (submitBtn) submitBtn.disabled = false;
                throw error;
            });
        }

        function runThreeStepCapture() {
            if (!session || !session.device || capturing) return;
            clearMessage();
            capturing = true;
            stepTemplates = [];
            if (tplInput) tplInput.value = '';
            if (usb && canvasEl) usb.renderGrayscaleToCanvas(canvasEl, null, 300, 375);
            if (stageEl) stageEl.classList.add('is-active');
            if (cancelBtn) cancelBtn.classList.remove('d-none');
            if (resetBtn) resetBtn.classList.add('d-none');
            if (startBtn) startBtn.disabled = true;
            setUsbUiStatus('capturing', 'Capturing 3 scans for template merge…');

            function captureOne(stepIndex) {
                if (!capturing) return Promise.reject(new Error('Scan cancelled.'));
                setStepState(stepIndex, stepIndex);
                setGuidance('<strong>Scan ' + (stepIndex + 1) + ' of 3:</strong> Place the same finger flat on the scanner glass…', 'primary');

                return session.waitForFingerCapture({
                    minQuality: 25,
                    timeoutMs: 30000,
                    onFrame: function (frame) {
                        usb.renderGrayscaleToCanvas(canvasEl, frame.grayscale, frame.width, frame.height);
                        updateQuality(frame.quality);
                    }
                }).then(function (frame) {
                    setGuidance('Extracting template for scan ' + (stepIndex + 1) + ' of 3…', 'info');
                    return request(cfg.extractUrl, {
                        method: 'POST',
                        body: {
                            image_base64: frame.imageBase64,
                            width: frame.width,
                            height: frame.height
                        }
                    }).catch(function () {
                        setGuidance('Scan ' + (stepIndex + 1) + ' was too faint — lift and press firmly again…', 'warning');
                        return session.waitForFingerLift({ timeoutMs: 4000 }).then(function () {
                            return captureOne(stepIndex);
                        });
                    });
                }).then(function (res) {
                    if (!res || !res.template) return;
                    stepTemplates.push(res.template);
                    if (sdkInput && res.sdk_version) sdkInput.value = res.sdk_version;
                    setStepState(stepIndex + 1, stepIndex + 1);

                    if (stepIndex < 2) {
                        setGuidance('<strong>Scan ' + (stepIndex + 1) + ' captured!</strong> Lift your finger briefly, then place it again for scan ' + (stepIndex + 2) + '…', 'success');
                        return session.waitForFingerLift({
                            timeoutMs: 6000,
                            onFrame: function (frame) {
                                usb.renderGrayscaleToCanvas(canvasEl, frame.grayscale, frame.width, frame.height);
                            }
                        }).then(function () {
                            return captureOne(stepIndex + 1);
                        });
                    }
                });
            }

            captureOne(0).then(function () {
                setGuidance('Merging 3 scans into an encrypted template…', 'info');
                return request(cfg.mergeUrl, {
                    method: 'POST',
                    body: { templates: stepTemplates }
                });
            }).then(function (merged) {
                capturing = false;
                if (tplInput) tplInput.value = merged.template;
                if (stageEl) stageEl.classList.remove('is-active');
                if (cancelBtn) cancelBtn.classList.add('d-none');
                if (resetBtn) resetBtn.classList.remove('d-none');
                if (startBtn) startBtn.disabled = false;
                setUsbUiStatus('connected', 'Saving enrolled fingerprint…');
                setGuidance('<strong>All 3 scans merged!</strong> Saving enrolled template…', 'info');
                return saveEnrolledTemplate(merged.template, sdkInput ? sdkInput.value : '10.0').catch(function (saveErr) {
                    setUsbUiStatus('connected', 'Ready — click Save Enrolled Template to retry.');
                    setGuidance('All 3 scans merged, but auto-save failed: ' + (saveErr.message || 'error') + '. Click <strong>Save Enrolled Template</strong> below.', 'warning');
                    showMessage(saveErr.message || 'Unable to enroll fingerprint.', true);
                });
            }).catch(function (err) {
                capturing = false;
                if (stageEl) stageEl.classList.remove('is-active');
                if (cancelBtn) cancelBtn.classList.add('d-none');
                if (resetBtn) resetBtn.classList.remove('d-none');
                if (startBtn) startBtn.disabled = !(session && session.device);
                if (session && session.device) {
                    setUsbUiStatus('connected', 'Connected — ready to retry.');
                }
                setGuidance(err.message || 'Capture stopped.', 'warning');
            });
        }

        if (detectBtn) {
            detectBtn.addEventListener('click', function () {
                if (!session) return;
                clearMessage();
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

        if (startBtn) startBtn.addEventListener('click', runThreeStepCapture);
        if (cancelBtn) {
            cancelBtn.addEventListener('click', function () {
                capturing = false;
                if (session) session.stopPolling();
            });
        }
        if (resetBtn) resetBtn.addEventListener('click', resetEnrollmentWizard);

        function showModal() {
            if (window.bootstrap && window.bootstrap.Modal && typeof window.bootstrap.Modal.getOrCreateInstance === 'function') {
                window.bootstrap.Modal.getOrCreateInstance(modalEl).show();
            } else if (window.jQuery && typeof window.jQuery(modalEl).modal === 'function') {
                window.jQuery(modalEl).modal('show');
            }
        }

        function hideModal() {
            if (window.bootstrap && window.bootstrap.Modal && typeof window.bootstrap.Modal.getInstance === 'function') {
                var inst = window.bootstrap.Modal.getInstance(modalEl);
                if (inst) inst.hide();
            } else if (window.jQuery && typeof window.jQuery(modalEl).modal === 'function') {
                window.jQuery(modalEl).modal('hide');
            }
        }

        if (enrollBtn && modalEl) {
            enrollBtn.addEventListener('click', function () {
                activeStaffId = cfg.staffId || null;
                activeEnrollUrl = cfg.enrollUrl || '';
                resetEnrollmentWizard();
                initDeviceCheck();
                showModal();
            });
        }

        function escapeHtml(s) {
            return String(s == null ? '' : s)
                .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;').replace(/'/g, '&#39;');
        }

        function loadHubDirectory() {
            if (!hubBody || !cfg.staffListUrl) return;
            var q = hubSearchInput ? hubSearchInput.value.trim() : '';
            var url = cfg.staffListUrl + '?status=' + encodeURIComponent(hubFilter) + (q ? '&q=' + encodeURIComponent(q) : '');
            hubBody.innerHTML = '<tr><td colspan="6" class="att-empty">Loading…</td></tr>';
            request(url).then(function (res) {
                var list = res.data || [];
                if (!list.length) {
                    hubBody.innerHTML = '<tr><td colspan="6" class="att-empty">No matching staff found.</td></tr>';
                    return;
                }
                hubBody.innerHTML = list.map(function (item) {
                    var statusBadge = item.enrolled
                        ? '<span class="badge bg-success text-white">Enrolled</span>'
                        : '<span class="badge bg-warning text-dark">Pending</span>';
                    var meta = item.enrolled
                        ? escapeHtml((item.sdk_version ? 'SDK ' + item.sdk_version : '') + (item.enrolled_at ? ' · ' + item.enrolled_at : ''))
                        : '—';
                    var btns = '<button type="button" class="btn btn-sm ' + (item.enrolled ? 'btn-outline-primary' : 'btn-primary') + ' js-bio-hub-enroll mr-1" data-id="' + item.id + '" data-name="' + escapeHtml(item.name) + '"><i class="mdi mdi-fingerprint mr-1"></i>' + (item.enrolled ? 'Re-enroll' : 'Enroll (USB)') + '</button>';
                    if (item.enrolled) {
                        btns += '<button type="button" class="btn btn-sm btn-outline-danger js-bio-hub-remove mr-1" data-id="' + item.id + '" data-name="' + escapeHtml(item.name) + '">Remove</button>';
                    }
                    btns += '<a href="' + escapeHtml(item.profile_url) + '" class="btn btn-sm btn-outline-secondary">Profile</a>';
                    return '<tr>'
                        + '<td class="fw-semibold">' + escapeHtml(item.name) + '</td>'
                        + '<td>' + escapeHtml(item.employee_id) + '</td>'
                        + '<td>' + escapeHtml(item.unit) + '</td>'
                        + '<td>' + statusBadge + '</td>'
                        + '<td class="small text-muted">' + meta + '</td>'
                        + '<td>' + btns + '</td>'
                        + '</tr>';
                }).join('');
            }).catch(function (err) {
                hubBody.innerHTML = '<tr><td colspan="6" class="att-empty text-danger">' + escapeHtml(err.message || 'Unable to load staff.') + '</td></tr>';
            });
        }

        if (hubBody) {
            hubBody.addEventListener('click', function (ev) {
                var enrollTarget = ev.target.closest('.js-bio-hub-enroll');
                if (enrollTarget && modalEl) {
                    activeStaffId = parseInt(enrollTarget.getAttribute('data-id'), 10);
                    activeEnrollUrl = resolveStaffUrl(cfg.enrollUrlTemplate, activeStaffId);
                    var sName = enrollTarget.getAttribute('data-name') || 'Staff Member';
                    if (modalTitleEl) modalTitleEl.textContent = 'Enroll Fingerprint — ' + sName;
                    resetEnrollmentWizard();
                    initDeviceCheck();
                    showModal();
                    return;
                }
                var removeTarget = ev.target.closest('.js-bio-hub-remove');
                if (removeTarget) {
                    var remId = parseInt(removeTarget.getAttribute('data-id'), 10);
                    var remName = removeTarget.getAttribute('data-name') || 'this staff member';
                    if (!window.confirm('Remove enrolled fingerprint for ' + remName + '?')) return;
                    request(resolveStaffUrl(cfg.removeUrlTemplate, remId), { method: 'DELETE' }).then(function () {
                        loadHubDirectory();
                    }).catch(function (err) {
                        window.alert(err.message || 'Unable to remove fingerprint.');
                    });
                }
            });

            if (hubSearchBtn) hubSearchBtn.addEventListener('click', loadHubDirectory);
            if (hubSearchInput) {
                hubSearchInput.addEventListener('keydown', function (ev) {
                    if (ev.key === 'Enter') { ev.preventDefault(); loadHubDirectory(); }
                });
            }
            hubFilterBtns.forEach(function (btn) {
                btn.addEventListener('click', function () {
                    hubFilterBtns.forEach(function (b) { b.classList.remove('active'); });
                    btn.classList.add('active');
                    hubFilter = btn.getAttribute('data-bio-filter') || 'all';
                    loadHubDirectory();
                });
            });
            loadHubDirectory();
        }

        if (modalEl) {
            var onHidden = function () {
                capturing = false;
                if (session) session.stopPolling();
            };
            modalEl.addEventListener('hidden.bs.modal', onHidden);
            if (window.jQuery) {
                window.jQuery(modalEl).on('hidden.bs.modal', onHidden);
            }
            modalEl.querySelectorAll('[data-dismiss="modal"], [data-bs-dismiss="modal"]').forEach(function (closeBtn) {
                closeBtn.addEventListener('click', hideModal);
            });
        }

        if (form) {
            form.addEventListener('submit', function (event) {
                event.preventDefault();
                var tpl = tplInput ? tplInput.value.trim() : '';
                if (!tpl) {
                    showMessage('Complete the 3-step USB scan (or paste a valid base64 template in Manual Fallback) before saving.', true);
                    return;
                }
                saveEnrolledTemplate(tpl, sdkInput ? sdkInput.value : '10.0').catch(function (error) {
                    showMessage(error.message || 'Unable to enroll fingerprint.', true);
                });
            });
        }

        if (removeBtn) {
            removeBtn.addEventListener('click', function () {
                if (!window.confirm('Remove this staff member’s enrolled fingerprint? They will need re-enrollment to use fingerprint clocking.')) {
                    return;
                }
                request(cfg.removeUrl, { method: 'DELETE' }).then(function (result) {
                    window.alert(result.message || 'Fingerprint removed.');
                    window.location.reload();
                }).catch(function (error) {
                    window.alert(error.message || 'Unable to remove fingerprint.');
                });
            });
        }
    });
})();
