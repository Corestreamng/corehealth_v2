@section('scripts')
<script src="{{ asset('plugins/dataT/datatables.min.js') }}"></script>
<script src="{{ asset('plugins/ckeditor/ckeditor5/ckeditor.js') }}"></script>
<script src="{{ asset('js/workbench-notes-shared.js') }}"></script>
<script src="{{ asset('js/speech-dictation.js') }}"></script>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
<script src="{{ asset('js/clinical-context.js') }}"></script>
<script>
window.WORKBENCH_CONFIG = {
    pharmacyRequiresBilling: {{ \App\Services\ClinicalOrderBillingService::requiresBilling('pharmacy') ? 'true' : 'false' }},
    pharmacyDefaultQtyToOne: {{ (bool) (appsettings('pharmacy_default_qty_to_one') ?? true) ? 'true' : 'false' }},
    csrf: '{{ csrf_token() }}',
    baseUrl: '{{ url("/") }}',
    addServiceRoute: '{{ route("nursing-workbench.billing.add-service") }}',
    addLabRoute: '{{ route("nursing-workbench.billing.add-lab-bill") }}',
    addImagingRoute: '{{ route("nursing-workbench.billing.add-imaging-bill") }}',
    addConsumableRoute: '{{ route("nursing-workbench.billing.add-consumable") }}',
    removeBillBase: '{{ url("/nursing-workbench/remove-bill") }}',
    pendingBillsBase: '{{ url("/nursing-workbench/patient") }}',
    serviceRequestsBase: '{{ url("/nursing-workbench/patient") }}',
    billingSheetBase: '{{ url("/nursing-workbench/patient") }}',
    admissionBedBillingBase: '{{ url("/nursing-workbench/admission") }}',
    signSheetRoute: '{{ route("nursing-workbench.billing.sign-sheet") }}',
    sheetItemsRoute: '{{ route("nursing-workbench.billing.sheet-items.store") }}',
    sheetScope: 'maternity',
    billingMode: '{{ \App\Support\ClientSettings::workbench()["nursing_billing_mode"] }}',
    searchServicesRoute: '{{ route("maternity-workbench.search-services") }}',
    searchProductsRoute: '{{ route("nursing-workbench.search-products") }}',
    productBatchesRoute: '{{ route("maternity-workbench.product-batches") }}',
    investigationCategoryId: {{ (int) (appsettings('investigation_category_id', 2) ?: 2) }},
    imagingCategoryId: {{ (int) (appsettings('imaging_category_id', 6) ?: 6) }},
    resolvedStoreId: '{{ $resolvedStore->id ?? "" }}',
    resolvedStoreName: @json($resolvedStore->store_name ?? ''),
    accessibleStores: @json($stores ?? []),
    showMedicationOption: true,
    allowDoctorSetPrice: {{ appsettings('allow_doctor_set_procedure_price', '0') ? 'true' : 'false' }},
    hmos: @json(\App\Models\Hmo::with('scheme')->orderBy('name')->get()->map(fn($h) => ['id' => $h->id, 'name' => $h->name, 'scheme_name' => $h->scheme->name ?? 'Other'])),
    routes: {
        'maternity-workbench.queue.active-anc': '{{ route("maternity-workbench.queue.active-anc") }}',
        'maternity-workbench.queue.due-visits': '{{ route("maternity-workbench.queue.due-visits") }}',
        'maternity-workbench.queue.upcoming-edd': '{{ route("maternity-workbench.queue.upcoming-edd") }}',
        'maternity-workbench.queue.postnatal': '{{ route("maternity-workbench.queue.postnatal") }}',
        'maternity-workbench.queue.overdue-immunization': '{{ route("maternity-workbench.queue.overdue-immunization") }}',
        'maternity-workbench.queue.high-risk': '{{ route("maternity-workbench.queue.high-risk") }}',
        'maternity-workbench.queue.bed-requests': '{{ route("maternity-workbench.queue.bed-requests") }}',
        'maternity-workbench.queue.discharge-requests': '{{ route("maternity-workbench.queue.discharge-requests") }}',
        'maternity-workbench.queue.admitted-patients': '{{ route("maternity-workbench.queue.admitted-patients") }}',
        'maternity-workbench.queue.counts': '{{ route("maternity-workbench.queue.counts") }}',
        'maternity-workbench.enroll': '{{ route("maternity-workbench.enroll") }}',
        'maternity-workbench.search-patients': '{{ route("maternity-workbench.search-patients") }}',
        'maternity-workbench.outreach-tally': '{{ route("maternity-workbench.outreach-tally") }}',
        'maternity-workbench.outreach-reports': '{{ route("maternity-workbench.outreach-reports") }}'
    },
    labRequiresApproval: {{ (bool) appsettings('lab_results_require_approval') ? 'true' : 'false' }},
    imagingRequiresApproval: {{ (bool) appsettings('imaging_results_require_approval') ? 'true' : 'false' }},
    doctorSelfApproveLab: {{ (bool) appsettings('doctor_self_approve_lab_result') ? 'true' : 'false' }},
    nurseSelfApproveLab: {{ (bool) appsettings('nurse_self_approve_lab_result') ? 'true' : 'false' }},
    doctorSelfApproveImaging: {{ (bool) appsettings('doctor_self_approve_imaging_result') ? 'true' : 'false' }},
    nurseSelfApproveImaging: {{ (bool) appsettings('nurse_self_approve_imaging_result') ? 'true' : 'false' }},
    nurseCanAdmit: {{ (bool) (appsettings('nurse_can_admit') ?? true) || (auth()->user()?->hasAnyRole(['SUPERADMIN', 'ADMIN', 'DOCTOR']) ?? false) ? 'true' : 'false' }},
    nurseCanDischarge: {{ (bool) (appsettings('nurse_can_discharge') ?? true) || (auth()->user()?->hasAnyRole(['SUPERADMIN', 'ADMIN', 'DOCTOR']) ?? false) ? 'true' : 'false' }}
};
window.INVEST_RES_SOURCE = 'maternity';
</script>
<script src="{{ asset('js/workbench-helper.js') }}"></script>
@include('admin.shared.modals.request_details')
<script src="{{ asset('js/billing-shared.js') }}"></script>
<script src="{{ asset('js/request-details.js') }}"></script>
<script src="{{ asset('js/clinical-orders-shared.js') }}"></script>
<script src="{{ asset('js/immunization-module.js') }}"></script>
<script src="{{ versioned_asset('js/outreach-immunization.js') }}"></script>
@include('admin.partials.patient_search_js', [
    'search_context' => 'maternity',
    'search_url' => route('maternity-workbench.search-patients')
])
@include('admin.partials.invest_res_js')
@include('admin.partials.perform_investigation_modal')
@include('admin.partials.combo_confirm_modal')
@include('admin.partials.patient_summary_overlay')
@include('admin.partials.clinical_ai_scribe_studio', [
    'role' => 'maternity',
    'targetEditorId' => 'maternity-note-editor',
    'editorType' => 'ckeditor'
])
<script src="{{ asset('js/patient-summary.js') }}"></script>
<script src="{{ asset('js/clinical-ai-scribe-studio.js') }}"></script>
<script>
    document.addEventListener('DOMContentLoaded', function() {
        window.aiScribeStudio = new ClinicalAiScribeStudio({
            role: 'maternity',
            targetEditorSelector: '#maternity-note-editor',
            editorType: 'ckeditor',
            taxonomy: 'anc'
        });
    });
</script>
<script src="{{ versioned_asset('js/maternity-core.js') }}"></script>
<script src="{{ versioned_asset('js/maternity-anc.js') }}"></script>
<script src="{{ versioned_asset('js/maternity-delivery.js') }}"></script>
<script src="{{ versioned_asset('js/unified-bed-flow.js') }}"></script>
@include('admin.partials.hospital_contacts_modal')
@include('admin.partials.price_list_modal')
@endsection
