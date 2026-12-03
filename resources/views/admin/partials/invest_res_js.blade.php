{{--
    Shared Investigation Result Entry JavaScript Module

    Include this partial in any blade view that needs result entry/edit functionality.
    The investResModal partial must also be included in the same view.

    Required variables (pass via @include):
        $resultEntryConfig  - array with keys:
            'getRequestUrl'     => base URL pattern for fetching a request (use {id} placeholder)
            'getAttachmentsUrl' => base URL pattern for fetching attachments (use {id} placeholder)
            'onSaveSuccess'     => JS callback name to call after successful save (optional)
--}}

@php
    $currUser = Auth::user();
    $currStaff = $currUser ? ($currUser->staff_profile ?? $currUser->staff) : null;
    $currUserName = $currUser ? userfullname($currUser->id) : '';
    $currUserCadre = $currStaff
        ? ($currStaff->specialization?->name ?: ($currStaff->cadre?->name ?: ($currStaff->job_title ?: '')))
        : '';
    $labRequiresApproval = (bool) appsettings('lab_results_require_approval');
    $imagingRequiresApproval = (bool) appsettings('imaging_results_require_approval');
@endphp

<script>
window.INVEST_RES_CONFIG = {
    currentUserName: @json($currUserName),
    currentUserCadre: @json($currUserCadre),
    labRequiresApproval: {{ $labRequiresApproval ? 'true' : 'false' }},
    imagingRequiresApproval: {{ $imagingRequiresApproval ? 'true' : 'false' }},
};

/**
 * InvestResultEntry – shared module for lab / imaging result entry & editing.
 * Works with V1 (CKEditor WYSIWYG) and V2 (structured JSON) templates.
 */
