{{-- Organisation Receivables: bills charged to an organisation, aged, with part payments --}}
@php $orgCat = $categories['organization_receivables'] ?? ['details' => [], 'total' => 0, 'description' => '']; @endphp
<div class="tab-pane fade" id="organisationReceivables" role="tabpanel">
    <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
        <p class="text-muted mb-0"><i class="mdi mdi-information-outline mr-1"></i> {{ $orgCat['description'] }}</p>
        <span class="badge bg-light text-dark">Total: ₦{{ number_format($orgCat['total'] ?? 0, 2) }}</span>
    </div>
    <div class="table-responsive">
        <table class="table table-hover" id="organisationTable">
            <thead class="table-light">
                <tr>
                    <th>Date</th>
                    <th>Organisation</th>
                    <th>Patient &amp; Reference</th>
                    <th>Aging</th>
                    <th class="text-right">Billed</th>
                    <th class="text-right">Paid</th>
                    <th class="text-right">Outstanding</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse($orgCat['details'] as $item)
                    @php
                        [$agingClass, $agingLabel] = match ($item['aging_bucket']) {
                            '1_30' => ['aging-1-30', '1-30 Days'],
                            '31_60' => ['aging-31-60', '31-60 Days'],
                            '61_90' => ['aging-61-90', '61-90 Days'],
                            'over_90' => ['aging-over-90', '90+ Days'],
                            default => ['aging-current', 'Current'],
                        };
                    @endphp
                    <tr>
                        <td>{{ $item['date'] }}<br><small class="text-muted">{{ $item['days_old'] }} d</small></td>
                        <td><strong>{{ $item['name'] }}</strong><br><small class="text-muted">Bill #{{ $item['id'] }}</small></td>
                        <td><span class="text-muted small">{{ $item['reference'] }}</span></td>
                        <td>
                            <span class="aging-badge {{ $agingClass }}">{{ $agingLabel }}</span>
                            @if(($item['status'] ?? '') === 'pending_audit')
                                <span class="badge bg-warning text-dark d-block mt-1">Awaiting audit</span>
                            @endif
                        </td>
                        <td class="text-right">₦{{ number_format($item['billed'], 2) }}</td>
                        <td class="text-right text-success">₦{{ number_format($item['paid'], 2) }}</td>
                        <td class="text-right"><strong class="text-danger">₦{{ number_format($item['amount'], 2) }}</strong></td>
                        <td>
                            <a class="btn btn-xs btn-outline-primary" href="{{ route('organizations.bills', $item['organization_id']) }}">Settle</a>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="8" class="text-center py-4 text-muted">
                            <i class="mdi mdi-check-circle mdi-48px text-success"></i>
                            <p class="mb-0 mt-2">No organisation receivables found</p>
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
