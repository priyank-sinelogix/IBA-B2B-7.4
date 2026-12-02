@extends('admin.layouts.admin')
@section('title', 'Shipping Services')

@section('title-actions')
    <a href="{{ url('/admin/shipping-rates') }}" class="btn btn-sm btn-outline-secondary ml-2" style="font-size:.85rem;font-weight:400;"><i class="fas fa-arrow-left mr-1"></i> Back to Shipping Rates</a>
@endsection

@section('content')
@if($errors->any())<div class="alert alert-danger py-2">{{ $errors->first() }}</div>@endif

<div class="card">
    <div class="card-header"><h3 class="card-title">Add a service</h3></div>
    <form method="POST" action="{{ url('/admin/shipping-rates/services') }}">
        @csrf
        <div class="card-body">
            <div class="form-row">
                <div class="form-group col-md-3">
                    <label class="small font-weight-bold">Name * <span class="text-muted font-weight-normal">(shown exactly as typed)</span></label>
                    <input type="text" name="name" class="form-control form-control-sm" maxlength="100" required placeholder="e.g. DHL E-COMM" value="{{ old('name') }}">
                </div>
                <div class="form-group col-md-4">
                    <label class="small font-weight-bold">Description <span class="text-muted font-weight-normal">(optional, shown to customers)</span></label>
                    <input type="text" name="description" class="form-control form-control-sm" maxlength="255" value="{{ old('description') }}">
                </div>
                <div class="form-group col-md-2">
                    <label class="small font-weight-bold">Sort order</label>
                    <input type="number" name="sort_order" class="form-control form-control-sm" min="0" placeholder="last" value="{{ old('sort_order') }}">
                </div>
                <div class="form-group col-md-2 d-flex align-items-end">
                    <div class="custom-control custom-checkbox mb-2">
                        <input type="checkbox" class="custom-control-input" id="newDdp" name="is_ddp" value="1" {{ old('is_ddp') ? 'checked' : '' }}>
                        <label class="custom-control-label" for="newDdp">DDP (duties &amp; taxes included)</label>
                    </div>
                </div>
                <div class="form-group col-md-1 d-flex align-items-end"><button class="btn btn-sm btn-primary mb-2">Add</button></div>
            </div>
        </div>
    </form>
</div>

<div class="card">
    <div class="card-header"><h3 class="card-title">Services ({{ $services->count() }})</h3>
        <div class="card-tools small text-muted">Customers see services in this order. Changes apply immediately, to every version.</div>
    </div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-sm mb-0">
                <thead><tr><th style="min-width:180px">Name</th><th style="min-width:200px">Description</th><th style="width:90px">Order</th><th>DDP</th><th>Active</th><th class="text-right">Countries<br><small class="text-muted">live / draft</small></th><th></th></tr></thead>
                <tbody>
                @forelse($services as $s)
                    <tr>
                        <form method="POST" action="{{ url('/admin/shipping-rates/services/'.$s->id) }}" id="svc{{ $s->id }}">@csrf @method('PUT')</form>
                        <td><input form="svc{{ $s->id }}" type="text" name="name" class="form-control form-control-sm" maxlength="100" required value="{{ $s->name }}"></td>
                        <td><input form="svc{{ $s->id }}" type="text" name="description" class="form-control form-control-sm" maxlength="255" value="{{ $s->description }}"></td>
                        <td><input form="svc{{ $s->id }}" type="number" name="sort_order" class="form-control form-control-sm" min="0" value="{{ $s->sort_order }}"></td>
                        <td>
                            <div class="custom-control custom-checkbox">
                                <input form="svc{{ $s->id }}" type="checkbox" class="custom-control-input" id="ddp{{ $s->id }}" name="is_ddp" value="1" {{ $s->is_ddp ? 'checked' : '' }}>
                                <label class="custom-control-label" for="ddp{{ $s->id }}">{{ $s->is_ddp ? 'DDP' : '' }}</label>
                            </div>
                        </td>
                        <td>
                            <div class="custom-control custom-checkbox">
                                <input form="svc{{ $s->id }}" type="checkbox" class="custom-control-input" id="act{{ $s->id }}" name="is_active" value="1" {{ $s->is_active ? 'checked' : '' }}>
                                <label class="custom-control-label" for="act{{ $s->id }}"></label>
                            </div>
                        </td>
                        <td class="text-right small text-muted">{{ $liveCounts[$s->id] ?? 0 }} / {{ $draftCounts[$s->id] ?? 0 }}</td>
                        <td class="text-right text-nowrap">
                            <button form="svc{{ $s->id }}" class="btn btn-sm btn-primary">Save</button>
                            <form method="POST" action="{{ url('/admin/shipping-rates/services/'.$s->id) }}" class="d-inline" onsubmit="return confirm('Delete {{ addslashes($s->name) }}?')">@csrf @method('DELETE')
                                <button class="btn btn-sm btn-outline-danger"><i class="fas fa-trash"></i></button>
                            </form>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="text-center text-muted p-4">No services yet. Add one above, or upload a rate file — services in it are created automatically.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
    <div class="card-footer small text-muted">
        A service that already has rates in a saved chart cannot be deleted — untick <em>Active</em> to hide it from customers and from the PDF instead.
    </div>
</div>
@endsection
