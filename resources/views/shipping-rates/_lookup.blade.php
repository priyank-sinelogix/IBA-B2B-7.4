{{--
    The country + weight look-up, shared by the customer page and the admin preview.
    Expects: $version, $countries, $country, $weight, $unit, $weight_g, $results, $matrix, $error,
             $actionUrl (where the GET form goes), $pdfUrl (base URL of the PDF route for this page),
             $contactUrl (link for "contact our team", or null)
--}}
@php
    $fmtWeight = function ($g) {
        if ($g >= 1000) {
            return rtrim(rtrim(number_format($g / 1000, 3), '0'), '.').' kg';
        }
        return number_format($g).' g';
    };
@endphp

@push('styles')
<style>
    .sr-table td, .sr-table th { vertical-align: middle; }
    .sr-price { font-size: 1.2rem; font-weight: 700; color: #0f2a4a; white-space: nowrap; }
    .sr-row-ddp { background: #f3f8ff; }
    .sr-badge { display: inline-block; font-size: .72rem; font-weight: 600; padding: .3rem .55rem; border-radius: 6px; line-height: 1.2; }
    .sr-badge-ddp { background: #dbeafe; color: #1e40af; border: 1px solid #bfd5fb; }
    .sr-badge-dut { background: #fff4d6; color: #8a6200; border: 1px solid #f3dd9b; }
    .sr-notes { font-size: .86rem; color: #3e4c59; }
    .sr-empty { text-align: center; color: #7b8794; padding: 2.2rem 1rem; }
    .sr-empty i { font-size: 2rem; color: #b8c2cc; display: block; margin-bottom: .6rem; }
    .sr-slab-hit td { background: #fff9e6; font-weight: 600; }
    .select2-container { width: 100% !important; }
    #srForm .select2-container--bootstrap4 .select2-selection--single { height: calc(2.25rem + 2px); }
</style>
@endpush

<div class="card">
    <div class="card-header"><h3 class="card-title"><i class="fas fa-magnifying-glass mr-1 text-primary"></i> Find a shipping rate</h3></div>
    <form method="GET" action="{{ $actionUrl }}" id="srForm">
        <div class="card-body">
            <div class="form-row">
                <div class="form-group col-md-5">
                    <label for="srCountry">Destination country</label>
                    <select name="country" id="srCountry" class="form-control" required>
                        <option value="">Search for a country…</option>
                        @foreach($countries as $c)
                            <option value="{{ $c->id }}" {{ $country && $country->id === $c->id ? 'selected' : '' }}>{{ $c->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="form-group col-md-4">
                    <label for="srWeight">Parcel weight</label>
                    <div class="input-group">
                        <input type="number" step="any" min="0" name="weight" id="srWeight" value="{{ $weight }}" class="form-control" placeholder="e.g. 1.2" inputmode="decimal">
                        <div class="input-group-append" style="max-width:92px;">
                            <select name="unit" class="form-control" aria-label="Weight unit">
                                <option value="kg" {{ $unit === 'kg' ? 'selected' : '' }}>kg</option>
                                <option value="g" {{ $unit === 'g' ? 'selected' : '' }}>g</option>
                            </select>
                        </div>
                    </div>
                </div>
                <div class="form-group col-md-3 d-flex align-items-end">
                    <button class="btn btn-iba btn-block text-nowrap"><i class="fas fa-search mr-1"></i> Show rates</button>
                </div>
            </div>
            <small class="text-muted">Enter the chargeable weight of the parcel (actual or volumetric weight, as applicable). Rates are in USD.</small>
        </div>
    </form>

    @if($error)
        <div class="px-3 pb-3"><div class="alert alert-warning mb-0">{{ $error }}</div></div>
    @endif

    @if($country && $results !== null)
        <div class="card-body border-top">
            <div class="d-flex flex-wrap justify-content-between align-items-center mb-2">
                <h5 class="mb-1">Rates to <strong>{{ $country->name }}</strong> <span class="text-muted">for {{ $fmtWeight($weight_g) }}</span></h5>
                @if($pdfUrl)
                    <a href="{{ $pdfUrl }}?country={{ $country->id }}" target="_blank" class="btn btn-sm btn-outline-secondary mb-1"><i class="fas fa-file-pdf mr-1"></i> {{ $country->name }} rates (PDF)</a>
                @endif
            </div>
            <div class="table-responsive">
                <table class="table sr-table mb-0">
                    <thead>
                    <tr><th>Shipping service</th><th class="text-right">Rate (USD)</th><th>Duties &amp; taxes</th><th>Note</th></tr>
                    </thead>
                    <tbody>
                    @foreach($results as $r)
                        <tr class="{{ $r['is_ddp'] ? 'sr-row-ddp' : '' }}">
                            <td>
                                <strong>{{ $r['name'] }}</strong>
                                @if($r['description'])<div class="small text-muted">{{ $r['description'] }}</div>@endif
                            </td>
                            <td class="text-right">
                                @if($r['price'] !== null)<span class="sr-price">${{ number_format($r['price'], 2) }}</span>@else<span class="text-muted">—</span>@endif
                            </td>
                            <td>
                                @if($r['is_ddp'])
                                    <span class="sr-badge sr-badge-ddp"><i class="fas fa-circle-check mr-1"></i>DDP — duties &amp; taxes included</span>
                                @else
                                    <span class="sr-badge sr-badge-dut"><i class="fas fa-triangle-exclamation mr-1"></i>Duties &amp; taxes extra</span>
                                @endif
                            </td>
                            <td class="small text-muted">
                                @if($r['price'] !== null)
                                    Charged at the {{ $fmtWeight($r['slab_g']) }} slab.
                                @elseif(! empty($r['below_range']))
                                    This service starts at {{ $fmtWeight($r['min_g']) }}. For lighter parcels please use the other services.
                                @else
                                    This service's chart ends at {{ $fmtWeight($r['max_g']) }} —
                                    @if($contactUrl)<a href="{{ $contactUrl }}">contact our team</a>@else contact our team @endif
                                    for this weight.
                                @endif
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @elseif($country && $matrix)
        <div class="px-3 pb-3 text-muted">Enter the parcel weight to see the rate of each service for {{ $country->name }}.</div>
    @elseif(! $error)
        <div class="card-body border-top sr-empty">
            <i class="fas fa-earth-asia"></i>
            Choose a destination country and enter the parcel weight to see every shipping service and its rate in USD.
        </div>
    @endif
</div>

@if($country && $matrix && $matrix['rows'])
    <div class="card">
        <div class="card-header">
            <a data-toggle="collapse" href="#srFull" class="card-title text-dark" style="font-weight:600;"><i class="fas fa-table mr-1 text-primary"></i> All weight slabs for {{ $country->name }}</a>
        </div>
        <div id="srFull" class="collapse">
            <div class="card-body p-0">
                <div class="table-responsive" style="max-height:480px;overflow:auto;">
                    <table class="table table-sm table-hover sr-table mb-0">
                        <thead style="position:sticky;top:0;background:#fff;">
                        <tr>
                            <th>Weight</th>
                            @foreach($matrix['services'] as $s)
                                <th class="text-right">{{ $s['name'] }}@if($s['is_ddp'])<div><span class="sr-badge sr-badge-ddp" style="font-size:.62rem;">DDP</span></div>@endif</th>
                            @endforeach
                        </tr>
                        </thead>
                        <tbody>
                        @php $hit = null; @endphp
                        @foreach($matrix['rows'] as $g => $prices)
                            @php $isHit = $weight_g !== null && $hit === null && $g >= $weight_g; if ($isHit) { $hit = $g; } @endphp
                            <tr class="{{ $isHit ? 'sr-slab-hit' : '' }}">
                                <td>{{ $fmtWeight($g) }}</td>
                                @foreach($matrix['services'] as $s)
                                    <td class="text-right">{{ isset($prices[$s['id']]) ? '$'.number_format($prices[$s['id']], 2) : '' }}</td>
                                @endforeach
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
@endif

@push('scripts')
<script>
    document.addEventListener('DOMContentLoaded', function () {
        if (window.jQuery && jQuery.fn.select2) {
            jQuery('#srCountry').select2({ theme: 'bootstrap4', width: '100%', placeholder: 'Search for a country…' });
        }
    });
</script>
@endpush
