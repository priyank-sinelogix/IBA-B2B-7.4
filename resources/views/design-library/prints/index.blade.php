@extends('layouts.admin')
@section('title', 'Print Library')

@push('styles')
    @include('design-library._styles')
@endpush

@section('content')
@php
    $activeFilters = collect(['category', 'colour', 'scale'])->sum(function ($k) { return count(array_filter((array) request($k), 'is_scalar')); }) + (request('search') ? 1 : 0);
@endphp

<div class="dl-toolbar">
    <div class="dl-crumbs"><a href="{{ url('/design-library') }}">Design &amp; Fabric Library</a> &rsaquo; Print Library</div>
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
                    @if($activeFilters)<a href="{{ url('/design-library/prints') }}" class="small">Clear all</a>@endif
                </div>
                <div class="card-body">
                    <div class="dl-filter-title">Search</div>
                    <input type="text" name="search" class="form-control form-control-sm" placeholder="Print code, name or tag" value="{{ request('search') }}">

                    @if(count($facets['categories']))
                        <div class="dl-filter-title">Category</div>
                        @foreach($facets['categories'] as $cat)
                            <label class="dl-check">
                                <span><input type="checkbox" name="category[]" value="{{ $cat['id'] }}" {{ in_array((string) $cat['id'], array_map('strval', array_filter((array) request('category'), 'is_scalar')), true) ? 'checked' : '' }} onchange="this.form.submit()">{{ $cat['name'] }}</span>
                                <span class="dl-count">{{ number_format($cat['total']) }}</span>
                            </label>
                        @endforeach
                    @endif

                    @if(count($facets['colours']))
                        <div class="dl-filter-title">Colour family</div>
                        @foreach(\App\Models\DesignPrint::COLOUR_FAMILIES as $family => $hex)
                            @continue(! isset($facets['colours'][$family]))
                            <label class="dl-check">
                                <span><input type="checkbox" name="colour[]" value="{{ $family }}" {{ in_array($family, array_filter((array) request('colour'), 'is_scalar'), true) ? 'checked' : '' }} onchange="this.form.submit()"><span class="dl-dot" style="background:{{ $hex }};"></span>{{ $family }}</span>
                                <span class="dl-count">{{ number_format($facets['colours'][$family]) }}</span>
                            </label>
                        @endforeach
                    @endif

                    @if(count($facets['scales']))
                        <div class="dl-filter-title">Print scale</div>
                        @foreach(\App\Models\DesignPrint::SCALES as $key => $label)
                            @continue(! isset($facets['scales'][$key]))
                            <label class="dl-check">
                                <span><input type="checkbox" name="scale[]" value="{{ $key }}" {{ in_array($key, array_filter((array) request('scale'), 'is_scalar'), true) ? 'checked' : '' }} onchange="this.form.submit()">{{ $label }}</span>
                                <span class="dl-count">{{ number_format($facets['scales'][$key]) }}</span>
                            </label>
                        @endforeach
                    @endif

                    <button class="btn btn-sm btn-primary btn-block mt-3">Apply</button>
                </div>
            </div>
        </div>

        <div class="col-lg-9">
            <div class="d-flex flex-wrap justify-content-between align-items-center mb-3">
                <div><strong>{{ number_format($prints->total()) }}</strong> design{{ $prints->total() === 1 ? '' : 's' }} found</div>
                <div class="d-flex align-items-center">
                    <select name="sort" class="form-control form-control-sm mr-2" style="width:auto;" onchange="this.form.submit()">
                        <option value="" {{ request('sort') ? '' : 'selected' }}>Newest first</option>
                        <option value="code" {{ request('sort') === 'code' ? 'selected' : '' }}>Print code A–Z</option>
                    </select>
                    <select name="per_page" class="form-control form-control-sm" style="width:auto;" onchange="this.form.submit()">
                        @foreach([24, 48] as $n)
                            <option value="{{ $n }}" {{ $perPage === $n ? 'selected' : '' }}>{{ $n }} per page</option>
                        @endforeach
                    </select>
                </div>
            </div>

            @if($prints->isEmpty())
                <div class="card"><div class="card-body text-center text-muted p-5">
                    <i class="fas fa-palette fa-2x mb-2"></i>
                    <div>{{ $activeFilters ? 'No designs match these filters.' : 'No designs are available yet.' }}</div>
                    @if($activeFilters)<a href="{{ url('/design-library/prints') }}" class="btn btn-sm btn-outline-primary mt-2">Clear filters</a>@endif
                </div></div>
            @else
                <div class="dl-grid">
                    @foreach($prints as $print)
                        @php $isSelected = in_array($print->id, $selectedIds, true); @endphp
                        <div class="dl-card">
                            <a href="{{ url('/design-library/prints/'.$print->id) }}" class="dl-img">
                                <img src="{{ $print->thumbUrl() }}" alt="{{ $print->code }}" loading="lazy" width="400" height="400">
                            </a>
                            @if($print->visibility === 'exclusive')<span class="dl-tag-excl">Exclusive</span>@endif
                            <button type="button" class="dl-toggle {{ $isSelected ? 'selected' : '' }}" data-type="print" data-id="{{ $print->id }}" title="{{ $isSelected ? 'In My Selections — click to remove' : 'Add to My Selections' }}"><i class="fas fa-heart"></i></button>
                            <div class="dl-body">
                                <a href="{{ url('/design-library/prints/'.$print->id) }}" class="dl-code">{{ $print->code }}</a>
                                <span class="dl-sub">{{ $print->name ?: ($print->category->name ?? '—') }}</span>
                            </div>
                        </div>
                    @endforeach
                </div>
                <div class="mt-3 d-flex justify-content-center">{{ $prints->links() }}</div>
            @endif
        </div>
    </div>
</form>
@endsection

@push('scripts')
    @include('design-library._toggle-js')
@endpush
