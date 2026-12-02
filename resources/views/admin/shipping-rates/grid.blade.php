@extends('admin.layouts.admin')
@section('title', $country->name.' — draft rates')

@section('title-actions')
    <a href="{{ url('/admin/shipping-rates/draft') }}" class="btn btn-sm btn-outline-secondary ml-2" style="font-size:.85rem;font-weight:400;"><i class="fas fa-arrow-left mr-1"></i> Back to the list</a>
@endsection

@push('styles')
<style>
    #rateGrid input { width: 100%; min-width: 74px; text-align: right; padding: .15rem .35rem; border: 1px solid #dfe3e8; border-radius: 4px; font-size: .85rem; }
    #rateGrid input:focus { border-color: #0fb98a; outline: none; box-shadow: 0 0 0 .15rem rgba(15,185,138,.15); }
    #rateGrid td, #rateGrid th { padding: .2rem .3rem; vertical-align: middle; }
    #rateGrid td.w input { text-align: left; font-weight: 600; }
    #rateGrid thead th { position: sticky; top: 0; background: #f4f6f8; z-index: 1; }
    #rateGrid tr.row-new td.w input { background: #fffbea; }
</style>
@endpush

@section('content')
<div class="alert alert-warning py-2">
    <i class="fas fa-pen mr-1"></i> Editing <strong>{{ $country->name }}</strong> in <strong>draft version {{ $draft->version_no }}</strong>{{ $onlyService ? ' — one service only' : '' }}.
    Weight is the upper limit of the slab in grams (1050 = over 1,000 g up to 1,050 g). Leave a price empty for "no rate". Customers see nothing until you publish.
</div>

<form method="POST" action="{{ url('/admin/shipping-rates/draft/countries/'.$country->id) }}" id="gridForm">
    @csrf @method('PUT')
    <input type="hidden" name="payload" id="payload">

    <div class="card">
        <div class="card-header d-flex flex-wrap justify-content-between align-items-center">
            <h3 class="card-title" id="gridCount"></h3>
            <div class="form-inline">
                <button type="button" class="btn btn-sm btn-outline-secondary mr-2" id="addRows"><i class="fas fa-plus mr-1"></i> Add 5 rows</button>
                <button type="button" class="btn btn-sm btn-outline-secondary mr-2" id="sortRows"><i class="fas fa-arrow-down-1-9 mr-1"></i> Sort by weight</button>
                <span class="small text-muted mr-1">Fill slabs</span>
                <input type="number" id="fillFrom" class="form-control form-control-sm mr-1" style="width:84px" placeholder="from g" min="1">
                <input type="number" id="fillTo" class="form-control form-control-sm mr-1" style="width:84px" placeholder="to g" min="1">
                <input type="number" id="fillStep" class="form-control form-control-sm mr-1" style="width:84px" placeholder="step g" min="1">
                <button type="button" class="btn btn-sm btn-outline-primary" id="fillBtn">Add</button>
            </div>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive" style="max-height:640px;overflow:auto;">
                <table class="table table-sm mb-0" id="rateGrid"><thead></thead><tbody></tbody></table>
            </div>
        </div>
        <div class="card-footer d-flex flex-wrap justify-content-between align-items-center">
            <div class="form-inline">
                @if(! $onlyService && $otherServices->count())
                    <select id="addService" class="form-control form-control-sm mr-1">
                        <option value="">Add a service column…</option>
                        @foreach($otherServices as $s)<option value="{{ $s->id }}">{{ $s->name }}</option>@endforeach
                    </select>
                    <button type="button" class="btn btn-sm btn-outline-secondary" id="addServiceBtn">Add column</button>
                @endif
            </div>
            <div>
                <a href="{{ url('/admin/shipping-rates/draft') }}" class="btn btn-outline-secondary">Cancel</a>
                <button class="btn btn-primary" id="saveBtn"><i class="fas fa-floppy-disk mr-1"></i> Save to draft</button>
            </div>
        </div>
    </div>
</form>
@endsection

