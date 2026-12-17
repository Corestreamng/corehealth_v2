/* Staff profile Biometrics tab — enroll / remove fingerprint templates via HR attendance endpoints. */
(function () {
    'use strict';

    var cfg = window.STAFF_BIOMETRICS_CONFIG || {};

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

    document.addEventListener('DOMContentLoaded', function () {
        var enrollBtn = document.getElementById('staff-biometrics-enroll');
        var removeBtn = document.getElementById('staff-biometrics-remove');
        var form = document.getElementById('staff-biometric-form');
        var modalEl = document.getElementById('staff-biometric-modal');

        if (enrollBtn && modalEl && window.bootstrap) {
            enrollBtn.addEventListener('click', function () {
                window.bootstrap.Modal.getOrCreateInstance(modalEl).show();
            });
        }

        if (form) {
            form.addEventListener('submit', function (event) {
                event.preventDefault();
                var fd = new FormData(form);
                request(cfg.enrollUrl, {
                    method: 'POST',
                    body: {
                        template: fd.get('template'),
                        sdk_version: fd.get('sdk_version')
                    }
                }).then(function (result) {
                    showMessage(result.message || 'Fingerprint enrolled.', false);
                    window.setTimeout(function () { window.location.reload(); }, 500);
                }).catch(function (error) {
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
