@section('scripts')
<script src="{{ asset('assets/js/chosen.jquery.min.js') }}"></script>
<script src="{{ asset('plugins/ckeditor/ckeditor5/ckeditor.js') }}"></script>
<script>
    window.WORKBENCH_CONFIG = {
        csrf: '{{ csrf_token() }}',
        baseUrl: '{{ url("/") }}',
        procedureId: '{{ $procedure->id }}',
        patientId: '{{ $procedure->patient_id ?? "" }}',
        scheduledDate: '{{ $procedure->scheduled_date ?? "" }}',
        scheduledTime: '{{ $procedure->scheduled_time ?? "" }}',
        addServiceRoute: '{{ route("patient-procedures.items.service", $procedure->id) }}',
        addLabRoute: '{{ route("patient-procedures.items.lab", $procedure->id) }}',
        addImagingRoute: '{{ route("patient-procedures.items.imaging", $procedure->id) }}',
        addConsumableRoute: '{{ route("patient-procedures.items.medication", $procedure->id) }}',
        removeBillBase: '/patient-procedures/{{ $procedure->id }}/items',
        pendingBillsBase: '/patient-procedures/{{ $procedure->id }}/pending-bills',
        serviceRequestsBase: '/patient-procedures/{{ $procedure->id }}/service-requests',
        searchServicesRoute: '{{ route("nursing-workbench.search-services") }}',
        searchProductsRoute: '{{ route("nursing-workbench.search-products") }}',
        productBatchesRoute: '{{ route("nursing-workbench.product-batches") }}',
        investigationCategoryId: {{ (int) (appsettings('investigation_category_id', 2) ?: 2) }},
        imagingCategoryId: {{ (int) (appsettings('imaging_category_id', 6) ?: 6) }},
        actualStartTime: '{{ $procedure->actual_start_time ? $procedure->actual_start_time->timestamp : "" }}',
        pageRole: '{{ $pageRole ?? "" }}',
        storeId: '{{ $resolvedStore?->id ?? "" }}',
        accessibleStores: {!! json_encode($accessibleStores ?? []) !!},
        tariffGuideRoute: '{{ route("patient-procedures.tariff-guide", $procedure->id) }}',
        billBaseFeeRoute: '{{ route("patient-procedures.bill-base-fee", $procedure->id) }}',
        checklistToggleRoute: '{{ route("patient-procedures.checklist-toggle", $procedure->id) }}',
        labHistoryRoute: '{{ route("patient-procedures.lab-history", $procedure->id) }}',
        imagingHistoryRoute: '{{ route("patient-procedures.imaging-history", $procedure->id) }}',
        medicationHistoryRoute: '{{ route("patient-procedures.medication-history", $procedure->id) }}',
        isSurgical: {{ ($procedure->is_surgical ?? false) ? 'true' : 'false' }},
        pharmacyDefaultQtyToOne: {{ (bool) (appsettings('pharmacy_default_qty_to_one') ?? true) ? 'true' : 'false' }},
    };
    window.BILLING_KIT_CONFIG = window.WORKBENCH_CONFIG;
</script>
<script src="{{ asset('js/workbench-helper.js') }}"></script>
<script src="{{ asset('js/billing-shared.js') }}"></script>
<script src="{{ asset('js/request-details.js') }}"></script>
<script src="{{ versioned_asset('js/clinical-orders-shared.js') }}"></script>

@hasanyrole('SUPERADMIN|ADMIN|DOCTOR|Nurse|RECORD')
@include('admin.partials.treatment-plan-viewer-modal')
@endhasanyrole

<script src="{{ asset('js/procedure-show.js') }}"></script>
@endsection
