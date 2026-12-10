@php
    $baseUnitLabel = $product?->base_unit_name ?: 'Unit';
    $pkgs = $product && $product->relationLoaded('packagings')
        ? $product->packagings->sortBy('level')->values()
        : ($product ? $product->packagings()->orderBy('level')->get() : collect());
    $pkgPayload = $pkgs->map(fn ($p) => [
        'id' => $p->id,
        'name' => $p->name,
        'level' => $p->level,
        'base_unit_qty' => (float) $p->base_unit_qty,
        'is_default_purchase' => (bool) $p->is_default_purchase,
        'is_default_dispense' => (bool) $p->is_default_dispense,
    ])->values();
    $selectId = $selectId ?? 'global-pricing-unit-select';
@endphp
<div class="alert alert-light border d-flex flex-wrap align-items-center justify-content-between py-2 px-3 mb-3"
     style="gap: 10px; background: #f8fafc;">
    <div>
        <div class="small font-weight-bold text-dark mb-1">
            <i class="mdi mdi-package-variant-closed text-primary mr-1"></i>
            Pricing Unit &amp; Packaging Hierarchy
        </div>
        <div class="d-flex flex-wrap align-items-center" style="gap: 4px;">
            <span class="badge badge-primary">Base Unit: {{ $baseUnitLabel }}</span>
            @forelse($pkgs as $p)
                <span class="badge badge-light border text-dark">
                    1 {{ $p->name }} = {{ (float) $p->base_unit_qty == intval($p->base_unit_qty) ? intval($p->base_unit_qty) : $p->base_unit_qty }} {{ $baseUnitLabel }}
                </span>
            @empty
                <span class="small text-muted ml-1">No extra packaging levels configured</span>
            @endforelse
        </div>
        <small class="text-muted d-block mt-1">
            All database prices and tariffs are stored per <strong>{{ $baseUnitLabel }}</strong>. Pick any packaging level to enter prices per pack — amounts divide automatically.
        </small>
    </div>
    <div style="min-width: 240px;">
        <label class="small font-weight-bold text-muted mb-1 d-block" for="{{ $selectId }}">
            Enter Prices Per Unit:
        </label>
        <select id="{{ $selectId }}" class="form-control form-control-sm font-weight-bold pkg-global-unit-select"
                data-base-unit="{{ $baseUnitLabel }}"
                data-packagings='@json($pkgPayload)'>
            <option value="1" data-factor="1" data-pkg-name="{{ $baseUnitLabel }}">{{ $baseUnitLabel }} (Base Unit, 1)</option>
            @foreach($pkgs as $p)
                @if((float) $p->base_unit_qty > 1)
                    <option value="{{ (float) $p->base_unit_qty }}"
                            data-factor="{{ (float) $p->base_unit_qty }}"
                            data-pkg-name="{{ $p->name }}">
                        {{ $p->name }} ({{ (float) $p->base_unit_qty }} {{ $baseUnitLabel }})
                    </option>
                @endif
            @endforeach
        </select>
    </div>
</div>
