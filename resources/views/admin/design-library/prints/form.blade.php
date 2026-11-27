@extends('admin.layouts.admin')
@section('title', $print->exists ? 'Edit Print — '.$print->code : 'Add Print')

@section('content')
<div class="card col-lg-9 p-0">
    <form method="POST" action="{{ $print->exists ? url('/admin/design-library/prints/'.$print->id) : url('/admin/design-library/prints') }}" enctype="multipart/form-data">
        @csrf
        @if($print->exists) @method('PUT') @endif
        <div class="card-body">
            @if ($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif

            <div class="form-row">
                <div class="form-group col-md-4">
                    <label>Print code *</label>
                    @if($print->exists)
                        <input type="text" class="form-control" value="{{ $print->code }}" disabled>
                        <small class="text-muted">The code can't be changed after creation.</small>
                    @else
                        <input type="text" name="code" class="form-control" value="{{ old('code') }}" maxlength="100" required placeholder="e.g. FLR-1024">
                    @endif
                </div>
                <div class="form-group col-md-8">
                    <label>Design name</label>
                    <input type="text" name="name" class="form-control" value="{{ old('name', $print->name) }}" maxlength="255" placeholder="e.g. Watercolor Garden">
                </div>
            </div>

            <div class="form-row">
                <div class="form-group col-md-4">
                    <label>Category</label>
                    <select name="category_id" class="form-control">
                        <option value="">— None —</option>
                        @foreach($categories as $c)<option value="{{ $c->id }}" {{ (string) old('category_id', $print->category_id) === (string) $c->id ? 'selected' : '' }}>{{ $c->name }}</option>@endforeach
                    </select>
                    <small><a href="{{ url('/admin/design-library/categories') }}">Manage categories</a></small>
                </div>
                <div class="form-group col-md-4">
                    <label>Colour family</label>
                    <select name="colour_family" class="form-control">
                        <option value="">{{ $print->exists ? '— None —' : 'Auto-detect from the image' }}</option>
                        @foreach(\App\Models\DesignPrint::COLOUR_FAMILIES as $family => $hex)<option value="{{ $family }}" {{ old('colour_family', $print->colour_family) === $family ? 'selected' : '' }}>{{ $family }}</option>@endforeach
                    </select>
                </div>
                <div class="form-group col-md-4">
                    <label>Print scale</label>
                    <select name="print_scale" class="form-control">
                        <option value="">— Not set —</option>
                        @foreach(\App\Models\DesignPrint::SCALES as $key => $label)<option value="{{ $key }}" {{ old('print_scale', $print->print_scale) === $key ? 'selected' : '' }}>{{ $label }}</option>@endforeach
                    </select>
                </div>
            </div>

            <div class="form-group">
                <label>Tags</label>
                <input type="text" name="tags" class="form-control" value="{{ old('tags', $print->tags) }}" maxlength="500" placeholder="Comma separated, e.g. watercolor, summer, tropical">
                <small class="text-muted">Customers can find the design by searching these.</small>
            </div>

            <div class="form-group">
                <label>{{ $print->exists ? 'Replace artwork (optional)' : 'Artwork image *' }}</label>
                @if($print->exists && $print->thumb_path)
                    <div class="mb-2">
                        <img src="{{ $print->previewUrl() }}" style="max-height:160px;border-radius:8px;" class="border lightbox-img">
                        @if($print->original_path)
                            <a href="{{ url('/admin/design-library/prints/'.$print->id.'/original') }}" class="btn btn-sm btn-outline-secondary ml-2"><i class="fas fa-download mr-1"></i> Download original</a>
                        @endif
                    </div>
                @endif
                <input type="file" name="image" class="form-control-file" accept="image/jpeg,image/png,image/webp,image/gif" {{ $print->exists ? '' : 'required' }}>
                <small class="text-muted">JPG, PNG, WebP or GIF, up to 40 MB. Thumbnails are generated automatically; the original stays private and is never shown to customers.</small>
            </div>

            <hr>
            @include('admin.design-library._visibility', ['item' => $print])

            <div class="form-group form-check">
                <input type="hidden" name="is_active" value="0">
                <input type="checkbox" name="is_active" value="1" class="form-check-input" id="isActive" {{ old('is_active', $print->exists ? (int) $print->is_active : 1) ? 'checked' : '' }}>
                <label class="form-check-label" for="isActive">Visible to customers</label>
            </div>
        </div>
        <div class="card-footer">
            <button class="btn btn-primary">Save</button>
            <a href="{{ url('/admin/design-library/prints') }}" class="btn btn-outline-secondary">Cancel</a>
        </div>
    </form>
</div>
@endsection
