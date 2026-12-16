@section('scripts')
<script src="{{ asset('plugins/dataT/datatables.min.js') }}"></script>
<script src="{{ asset('plugins/ckeditor/ckeditor5/ckeditor.js') }}"></script>
<script src="{{ asset('js/clinical-context.js') }}"></script>
<script>
    window.CURRENT_USER_ID = {{ Auth::id() ?? 'null' }};
    window.currentWorkbenchRole = 'imaging';
    window.WORKBENCH_CONFIG = {
        csrf: '{{ csrf_token() }}',
        baseUrl: '{{ url("/") }}',
        isApprover: {{ ($isApprover ?? false) ? 'true' : 'false' }},
        requiresApproval: {{ ($requiresApproval ?? false) ? 'true' : 'false' }},
        // Hospital Config: off = orders are billed when placed and skip the Billing stage
        requiresBilling: {{ \App\Services\ClinicalOrderBillingService::requiresBilling('imaging') ? 'true' : 'false' }},
        pharmacyDefaultQtyToOne: {{ (bool) (appsettings('pharmacy_default_qty_to_one') ?? true) ? 'true' : 'false' }},
        currentUserId: {{ Auth::id() ?? 'null' }},
        imagingSearchPatientsUrl: '{{ route("imaging.search-patients") }}',
        requireApproval: {{ (bool) (appsettings('imaging_results_require_approval', 0)) ? 'true' : 'false' }},
        drSelfImg: {{ (bool) (appsettings('enable_doctor_self_imaging', 0)) ? 'true' : 'false' }},
        nrSelfImg: {{ (bool) (appsettings('enable_nurse_self_imaging', 0)) ? 'true' : 'false' }},
        imagingCategoryId: {{ appsettings('imaging_category_id', 6) }},
        routes: {
            'imaging.queue-counts': '{{ route("imaging.queue-counts") }}',
            'imaging.search-patients': '{{ route("imaging.search-patients") }}',
            'imaging.queue': '{{ route("imaging.queue") }}',
            'imaging.recordBilling': '{{ route("imaging.recordBilling") }}',
            'imaging.dismissRequests': '{{ route("imaging.dismissRequests") }}',
            'imaging.saveResult': '{{ route("imaging.saveResult") }}',
            'imaging.applyCombo': '{{ route("imaging.applyCombo") }}',
            'imaging.filterDoctors': '{{ route("imaging.filterDoctors") }}',
            'imaging.filterHmos': '{{ route("imaging.filterHmos") }}',
            'imaging.filterServices': '{{ route("imaging.filterServices") }}',
            'imaging.statistics': '{{ route("imaging.statistics") }}',
            'imaging.reports': '{{ route("imaging.reports") }}'
        }
    };
    window.INVEST_RES_SOURCE = 'imaging_workbench';
</script>
<script src="{{ asset('js/workbench-helper.js') }}"></script>
<script src="{{ asset('js/clinical-alerts-shared.js') }}"></script>
<script src="{{ versioned_asset('js/clinical-orders-shared.js') }}"></script>
@include('admin.partials.invest_res_js', ['resultContext' => 'imaging'])
@include('admin.partials.bulk_result_entry_js', ['resultContext' => 'imaging'])
@include('admin.partials.patient_search_js', [
    'search_context' => 'imaging',
    'search_url' => route('imaging.search-patients')
])
<script src="{{ versioned_asset('js/imaging-core.js') }}"></script>
<script src="{{ versioned_asset('js/imaging-results.js') }}"></script>
@include('admin.partials.hospital_contacts_modal')
@include('admin.partials.price_list_modal')
@endsection
