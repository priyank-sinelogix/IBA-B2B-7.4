@extends('layouts.admin')
@section('title', 'Fabric Library')

@push('styles')
    @include('design-library._styles')
@endpush

@section('content')
@php
    $pick = function ($key) { return array_map('strval', array_filter((array) request($key), 'is_scalar')); };
    $activeFilters = collect(['category', 'composition', 'gsm', 'stretch', 'availability'])->sum(function ($k) { return count(array_filter((array) request($k), 'is_scalar')); }) + (request('search') ? 1 : 0);
@endphp

<div class="dl-toolbar">
    <div class="dl-crumbs"><a href="{{ url('/design-library') }}">Design &amp; Fabric Library</a> &rsaquo; Fabric Library</div>
    <a href="{{ url('/design-library/selections') }}" class="btn btn-outline-danger">
        <i class="far fa-heart mr-1"></i> My Selections <span class="dl-sel-count dl-selection-count">{{ $selectionCount }}</span>
    </a>
</div>

<form method="GET" id="dlFilters">
    <div class="row">
        <div class="col-lg-3 mb-3">
            <div class="card dl-filters">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <strong>Filters</strong>
                    @if($activeFilters)<a href="{{ url('/design-library/fabrics') }}" class="small">Clear all</a>@endif
                </div>
                <div class="card-body">
                    <div class="dl-filter-title">Search</div>
                    <input type="text" name="search" class="form-control form-control-sm" placeholder="Fabric name, code or composition" value="{{ request('search') }}">

                    @if(count($categories))
                        <div class="dl-filter-title">Fabric type</div>
                        @foreach($categories as $cat)
                            <label class="dl-check">
                                <span><input type="checkbox" name="category[]" value="{{ $cat['id'] }}" {{ in_array((string) $cat['id'], $pick('category'), true) ? 'checked' : '' }} onchange="this.form.submit()">{{ $cat['name'] }}</span>
                                <span class="dl-count">{{ number_format($cat['total']) }}</span>
                            </label>
                        @endforeach
                    @endif

                    <div class="dl-filter-title">Composition</div>
                    @foreach(array_keys(\App\Models\DesignFabric::COMPOSITION_FILTERS) as $label)
                        <label class="dl-check"><span><input type="checkbox" name="composition[]" value="{{ $label }}" {{ in_array($label, $pick('composition'), true) ? 'checked' : '' }} onchange="this.form.submit()">{{ $label }}</span></label>
                    @endforeach

                    <div class="dl-filter-title">GSM</div>
                    @foreach(\App\Models\DesignFabric::GSM_RANGES as $key => $range)
                        <label class="dl-check"><span><input type="checkbox" name="gsm[]" value="{{ $key }}" {{ in_array($key, $pick('gsm'), true) ? 'checked' : '' }} onchange="this.form.submit()">{{ $range[0] }}</span></label>
                    @endforeach

                    <div class="dl-filter-title">Stretch</div>
                    @foreach(\App\Models\DesignFabric::STRETCH as $key => $label)
                        <label class="dl-check"><span><input type="checkbox" name="stretch[]" value="{{ $key }}" {{ in_array($key, $pick('stretch'), true) ? 'checked' : '' }} onchange="this.form.submit()">{{ $label }}</span></label>
                    @endforeach

                    <div class="dl-filter-title">Availability</div>
                    @foreach(\App\Models\DesignFabric::AVAILABILITY as $key => $label)
                        <label class="dl-check"><span><input type="checkbox" name="availability[]" value="{{ $key }}" {{ in_array($key, $pick('availability'), true) ? 'checked' : '' }} onchange="this.form.submit()">{{ $label }}</span></label>
                    @endforeach

                    <button class="btn btn-sm btn-primary btn-block mt-3">Apply</button>
                </div>
            </div>
        </div>

        <div class="col-lg-9">
            <div class="d-flex flex-wrap justify-content-between align-items-center mb-3">
                <div><strong>{{ number_format($fabrics->total()) }}</strong> fabric{{ $fabrics->total() === 1 ? '' : 's' }} found</div>
                <div class="d-flex align-items-center">
                    <select name="sort" class="form-control form-control-sm mr-2" style="width:auto;" onchange="this.form.submit()">
                        <option value="" {{ request('sort') ? '' : 'selected' }}>Newest first</option>
                        <option value="name" {{ request('sort') === 'name' ? 'selected' : '' }}>Name A–Z</option>
                    </select>
                    <select name="per_page" class="form-control form-control-sm" style="width:auto;" onchange="this.form.submit()">
                        @foreach([24, 48] as $n)
                            <option value="{{ $n }}" {{ $perPage === $n ? 'selected' : '' }}>{{ $n }} per page</option>
                        @endforeach
                    </select>
                </div>
            </div>

            @if($fabrics->isEmpty())
                <div class="card"><div class="card-body text-center text-muted p-5">
                    <i class="fas fa-layer-group fa-2x mb-2"></i>
                    <div>{{ $activeFilters ? 'No fabrics match these filters.' : 'No fabrics are available yet.' }}</div>
                    @if($activeFilters)<a href="{{ url('/design-library/fabrics') }}" class="btn btn-sm btn-outline-primary mt-2">Clear filters</a>@endif
                </div></div>
            @else
                <div class="dl-grid">
                    @foreach($fabrics as $fabric)
                        @php $isSelected = in_array($fabric->id, $selectedIds, true); @endphp
                        <div class="dl-card">
                            <a href="{{ url('/design-library/fabrics/'.$fabric->id) }}" class="dl-img">
                                <img src="{{ $fabric->thumbUrl() }}" alt="{{ $fabric->name }}" loading="lazy" width="400" height="400">
                            </a>
                            @if($fabric->visibility === 'exclusive')<span class="dl-tag-excl">Exclusive</span>@endif
                            <button type="button" class="dl-toggle {{ $isSelected ? 'selected' : '' }}" data-type="fabric" data-id="{{ $fabric->id }}" title="{{ $isSelected ? 'In My Selections — click to remove' : 'Add to My Selections' }}"><i class="fas fa-heart"></i></button>
                            <div class="dl-body">
                                <a href="{{ url('/design-library/fabrics/'.$fabric->id) }}" class="dl-code">{{ $fabric->name }}</a>
                                <span class="dl-sub">{{ $fabric->code }}@if($fabric->gsm) · {{ $fabric->gsm }} GSM @endif</span>
                                <span class="dl-sub">{{ $fabric->composition ?: '—' }}</span>
                                @if($fabric->colours->isNotEmpty())
                                    <div class="dl-swatches">
                                        @foreach($fabric->colours->take(6) as $colour)
                                            <span class="dl-swatch" style="background:{{ $colour->hex ?: '#ddd' }};" title="{{ $colour->name }}"></span>
                                        @endforeach
                                        @if($fabric->colours->count() > 6)<span class="dl-more">+{{ $fabric->colours->count() - 6 }}</span>@endif
                                    </div>
                                @endif
                                <span class="dl-avail {{ $fabric->availability }} mt-1">{{ $fabric->availabilityLabel() }}</span>
                            </div>
                        </div>
                    @endforeach
                </div>
                <div class="mt-3 d-flex justify-content-center">{{ $fabrics->links() }}</div>
            @endif
        </div>
    </div>
</form>
@endsection

@push('scripts')
    @include('design-library._toggle-js')
@endpush
