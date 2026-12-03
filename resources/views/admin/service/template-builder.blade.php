@extends('admin.layouts.app')
@section('title', 'Service Result Template Builder (V1 & V2)')
@section('page_name', 'Services')
@section('subpage_name', 'Build Result Template')

@section('styles')
<style>
    .parameter-item {
        background: #fff;
        border: 1px solid #ddd;
        border-radius: 4px;
        padding: 15px;
        margin-bottom: 10px;
        cursor: move;
        transition: all 0.3s;
    }
    .parameter-item:hover {
        box-shadow: 0 2px 8px rgba(0,0,0,0.1);
    }
    .parameter-item.dragging {
        opacity: 0.5;
    }
    .drag-handle {
        cursor: grab;
        color: #999;
        margin-right: 10px;
    }
    .parameter-header {
        display: flex;
        align-items: center;
        margin-bottom: 10px;
    }
    .parameter-number {
        background: var(--hospital-primary, #011b33);
        color: white;
        width: 30px;
        height: 30px;
        border-radius: 50%;
        display: flex;
        align-items: center;
        justify-content: center;
        margin-right: 10px;
        font-weight: bold;
    }
    .remove-parameter {
        color: #dc3545;
        cursor: pointer;
        margin-left: auto;
    }
    .reference-range-fields,
    .enum-options {
        background: #f8f9fa;
        padding: 10px;
        border-radius: 4px;
        margin-top: 10px;
    }
    .enum-option-item {
        display: flex;
        gap: 10px;
        margin-bottom: 5px;
    }
    .template-preview-html table {
        width: 100%;
    }
</style>
@endsection

@section('content')
@php
    $isLinkedV1 = !empty($linkedTemplateId);
    $hasV1 = $isLinkedV1 && is_string($v1Template ?? null) && trim($v1Template) !== '';
    $hasV2 = is_array($template ?? null) && !empty($template['parameters']);
    $activeDefault = (int) ($defaultVersion ?? ($hasV2 ? 2 : 1));
@endphp

<div class="container-fluid">
    <div class="row">
        <div class="col-md-12">
            <div class="card-modern">
                <div class="card-header bg-primary text-white">
                    <div class="row align-items-center">
                        <div class="col-md-8">
                            <h5 class="mb-0">
                                <i class="mdi mdi-file-document-edit-outline"></i>
                                Build Result Templates for: <strong>{{ $service->service_name }}</strong>
                            </h5>
                            <small>
                                Category: {{ $service->category ? $service->category->category_name : 'N/A' }}
                                &bull; Supports both V1 (linked to /v1-result-templates/manage) and V2 (Structured Parameters)
                            </small>
                        </div>
                        <div class="col-md-4 text-end text-right">
                            <a href="{{ route('services.index') }}" class="btn btn-light btn-sm">
                                <i class="fa fa-arrow-left"></i> Back to Services
                            </a>
                        </div>
                    </div>
                </div>

                <div class="card-body">
                    <!-- Status + Default Entry Mode Bar -->
                    <div class="d-flex flex-wrap justify-content-between align-items-center p-3 mb-3 bg-light border rounded gap-3">
                        <div class="d-flex flex-wrap align-items-center gap-2">
                            <span class="fw-semibold small text-muted">Configured:</span>
                            <span id="status-badge-v1" class="badge {{ $hasV1 ? 'bg-primary' : 'bg-secondary' }}">
                                V1: {{ $hasV1 ? 'Linked' : 'None' }}
                            </span>
                            <span id="status-badge-v2" class="badge {{ $hasV2 ? 'bg-success' : 'bg-secondary' }}">
                                V2: {{ $hasV2 ? count($template['parameters']) . ' parameter(s)' : 'Empty' }}
                            </span>
                        </div>

                        <div class="d-flex flex-wrap align-items-center gap-2">
                            <span class="fw-semibold small text-muted me-1">Default Result Entry Mode:</span>
                            <div class="btn-group btn-group-sm" role="group" aria-label="Default Entry Mode">
                                <input type="radio" class="btn-check" name="default_version" id="default_v1" value="1" {{ $activeDefault === 1 ? 'checked' : '' }}>
                                <label class="btn btn-outline-primary" for="default_v1">
                                    <i class="mdi mdi-file-document-edit-outline"></i> V1 (WYSIWYG)
                                </label>
                                <input type="radio" class="btn-check" name="default_version" id="default_v2" value="2" {{ $activeDefault === 2 ? 'checked' : '' }}>
                                <label class="btn btn-outline-success" for="default_v2">
                                    <i class="mdi mdi-form-select"></i> V2 (Structured)
                                </label>
                            </div>
                        </div>
                    </div>

                    <!-- Template Builder Mode Tabs -->
                    <ul class="nav nav-tabs mb-3" id="templateBuilderTabs" role="tablist">
                        <li class="nav-item" role="presentation">
                            <button type="button"
                                    class="nav-link {{ $activeDefault === 1 ? 'active' : '' }}"
                                    id="v1-tab-btn"
                                    data-target-pane="#v1-builder-pane">
                                <i class="mdi mdi-link-variant text-primary"></i>
                                V1 Template (Linked Source of Truth)
                            </button>
                        </li>
                        <li class="nav-item" role="presentation">
                            <button type="button"
                                    class="nav-link {{ $activeDefault === 2 ? 'active' : '' }}"
                                    id="v2-tab-btn"
                                    data-target-pane="#v2-builder-pane">
                                <i class="mdi mdi-form-select text-success"></i>
                                V2 Template (Structured Parameters)
                            </button>
                        </li>
                    </ul>

                    <div class="tab-content">
                        <!-- ═══ V1 Linked Template Pane (Source of Truth: /v1-result-templates/manage) ═══ -->
                        <div class="builder-pane {{ $activeDefault === 1 ? '' : 'd-none' }}" id="v1-builder-pane">
                            <div class="alert alert-info py-2 px-3 small mb-3">
                                <i class="mdi mdi-shield-sync-outline"></i>
                                <strong>Single Source of Truth:</strong> V1 templates are managed centrally at
                                <a href="{{ route('v1-result-templates.index') }}" target="_blank" class="alert-link">/v1-result-templates/manage</a>.
                                Selecting a template here links this service to it cleanly so every edit made at <strong>/v1-result-templates/manage</strong> automatically syncs here and in Lab &amp; Imaging result windows. Row-level HTML cannot be edited independently.
                            </div>

                            <div class="row g-2 align-items-end mb-3">
                                <div class="col-md-7">
                                    <label class="form-label fw-semibold small mb-1">Linked V1 Result Template</label>
                                    <select id="v1_linked_template_select" class="form-control">
                                        <option value="">-- None (No V1 Template Linked) --</option>
                                        @foreach(($v1Presets ?? []) as $category => $items)
                                            <optgroup label="{{ $category }}">
                                                @foreach($items as $preset)
                                                    <option value="{{ $preset->id }}"
                                                            data-content="{{ $preset->content }}"
                                                            {{ (int) ($linkedTemplateId ?? 0) === (int) $preset->id ? 'selected' : '' }}>
                                                        {{ $preset->name }}
                                                    </option>
                                                @endforeach
                                            </optgroup>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="col-md-5 text-end text-right d-flex flex-wrap justify-content-end gap-2">
                                    <a href="{{ route('v1-result-templates.index') }}" target="_blank" class="btn btn-outline-primary btn-sm">
                                        <i class="mdi mdi-open-in-new"></i> Manage Templates
                                    </a>
                                    <button type="button" class="btn btn-outline-danger btn-sm" id="btn-clear-v1">
                                        <i class="mdi mdi-link-off"></i> Unlink V1 Template
                                    </button>
                                </div>
                            </div>

                            <div class="border rounded p-3 bg-light">
                                <div class="small fw-semibold text-muted mb-2">
                                    <i class="mdi mdi-eye-outline"></i> Read-Only Synced V1 Preview:
                                </div>
                                <div id="v1_linked_preview" class="template-preview-html bg-white border rounded p-3" style="max-height: 460px; overflow-y: auto;">
                                    @if($hasV1)
                                        {!! $v1Template !!}
                                    @else
                                        <span class="text-muted small">No V1 template linked. Select a shared template above to link it to this service.</span>
                                    @endif
                                </div>
                            </div>
                        </div>

                        <!-- ═══ V2 Structured Parameter Builder Pane ═══ -->
                        <div class="builder-pane {{ $activeDefault === 2 ? '' : 'd-none' }}" id="v2-builder-pane">
                            <form id="template-form">
                                @csrf

                                <div class="form-group row mb-3">
                                    <label class="col-md-2 col-form-label">Template Name <i class="text-danger">*</i></label>
                                    <div class="col-md-10">
                                        <input type="text"
                                               class="form-control"
                                               id="template_name"
                                               name="template_name"
                                               value="{{ $template['template_name'] ?? $service->service_name . ' Template' }}"
                                               placeholder="e.g., Complete Blood Count Template"
                                               required>
                                    </div>
                                </div>

                                <hr>

                                <div class="row mb-3 align-items-center">
                                    <div class="col-md-6">
                                        <h5 class="mb-0"><i class="fa fa-list"></i> Test Parameters</h5>
                                        <p class="text-muted small mb-0">Define the structured parameters captured for this test</p>
                                    </div>
                                    <div class="col-md-6 text-end text-right">
                                        <button type="button" class="btn btn-outline-danger btn-sm me-2" id="clear-v2-parameters">
                                            <i class="mdi mdi-delete-sweep"></i> Clear V2 Parameters
                                        </button>
                                        <button type="button" class="btn btn-success btn-sm" id="add-parameter">
                                            <i class="fa fa-plus"></i> Add Parameter
                                        </button>
                                    </div>
                                </div>

                                <div id="parameters-container"></div>

                                <div id="empty-state" class="text-center py-5" style="display: none;">
                                    <i class="fa fa-flask fa-3x text-muted mb-3"></i>
                                    <p class="text-muted">No V2 parameters defined yet. Click "Add Parameter" to build a structured template, or link a shared template on the V1 tab.</p>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>

                <div class="card-footer">
                    <div class="row align-items-center">
                        <div class="col-md-6">
                            <button type="button" class="btn btn-secondary" onclick="previewTemplate()">
                                <i class="fa fa-eye"></i> Preview Active Tab
                            </button>
                        </div>
                        <div class="col-md-6 text-end text-right">
                            <button type="button" class="btn btn-primary" id="save-templates-btn" onclick="saveTemplate(this)">
                                <i class="fa fa-save"></i> Save Templates
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection

@section('scripts')
<script src="{{ asset('assets/js/sortable.min.js') }}"></script>

<script>
let parameterCount = 0;
const existingTemplate = @json($template ?? null);

const fieldTypes = {
    'string': 'Text (String)',
    'integer': 'Integer Number',
    'float': 'Decimal Number (Float)',
    'boolean': 'Yes/No (Boolean)',
    'enum': 'Multiple Choice (Enum)',
    'long_text': 'Long Text (Paragraph)'
};

function escapeAttr(val) {
    if (val === null || val === undefined) return '';
    return String(val)
        .replace(/&/g, '&amp;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#39;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;');
}

function notifyUser(type, message) {
    if (typeof toastr !== 'undefined' && toastr[type]) {
        toastr[type](message);
    } else {
        alert(message);
    }
}

function getActiveBuilderTab() {
    return $('#v1-tab-btn').hasClass('active') ? '1' : '2';
}

function switchBuilderTab(targetSelector) {
    $('#templateBuilderTabs .nav-link').removeClass('active');
    $(`#templateBuilderTabs .nav-link[data-target-pane="${targetSelector}"]`).addClass('active');
    $('.builder-pane').addClass('d-none');
    $(targetSelector).removeClass('d-none');
}

function getEffectiveV1Html() {
    const $opt = $('#v1_linked_template_select option:selected');
    return $opt.val() ? ($opt.attr('data-content') || '') : '';
}

function isV1Configured() {
    return Boolean($('#v1_linked_template_select').val());
}

function updateStatusBadges() {
    const v1Has = isV1Configured();
    const v2Count = $('#parameters-container .parameter-item').length;

    $('#status-badge-v1')
        .toggleClass('bg-primary', v1Has)
        .toggleClass('bg-secondary', !v1Has)
        .text('V1: ' + (v1Has ? 'Linked' : 'None'));

    $('#status-badge-v2')
        .toggleClass('bg-success', v2Count > 0)
        .toggleClass('bg-secondary', v2Count === 0)
        .text('V2: ' + (v2Count > 0 ? v2Count + ' parameter(s)' : 'Empty'));
}

$(document).ready(function() {
    $('#templateBuilderTabs .nav-link').on('click', function() {
        switchBuilderTab($(this).data('target-pane'));
    });

    $('#v1_linked_template_select').on('change', function() {
        const $opt = $(this).find('option:selected');
        const content = $opt.attr('data-content') || '';
        if ($(this).val() && content) {
            $('#v1_linked_preview').html(content);
            if ($('#parameters-container .parameter-item').length === 0) {
                $('#default_v1').prop('checked', true);
            }
        } else {
            $('#v1_linked_preview').html('<span class="text-muted small">No V1 template linked. Select a shared template above to link it to this service.</span>');
        }
        updateStatusBadges();
    });

    $('#btn-clear-v1').on('click', function() {
        if (!isV1Configured()) return;
        if (!confirm('Unlink the shared V1 template from this service?')) return;
        $('#v1_linked_template_select').val('').trigger('change');
        if ($('#parameters-container .parameter-item').length > 0) {
            $('#default_v2').prop('checked', true);
        }
    });

    $('#clear-v2-parameters').on('click', function() {
        if ($('#parameters-container .parameter-item').length === 0) return;
        if (!confirm('Remove all V2 structured parameters from this service?')) return;
        $('#parameters-container').empty();
        parameterCount = 0;
        updateEmptyState();
        updateStatusBadges();
        if (isV1Configured()) {
            $('#default_v1').prop('checked', true);
        }
    });

    // Initialize Sortable for V2 parameters
    const container = document.getElementById('parameters-container');
    new Sortable(container, {
        animation: 150,
        handle: '.drag-handle',
        ghostClass: 'dragging',
        onEnd: function() {
            updateParameterOrders();
        }
    });

    if (existingTemplate && existingTemplate.parameters) {
        existingTemplate.parameters.forEach(param => {
            addParameter(param);
        });
    }

    updateEmptyState();
    updateStatusBadges();
});

$('#add-parameter').click(function() {
    addParameter();
    updateStatusBadges();
});

function addParameter(existingData = null) {
    parameterCount++;
    const order = existingData?.order || parameterCount;

    const html = `
        <div class="parameter-item" data-order="${order}">
            <div class="parameter-header">
                <span class="drag-handle">
                    <i class="fa fa-grip-vertical"></i>
                </span>
                <span class="parameter-number">${order}</span>
                <h6 class="mb-0 flex-grow-1">Parameter ${order}</h6>
                <span class="remove-parameter" onclick="removeParameter(this)">
                    <i class="fa fa-trash"></i> Remove
                </span>
            </div>

            <div class="row">
                <div class="col-md-6">
                    <div class="form-group">
                        <label>Parameter Name <i class="text-danger">*</i></label>
                        <input type="text" class="form-control param-name"
                               value="${escapeAttr(existingData?.name)}"
                               placeholder="e.g., White Blood Cells" required>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="form-group">
                        <label>Code <i class="text-danger">*</i></label>
                        <input type="text" class="form-control param-code"
                               value="${escapeAttr(existingData?.code)}"
                               placeholder="e.g., WBC" required>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="form-group">
                        <label>Unit</label>
                        <input type="text" class="form-control param-unit"
                               value="${escapeAttr(existingData?.unit)}"
                               placeholder="e.g., cells/μL">
                    </div>
                </div>
            </div>

            <div class="row">
                <div class="col-md-6">
                    <div class="form-group">
                        <label>Value Type <i class="text-danger">*</i></label>
                        <select class="form-control param-type" onchange="handleTypeChange(this)" required>
                            ${Object.entries(fieldTypes).map(([value, label]) =>
                                `<option value="${value}" ${existingData?.type === value ? 'selected' : ''}>${label}</option>`
                            ).join('')}
                        </select>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="form-group">
                        <label>Required?</label>
                        <select class="form-control param-required">
                            <option value="1" ${existingData?.required ? 'selected' : ''}>Yes</option>
                            <option value="0" ${!existingData?.required ? 'selected' : ''}>No</option>
                        </select>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="form-group">
                        <label>Show in Report?</label>
                        <select class="form-control param-show-in-report">
                            <option value="1" ${existingData?.show_in_report !== false ? 'selected' : ''}>Yes</option>
                            <option value="0" ${existingData?.show_in_report === false ? 'selected' : ''}>No</option>
                        </select>
                    </div>
                </div>
            </div>

            <div class="reference-range-container">
                ${generateReferenceRangeFields(existingData?.type || 'string', existingData)}
            </div>
        </div>
    `;

    $('#parameters-container').append(html);
    updateEmptyState();
    updateStatusBadges();
}

function generateReferenceRangeFields(type, existingData = null) {
    const refRange = existingData?.reference_range || {};

    if (type === 'integer' || type === 'float') {
        return `
            <div class="reference-range-fields">
                <label class="font-weight-bold">Reference Range (Normal Values)</label>
                <div class="row">
                    <div class="col-md-6">
                        <div class="form-group">
                            <label>Minimum (Low)</label>
                            <input type="number" step="${type === 'float' ? '0.01' : '1'}"
                                   class="form-control ref-min"
                                   value="${refRange.min ?? ''}"
                                   placeholder="Minimum normal value">
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="form-group">
                            <label>Maximum (High)</label>
                            <input type="number" step="${type === 'float' ? '0.01' : '1'}"
                                   class="form-control ref-max"
                                   value="${refRange.max ?? ''}"
                                   placeholder="Maximum normal value">
                        </div>
                    </div>
                </div>
            </div>
        `;
    } else if (type === 'boolean') {
        return `
            <div class="reference-range-fields">
                <label class="font-weight-bold">Reference Value (Normal Value)</label>
                <div class="form-group">
                    <select class="form-control ref-value">
                        <option value="">No specific normal value</option>
                        <option value="true" ${refRange.reference_value === true || refRange.reference_value === 'true' ? 'selected' : ''}>True (Yes/Positive)</option>
                        <option value="false" ${refRange.reference_value === false || refRange.reference_value === 'false' ? 'selected' : ''}>False (No/Negative)</option>
                    </select>
                </div>
            </div>
        `;
    } else if (type === 'enum') {
        const options = existingData?.options || [];
        const normalValue = refRange.reference_value || '';

        return `
            <div class="reference-range-fields">
                <label class="font-weight-bold">Options & Reference Value</label>
                <div class="enum-options">
                    <label>Available Options <i class="text-danger">*</i></label>
                    <div class="enum-options-list">
                        ${options.map(opt => `
                            <div class="enum-option-item">
                                <input type="text" class="form-control enum-option-value" value="${escapeAttr(opt.value)}" placeholder="Option Value" required>
                                <input type="text" class="form-control enum-option-label" value="${escapeAttr(opt.label)}" placeholder="Display Label" required>
                                <button type="button" class="btn btn-sm btn-danger" onclick="removeEnumOption(this)">
                                    <i class="fa fa-times"></i>
                                </button>
                            </div>
                        `).join('')}
                    </div>
                    <button type="button" class="btn btn-sm btn-secondary mt-2" onclick="addEnumOption(this)">
                        <i class="fa fa-plus"></i> Add Option
                    </button>
                </div>
                <div class="form-group mt-2">
                    <label>Reference Value (Normal Value)</label>
                    <input type="text" class="form-control ref-value"
                           value="${escapeAttr(normalValue)}"
                           placeholder="The value considered normal">
                </div>
            </div>
        `;
    } else {
        return `
            <div class="reference-range-fields">
                <label class="font-weight-bold">Reference Information</label>
                <div class="form-group">
                    <textarea class="form-control ref-text" rows="2"
                              placeholder="Optional: Describe what is considered normal">${refRange.text || ''}</textarea>
                </div>
            </div>
        `;
    }
}

function handleTypeChange(selectElement) {
    const paramItem = $(selectElement).closest('.parameter-item');
    const type = $(selectElement).val();
    const refContainer = paramItem.find('.reference-range-container');

    refContainer.html(generateReferenceRangeFields(type));
}

function addEnumOption(button) {
    const optionsList = $(button).siblings('.enum-options-list');
    const html = `
        <div class="enum-option-item">
            <input type="text" class="form-control enum-option-value" placeholder="Option Value" required>
            <input type="text" class="form-control enum-option-label" placeholder="Display Label" required>
            <button type="button" class="btn btn-sm btn-danger" onclick="removeEnumOption(this)">
                <i class="fa fa-times"></i>
            </button>
        </div>
    `;
    optionsList.append(html);
}

function removeEnumOption(button) {
    $(button).closest('.enum-option-item').remove();
}

function removeParameter(element) {
    if (confirm('Are you sure you want to remove this parameter?')) {
        $(element).closest('.parameter-item').remove();
        updateParameterOrders();
        updateEmptyState();
        updateStatusBadges();
    }
}

function updateParameterOrders() {
    $('#parameters-container .parameter-item').each(function(index) {
        $(this).attr('data-order', index + 1);
        $(this).find('.parameter-number').text(index + 1);
        $(this).find('.parameter-header h6').text('Parameter ' + (index + 1));
    });
}

function updateEmptyState() {
    const hasParameters = $('#parameters-container .parameter-item').length > 0;
    $('#empty-state').toggle(!hasParameters);
}

function collectTemplateData() {
    const parameters = [];

    $('#parameters-container .parameter-item').each(function(index) {
        const item = $(this);
        const type = item.find('.param-type').val();

        const param = {
            id: 'param_' + (index + 1),
            name: item.find('.param-name').val().trim(),
            code: item.find('.param-code').val().trim(),
            type: type,
            unit: item.find('.param-unit').val().trim() || null,
            required: item.find('.param-required').val() === '1',
            show_in_report: item.find('.param-show-in-report').val() === '1',
            order: index + 1,
            reference_range: null,
            options: null,
            labels: null
        };

        if (type === 'integer' || type === 'float') {
            const min = item.find('.ref-min').val();
            const max = item.find('.ref-max').val();
            if (min !== '' || max !== '') {
                param.reference_range = {
                    min: min !== '' ? parseFloat(min) : null,
                    max: max !== '' ? parseFloat(max) : null
                };
            }
        } else if (type === 'boolean') {
            const refValue = item.find('.ref-value').val();
            if (refValue !== '') {
                param.reference_range = {
                    reference_value: refValue === 'true'
                };
            }
        } else if (type === 'enum') {
            const options = [];
            item.find('.enum-option-item').each(function() {
                const value = $(this).find('.enum-option-value').val().trim();
                const label = $(this).find('.enum-option-label').val().trim();
                if (value && label) {
                    options.push({ value, label });
                }
            });
            param.options = options;

            const refValue = item.find('.ref-value').val().trim();
            if (refValue) {
                param.reference_range = {
                    reference_value: refValue
                };
            }
        } else {
            const refText = item.find('.ref-text').val().trim();
            if (refText) {
                param.reference_range = {
                    text: refText
                };
            }
        }

        parameters.push(param);
    });

    return {
        template_name: $('#template_name').val().trim(),
        parameters: parameters
    };
}

function saveTemplate(triggerBtn) {
    const linkedTemplateId = $('#v1_linked_template_select').val() || null;
    const v1Active = Boolean(linkedTemplateId);
    const v2Data = collectTemplateData();
    const v2Active = v2Data.parameters.length > 0;
    let defaultVersion = parseInt($('input[name="default_version"]:checked').val() || '1', 10);

    if (v2Active) {
        if (!v2Data.template_name) {
            switchBuilderTab('#v2-builder-pane');
            notifyUser('warning', 'Please enter a V2 template name.');
            $('#template_name').focus();
            return;
        }

        let isValid = true;
        v2Data.parameters.forEach(param => {
            if (!param.name || !param.code) {
                isValid = false;
            }
        });

        if (!isValid) {
            switchBuilderTab('#v2-builder-pane');
            notifyUser('warning', 'Please fill in all required fields (Name and Code) for every V2 parameter.');
            return;
        }
    }

    if (!v1Active && !v2Active) {
        if (!confirm('Neither a shared V1 template nor V2 parameters are selected. Unlink/clear all templates for this service?')) {
            return;
        }
        defaultVersion = 1;
    } else if (defaultVersion === 2 && !v2Active && v1Active) {
        defaultVersion = 1;
        $('#default_v1').prop('checked', true);
    } else if (defaultVersion === 1 && !v1Active && v2Active) {
        defaultVersion = 2;
        $('#default_v2').prop('checked', true);
    }

    const payload = {
        v1_result_template_id: linkedTemplateId ? parseInt(linkedTemplateId, 10) : null,
        template_v2: v2Active ? v2Data : null,
        default_version: defaultVersion
    };

    const btn = triggerBtn || document.getElementById('save-templates-btn');
    const originalText = btn.innerHTML;
    btn.disabled = true;
    btn.innerHTML = '<i class="fa fa-spinner fa-spin"></i> Saving...';

    $.ajax({
        url: '{{ route("services.save-template", $service->id) }}',
        method: 'POST',
        contentType: 'application/json',
        data: JSON.stringify(payload),
        headers: {
            'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
        },
        success: function(response) {
            btn.disabled = false;
            btn.innerHTML = originalText;

            if (response.success) {
                updateStatusBadges();
                notifyUser('success', response.message || 'Templates saved successfully!');
            } else {
                notifyUser('error', 'Error: ' + (response.message || 'Save failed'));
            }
        },
        error: function(xhr) {
            btn.disabled = false;
            btn.innerHTML = originalText;

            let errorMsg = 'Error saving templates';
            if (xhr.responseJSON && xhr.responseJSON.message) {
                errorMsg += ': ' + xhr.responseJSON.message;
            }
            notifyUser('error', errorMsg);
            console.error('Error:', xhr);
        }
    });
}

function previewTemplate() {
    const activeTab = getActiveBuilderTab();
    let title = '';
    let bodyHtml = '';

    if (activeTab === '1') {
        const html = getEffectiveV1Html();
        title = 'V1 Synced Preview: {{ addslashes($service->service_name) }}';
        bodyHtml = html && html.trim() !== ''
            ? `<div class="template-preview-html border rounded p-3 bg-white">${html}</div>`
            : '<div class="alert alert-warning mb-0">No shared V1 template is currently linked.</div>';
    } else {
        const templateData = collectTemplateData();
        title = 'V2 Structured Preview: ' + escapeAttr(templateData.template_name || 'Untitled');
        const safeJson = escapeAttr(JSON.stringify(templateData, null, 2));
        bodyHtml = `<pre style="max-height: 500px; overflow-y: auto;">${safeJson}</pre>`;
    }

    const preview = `
        <div class="modal fade" id="previewModal" tabindex="-1">
            <div class="modal-dialog modal-lg">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title">${title}</h5>
                        <button type="button" data-bs-dismiss="modal" class="btn-close" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">${bodyHtml}</div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                    </div>
                </div>
            </div>
        </div>
    `;

    $('#previewModal').remove();
    $('body').append(preview);
    $('#previewModal').modal('show');
}
</script>
@endsection