window.InvestResultEntry = (function() {

    /**
     * Open the result entry modal for a new result.
     * @param {number} requestId   - The lab/imaging service request ID
     * @param {string} fetchUrl    - Full URL to GET the request data
     * @param {string} attachUrl   - Full URL to GET attachments (with {id} replaced)
     * @param {string} [saveUrl]   - Optional URL to override the form action (for multi-context pages)
     * @param {string} [entrySource] - Optional entry context (e.g. 'doctor_encounter', 'nursing', 'lab_workbench')
     */
    function enterResult(requestId, fetchUrl, attachUrl, saveUrl, entrySource) {
        $.ajax({
            url: fetchUrl,
            method: 'GET',
            success: function(request) {
                _setResTempInModal(request, attachUrl);
                if (saveUrl) {
                    $('#investResForm').attr('action', saveUrl);
                }
                var source = entrySource || window.INVEST_RES_SOURCE || 'workbench';
                $('#invest_res_entry_source').val(source);
                $('#investResModal').modal('show');
            },
            error: function(xhr) {
                toastr.error('Error loading request: ' + (xhr.responseJSON?.message || 'Unknown error'));
            }
        });
    }

    /**
     * Open the result entry modal in edit mode.
     * @param {number} requestId   - The lab/imaging service request ID
     * @param {string} fetchUrl    - Full URL to GET the request data
     * @param {string} attachUrl   - Full URL to GET attachments
     * @param {string} [saveUrl]   - Optional URL to override the form action (for multi-context pages)
     * @param {string} [entrySource] - Optional entry context (e.g. 'doctor_encounter', 'nursing', 'lab_workbench')
     */
    function editResult(requestId, fetchUrl, attachUrl, saveUrl, entrySource) {
        $.ajax({
            url: fetchUrl,
            method: 'GET',
            success: function(request) {
                _setResTempInModal(request, attachUrl);
                if (saveUrl) {
                    $('#investResForm').attr('action', saveUrl);
                }
                var source = entrySource || window.INVEST_RES_SOURCE || 'workbench';
                $('#invest_res_entry_source').val(source);
                // Set Edit Mode UI
                $('#invest_res_is_edit').val(1);
                let editLabBadge = request.lab_number ? ' <span class="badge bg-info text-white ms-2"><i class="mdi mdi-tag-text"></i> Lab# ' + request.lab_number + '</span>' : '';
                $('#investResModalLabel').html('Edit Result (<span id="invest_res_service_name_edit">' + (request.service ? request.service.name : '') + '</span>)' + editLabBadge);
                $('#investResForm button[type="submit"]').html('<i class="mdi mdi-content-save"></i> Update Result');
                $('#investResModal').modal('show');
            },
            error: function(xhr) {
                toastr.error('Error loading request: ' + (xhr.responseJSON?.message || 'Unknown error'));
            }
        });
    }

    // Store current request context for V1/V2 switching
    var _currentRequest = null;
    var _currentV2Structure = null;
    var _currentV2ExistingData = null;
    var _hasV2Template = false;
    var _currentNhmisMapping = null;
    var _nhmisTrackingEnabled = {{ (appsettings('enable_nhmis_results_tracking') ?? true) ? 'true' : 'false' }};

    /**
     * Populate the modal with request data and template.
     */
    function _setResTempInModal(request, attachUrl) {
        $('#investResModal').find('form').trigger('reset');
        $('#invest_res_service_name').text(request.service ? request.service.name : '');
        $('#invest_res_entry_id').val(request.id);
        $('#invest_res_is_edit').val(0);
        $('#invest_res_entry_source').val(window.INVEST_RES_SOURCE || 'workbench');
        $('#deleted_attachments').val('[]');
        $('#existing_attachments_container').hide();
        $('#existing_attachments_list').html('');

        // Reset title back to default
        let labNumberBadge = request.lab_number ? ' <span class="badge bg-info text-white ms-2"><i class="mdi mdi-tag-text"></i> Lab# ' + request.lab_number + '</span>' : '';
        $('#investResModalLabel').html('Enter Result (<span id="invest_res_service_name">' + (request.service ? request.service.name : '') + '</span>)' + labNumberBadge);
        $('#investResForm button[type="submit"]').html('<i class="mdi mdi-content-save"></i> Save Result');

        // Store context for version switching
        _currentRequest = request;
        _currentV2Structure = null;
        _currentV2ExistingData = null;
        _hasV2Template = false;
        _currentNhmisMapping = null;

        // Parse V2 structure whenever present on the service (even if default is V1)
        if (request.service && request.service.template_structure) {
            let structure = request.service.template_structure;
            if (typeof structure === 'string') {
                try { structure = JSON.parse(structure); } catch (e) { structure = null; }
            }
            if (structure && Array.isArray(structure.parameters) && structure.parameters.length > 0) {
                _currentV2Structure = structure;
                _hasV2Template = true;
                if (request.result_data) {
                    try {
                        _currentV2ExistingData = typeof request.result_data === 'string' ? JSON.parse(request.result_data) : request.result_data;
                    } catch (e) { _currentV2ExistingData = null; }
                }
            }
        }

        // Determine entry mode: preserve saved result format when editing, else respect service default
        const hasSavedV2Data = _currentV2ExistingData && typeof _currentV2ExistingData === 'object' && Object.keys(_currentV2ExistingData).length > 0;
        const hasSavedV1Text = typeof request.result === 'string' && request.result.trim() !== '';
        let isV2 = false;
        if (hasSavedV2Data && _hasV2Template) {
            isV2 = true;
        } else if (hasSavedV1Text && !hasSavedV2Data) {
            isV2 = false;
        } else {
            isV2 = _hasV2Template && Boolean(request.service && Number(request.service.template_version) === 2);
        }

        // Show/hide the V1/V2 toggle based on whether a V2 template exists
        _setupVersionToggle(isV2);

        if (isV2) {
            _loadV2Template(_currentV2Structure, _currentV2ExistingData);
        } else {
            let content = request.result || (request.service ? request.service.template_body : '');
            _loadV1Template(content);
        }

        // Load existing attachments
        if (attachUrl) {
            _loadExistingAttachments(attachUrl);
        }

        // Load NHMIS Outcome delegation & setup real-time auto-sense bar
        _setupNhmisOutcome(request);

        // Load Attestation & Signatures (Entered By on Left, Approved By on Right)
        _setupSignaturesAndAttestation(request);
    }

    /**
     * Show/hide the version toggle and set the default selection.
     */
    function _setupVersionToggle(isV2Active) {
        if (_hasV2Template) {
            $('#template_version_toggle_container').show();
            $('#toggle_v2').prop('checked', !!isV2Active);
            $('#toggle_v1').prop('checked', !isV2Active);
        } else {
            $('#template_version_toggle_container').hide();
            $('#toggle_v1').prop('checked', true);
        }
    }

    /**
     * Switch between V1 and V2 template mode (called by toggle radio buttons).
     */
    function switchTemplateVersion(version) {
        if (version === '1' || version === 1) {
            let content = '';
            if (_currentRequest) {
                content = _currentRequest.result || (_currentRequest.service ? _currentRequest.service.template_body : '');
            }
            _loadV1Template(content);
        } else if (version === '2' || version === 2) {
            if (_currentV2Structure) {
                _loadV2Template(_currentV2Structure, _currentV2ExistingData);
            }
        }
    }

    /**
     * Load V1 (CKEditor WYSIWYG) template into the modal.
     */
    function _loadV1Template(template) {
        $('#invest_res_template_version').val('1');
        $('#v1_template_container').show();
        $('#v2_template_container').hide();
        $('#v1_template_selector_container').show();
        $('#toggle_v1').prop('checked', true);

        if (template && typeof template === 'string') {
            template = template.replace(/contenteditable="false"/g, 'contenteditable="true"');
            template = template.replace(/contenteditable='false'/g, "contenteditable='true'");
        }

        if (!window.investResEditor) {
            ClassicEditor
                .create(document.querySelector('#invest_res_template_editor'), {
                    toolbar: {
                        items: [
                            'undo', 'redo',
                            '|', 'heading',
                            '|', 'bold', 'italic',
                            '|', 'link', 'insertTable',
                            '|', 'bulletedList', 'numberedList', 'outdent', 'indent'
                        ]
                    }
                })
                .then(editor => {
                    window.investResEditor = editor;
                    editor.setData(template || '');
                    editor.model.document.on('change:data', () => {
                        if ($('#nhmis_outcome_container').is(':visible') && _currentNhmisMapping) {
                            _triggerAutoSense(editor.getData(), _currentNhmisMapping);
                        }
                    });
                })
                .catch(err => {
                    console.error(err);
                });
        } else {
            window.investResEditor.setData(template || '');
            if ($('#nhmis_outcome_container').is(':visible') && _currentNhmisMapping) {
                _triggerAutoSense(template || '', _currentNhmisMapping);
            }
        }
    }

    /**
     * Load V2 (structured JSON) template form into the modal.
     */
    function _loadV2Template(template, existingData) {
        $('#invest_res_template_version').val('2');
        $('#v1_template_container').hide();
        $('#v1_template_selector_container').hide();
        $('#v2_template_container').show();
        $('#toggle_v2').prop('checked', true);

        let formHtml = '<div class="v2-result-form">';
        formHtml += '<h6 class="mb-3">' + (template.template_name || 'Result Entry') + '</h6>';

        let parameters = template.parameters ? template.parameters.sort((a, b) => a.order - b.order) : [];

        parameters.forEach(param => {
            if (param.show_in_report === false) return;

            formHtml += '<div class="form-group row">';
            formHtml += '<label class="col-md-4 col-form-label">';
            formHtml += param.name;
            if (param.unit) {
                formHtml += ' <small class="text-muted">(' + param.unit + ')</small>';
            }
            if (param.required) {
                formHtml += ' <span class="text-danger">*</span>';
            }
            formHtml += '</label>';
            formHtml += '<div class="col-md-8">';

            let fieldId = 'param_' + param.id;
            let value = '';
            if (existingData && existingData[param.id]) {
                if (typeof existingData[param.id] === 'object' && existingData[param.id] !== null && existingData[param.id].hasOwnProperty('value')) {
                    value = existingData[param.id].value;
                } else {
                    value = existingData[param.id];
                }
            }
            if (value === null || value === undefined) value = '';

            if (param.type === 'string') {
                formHtml += '<input type="text" class="form-control v2-param-field" ';
                formHtml += 'data-param-id="' + param.id + '" data-param-type="' + param.type + '" ';
                formHtml += 'id="' + fieldId + '" value="' + value + '" ';
                if (param.required) formHtml += 'required ';
                formHtml += 'placeholder="Enter ' + param.name + '">';

            } else if (param.type === 'integer') {
                formHtml += '<input type="number" step="1" class="form-control v2-param-field" ';
                formHtml += 'data-param-id="' + param.id + '" data-param-type="' + param.type + '" ';
                if (param.reference_range) {
                    formHtml += 'data-ref-min="' + (param.reference_range.min || '') + '" ';
                    formHtml += 'data-ref-max="' + (param.reference_range.max || '') + '" ';
                }
                formHtml += 'id="' + fieldId + '" value="' + value + '" ';
                if (param.required) formHtml += 'required ';
                formHtml += 'placeholder="Enter ' + param.name + '">';

            } else if (param.type === 'float') {
                formHtml += '<input type="number" step="0.01" class="form-control v2-param-field" ';
                formHtml += 'data-param-id="' + param.id + '" data-param-type="' + param.type + '" ';
                if (param.reference_range) {
                    formHtml += 'data-ref-min="' + (param.reference_range.min || '') + '" ';
                    formHtml += 'data-ref-max="' + (param.reference_range.max || '') + '" ';
                }
                formHtml += 'id="' + fieldId + '" value="' + value + '" ';
                if (param.required) formHtml += 'required ';
                formHtml += 'placeholder="Enter ' + param.name + '">';

            } else if (param.type === 'boolean') {
                formHtml += '<select class="form-control v2-param-field" ';
                formHtml += 'data-param-id="' + param.id + '" data-param-type="' + param.type + '" ';
                if (param.reference_range && param.reference_range.reference_value !== undefined) {
                    formHtml += 'data-ref-value="' + param.reference_range.reference_value + '" ';
                }
                formHtml += 'id="' + fieldId + '" ';
                if (param.required) formHtml += 'required ';
                formHtml += '>';
                formHtml += '<option value="">Select</option>';
                formHtml += '<option value="true" ' + (value === true || value === 'true' ? 'selected' : '') + '>Yes/Positive</option>';
                formHtml += '<option value="false" ' + (value === false || value === 'false' ? 'selected' : '') + '>No/Negative</option>';
                formHtml += '</select>';

            } else if (param.type === 'enum') {
                formHtml += '<select class="form-control v2-param-field" ';
                formHtml += 'data-param-id="' + param.id + '" data-param-type="' + param.type + '" ';
                if (param.reference_range && param.reference_range.reference_value) {
                    formHtml += 'data-ref-value="' + param.reference_range.reference_value + '" ';
                }
                formHtml += 'id="' + fieldId + '" ';
                if (param.required) formHtml += 'required ';
                formHtml += '>';
                formHtml += '<option value="">Select</option>';
                if (param.options) {
                    param.options.forEach(opt => {
                        let optVal = typeof opt === 'object' ? opt.value : opt;
                        let optLabel = typeof opt === 'object' ? opt.label : opt;
                        formHtml += '<option value="' + optVal + '" ' + (value === optVal ? 'selected' : '') + '>' + optLabel + '</option>';
                    });
                }
                formHtml += '</select>';

            } else if (param.type === 'long_text') {
                formHtml += '<textarea class="form-control v2-param-field" ';
                formHtml += 'data-param-id="' + param.id + '" data-param-type="' + param.type + '" ';
                formHtml += 'id="' + fieldId + '" rows="3" ';
                if (param.required) formHtml += 'required ';
                formHtml += 'placeholder="Enter ' + param.name + '">' + value + '</textarea>';
            }

            // Reference range info
            if (param.reference_range) {
                formHtml += '<small class="form-text text-muted">';
                if (param.type === 'integer' || param.type === 'float') {
                    if (param.reference_range.min !== null && param.reference_range.max !== null) {
                        formHtml += 'Normal range: ' + param.reference_range.min + ' - ' + param.reference_range.max;
                    }
                } else if (param.type === 'boolean' && param.reference_range.reference_value !== undefined) {
                    formHtml += 'Normal: ' + (param.reference_range.reference_value ? 'Yes/Positive' : 'No/Negative');
                } else if (param.type === 'enum' && param.reference_range.reference_value) {
                    formHtml += 'Normal: ' + param.reference_range.reference_value;
                } else if (param.reference_range.text) {
                    formHtml += param.reference_range.text;
                }
                formHtml += '</small>';
            }

            // Status indicator
            formHtml += '<div class="mt-1"><span class="param-status" id="status_' + param.id + '"></span></div>';
            formHtml += '</div>';
            formHtml += '</div>';
        });

        formHtml += '</div>';
        $('#v2_form_fields').html(formHtml);

        $('.v2-param-field').on('blur change input', function() {
            _updateParameterStatus($(this));
            if ($('#nhmis_outcome_container').is(':visible') && _currentNhmisMapping) {
                var allVals = '';
                $('.v2-param-field').each(function() {
                    allVals += ' ' + ($(this).val() || '');
                });
                _triggerAutoSense(allVals, _currentNhmisMapping);
            }
        });

        $('.v2-param-field').each(function() {
            if ($(this).val()) {
                _updateParameterStatus($(this));
            }
        });

        if ($('#nhmis_outcome_container').is(':visible') && _currentNhmisMapping) {
            var initialVals = '';
            $('.v2-param-field').each(function() {
                initialVals += ' ' + ($(this).val() || '');
            });
            _triggerAutoSense(initialVals, _currentNhmisMapping);
        }
    }

    /**
     * Update Normal/High/Low/Abnormal badge for a V2 parameter field.
     */
    function _updateParameterStatus($field) {
        let paramId = $field.data('param-id');
        let paramType = $field.data('param-type');
        let value = $field.val();
        let $statusSpan = $('#status_' + paramId);

        if (!value || value === '') {
            $statusSpan.html('');
            return;
        }

        let status = '';
        let statusClass = '';

        if (paramType === 'integer' || paramType === 'float') {
            let numValue = parseFloat(value);
            let min = $field.data('ref-min');
            let max = $field.data('ref-max');

            if (min !== undefined && max !== undefined && min !== '' && max !== '') {
                if (numValue < min) {
                    status = 'Low';
                    statusClass = 'badge-warning';
                } else if (numValue> max) {
                    status = 'High';
                    statusClass = 'badge-danger';
                } else {
                    status = 'Normal';
                    statusClass = 'badge-success';
                }
            }
        } else if (paramType === 'boolean') {
            let refValue = $field.data('ref-value');
            if (refValue !== undefined) {
                let boolValue = value === 'true';
                let refBool = refValue === true || refValue === 'true';
                if (boolValue === refBool) {
                    status = 'Normal';
                    statusClass = 'badge-success';
                } else {
                    status = 'Abnormal';
                    statusClass = 'badge-warning';
                }
            }
        } else if (paramType === 'enum') {
            let refValue = $field.data('ref-value');
            if (refValue) {
                if (value === refValue) {
                    status = 'Normal';
                    statusClass = 'badge-success';
                } else {
                    status = 'Abnormal';
                    statusClass = 'badge-warning';
                }
            }
        }

        if (status) {
            $statusSpan.html('<span class="badge ' + statusClass + '">' + status + '</span>');
        } else {
            $statusSpan.html('');
        }
    }

    /**
     * Load existing attachments for a request.
     */
    function _loadExistingAttachments(attachUrl) {
        const container = $('#existing_attachments_list');
        const wrapper = $('#existing_attachments_container');
        container.empty();
        wrapper.hide();

        $.ajax({
            url: attachUrl,
            method: 'GET',
            success: function(attachments) {
                if (attachments && attachments.length> 0) {
                    wrapper.show();
                    attachments.forEach(att => {
                        const attDiv = $('<div>').addClass('attachment-item mb-2 d-flex justify-content-between align-items-center');
                        const link = $('<a>').attr('href', att.url).attr('target', '_blank').text(att.filename);
                        const deleteBtn = $('<button>')
                            .addClass('btn btn-sm btn-danger')
                            .html('<i class="fa fa-trash"></i>')
                            .on('click', function() {
                                _markAttachmentForDeletion(att.id);
                                attDiv.remove();
                                if (container.children().length === 0) {
                                    wrapper.hide();
                                }
                            });
                        attDiv.append(link).append(deleteBtn);
                        container.append(attDiv);
                    });
                }
            }
        });
    }

    function _markAttachmentForDeletion(attachmentId) {
        const current = $('#deleted_attachments').val();
        const deleted = current ? JSON.parse(current) : [];
        deleted.push(attachmentId);
        $('#deleted_attachments').val(JSON.stringify(deleted));
    }

    /**
     * Copy template data from editors/inputs to hidden form fields before submit.
     * Must be called before the form is submitted.
     */
    function copyResTemplateToField() {
        let version = $('#invest_res_template_version').val();

        if (version === '2') {
            let data = {};
            $('.v2-param-field').each(function() {
                let paramId = $(this).data('param-id');
                let paramType = $(this).data('param-type');
                let value = $(this).val();

                if (paramType === 'integer') {
                    data[paramId] = value ? parseInt(value) : null;
                } else if (paramType === 'float') {
                    data[paramId] = value ? parseFloat(value) : null;
                } else if (paramType === 'boolean') {
                    data[paramId] = value === 'true' ? true : (value === 'false' ? false : null);
                } else {
                    data[paramId] = value || null;
                }
            });

            $('#invest_res_template_data').val(JSON.stringify(data));
            $('#invest_res_template_submited').val('<p>Structured result data (V2 template)</p>');
        } else {
            if (window.investResEditor) {
                $('#invest_res_template_submited').val(window.investResEditor.getData());
            }
        }
        return true;
    }

    /**
     * Bind the form submit handler.
     * @param {Function|null} onSuccess - Optional callback after successful save
     */
    function bindFormSubmit(onSuccess) {
        $('#investResForm').off('submit').on('submit', function(e) {
            e.preventDefault();
            copyResTemplateToField();

            // Frictionless validation: if mapped to NHMIS indicator, outcome selection is required
            if ($('#nhmis_outcome_container').is(':visible') && _currentNhmisMapping && _currentNhmisMapping.is_mapped) {
                var outcomeVal = $('#nhmis_outcome').val();
                if (!outcomeVal || outcomeVal.trim() === '') {
                    toastr.warning('Please select an NHMIS clinical outcome before saving.');
                    $('#nhmis_outcome_container').addClass('has-error');
                    $('#nhmis_outcome_validation_hint').slideDown(150);
                    var containerEl = document.getElementById('nhmis_outcome_container');
                    if (containerEl && typeof containerEl.scrollIntoView === 'function') {
                        containerEl.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
                    }
                    return false;
                }
            }

            // Attestation Validation: Entered By Specialization / Cadre is required
            var enteredDesig = ($('#entered_by_designation').val() || '').trim();
            if (!enteredDesig) {
                toastr.warning('Please specify your Specialization / Cadre under Entered By.');
                $('#entered_by_designation').focus();
                return false;
            }

            // Attestation Validation: If approval gate is disabled, Approver Name & Designation are mandatory
            var isApprovalDisabled = $('#manual_approval_fields').is(':visible');
            if (isApprovalDisabled) {
                var approverName = ($('#approved_by_name').val() || '').trim();
                var approverDesig = ($('#approved_by_designation').val() || '').trim();
                if (!approverName) {
                    toastr.warning('Approver Name is required when approval workflow is disabled.');
                    $('#approved_by_name').focus();
                    return false;
                }
                if (!approverDesig) {
                    toastr.warning('Approver Designation / Cadre is required when approval workflow is disabled.');
                    $('#approved_by_designation').focus();
                    return false;
                }
            }

            const formData = new FormData(this);
            const $submitBtn = $(this).find('button[type="submit"]');
            const originalBtnHtml = $submitBtn.html();
            $submitBtn.prop('disabled', true).html('<i class="mdi mdi-loading mdi-spin"></i> Saving...');

            $.ajax({
                url: $(this).attr('action'),
                method: 'POST',
                data: formData,
                processData: false,
                contentType: false,
                success: function(response) {
                    toastr.success('Result saved successfully!');
                    $('#investResModal').modal('hide');
                    if (typeof onSuccess === 'function') {
                        onSuccess(response);
                    }
                },
                error: function(xhr) {
                    var errorMsg = 'Unknown error';
                    if (xhr.responseJSON) {
                        if (xhr.responseJSON.errors) {
                            // Laravel 422 validation: show first error per field
                            var msgs = [];
                            $.each(xhr.responseJSON.errors, function(field, errs) {
                                msgs.push(errs[0]);
                            });
                            errorMsg = msgs.join(' | ');
                        } else if (xhr.responseJSON.message) {
                            errorMsg = xhr.responseJSON.message;
                        }
                    }
                    toastr.error(errorMsg);
                },
                complete: function() {
                    $submitBtn.prop('disabled', false).html(originalBtnHtml);
                }
            });
        });
    }

    /**
     * Attestation & Signatures Setup (Entered By on Left, Approved By on Right)
     */
    function _setupSignaturesAndAttestation(request) {
        var cfg = window.INVEST_RES_CONFIG || {};

        // Detect if this request is imaging or lab
        var formAction = $('#investResForm').attr('action') || '';
        var isImaging = (request.request_type === 'imaging')
            || (formAction.indexOf('imaging') !== -1)
            || (request.service && request.service.category && String(request.service.category).toLowerCase().indexOf('imaging') !== -1);

        // Check if approval workflow is enabled
        var requiresApproval = false;
        if (typeof request.requires_approval !== 'undefined') {
            requiresApproval = !!request.requires_approval;
        } else if (isImaging) {
            requiresApproval = !!cfg.imagingRequiresApproval;
        } else {
            requiresApproval = !!cfg.labRequiresApproval;
        }

        // 1. Setup "Entered By" (Left column)
        var defaultEnteredByName = cfg.currentUserName || '';
        var defaultCadre = cfg.currentUserCadre || (isImaging ? 'Radiologist / Imaging Technician' : 'Medical Laboratory Scientist');

        $('#entered_by_name').val(request.entered_by_name || defaultEnteredByName);
        $('#entered_by_designation').val(request.entered_by_designation || defaultCadre);

        // 2. Setup "Approved By" (Right column)
        if (requiresApproval) {
            // Approval workflow enabled: will route to approval queue
            $('#manual_approval_fields').hide();
            $('#workflow_approval_notice').show();
            $('#approved_by_name').prop('required', false);
            $('#approved_by_designation').prop('required', false);
            $('#approval_status_badge')
                .removeClass('bg-secondary bg-warning')
                .addClass('bg-purple text-white')
                .html('<i class="mdi mdi-shield-check"></i> Approval Gate: Enabled');
        } else {
            // Approval workflow disabled: manual typing is mandatory
            $('#manual_approval_fields').show();
            $('#workflow_approval_notice').hide();
            $('#approved_by_name').prop('required', true).val(request.approved_by_name || '');
            $('#approved_by_designation').prop('required', true).val(request.approved_by_designation || '');
            $('#approval_status_badge')
                .removeClass('bg-purple')
                .addClass('bg-secondary text-white')
                .html('<i class="mdi mdi-shield-off"></i> Approval Gate: Disabled');
        }
    }

    /**
     * NHMIS Clinical Outcome Auto-Sense Module
     */
    function _setupNhmisOutcome(request) {
        $('#nhmis_outcome_container').hide();
        $('#nhmis_outcome_pills').empty();
        $('#nhmis_outcome_select').empty().html('<option value="">-- Choose Outcome --</option>');
        $('#nhmis_outcome').val('');
        $('#nhmis_outcome_raw').val('');
        $('#nhmis_indicator_badge').text('');
        _currentNhmisMapping = null;

        // Admin killswitch: Hospital Config → NHMIS Results Outcome Tracking
        if (!_nhmisTrackingEnabled) return;

        var sId = request.service_id || (request.service ? request.service.id : null);
        var sName = request.service ? (request.service.name || '') : (request.service_name || '');
        if (!sId && !sName) return;

        var url = '/nhmis-workbench/service-mapping/' + (sId || 0);
        if (sName) {
            url += '?service_name=' + encodeURIComponent(sName);
        }

        $.ajax({
            url: url,
            method: 'GET',
            success: function(res) {
                if (res.success && res.is_mapped) {
                    _currentNhmisMapping = res;
                    _renderNhmisOutcomeBar(res, request);
                }
            },
            error: function(xhr) {
                // Never fail silently: the server may still require an outcome for this test
                if (window.toastr) {
                    toastr.warning('Could not load the NHMIS outcome options for this test (HTTP ' + xhr.status + '). If saving is blocked, contact the administrator.');
                }
            }
        });
    }

    function _renderNhmisOutcomeBar(mapping, request) {
        $('#nhmis_outcome_container').show();
        $('#nhmis_indicator_badge').text(mapping.indicator_label || mapping.indicator_code);

        var currentOutcome = request.nhmis_outcome || '';
        var currentOutcomeRaw = request.nhmis_outcome_raw || '';
        var supported = mapping.supported_outcomes || ['Negative', 'Positive'];
        var positive = mapping.positive_outcomes || ['Positive'];

        var pillsHtml = '';
        var selectOptionsHtml = '<option value="">-- Choose Outcome --</option>';

        supported.forEach(function(outcome) {
            var isPos = positive.includes(outcome);
            var btnClass = isPos ? 'btn-outline-danger' : 'btn-outline-success';
            var outLower = outcome.toLowerCase();
            if (outLower.includes('indeterminate') || outLower.includes('trace') || outLower.includes('aborted') || outLower.includes('complication')) {
                btnClass = 'btn-outline-warning';
            } else if (outLower.includes('converted')) {
                btnClass = 'btn-outline-info';
            }

            var isSelected = false;
            if (currentOutcomeRaw) {
                isSelected = (currentOutcomeRaw.toLowerCase() === outLower);
            } else if (currentOutcome) {
                isSelected = (currentOutcome === 'positive' && isPos) || (currentOutcome === 'negative' && !isPos && !outLower.includes('indeterminate'));
            }

            pillsHtml += '<button type="button" class="btn btn-sm nhmis-outcome-pill ' + btnClass + (isSelected ? ' active' : '') + '" data-outcome-raw="' + outcome + '" data-is-positive="' + (isPos ? '1' : '0') + '">' + outcome + '</button>';
            selectOptionsHtml += '<option value="' + outcome + '" data-is-positive="' + (isPos ? '1' : '0') + '"' + (isSelected ? ' selected' : '') + '>' + outcome + '</option>';
        });

        $('#nhmis_outcome_pills').html(pillsHtml);
        $('#nhmis_outcome_select').html(selectOptionsHtml);

        function setOutcomeSelection(raw, isPos) {
            $('.nhmis-outcome-pill').removeClass('active');
            $('.nhmis-outcome-pill[data-outcome-raw="' + raw + '"]').addClass('active');
            $('#nhmis_outcome_select').val(raw);

            var outcome = isPos ? 'positive' : (raw.toLowerCase().includes('indeterminate') ? 'indeterminate' : 'negative');
            $('#nhmis_outcome').val(outcome);
            $('#nhmis_outcome_raw').val(raw);
            $('#nhmis_outcome_container').removeClass('has-error');
            $('#nhmis_outcome_validation_hint').slideUp(100);
            $('#nhmis_auto_sense_indicator').html('<i class="mdi mdi-check-circle text-success"></i> Selected: <strong>' + raw + '</strong>');

            // Synchronize with CKEditor if empty or default placeholder
            if (window.investResEditor) {
                var currentHtml = window.investResEditor.getData();
                var textOnly = currentHtml.replace(/<[^>]+>/g, '').trim();
                var isDefault = !textOnly || textOnly === 'No description available' || textOnly.startsWith('Result:') || textOnly.startsWith('Microscopy:');
                if (isDefault) {
                    var formattedText = '<p><strong>Result:</strong> ' + raw + '</p>';
                    if (mapping.indicator_code === 'malaria_microscopy') {
                        formattedText = isPos
                            ? '<p><strong>Microscopy:</strong> Malaria parasites seen (P. falciparum): <strong>' + raw + '</strong>.</p>'
                            : '<p><strong>Microscopy:</strong> No malaria parasites seen (Negative / NPS).</p>';
                    } else if (mapping.indicator_code === 'malaria_rdt') {
                        formattedText = isPos
                            ? '<p><strong>Malaria RDT:</strong> Positive (Antigen detected).</p>'
                            : '<p><strong>Malaria RDT:</strong> Negative (Non-reactive).</p>';
                    } else if (mapping.indicator_code === 'hiv_screening' || mapping.indicator_code === 'hiv_confirmatory') {
                        formattedText = isPos
                            ? '<p><strong>HIV Test:</strong> Reactive.</p>'
                            : '<p><strong>HIV Test:</strong> Non-Reactive.</p>';
                    } else if (mapping.indicator_code === 'syphilis_vdrl') {
                        formattedText = isPos
                            ? '<p><strong>Syphilis Screening (VDRL):</strong> Reactive.</p>'
                            : '<p><strong>Syphilis Screening (VDRL):</strong> Non-Reactive.</p>';
                    } else if (mapping.indicator_code === 'obstetric_ultrasound') {
                        formattedText = isPos
                            ? '<p><strong>Obstetric Ultrasound:</strong> Abnormal / complicated obstetric ultrasound findings: [Specify findings].</p>'
                            : '<p><strong>Obstetric Ultrasound:</strong> Single intrauterine gestation, viable fetus, normal cardiac activity and liquor volume. Normal study.</p>';
                    } else if (mapping.indicator_code === 'chest_xray_tb') {
                        formattedText = isPos
                            ? '<p><strong>Chest Radiography:</strong> Abnormal findings / infiltrates consistent with presumptive TB evaluation.</p>'
                            : '<p><strong>Chest Radiography:</strong> Clear lung fields, normal cardiothoracic ratio. No active pulmonary lesions or infiltrates seen.</p>';
                    }
                    window.investResEditor.setData(formattedText);
                }
            }
        }

        // Pre-select if existing
        if (currentOutcome) {
            $('#nhmis_outcome').val(currentOutcome);
            $('#nhmis_outcome_raw').val(currentOutcomeRaw || currentOutcome);
            $('#nhmis_outcome_select').val(currentOutcomeRaw || currentOutcome);
            $('#nhmis_auto_sense_indicator').html('<i class="mdi mdi-check-circle text-primary"></i> Saved outcome: <strong>' + (currentOutcomeRaw || currentOutcome) + '</strong>');
        }

        // Pill click handler
        $('#nhmis_outcome_pills').off('click', '.nhmis-outcome-pill').on('click', '.nhmis-outcome-pill', function(e) {
            e.preventDefault();
            var raw = $(this).data('outcome-raw');
            var isPos = $(this).data('is-positive') == '1';
            setOutcomeSelection(raw, isPos);
        });

        // Dropdown change handler
        $('#nhmis_outcome_select').off('change').on('change', function() {
            var raw = $(this).val();
            if (!raw) return;
            var isPos = $(this).find('option:selected').data('is-positive') == '1';
            setOutcomeSelection(raw, isPos);
        });

        // Trigger initial auto-sense if new entry
        if (!currentOutcome) {
            var initialContent = request.result || '';
            if (request.result_data && typeof request.result_data === 'string') {
                initialContent += ' ' + request.result_data;
            }
            _triggerAutoSense(initialContent, mapping);
        }
    }

    function _triggerAutoSense(text, mapping) {
        if (!text || typeof text !== 'string' || !mapping) return;
        var clean = text.replace(/<[^>]+>/g, ' ').replace(/&nbsp;/gi, ' ').toLowerCase();

        var matchedPill = null;

        // Specific high-precision auto-sensing for Malaria (Microscopy & mRDT)
        if (mapping.indicator_code === 'malaria_microscopy' || mapping.indicator_code === 'malaria_rdt') {
            var isNeg = /(not\s*seen|neg|nil|no\s*malaria|no\s*parasite|none\s*seen|absent|not\s*detected|\bnps\b)/i.test(clean);
            if (isNeg) {
                matchedPill = $('.nhmis-outcome-pill[data-outcome-raw="Negative"]');
            } else if (/(indeterminate|inconclusive|doubtful|repeat)/i.test(clean)) {
                matchedPill = $('.nhmis-outcome-pill[data-outcome-raw="Indeterminate"]');
            } else {
                // Check grades from highest (4+) to lowest (1+)
                if (/\+{4}|4\+|positive\s*\(\+{4}\)|positive\s*4\+/i.test(clean)) {
                    matchedPill = $('.nhmis-outcome-pill[data-outcome-raw="Positive (++++)"]');
                } else if (/\+{3}|3\+|positive\s*\(\+{3}\)|positive\s*3\+/i.test(clean)) {
                    matchedPill = $('.nhmis-outcome-pill[data-outcome-raw="Positive (+++)"]');
                } else if (/\+{2}|2\+|positive\s*\(\+{2}\)|positive\s*2\+/i.test(clean)) {
                    matchedPill = $('.nhmis-outcome-pill[data-outcome-raw="Positive (++)"]');
                } else if (/\+{1}|1\+|positive|\bpos\b|\bseen\b|present|detected/i.test(clean)) {
                    matchedPill = $('.nhmis-outcome-pill[data-outcome-raw="Positive (+)"]');
                    if (!matchedPill.length) {
                        matchedPill = $('.nhmis-outcome-pill[data-is-positive="1"]').first();
                    }
                }
            }
        } else if (mapping.indicator_code === 'hiv_screening' || mapping.indicator_code === 'hiv_confirmatory' || mapping.indicator_code === 'syphilis_vdrl' || mapping.indicator_code === 'hepatitis_b' || mapping.indicator_code === 'hepatitis_c') {
            if (/(indeterminate|inconclusive|doubtful)/i.test(clean)) {
                matchedPill = $('.nhmis-outcome-pill[data-outcome-raw="Indeterminate"]');
            } else if (/(\bnr\b|non[\s\-]*re?a?c?tive|negative|\bneg\b|nil|not\s*seen|absent|not\s*detected)/i.test(clean)) {
                matchedPill = $('.nhmis-outcome-pill[data-outcome-raw="Non-Reactive"]');
            } else if (/(reactive|positive|\bpos\b|detected|present)/i.test(clean)) {
                matchedPill = $('.nhmis-outcome-pill[data-outcome-raw="Reactive"]');
            }
        } else if (mapping.indicator_code === 'tb_sputum_afb') {
            if (/(indeterminate|inconclusive|invalid|error)/i.test(clean)) {
                matchedPill = $('.nhmis-outcome-pill[data-outcome-raw="Indeterminate"]');
            } else if (/(mtb\s*not\s*detected|genexpert\s*negative)/i.test(clean)) {
                matchedPill = $('.nhmis-outcome-pill[data-outcome-raw="MTB Not Detected"]');
            } else if (/(not\s*seen|negative|\bneg\b|nil|none\s*seen|absent|not\s*detected|no\s*afb)/i.test(clean)) {
                matchedPill = $('.nhmis-outcome-pill[data-outcome-raw="Negative (Not Seen)"]');
            } else if (/(mtb\s*detected|genexpert\s*positive)/i.test(clean)) {
                matchedPill = $('.nhmis-outcome-pill[data-outcome-raw="MTB Detected"]');
            } else if (/(\b3\+\b|\+{3}|positive\s*3\+|positive\s*\(\+{3}\))/i.test(clean)) {
                matchedPill = $('.nhmis-outcome-pill[data-outcome-raw="Positive (3+)"]');
            } else if (/(\b2\+\b|\+{2}|positive\s*2\+|positive\s*\(\+{2}\))/i.test(clean)) {
                matchedPill = $('.nhmis-outcome-pill[data-outcome-raw="Positive (2+)"]');
            } else if (/(\b1\+\b|\+{1}|positive\s*1\+|positive\s*\(\+{1}\)|positive|\bpos\b|afb\s*seen|\bseen\b)/i.test(clean)) {
                matchedPill = $('.nhmis-outcome-pill[data-outcome-raw="Positive (1+)"]');
            }
        } else if (mapping.indicator_code === 'chest_xray_tb') {
            if (/(tb|infiltrate|cavitary|consolidation|apical|tuberculosis|presumptive)/i.test(clean)) {
                matchedPill = $('.nhmis-outcome-pill[data-outcome-raw="Abnormal (TB Presumptive)"]');
            } else if (/(cardiomegaly|pleural\s*effusion|mass|opacity|other\s*abnormal)/i.test(clean)) {
                matchedPill = $('.nhmis-outcome-pill[data-outcome-raw="Other Abnormalities"]');
            } else if (/(clear|normal|unremarkable|no\s*active|clear\s*lung)/i.test(clean)) {
                matchedPill = $('.nhmis-outcome-pill[data-outcome-raw="Normal / Clear"]');
            }
        } else if (mapping.indicator_code === 'obstetric_ultrasound') {
            if (/(abnormal|complication|miscarriage|ectopic|dead|non-viable|previa|praevia|oligohydramnios|polyhydramnios)/i.test(clean)) {
                matchedPill = $('.nhmis-outcome-pill[data-outcome-raw="Abnormal / Complications"]');
            } else if (/(viable|normal|single\s*intrauterine|good\s*liquor|cardiac\s*activity|unremarkable)/i.test(clean)) {
                matchedPill = $('.nhmis-outcome-pill[data-outcome-raw="Normal / Viable"]');
            }
        } else if (mapping.indicator_code === 'pregnancy_test') {
            if (/(positive|\bpos\b|pregnant)/i.test(clean)) {
                matchedPill = $('.nhmis-outcome-pill[data-outcome-raw="Positive"]');
            } else if (/(negative|\bneg\b|not\s*pregnant|nil)/i.test(clean)) {
                matchedPill = $('.nhmis-outcome-pill[data-outcome-raw="Negative"]');
            }
        } else if (mapping.indicator_code === 'pcv_hb' || mapping.indicator_code === 'urinalysis_protein' || mapping.indicator_code === 'blood_glucose') {
            if (/(\b4\+\b|\+{4})/i.test(clean)) {
                matchedPill = $('.nhmis-outcome-pill[data-outcome-raw="4+"]');
            } else if (/(\b3\+\b|\+{3})/i.test(clean)) {
                matchedPill = $('.nhmis-outcome-pill[data-outcome-raw="3+"]');
            } else if (/(\b2\+\b|\+{2})/i.test(clean)) {
                matchedPill = $('.nhmis-outcome-pill[data-outcome-raw="2+"]');
            } else if (/(\b1\+\b|\+{1})/i.test(clean)) {
                matchedPill = $('.nhmis-outcome-pill[data-outcome-raw="1+"]');
            } else if (/(trace)/i.test(clean)) {
                matchedPill = $('.nhmis-outcome-pill[data-outcome-raw="Trace"]');
            } else if (/(negative|\bneg\b|nil|zero|normal)/i.test(clean)) {
                matchedPill = $('.nhmis-outcome-pill[data-outcome-raw="Negative"]');
            }
        }

        // General indicator auto-sensing fallback
        if (!matchedPill || !matchedPill.length) {
            $('.nhmis-outcome-pill').each(function() {
                var raw = $(this).data('outcome-raw').toLowerCase();
                var kw = raw.replace(/[()]/g, '').trim();
                if (kw && clean.indexOf(kw) !== -1) {
                    matchedPill = $(this);
                    return false;
                }
            });
        }

        if (!matchedPill || !matchedPill.length) {
            var isNegGeneral = /\b(negative|non[- ]reactive|not seen|nil|zero|undetected|normal)\b/i.test(clean);
            var isPosGeneral = !isNegGeneral && /\b(positive|reactive|\+{1,4}|detected|abnormal)\b/i.test(clean);

            $('.nhmis-outcome-pill').each(function() {
                var pIsPos = $(this).data('is-positive') == '1';
                if (isPosGeneral && pIsPos) {
                    matchedPill = $(this);
                    return false;
                } else if (isNegGeneral && !pIsPos && !$(this).data('outcome-raw').toLowerCase().includes('indeterminate')) {
                    matchedPill = $(this);
                    return false;
                }
            });
        }

        if (matchedPill && matchedPill.length && !matchedPill.hasClass('active')) {
            $('.nhmis-outcome-pill').removeClass('active');
            matchedPill.addClass('active');

            var raw = matchedPill.data('outcome-raw');
            var isPos = matchedPill.data('is-positive') == '1';
            var outcome = isPos ? 'positive' : (raw.toLowerCase().includes('indeterminate') ? 'indeterminate' : 'negative');

            $('#nhmis_outcome').val(outcome);
            $('#nhmis_outcome_raw').val(raw);
            $('#nhmis_outcome_container').removeClass('has-error');
            $('#nhmis_outcome_validation_hint').slideUp(100);
            if ($('#nhmis_outcome_select').length) {
                $('#nhmis_outcome_select').val(raw);
            }
            $('#nhmis_auto_sense_indicator').html('<i class="mdi mdi-auto-fix text-success"></i> Auto-sensed: <strong>' + raw + '</strong>');
        }
    }

    // Public API
    return {
        enterResult: enterResult,
        editResult: editResult,
        copyResTemplateToField: copyResTemplateToField,
        bindFormSubmit: bindFormSubmit,
        switchTemplateVersion: switchTemplateVersion
    };

})();

