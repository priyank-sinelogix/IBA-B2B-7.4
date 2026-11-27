@extends('admin.layouts.admin')
@section('title', 'Fabric Library')

@section('content')
<div class="card">
    <div class="card-header d-flex flex-wrap justify-content-between align-items-center">
        <h3 class="card-title">All fabrics <small class="text-muted">({{ number_format($fabrics->total()) }})</small></h3>
        <a href="{{ url('/admin/design-library/fabrics/create') }}" class="btn btn-sm btn-primary"><i class="fas fa-plus mr-1"></i> Add Fabric</a>
    </div>
    <div class="card-body p-0">
        <form class="d-flex flex-wrap p-3 border-bottom" method="GET" style="row-gap:.5rem;">
            <select name="company_id" id="companyFilterSelect" class="form-control mr-2" style="max-width:220px;">
                <option value=""></option>
                @if($selectedCompany ?? null)<option value="{{ $selectedCompany->id }}" selected>{{ $selectedCompany->name }}</option>@endif
            </select>
            <script>
                document.addEventListener('DOMContentLoaded', function () {
                    ibaAjaxSelect2('#companyFilterSelect', 'companies', { placeholder: 'Assigned to client...', allowClear: true });
                    $('#companyFilterSelect').on('select2:select select2:clear', function () { $(this).closest('form').submit(); });
                });
            </script>
            <select name="category_id" class="form-control mr-2" style="max-width:170px;" onchange="this.form.submit()">
                <option value="">All fabric types</option>
                @foreach($categories as $c)<option value="{{ $c->id }}" {{ (string) request('category_id') === (string) $c->id ? 'selected' : '' }}>{{ $c->name }}</option>@endforeach
            </select>
            <select name="availability" class="form-control mr-2" style="max-width:170px;" onchange="this.form.submit()">
                <option value="">Any availability</option>
                @foreach(\App\Models\DesignFabric::AVAILABILITY as $key => $label)<option value="{{ $key }}" {{ request('availability') === $key ? 'selected' : '' }}>{{ $label }}</option>@endforeach
            </select>
            <select name="visibility" class="form-control mr-2" style="max-width:150px;" onchange="this.form.submit()">
                <option value="">Any visibility</option>
                <option value="public" {{ request('visibility') === 'public' ? 'selected' : '' }}>All clients</option>
                <option value="restricted" {{ request('visibility') === 'restricted' ? 'selected' : '' }}>Restricted</option>
                <option value="exclusive" {{ request('visibility') === 'exclusive' ? 'selected' : '' }}>Exclusive</option>
            </select>
            <select name="status" class="form-control mr-2" style="max-width:130px;" onchange="this.form.submit()">
                <option value="">Any status</option>
                <option value="active" {{ request('status') === 'active' ? 'selected' : '' }}>Visible</option>
                <option value="hidden" {{ request('status') === 'hidden' ? 'selected' : '' }}>Hidden</option>
            </select>
            @include('admin.partials.list-toolbar', ['searchPlaceholder' => 'Code, name or composition...'])
        </form>

        <form method="POST" action="{{ url('/admin/design-library/fabrics/bulk') }}" id="dlBulkForm">
            @csrf
            <div class="d-flex flex-wrap align-items-center p-3 border-bottom bg-light" style="gap:.5rem;">
                <span class="small text-muted"><strong id="dlSelectedCount">0</strong> ticked</span>
                <select name="action" id="dlBulkAction" class="form-control form-control-sm" style="max-width:260px;">
                    <option value="hide">Hide from customers</option>
                    <option value="show">Show to customers</option>
                    <option value="make_public">Make visible to all clients</option>
                    <option value="make_restricted">Make restricted to client(s)…</option>
                    <option value="make_exclusive">Make exclusive to client(s)…</option>
                    <option value="assign">Add client(s) to access list…</option>
                    <option value="unassign">Remove client(s) from access list…</option>
                    <option value="delete">Delete</option>
                </select>
                <div id="dlBulkClientsWrap" style="min-width:260px;max-width:360px;flex:1;">
                    <select name="company_ids[]" id="dlBulkClients" class="form-control form-control-sm" multiple></select>
                </div>
                <button class="btn btn-sm btn-primary">Apply to ticked</button>
            </div>

            <div class="table-responsive">
            <table class="table table-hover mb-0">
                <thead><tr>
                    <th style="width:36px;"><input type="checkbox" id="dlCheckAll" title="Tick all on this page"></th>
                    <th></th><th>Code</th><th>Name</th><th>Type</th><th>Composition</th><th>GSM</th><th>Colours</th><th>Availability</th><th>Visibility</th><th>Status</th><th></th>
                </tr></thead>
                <tbody>
                @forelse($fabrics as $fabric)
                    <tr>
                        <td><input type="checkbox" name="ids[]" value="{{ $fabric->id }}" class="dl-row-check"></td>
                        <td><img src="{{ $fabric->thumbUrl() }}" loading="lazy" style="width:44px;height:44px;object-fit:cover;border-radius:6px;"></td>
                        <td><a href="{{ url('/admin/design-library/fabrics/'.$fabric->id.'/edit') }}">{{ $fabric->code }}</a></td>
                        <td>{{ $fabric->name }}</td>
                        <td>{{ optional($fabric->category)->name ?? '—' }}</td>
                        <td>{{ $fabric->composition ?: '—' }}</td>
                        <td>{{ $fabric->gsm ?: '—' }}</td>
                        <td>
                            @foreach($fabric->colours->take(5) as $colour)
                                <span title="{{ $colour->name }}" style="display:inline-block;width:14px;height:14px;border-radius:50%;background:{{ $colour->hex ?: '#ddd' }};border:1px solid rgba(0,0,0,.2);"></span>
                            @endforeach
                            @if($fabric->colours->count() > 5)<small class="text-muted">+{{ $fabric->colours->count() - 5 }}</small>@endif
                            @if($fabric->colours->isEmpty())—@endif
                        </td>
                        <td>{{ $fabric->availabilityLabel() }}</td>
                        <td>
                            @if($fabric->visibility === 'public') <span class="badge badge-light border">All clients</span>
                            @else
                                <span class="badge {{ $fabric->visibility === 'exclusive' ? 'badge-primary' : 'badge-warning' }} text-capitalize">{{ $fabric->visibility }}</span>
                                <a href="{{ url('/admin/design-library/fabrics/'.$fabric->id.'/edit') }}" class="small text-muted">{{ $fabric->companies_count }} client(s)</a>
                            @endif
                        </td>
                        <td>{!! $fabric->is_active ? '<span class="badge badge-approved">Visible</span>' : '<span class="badge badge-secondary">Hidden</span>' !!}</td>
                        <td class="text-nowrap">
                            <a href="{{ url('/admin/design-library/fabrics/'.$fabric->id.'/edit') }}" class="btn btn-sm btn-outline-secondary">Edit</a>
                            <button type="button" class="btn btn-sm btn-outline-secondary" onclick="dlAction('{{ url('/admin/design-library/fabrics/'.$fabric->id.'/toggle') }}', 'POST')">{{ $fabric->is_active ? 'Hide' : 'Show' }}</button>
                            <button type="button" class="btn btn-sm btn-outline-danger" onclick="dlAction('{{ url('/admin/design-library/fabrics/'.$fabric->id) }}', 'DELETE', 'Delete fabric {{ $fabric->code }}?')">Delete</button>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="12" class="text-center text-muted p-4">No fabrics found. <a href="{{ url('/admin/design-library/fabrics/create') }}">Add one</a>.</td></tr>
                @endforelse
                </tbody>
            </table>
            </div>
        </form>
    </div>
    <div class="card-footer">{{ $fabrics->links() }}</div>
</div>
@endsection

@push('scripts')
    @include('admin.design-library._row-actions-js')
@endpush
