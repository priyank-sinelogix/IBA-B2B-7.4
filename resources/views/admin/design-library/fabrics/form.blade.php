@extends('admin.layouts.admin')
@section('title', $fabric->exists ? 'Edit Fabric — '.$fabric->code : 'Add Fabric')

@section('content')
@php
    // Colour rows: re-use what was just submitted (validation failure), else what is saved.
    $colourRows = old('colour_name')
        ? collect(old('colour_name'))->map(function ($name, $i) {
            return ['id' => old('colour_id.'.$i), 'name' => $name, 'hex' => old('colour_hex.'.$i, '#cccccc')];
        })->values()->all()
        : $fabric->colours->map(function ($c) {
            return ['id' => $c->id, 'name' => $c->name, 'hex' => $c->hex ?: '#cccccc'];
        })->values()->all();
@endphp

<div class="card col-lg-10 p-0">
    <form method="POST" action="{{ $fabric->exists ? url('/admin/design-library/fabrics/'.$fabric->id) : url('/admin/design-library/fabrics') }}" enctype="multipart/form-data">
        @csrf
        @if($fabric->exists) @method('PUT') @endif
        <div class="card-body">
            @if ($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif

            <div class="form-row">
                <div class="form-group col-md-4">
                    <label>Fabric code *</label>
                    @if($fabric->exists)
                        <input type="text" class="form-control" value="{{ $fabric->code }}" disabled>
                        <small class="text-muted">The code can't be changed after creation.</small>
                    @else
                        <input type="text" name="code" class="form-control" value="{{ old('code') }}" maxlength="100" required placeholder="e.g. CF-101">
                    @endif
                </div>
                <div class="form-group col-md-8">
                    <label>Fabric name *</label>
                    <input type="text" name="name" class="form-control" value="{{ old('name', $fabric->name) }}" maxlength="255" required placeholder="e.g. Cotton Pique">
                </div>
            </div>

            <div class="form-row">
                <div class="form-group col-md-4">
                    <label>Fabric type</label>
                    <select name="category_id" class="form-control">
                        <option value="">— None —</option>
                        @foreach($categories as $c)<option value="{{ $c->id }}" {{ (string) old('category_id', $fabric->category_id) === (string) $c->id ? 'selected' : '' }}>{{ $c->name }}</option>@endforeach
                    </select>
                    <small><a href="{{ url('/admin/design-library/categories') }}">Manage fabric types</a></small>
                </div>
                <div class="form-group col-md-8">
                    <label>Composition</label>
                    <input type="text" name="composition" class="form-control" value="{{ old('composition', $fabric->composition) }}" maxlength="255" placeholder="e.g. 95% Polyester, 5% Spandex">
                </div>
            </div>

            <div class="form-row">
                <div class="form-group col-md-3">
                    <label>GSM</label>
                    <input type="number" name="gsm" class="form-control" value="{{ old('gsm', $fabric->gsm) }}" min="1" max="2000">
                </div>
                <div class="form-group col-md-3">
                    <label>Width</label>
                    <input type="text" name="width" class="form-control" value="{{ old('width', $fabric->width) }}" maxlength="50" placeholder='e.g. 58"'>
                </div>
                <div class="form-group col-md-3">
                    <label>Stretch</label>
                    <select name="stretch" class="form-control">
                        <option value="">— Not set —</option>
                        @foreach(\App\Models\DesignFabric::STRETCH as $key => $label)<option value="{{ $key }}" {{ old('stretch', $fabric->stretch) === $key ? 'selected' : '' }}>{{ $label }}</option>@endforeach
                    </select>
                </div>
                <div class="form-group col-md-3">
                    <label>Availability *</label>
                    <select name="availability" class="form-control" required>
                        @foreach(\App\Models\DesignFabric::AVAILABILITY as $key => $label)<option value="{{ $key }}" {{ old('availability', $fabric->availability) === $key ? 'selected' : '' }}>{{ $label }}</option>@endforeach
                    </select>
                </div>
            </div>

            <div class="form-row">
                <div class="form-group col-md-6">
                    <label>Minimum order (MOQ)</label>
                    <input type="text" name="moq" class="form-control" value="{{ old('moq', $fabric->moq) }}" maxlength="100" placeholder="e.g. 300 m per colour">
                </div>
                <div class="form-group col-md-6">
                    <label>Suitable garment categories</label>
                    <input type="text" name="garment_categories" class="form-control" value="{{ old('garment_categories', $fabric->garment_categories) }}" maxlength="500" placeholder="Comma separated, e.g. Tops, Dresses, Skirts">
                </div>
            </div>

            <div class="form-group">
                <label>Description</label>
                <textarea name="description" rows="3" class="form-control" maxlength="2000" placeholder="Texture, drape, handfeel...">{{ old('description', $fabric->description) }}</textarea>
            </div>

            <div class="form-group">
                <label>{{ $fabric->exists ? 'Replace image (optional)' : 'Fabric image' }}</label>
                @if($fabric->exists && $fabric->thumb_path)
                    <div class="mb-2"><img src="{{ $fabric->imageUrl() }}" style="max-height:140px;border-radius:8px;" class="border lightbox-img"></div>
                @endif
                <input type="file" name="image" class="form-control-file" accept="image/jpeg,image/png,image/webp,image/gif">
                <small class="text-muted">Showing the texture and drape. JPG, PNG, WebP or GIF up to 40 MB — resized automatically.</small>
            </div>

            <hr>
            <label>Available colours</label>
            <div id="colourRows"></div>
            <button type="button" class="btn btn-sm btn-outline-primary mb-3" id="addColour"><i class="fas fa-plus mr-1"></i> Add colour</button>
            <small class="text-muted d-block mb-3">Customers can pick one of these colours when shortlisting the fabric. Removing a colour that a customer already shortlisted clears just the colour on their list.</small>

            <hr>
            @include('admin.design-library._visibility', ['item' => $fabric])

            <div class="form-group form-check">
                <input type="hidden" name="is_active" value="0">
                <input type="checkbox" name="is_active" value="1" class="form-check-input" id="isActive" {{ old('is_active', $fabric->exists ? (int) $fabric->is_active : 1) ? 'checked' : '' }}>
                <label class="form-check-label" for="isActive">Visible to customers</label>
            </div>
        </div>
        <div class="card-footer">
            <button class="btn btn-primary">Save</button>
            <a href="{{ url('/admin/design-library/fabrics') }}" class="btn btn-outline-secondary">Cancel</a>
        </div>
    </form>
</div>
@endsection

@push('scripts')
<script>
    document.addEventListener('DOMContentLoaded', function () {
        var holder = document.getElementById('colourRows');
        var rows = @json($colourRows);

        function addRow(data) {
            data = data || { id: '', name: '', hex: '#cccccc' };
            var row = document.createElement('div');
            row.className = 'd-flex align-items-center mb-2';
            row.innerHTML =
                '<input type="hidden" name="colour_id[]">' +
                '<input type="color" name="colour_hex[]" class="mr-2" style="width:44px;height:36px;padding:2px;">' +
                '<input type="text" name="colour_name[]" class="form-control mr-2" style="max-width:280px;" maxlength="100" placeholder="Colour name, e.g. Navy">' +
                '<button type="button" class="btn btn-sm btn-outline-danger" title="Remove"><i class="fas fa-times"></i></button>';
            row.querySelector('[name="colour_id[]"]').value = data.id || '';
            row.querySelector('[name="colour_hex[]"]').value = data.hex || '#cccccc';
            row.querySelector('[name="colour_name[]"]').value = data.name || '';
            row.querySelector('button').addEventListener('click', function () { row.remove(); });
            holder.appendChild(row);
        }

        rows.forEach(addRow);
        document.getElementById('addColour').addEventListener('click', function () { addRow(); });
    });
</script>
@endpush