// Global alias so the onsubmit="copyResTemplateToField()" on the form works
function copyResTemplateToField() {
    return InvestResultEntry.copyResTemplateToField();
}

/**
 * V1 Result Template Selector — loads templates from the server and populates the dropdown.
 * When a template is selected, it inserts directly into the CKEditor (no preview).
 */
(function() {
    var _v1TemplatesFetching = false;
    var _v1TemplateData = [];

    window._loadV1ResultTemplates = function() {
        if (_v1TemplatesFetching) return;
        _v1TemplatesFetching = true;
        $.ajax({
            url: '{{ route("v1-result-templates.list") }}' + '{{ isset($resultContext) ? "?type={$resultContext}" : "" }}',
            method: 'GET',
            cache: false,
            success: function(response) {
                if (response && response.success && Array.isArray(response.groups)) {
                    _v1TemplateData = response.groups;
                    _populateV1TemplateSelect();
                }
            },
            error: function() {
                console.error('Failed to load V1 result templates');
            },
            complete: function() {
                _v1TemplatesFetching = false;
            }
        });
    };

    function _escapeHtml(str) {
        return $('<div>').text(str == null ? '' : String(str)).html();
    }

    function _populateV1TemplateSelect() {
        var $select = $('#v1_result_template_select');

        if ($.fn.select2 && $select.hasClass("select2-hidden-accessible")) {
            $select.select2('destroy');
        }

        $select.find('option:not(:first)').remove();
        $select.find('optgroup').remove();

        _v1TemplateData.forEach(function(group) {
            var $optgroup = $('<optgroup>').attr('label', group.category);
            group.templates.forEach(function(t) {
                var desc = t.description ? t.description : '';
                $optgroup.append($('<option>').val(t.id).text(t.name).attr('data-content', t.content).attr('data-description', desc));
            });
            $select.append($optgroup);
        });

        $select.val('');
        $('#v1_insert_template_btn').prop('disabled', true);

        if ($.fn.select2) {
            $select.select2({
                dropdownParent: $('#investResModal'),
                width: '100%',
                templateResult: formatTemplateResult,
                templateSelection: formatTemplateSelection,
                placeholder: "-- Search and Insert Template --",
                matcher: customTemplateMatcher
            });
        }
    }

    function customTemplateMatcher(params, data) {
        // If there are no search terms, return all of the data
        if ($.trim(params.term) === '') {
            return data;
        }

        // Skip if there is no 'text'
        if (typeof data.text === 'undefined') {
            return null;
        }

        var term = params.term.toLowerCase();
        var text = data.text.toLowerCase();
        var desc = $(data.element).attr('data-description') || '';
        desc = desc.toLowerCase();

        // Check if the term matches the text or description
        if (text.indexOf(term) > -1 || desc.indexOf(term) > -1) {
            return data;
        }

        // If it's an optgroup, check if any of the children match
        if (data.children && data.children.length > 0) {
            var match = $.extend(true, {}, data);
            var filteredChildren = [];

            for (var i = 0; i < data.children.length; i++) {
                var child = data.children[i];
                var childText = child.text.toLowerCase();
                var childDesc = $(child.element).attr('data-description') || '';
                childDesc = childDesc.toLowerCase();

                if (childText.indexOf(term) > -1 || childDesc.indexOf(term) > -1) {
                    filteredChildren.push(child);
                }
            }

            if (filteredChildren.length > 0) {
                match.children = filteredChildren;
                return match;
            }
        }

        return null;
    }

    function formatTemplateResult(template) {
        if (!template.id) {
            return template.text;
        }
        var desc = $(template.element).attr('data-description') || 'No description available';
        var $result = $(
            '<div><strong>' + _escapeHtml(template.text) + '</strong></div><div style="font-size: 0.85em; color: #6c757d;">' + _escapeHtml(desc) + '</div>'
        );
        return $result;
    }

    function formatTemplateSelection(template) {
        return template.text;
    }

    // Enable/disable insert button based on selection
    $(document).on('change', '#v1_result_template_select', function() {
        $('#v1_insert_template_btn').prop('disabled', !$(this).val());
    });

    // Load templates when the modal is first shown
    $(document).on('show.bs.modal', '#investResModal', function() {
        window._loadV1ResultTemplates();
    });
})();

/**
 * Insert the selected V1 result template content directly into the CKEditor.
 * No preview — it populates immediately.
 */
function insertV1ResultTemplate() {
    var $select = $('#v1_result_template_select');
    var $selectedOption = $select.find('option:selected');
    var content = $selectedOption.attr('data-content') || $selectedOption.data('content');
    if (!content) return;

    if (window.investResEditor) {
        var currentContent = window.investResEditor.getData();
        if (currentContent && currentContent.trim() !== '' && currentContent !== '<p>&nbsp;</p>') {
            window.investResEditor.setData(currentContent + content);
        } else {
            window.investResEditor.setData(content);
        }
    }

    // Reset select
    $select.val('').trigger('change');
    $('#v1_insert_template_btn').prop('disabled', true);
}

/**
 * V1/V2 toggle handler — switch template mode when user clicks the toggle.
 */
$(document).on('change', 'input[name="template_version_toggle"]', function() {
    var version = $(this).val();
    InvestResultEntry.switchTemplateVersion(version);
});
</script>
