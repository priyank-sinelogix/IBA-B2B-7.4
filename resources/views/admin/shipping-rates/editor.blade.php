@extends('admin.layouts.admin')
@section('title', 'Edit draft rates')

@section('title-actions')
    <a href="{{ url('/admin/shipping-rates') }}" class="btn btn-sm btn-outline-secondary ml-2" style="font-size:.85rem;font-weight:400;"><i class="fas fa-arrow-left mr-1"></i> Back to Shipping Rates</a>
@endsection

@section('content')
<div class="alert alert-warning py-2">
    <i class="fas fa-pen mr-1"></i> You are editing <strong>draft version {{ $draft->version_no }}</strong>. Nothing here is visible to customers until you publish it from the Shipping Rates page.
</div>
@if($errors->any())<div class="alert alert-danger py-2">{{ $errors->first() }}</div>@endif

<div class="row">
    <div class="col-lg-8">
        <div class="card">
            <div class="card-header d-flex flex-wrap justify-content-between align-items-center">
                <h3 class="card-title">Countries in the draft ({{ count($countries) }})</h3>
                <form method="GET" action="{{ url('/admin/shipping-rates/draft') }}" class="form-inline">
                    <label class="small mr-2 mb-0">Only countries with</label>
                    <select name="service" class="form-control form-control-sm mr-1" onchange="this.form.submit()">
                        <option value="">any service</option>
                        @foreach($services as $s)<option value="{{ $s->id }}" {{ $serviceId === $s->id ? 'selected' : '' }}>{{ $s->name }}</option>@endforeach
                    </select>
                </form>
            </div>
            <div class="card-body p-0">
                <div class="p-2 border-bottom"><input type="search" id="countryFilter" class="form-control form-control-sm" placeholder="Filter countries…"></div>
                <div class="table-responsive" style="max-height:620px;overflow:auto;">
                    <table class="table table-hover table-sm mb-0" id="countryTable">
                        <thead style="position:sticky;top:0;background:#fff;"><tr><th>Country</th><th>Services (weight slabs · up to)</th><th></th></tr></thead>
                        <tbody>
                        @forelse($countries as $id => $c)
                            <tr>
                                <td class="font-weight-bold">{{ $c['name'] }}</td>
                                <td class="small">
                                    @foreach($c['services'] as $s)
                                        <span class="badge {{ $s['ddp'] ? 'badge-primary' : 'badge-light border' }} mr-1" title="{{ $s['slabs'] }} slabs, up to {{ number_format($s['max_g']) }} g">{{ $s['name'] }} <span style="font-weight:400;">· {{ $s['slabs'] }} · {{ $s['max_g'] >= 1000 ? rtrim(rtrim(number_format($s['max_g'] / 1000, 2), '0'), '.').' kg' : $s['max_g'].' g' }}</span></span>
                                    @endforeach
                                </td>
                                <td class="text-right"><a href="{{ url('/admin/shipping-rates/draft/countries/'.$id.($serviceId ? '?service='.$serviceId : '')) }}" class="btn btn-sm btn-outline-primary">Edit{{ $serviceId ? ' this service' : '' }}</a></td>
                            </tr>
                        @empty
                            <tr><td colspan="3" class="text-center text-muted p-4">No rates in the draft yet.{{ $serviceId ? '' : ' Upload a file, or add a country below.' }}</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <div class="col-lg-4">
        <div class="card">
            <div class="card-header"><h3 class="card-title">Add rates for another country</h3></div>
            <div class="card-body">
                <select id="addCountry" class="form-control mb-2">
                    <option value="">Choose a country…</option>
                    @foreach($addable as $c)<option value="{{ $c->id }}">{{ $c->name }}</option>@endforeach
                </select>
                <button type="button" class="btn btn-sm btn-primary" onclick="var v=document.getElementById('addCountry').value; if(v){ location.href='{{ url('/admin/shipping-rates/draft/countries') }}/'+v; }">Open rate grid</button>
                <div class="small text-muted mt-2">Not in the list? Add it first under <a href="{{ url('/admin/shipping-rates/countries') }}">Countries</a>.</div>
            </div>
        </div>

        <div class="card">
            <div class="card-header"><h3 class="card-title">Change many prices at once</h3></div>
            <form method="POST" action="{{ url('/admin/shipping-rates/draft/adjust') }}"
                  onsubmit="return confirm('Apply this change to the draft? You can review it before publishing.')">
                @csrf
                <div class="card-body">
                    <div class="form-group">
                        <label class="small font-weight-bold">Service</label>
                        <select name="service_id" class="form-control form-control-sm">
                            <option value="">All services</option>
                            @foreach($services as $s)<option value="{{ $s->id }}" {{ (string) old('service_id', $serviceId) === (string) $s->id ? 'selected' : '' }}>{{ $s->name }}</option>@endforeach
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="small font-weight-bold">Countries <span class="text-muted font-weight-normal">(leave empty = all)</span></label>
                        <select name="country_ids[]" id="adjCountries" class="form-control" multiple>
                            @foreach($countries as $id => $c)<option value="{{ $id }}">{{ $c['name'] }}</option>@endforeach
                        </select>
                    </div>
                    <div class="form-row">
                        <div class="form-group col-6">
                            <label class="small font-weight-bold">Change by</label>
                            <select name="type" class="form-control form-control-sm">
                                <option value="percent" {{ old('type') === 'percent' ? 'selected' : '' }}>Percent (%)</option>
                                <option value="fixed" {{ old('type') === 'fixed' ? 'selected' : '' }}>Fixed amount (USD)</option>
                            </select>
                        </div>
                        <div class="form-group col-6">
                            <label class="small font-weight-bold">Amount</label>
                            <input type="number" step="0.01" name="value" class="form-control form-control-sm" placeholder="e.g. 5 or -2.5" value="{{ old('value') }}" required>
                        </div>
                    </div>
                    <div class="small text-muted">Prices are rounded to 2 decimals. Use a minus sign to reduce. Example: fuel surcharge +4% on DHL.</div>
                </div>
                <div class="card-footer"><button class="btn btn-sm btn-primary"><i class="fas fa-wand-magic-sparkles mr-1"></i> Apply to draft</button></div>
            </form>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
    document.addEventListener('DOMContentLoaded', function () {
        $('#adjCountries').select2({ theme: 'bootstrap4', width: '100%', placeholder: 'All countries' });
        $('#addCountry').select2({ theme: 'bootstrap4', width: '100%', placeholder: 'Choose a country…' });
        document.getElementById('countryFilter').addEventListener('input', function () {
            var q = this.value.toLowerCase();
            document.querySelectorAll('#countryTable tbody tr').forEach(function (tr) {
                tr.style.display = tr.textContent.toLowerCase().indexOf(q) === -1 ? 'none' : '';
            });
        });
    });
</script>
@endpush
