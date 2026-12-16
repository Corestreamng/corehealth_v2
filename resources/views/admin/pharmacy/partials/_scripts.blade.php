@section('scripts')
<script src="{{ asset('plugins/dataT/datatables.min.js') }}"></script>
<script src="{{ asset('plugins/ckeditor/ckeditor5/ckeditor.js') }}"></script>
<script src="{{ asset('js/clinical-context.js') }}"></script>
<!-- Chart.js for transaction analytics -->
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
<!-- SheetJS for Excel export -->
<script src="https://cdn.jsdelivr.net/npm/xlsx@0.18.5/dist/xlsx.full.min.js"></script>

<script>
window.WORKBENCH_CONFIG = {
    csrf: '{{ csrf_token() }}',
    baseUrl: '{{ url("/") }}',
    activeStoreId: '{{ $resolvedStore->id ?? "" }}',
    activeStoreName: '{{ addslashes($resolvedStore->store_name ?? "") }}',
    // Hospital Config "Prescriptions require billing": off = billed when the doctor orders.
    pharmacyRequiresBilling: {{ \App\Services\ClinicalOrderBillingService::requiresBilling('pharmacy') ? 'true' : 'false' }},
    pharmacyDefaultQtyToOne: {{ (bool) (appsettings('pharmacy_default_qty_to_one') ?? true) ? 'true' : 'false' }},
    routes: {
        'pharmacy.queue-counts': '{{ route("pharmacy.queue-counts") }}',
        'pharmacy.dispense-free-form': '{{ route("pharmacy.dispense-free-form") }}',
        'pharmacy.returns.index': '{{ route("pharmacy.returns.index") }}',
        'pharmacy.returns.datatables': '{{ route("pharmacy.returns.datatables") }}',
        'pharmacy.returns.search-dispensed': '{{ route("pharmacy.returns.search-dispensed") }}',
        'pharmacy.returns.bulk-store': '{{ route("pharmacy.returns.bulk-store") }}',
        'pharmacy.returns.bulk-approve': '{{ route("pharmacy.returns.bulk-approve") }}',
        'pharmacy.returns.bulk-reject': '{{ route("pharmacy.returns.bulk-reject") }}',
        'pharmacy.applyCombo': '{{ route("pharmacy.applyCombo") }}',
        'pharmacy.reports.print-stock': '{{ route("pharmacy.reports.print-stock") }}',
        'pharmacy.reports.export-stock': '{{ route("pharmacy.reports.export-stock") }}'
    }
};
</script>
<script src="{{ asset('js/workbench-helper.js') }}"></script>
<script src="{{ versioned_asset('js/packaging-price-helper.js') }}"></script>
@include('admin.partials.patient_search_js', ['search_context' => 'pharmacy'])
<script src="{{ versioned_asset('js/pharmacy-dispensing.js') }}"></script>
<script src="{{ versioned_asset('js/pharmacy-returns.js') }}"></script>
<script src="{{ versioned_asset('js/pharmacy-stock.js') }}"></script>
<script src="{{ versioned_asset('js/pharmacy-reports.js') }}"></script>
<script src="{{ versioned_asset('js/pharmacy-core.js') }}"></script>
<script src="{{ versioned_asset('js/pharmacy-till.js') }}"></script>
<script src="{{ versioned_asset('js/pharmacy-trash.js') }}"></script>
<script src="{{ versioned_asset('js/billing-my-transactions.js') }}"></script>
<script src="{{ versioned_asset('js/my-activity.js') }}"></script>
@include('admin.partials.clinical_alerts_modal')
@include('admin.partials.hospital_contacts_modal')
@include('admin.partials.price_list_modal', ['products_only' => true])
<script src="{{ asset('js/clinical-alerts-shared.js') }}"></script>

<script src="{{ versioned_asset('js/clinical-orders-shared.js') }}"></script>
@endsection
