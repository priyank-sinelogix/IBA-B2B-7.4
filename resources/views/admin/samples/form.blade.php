@extends('admin.layouts.admin')
@section('title', $sample->exists ? 'Edit Sample' : 'New Sample')

@section('content')
<div class="card col-lg-7 p-0">
    <div class="card-header d-flex justify-content-between align-items-center">
        <h3 class="card-title">{{ $sample->exists ? 'Edit' : 'New' }} Sample</h3>
        @if($sample->exists)
        <a href="{{ url('/admin/samples/'.$sample->id) }}" class="btn btn-sm btn-outline-primary">View</a>
        @endif
    </div>
    <form method="POST" action="{{ $sample->exists ? url('/admin/samples/'.$sample->id) : url('/admin/samples') }}" enctype="multipart/form-data">
        @csrf
        @if($sample->exists) @method('PUT') @endif
        <div class="card-body">
            @if ($errors->any())
                <div class="alert alert-danger">{{ $errors->first() }}</div>
            @endif

            @if($sample->exists && $sample->latestVersion)
            <div class="text-center mb-3">
                <img src="{{ $sample->latestVersion->signedImageUrl() }}" class="img-fluid rounded" style="max-height:220px;object-fit:cover;">
                <div class="text-muted small mt-1">Cover image (version {{ $sample->latestVersion->version_no }})</div>
                @if($sample->latestVersion->images->count() > 1)
                <div class="mip-grid justify-content-center mt-2">
                    @foreach($sample->latestVersion->images as $img)
                        <div class="mip-thumb">
                            <img src="{{ $img->url() }}">
                            <button type="button" class="mip-remove" title="Remove" onclick="deleteVersionImage(this, '{{ url('/admin/samples/'.$sample->id.'/versions/'.$sample->latestVersion->id.'/images/'.$img->id) }}')">&times;</button>
                        </div>
                    @endforeach
                </div>
                <small class="text-muted d-block mt-1">You must keep at least one image per version.</small>
                @endif
            </div>
            @endif

            <div class="form-group">
                <label>Client Company</label>
                <select name="company_id" id="companySelect" class="form-control">
                    @if($sample->exists && $sample->company)
                        <option value="{{ $sample->company->id }}" selected>{{ $sample->company->name }}</option>
                    @endif
                </select>
            </div>

            @unless($sample->exists)
            <div class="form-group">
                <label>Sample Code (unique)</label>
                <input type="text" name="sample_code" class="form-control" value="{{ old('sample_code') }}" placeholder="SMP-0248" required>
            </div>
            @endunless

            <div class="form-row">
                <div class="form-group col-12 col-sm-6">
                    <label>Style Name</label>
                    <input type="text" name="style_name" class="form-control" value="{{ old('style_name', $sample->style_name) }}" required>
                </div>
                <div class="form-group col-12 col-sm-3">
                    <label>Fabric</label>
                    <input type="text" name="fabric" class="form-control" value="{{ old('fabric', $sample->fabric) }}" placeholder="Piqué 220 GSM">
                </div>
                <div class="form-group col-12 col-sm-3">
                    <label>Color</label>
                    <input type="text" name="color" class="form-control" value="{{ old('color', $sample->color) }}">
                </div>
            </div>

            <div class="form-group">
                <label>{{ $sample->exists ? 'Upload New Version — Multiple Images (optional — resets to Pending)' : 'Sample Images (multiple allowed)' }}</label>
                <div>
                    <button type="button" id="sampleImagesAddBtn" class="btn btn-sm btn-outline-primary mb-2"><i class="fas fa-plus mr-1"></i> Add Images</button>
                    <input type="file" name="images[]" id="sampleImagesInput" class="d-none" accept="image/*" multiple>
                </div>
                <small class="text-muted d-block mb-1">Add images one at a time or several at once — click the star on any thumbnail to set it as the main/cover image.</small>
                <div id="sampleImagePreview" class="mip-grid"></div>
                <div id="sampleImagesError" class="mip-error"></div>
            </div>

            <div class="form-group">
                <label>Version Notes</label>
                <textarea name="notes" class="form-control" rows="2" placeholder="What changed in this version...">{{ old('notes') }}</textarea>
            </div>

            @if($sample->exists && $sample->versions->count())
            <div class="mt-3">
                <label class="d-block">Existing Versions</label>
                @foreach($sample->versions as $v)
                    <span class="badge badge-light border mr-1">v{{ $v->version_no }}</span>
                @endforeach
            </div>
            @endif
        </div>
        <div class="card-footer">
            <button class="btn btn-primary">Save</button>
            <a href="{{ url('/admin/samples') }}" class="btn btn-outline-secondary">Cancel</a>
        </div>
    </form>
</div>

@if($sample->exists && $sample->comments->count())
<div class="card col-lg-7 p-0 mt-3">
    <div class="card-header"><h3 class="card-title">Client Comments & Revision Requests</h3></div>
    <div class="card-body">
        @foreach($sample->comments as $comment)
        <div class="d-flex mb-3 {{ $comment->action == 'revise' ? 'p-2' : '' }}" style="{{ $comment->action == 'revise' ? 'background:#fff5f2;border-radius:8px;' : '' }}">
            <div class="rounded-circle bg-light d-flex align-items-center justify-content-center mr-3" style="width:36px;height:36px;flex-shrink:0;">
                {{ substr($comment->user->name ?? 'U', 0, 1) }}
            </div>
            <div>
                <div class="font-weight-bold small">
                    {{ $comment->user->name ?? 'User' }}
                    @if($comment->action == 'approve') <span class="badge badge-approved ml-1">Approved</span>
                    @elseif($comment->action == 'revise') <span class="badge badge-changes ml-1">Requested Revision</span>
                    @endif
                </div>
                <div class="text-muted small">{{ $comment->comment }}</div>
                <div class="text-muted" style="font-size:.75rem;">{{ $comment->created_at->diffForHumans() }}</div>
            </div>
        </div>
        @endforeach
    </div>
</div>
@endif

<script>
    document.addEventListener('DOMContentLoaded', function () {
        ibaAjaxSelect2('#companySelect', 'companies', { placeholder: 'Search client company...' });
        initMultiImagePicker({
            inputId: 'sampleImagesInput',
            addBtnId: 'sampleImagesAddBtn',
            previewId: 'sampleImagePreview',
            errorId: 'sampleImagesError',
            required: {{ $sample->exists ? 'false' : 'true' }}
        });
    });
</script>
@endsection
