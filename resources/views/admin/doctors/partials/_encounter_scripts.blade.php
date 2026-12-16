@section('scripts')
<script src="{{ asset('/plugins/dataT/datatables.min.js') }}" defer></script>
<script src="{{ asset('plugins/ckeditor/ckeditor5/ckeditor.js') }}"></script>
@php
    $pId = $patient->id ?? request()->get('patient_id', 0);
    $encId = $encounter->id ?? request()->get('encounter_id', '');
@endphp
@php $clientSettings = \App\Support\ClientSettings::workbench(); @endphp
<script>
    window.WORKBENCH_CONFIG = {
        csrf: '{{ csrf_token() }}',
        baseUrl: '{{ url("/") }}',
        patientId: '{{ $pId }}',
        queueId: '{{ request()->get("queue_id", "") }}',
        encounterId: '{{ $encId }}',
        patientWeight: {!! json_encode($patientWeight ?? null) !!},
        enableStructuredDose: {{ $clientSettings['enable_structured_dose'] ? 'true' : 'false' }},
        defaultDoseMode: '{{ $clientSettings['default_dose_mode'] }}',
        allowDoctorSetProcedurePrice: {{ $clientSettings['allow_doctor_set_procedure_price'] ? 'true' : 'false' }},
        pharmacyRequiresBilling: {{ $clientSettings['pharmacy_requires_billing'] ? 'true' : 'false' }},
        pharmacyDefaultQtyToOne: {{ $clientSettings['pharmacy_default_qty_to_one'] ? 'true' : 'false' }},
        procedureCategoryId: {{ $clientSettings['procedure_category_id'] }},
        investigationCategoryId: {{ $clientSettings['investigation_category_id'] }},
        imagingCategoryId: {{ $clientSettings['imaging_category_id'] }},
        labRequiresApproval: {{ $clientSettings['lab_results_require_approval'] ? 'true' : 'false' }},
        imagingRequiresApproval: {{ $clientSettings['imaging_results_require_approval'] ? 'true' : 'false' }},
        doctorSelfApproveLab: {{ $clientSettings['doctor_self_approve_lab_result'] ? 'true' : 'false' }},
        nurseSelfApproveLab: {{ $clientSettings['nurse_self_approve_lab_result'] ? 'true' : 'false' }},
        doctorSelfApproveImaging: {{ $clientSettings['doctor_self_approve_imaging_result'] ? 'true' : 'false' }},
        nurseSelfApproveImaging: {{ $clientSettings['nurse_self_approve_imaging_result'] ? 'true' : 'false' }},
        routes: {
            'patient-form-list': '{{ url("/patient-form-list") }}/' + ('{{ $pId }}' || '0'),
            'EncounterHistoryList': '{{ url("/EncounterHistoryList") }}/' + ('{{ $pId }}' || '0'),
            'investigationHistoryList': '{{ url("/investigationHistoryList") }}/' + ('{{ $pId }}' || '0'),
            'imagingHistoryList': '{{ url("/imagingHistoryList") }}/' + ('{{ $pId }}' || '0'),
            'prescHistoryList': '{{ url("/prescHistoryList") }}/' + ('{{ $pId }}' || '0'),
            'procedureHistoryList': '{{ url("/procedureHistoryList") }}/' + ('{{ $pId }}' || '0'),
            'patientAdmissionRequestsList': '{{ url("/patient-admission-requests-list") }}/' + ('{{ $pId }}' || '0'),
            'patient-admission-requests-list': '{{ url("/patient-admission-requests-list") }}/' + ('{{ $pId }}' || '0'),
            'lab.saveResult': '{{ route("lab.saveResult") }}',
            'imaging.saveResult': '{{ route("imaging.saveResult") }}',
            'encounters.referrals.create': '{{ route("encounters.referrals.create", ["encounter" => "__EID__"]) }}',
            'encounters.referrals.list': '{{ route("encounters.referrals.list", ["encounter" => "__EID__"]) }}',
            'encounters.referrals.patient-all': '{{ route("encounters.referrals.patient-all", ["encounter" => "__EID__"]) }}',
            'encounters.referrals.incoming': '{{ route("encounters.referrals.incoming", ["encounter" => "__EID__"]) }}',
            'referrals.decline': '{{ route("referrals.decline", ["referral" => "__RID__"]) }}',
            'encounters.applyCombo': '{{ $encId ? route("encounters.applyCombo", $encId) : url("/encounters/apply-combo") }}',
            'get-doctors': '{{ url("/get-doctors") }}/__CID__'
        }
    };
    window.INVEST_RES_SOURCE = 'doctor_encounter';
    window.encounterId = '{{ $encId }}';
    window.patientId = '{{ $pId }}';
    window.currentPatientId = '{{ $pId }}';
    window.currentEncounterId = '{{ $encId }}';
</script>
<script src="{{ asset('js/workbench-helper.js') }}"></script>
<script src="{{ asset('js/clinical-orders-shared.js') }}"></script>
<script src="{{ asset('js/clinical-alerts-shared.js') }}"></script>
@include('admin.partials.invest_res_modal', ['save_route' => 'lab.saveResult'])
@include('admin.partials.invest_res_js')
@include('admin.partials.invest_res_view_modal')
@include('admin.partials.invest_res_view_js')
@include('admin.partials.invest_res_view_imaging_modal')
@include('admin.partials.invest_res_view_imaging_js')
@include('admin.partials.perform_investigation_modal')
@include('admin.partials.combo_confirm_modal')
@include('admin.partials.bundle_view_modal')
@include('admin.partials.bundle_remove_modal')
@include('admin.partials.patient_summary_overlay')
@include('admin.partials.clinical_ai_scribe_studio', [
    'role' => 'doctor',
    'targetEditorId' => 'doctor_diagnosis_text',
    'editorType' => 'ckeditor'
])
@include('admin.doctors.partials.modals')
@include('admin.partials.treatment-plan-viewer-modal')
@include('admin.doctors.partials.report_builder')
@include('admin.partials.admit_discharge_modal')
@include('admin.partials.clinical_alerts_modal')
@include('admin.patients.partials.nurse_chart_scripts_enhanced')
<script src="{{ asset('js/patient-summary.js') }}"></script>
<script src="{{ asset('js/speech-dictation.js') }}"></script>
<script src="{{ asset('js/clinical-ai-scribe-studio.js') }}"></script>
<script>
    document.addEventListener('DOMContentLoaded', function() {
        window.aiScribeStudio = new ClinicalAiScribeStudio({
            role: 'doctor',
            targetEditorSelector: '#doctor_diagnosis_text',
            editorType: 'ckeditor',
            patientId: window.patientId,
            encounterId: window.encounterId,
            taxonomy: 'clerking'
        });
    });
</script>
<script src="{{ asset('js/workbench-notes-shared.js') }}"></script>
<script src="{{ asset('js/encounter-procedures.js') }}"></script>
<script src="{{ asset('js/encounter-page.js') }}"></script>
@endsection
