{{-- Scripts Partial — Encounter Intelligence Workbench --}}
{{-- Injects window.ENCOUNTER_WORKBENCH_CONFIG then loads the standalone JS module --}}

<script>
    window.ENCOUNTER_WORKBENCH_CONFIG = @json($config);
</script>

<script src="{{ asset('/plugins/dataT/datatables.js') }}"></script>
<script src="{{ versioned_asset('js/encounter-workbench.js') }}"></script>