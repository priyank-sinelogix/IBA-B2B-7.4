@extends('layouts.admin')
@section('title', $print->code)

@push('styles')
    @include('design-library._styles')
@endpush

@section('content')
@php $isSelected = in_array($print->id, $selectedIds, true); @endphp
<div class="dl-toolbar">
    <div class="dl-crumbs">
        <a href="{{ url('/design-library') }}">Design &amp; Fabric Library</a> &rsaquo;
        <a href="{{ url('/design-library/prints') }}">Print Library</a> &rsaquo; {{ $print->code }}
    </div>
    <a href="{{ url('/design-library/selections') }}" class="btn btn-outline-danger">
        <i class="far fa-heart mr-1"></i> My Selections <span class="dl-sel-count dl-selection-count">{{ $selectionCount }}</span>
    </a>
</div>

<div class="row">
    <div class="col-lg-7 mb-3">
        {{-- The larger preview only loads here, on the detail page. --}}
        <img src="{{ $print->previewUrl() }}" alt="{{ $print->code }}" class="dl-detail-img lightbox-img">
    </div>
    <div class="col-lg-5">
        <div class="card">
            <div class="card-body">
                @if($print->visibility === 'exclusive')<span class="badge badge-dark mb-2">Exclusive to your company</span>@endif
                <h3 class="mb-0">{{ $print->code }}</h3>
                @if($print->name)<div class="text-muted mb-3">{{ $print->name }}</div>@endif

                <dl class="row dl-spec mb-3">
                    <dt class="col-5">Category</dt><dd class="col-7">{{ optional($print->category)->name ?? '—' }}</dd>
                    <dt class="col-5">Colour family</dt>
                    <dd class="col-7">
                        @if($print->colour_family)
                            <span class="dl-dot" style="background:{{ \App\Models\DesignPrint::COLOUR_FAMILIES[$print->colour_family] ?? '#ccc' }};"></span>{{ $print->colour_family }}
                        @else — @endif
                    </dd>
                    <dt class="col-5">Print scale</dt><dd class="col-7">{{ $print->print_scale ? \App\Models\DesignPrint::SCALES[$print->print_scale] : '—' }}</dd>
                    @if(count($print->tagList()))
                        <dt class="col-5">Tags</dt>
                        <dd class="col-7">@foreach($print->tagList() as $tag)<span class="badge badge-light border mr-1">{{ $tag }}</span>@endforeach</dd>
                    @endif
                </dl>

                <button type="button" class="dl-toggle dl-toggle-wide {{ $isSelected ? 'selected' : '' }}" data-type="print" data-id="{{ $print->id }}">
                    <i class="fas fa-heart mr-1"></i> <span class="dl-toggle-label">{{ $isSelected ? 'In My Selections' : 'Add to My Selections' }}</span>
                </button>
                <a href="{{ url('/design-library/selections') }}" class="btn btn-link btn-block">Review &amp; submit my selections</a>
            </div>
        </div>
    </div>
</div>

@if($related->isNotEmpty())
    <h5 class="mt-3 mb-3">More in {{ $print->category->name }}</h5>
    <div class="dl-grid">
        @foreach($related as $rel)
            @php $relSelected = in_array($rel->id, $selectedIds, true); @endphp
            <div class="dl-card">
                <a href="{{ url('/design-library/prints/'.$rel->id) }}" class="dl-img"><img src="{{ $rel->thumbUrl() }}" alt="{{ $rel->code }}" loading="lazy" width="400" height="400"></a>
                <button type="button" class="dl-toggle {{ $relSelected ? 'selected' : '' }}" data-type="print" data-id="{{ $rel->id }}" title="Add to My Selections"><i class="fas fa-heart"></i></button>
                <div class="dl-body">
                    <a href="{{ url('/design-library/prints/'.$rel->id) }}" class="dl-code">{{ $rel->code }}</a>
                    <span class="dl-sub">{{ $rel->name ?: '—' }}</span>
                </div>
            </div>
        @endforeach
    </div>
@endif
@endsection

@push('scripts')
    @include('design-library._toggle-js')
@endpush