@push('scripts')
<script>
(function () {
    // The grid lives in JS and is posted as ONE json field — a full 30 kg table has more inputs than PHP's max_input_vars allows.
    var columns = @json($columns);
    var rows = @json($jsRows);
    var otherServices = @json($jsOthers);
    var thead = document.querySelector('#rateGrid thead'), tbody = document.querySelector('#rateGrid tbody');
    var dirty = false;

    function esc(s) { var d = document.createElement('div'); d.textContent = s; return d.innerHTML; }

    function render() {
        var h = '<tr><th style="min-width:110px">Weight (g)</th>';
        columns.forEach(function (c) {
            h += '<th class="text-center">' + esc(c.name) + (c.is_ddp ? '<div><span class="badge badge-primary">DDP</span></div>' : '') + (c.is_active === false ? '<div><span class="badge badge-secondary">inactive</span></div>' : '') + '</th>';
        });
        thead.innerHTML = h + '</tr>';

        var b = '';
        rows.forEach(function (r, i) {
            b += '<tr class="' + (r.isNew ? 'row-new' : '') + '"><td class="w"><input type="text" inputmode="numeric" data-r="' + i + '" data-f="w" value="' + esc(r.w) + '"></td>';
            columns.forEach(function (c) {
                b += '<td><input type="text" inputmode="decimal" data-r="' + i + '" data-s="' + c.id + '" value="' + esc((r.p && r.p[c.id]) || '') + '"></td>';
            });
            b += '</tr>';
        });
        tbody.innerHTML = b;
        document.getElementById('gridCount').textContent = '{{ $country->name }} — ' + rows.length + ' weight slabs × ' + columns.length + ' service' + (columns.length === 1 ? '' : 's');
    }

    tbody.addEventListener('input', function (e) {
        var t = e.target, r = rows[+t.dataset.r];
        if (!r) { return; }
        dirty = true;
        if (t.dataset.f === 'w') { r.w = t.value; } else { r.p = r.p || {}; r.p[t.dataset.s] = t.value; }
    });

    function blankRow(w) { return { w: w ? String(w) : '', p: {}, isNew: true }; }

    document.getElementById('addRows').onclick = function () { for (var i = 0; i < 5; i++) { rows.push(blankRow()); } render(); };
    document.getElementById('sortRows').onclick = function () {
        rows.sort(function (a, b) { return (parseInt(a.w, 10) || 1e12) - (parseInt(b.w, 10) || 1e12); });
        render();
    };
    document.getElementById('fillBtn').onclick = function () {
        var from = parseInt(document.getElementById('fillFrom').value, 10), to = parseInt(document.getElementById('fillTo').value, 10), step = parseInt(document.getElementById('fillStep').value, 10);
        if (!(from > 0 && to >= from && step > 0)) { alert('Enter from, to and step in grams (to must not be smaller than from).'); return; }
        if ((to - from) / step > 2000) { alert('That would add too many rows.'); return; }
        var have = {}; rows.forEach(function (r) { have[parseInt(r.w, 10)] = true; });
        for (var w = from; w <= to; w += step) { if (!have[w]) { rows.push(blankRow(w)); } }
        rows.sort(function (a, b) { return (parseInt(a.w, 10) || 1e12) - (parseInt(b.w, 10) || 1e12); });
        dirty = true; render();
    };

    var addBtn = document.getElementById('addServiceBtn');
    if (addBtn) {
        addBtn.onclick = function () {
            var sel = document.getElementById('addService'), id = parseInt(sel.value, 10);
            if (!id) { return; }
            var svc = otherServices.filter(function (s) { return s.id === id; })[0];
            columns.push({ id: id, name: svc.name, is_ddp: false, is_active: true });
            sel.querySelector('option[value="' + id + '"]').remove(); sel.value = '';
            dirty = true; render();
        };
    }

    document.getElementById('gridForm').addEventListener('submit', function () {
        var data = { services: columns.map(function (c) { return c.id; }), rows: rows.map(function (r) { return { w: (r.w || '').trim(), p: r.p || {} }; }) };
        document.getElementById('payload').value = JSON.stringify(data);
        dirty = false;
    });
    window.addEventListener('beforeunload', function (e) { if (dirty) { e.preventDefault(); e.returnValue = ''; } });

    if (!rows.length) { for (var i = 0; i < 10; i++) { rows.push(blankRow()); } }
    render();
})();
</script>
@endpush
