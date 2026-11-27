@extends('layouts.admin')
@section('title', $fabric->name)

@push('styles')
    @include('design-library._styles')
@endpush

@section('content')
<div class="dl-toolbar">
    <div class="dl-crumbs">
        <a href="{{ url('/design-library') }}">Design &amp; Fabric Library</a> &rsaquo;
        <a href="{{ url('/design-library/fabrics') }}">Fabric Library</a> &rsaquo; {{ $fabric->name }}
    </div>
    <a href="{{ url('/design-library/selections') }}" class="btn btn-outline-danger">
        <i class="far fa-heart mr-1"></i> My Selections <span class="dl-sel-count dl-selection-count">{{ $selectionCount }}</span>
    </a>
</div>

@if($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif

<div class="row">
    <div class="col-lg-6 mb-3">
        <img src="{{ $fabric->imageUrl() }}" alt="{{ $fabric->name }}" class="dl-detail-img lightbox-img">
    </div>
    <div class="col-lg-6">
        <div class="card">
            <div class="card-body">
                @if($fabric->visibility === 'exclusive')<span class="badge badge-dark mb-2">Exclusive to your company</span>@endif
                <h3 class="mb-0">{{ $fabric->name }}</h3>
                <div class="text-muted mb-2">{{ $fabric->code }}</div>
                <span class="dl-avail {{ $fabric->availability }} mb-3">{{ $fabric->availabilityLabel() }}</span>

                @if($fabric->description)<p class="mt-2">{{ $fabric->description }}</p>@endif

                <dl class="row dl-spec mb-3 mt-2">
                    <dt class="col-5">Fabric type</dt><dd class="col-7">{{ optional($fabric->category)->name ?? '—' }}</dd>
                    <dt class="col-5">Composition</dt><dd class="col-7">{{ $fabric->composition ?: '—' }}</dd>
                    <dt class="col-5">GSM</dt><dd class="col-7">{{ $fabric->gsm ?: '—' }}</dd>
                    <dt class="col-5">Width</dt><dd class="col-7">{{ $fabric->width ?: '—' }}</dd>
                    <dt class="col-5">Stretch</dt><dd class="col-7">{{ $fabric->stretchLabel() ?: '—' }}</dd>
                    <dt class="col-5">Suitable for</dt>
                    <dd class="col-7">@forelse($fabric->garmentList() as $g)<span class="badge badge-light border mr-1">{{ $g }}</span>@empty — @endforelse</dd>
                    <dt class="col-5">Minimum order</dt><dd class="col-7">{{ $fabric->moq ?: '—' }}</dd>
                </dl>

                <form method="POST" action="{{ url('/design-library/selections') }}">
                    @csrf
                    <input type="hidden" name="type" value="fabric">
                    <input type="hidden" name="id" value="{{ $fabric->id }}">

                    @if($fabric->colours->isNotEmpty())
                        <div class="dl-filter-title">Available colours</div>
                        <div class="mb-2">
                            @foreach($fabric->colours as $colour)
                                <label class="dl-colour-opt">
                                    <input type="radio" name="colour_id" value="{{ $colour->id }}" {{ $loop->first ? 'checked' : '' }}>
                                    <span class="dl-swatch" style="background:{{ $colour->hex ?: '#ddd' }};"></span>{{ $colour->name }}
                                    @if(in_array((string) $colour->id, $selectedColourKeys, true))<i class="fas fa-check text-success ml-2" title="Already in My Selections"></i>@endif
                                </label>
                            @endforeach
                            <label class="dl-colour-opt">
                                <input type="radio" name="colour_id" value="">
                                Any / discuss with team
                                @if(in_array('0', $selectedColourKeys, true))<i class="fas fa-check text-success ml-2" title="Already in My Selections"></i>@endif
                            </label>
                        </div>
                    @endif

                    <button class="btn btn-danger btn-block"><i class="fas fa-heart mr-1"></i> Add to My Selections</button>
                </form>
                <a href="{{ url('/design-library/selections') }}" class="btn btn-link btn-block">Review &amp; submit my selections</a>
            </div>
        </div>
    </div>
</div>
@endsection
