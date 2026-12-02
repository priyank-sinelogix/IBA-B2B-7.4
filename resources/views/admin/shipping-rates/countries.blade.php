@extends('admin.layouts.admin')
@section('title', 'Shipping Countries')

@section('title-actions')
    <a href="{{ url('/admin/shipping-rates') }}" class="btn btn-sm btn-outline-secondary ml-2" style="font-size:.85rem;font-weight:400;"><i class="fas fa-arrow-left mr-1"></i> Back to Shipping Rates</a>
@endsection

@section('content')
@if($errors->any())<div class="alert alert-danger py-2">{{ $errors->first() }}</div>@endif

<div class="row">
    <div class="col-lg-4">
        <div class="card">
            <div class="card-header"><h3 class="card-title">Add a country</h3></div>
            <form method="POST" action="{{ url('/admin/shipping-rates/countries') }}">
                @csrf
                <div class="card-body">
                    <input type="text" name="name" class="form-control" maxlength="150" required placeholder="Country name" value="{{ old('name') }}">
                    <div class="small text-muted mt-2">Countries named in an uploaded rate file are added automatically, so you only need this for a country you will fill in by hand.</div>
                </div>
                <div class="card-footer"><button class="btn btn-sm btn-primary">Add country</button></div>
            </form>
        </div>
    </div>

    <div class="col-lg-8">
        <div class="card">
            <div class="card-header d-flex justify-content-between align-items-center">
                <h3 class="card-title">Countries ({{ $countries->count() }})</h3>
                <form method="GET" class="form-inline"><input type="search" name="q" value="{{ $search }}" class="form-control form-control-sm" placeholder="Search…"></form>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive" style="max-height:640px;overflow:auto;">
                    <table class="table table-sm mb-0">
                        <thead style="position:sticky;top:0;background:#fff;"><tr><th>Name</th><th>Active</th><th>In live chart</th><th></th></tr></thead>
                        <tbody>
                        @forelse($countries as $c)
                            <tr>
                                <form method="POST" action="{{ url('/admin/shipping-rates/countries/'.$c->id) }}" id="cty{{ $c->id }}">@csrf @method('PUT')</form>
                                <td><input form="cty{{ $c->id }}" type="text" name="name" class="form-control form-control-sm" maxlength="150" required value="{{ $c->name }}"></td>
                                <td>
                                    <div class="custom-control custom-checkbox">
                                        <input form="cty{{ $c->id }}" type="checkbox" class="custom-control-input" id="cact{{ $c->id }}" name="is_active" value="1" {{ $c->is_active ? 'checked' : '' }}>
                                        <label class="custom-control-label" for="cact{{ $c->id }}"></label>
                                    </div>
                                </td>
                                <td>{!! isset($liveIds[$c->id]) ? '<span class="badge badge-approved">yes</span>' : '<span class="text-muted">—</span>' !!}</td>
                                <td class="text-right text-nowrap">
                                    <button form="cty{{ $c->id }}" class="btn btn-sm btn-primary">Save</button>
                                    <form method="POST" action="{{ url('/admin/shipping-rates/countries/'.$c->id) }}" class="d-inline" onsubmit="return confirm('Delete {{ addslashes($c->name) }}?')">@csrf @method('DELETE')
                                        <button class="btn btn-sm btn-outline-danger"><i class="fas fa-trash"></i></button>
                                    </form>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="text-center text-muted p-4">No countries{{ $search ? ' match "'.$search.'"' : ' yet' }}.</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
            <div class="card-footer small text-muted">A country with rates in a saved chart cannot be deleted — untick <em>Active</em> to hide it from customers instead.</div>
        </div>
    </div>
</div>
@endsection
