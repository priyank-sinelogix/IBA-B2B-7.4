@extends('layouts.admin')
@section('title', 'My Selections')

@push('styles')
    @include('design-library._styles')
    <style>
        .dl-sel-remove { position:absolute; top:8px; right:8px; width:30px; height:30px; border-radius:50%; border:none; background:rgba(255,255,255,.95); color:#b42318; box-shadow:0 1px 4px rgba(0,0,0,.25); cursor:pointer; }
        .dl-sel-gone { opacity:.55; }
        .dl-fabric-row { display:flex; align-items:center; padding:.6rem 0; border-bottom:1px solid #f0f1f3; }
        .dl-fabric-row:last-child { border-bottom:0; }
        .dl-fabric-row img { width:56px; height:56px; object-fit:cover; border-radius:8px; margin-right:.8rem; background:#eef0f3; }
    </style>
@endpush

@section('content')
@php
    $availablePrints = $prints->where('is_available', true)->count();
    $availableFabrics = $fabrics->where('is_available', true)->count();
    $availableTotal = $availablePrints + $availableFabrics;
@endphp

@if(session('error'))<div class="alert alert-danger">{{ session('error') }}</div>@endif
@if($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif

<div class="dl-toolbar">
    <div class="dl-crumbs"><a href="{{ url('/design-library') }}">Design &amp; Fabric Library</a> &rsaquo; My Selections</div>
    <div>
        <a href="{{ url('/design-library/prints') }}" class="btn btn-outline-primary btn-sm"><i class="fas fa-palette mr-1"></i> Browse prints</a>
        <a href="{{ url('/design-library/fabrics') }}" class="btn btn-outline-primary btn-sm"><i class="fas fa-layer-group mr-1"></i> Browse fabrics</a>
    </div>
</div>

<div class="row">
    <div class="col-lg-8">
        <div class="card">
            <div class="card-header"><h3 class="card-title">Prints ({{ $prints->count() }})</h3></div>
            <div class="card-body">
                @if($prints->isEmpty())
                    <div class="text-muted text-center py-3">No prints shortlisted yet.</div>
                @else
                    <div class="dl-grid">
                        @foreach($prints as $selection)
                            @php $print = $selection->resolved; @endphp
                            <div class="dl-card {{ $selection->is_available ? '' : 'dl-sel-gone' }}">
                                @if($print && $selection->is_available)
                                    <a href="{{ url('/design-library/prints/'.$print->id) }}" class="dl-img"><img src="{{ $print->thumbUrl() }}" alt="{{ $print->code }}" loading="lazy"></a>
                                @else
                                    <span class="dl-img d-flex align-items-center justify-content-center text-muted small text-center p-2">No longer available</span>
                                @endif
                                <form method="POST" action="{{ url('/design-library/selections/'.$selection->id) }}">
                                    @csrf @method('DELETE')
                                    <button class="dl-sel-remove" title="Remove"><i class="fas fa-times"></i></button>
                                </form>
                                <div class="dl-body">
                                    <span class="dl-code">{{ $print->code ?? 'Removed' }}</span>
                                    <span class="dl-sub">{{ $print ? $print->displayName() : 'This print was removed' }}</span>
                                </div>
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>
        </div>

        <div class="card">
            <div class="card-header"><h3 class="card-title">Fabrics ({{ $fabrics->count() }})</h3></div>
            <div class="card-body">
                @if($fabrics->isEmpty())
                    <div class="text-muted text-center py-3">No fabrics shortlisted yet.</div>
                @else
                    @foreach($fabrics as $selection)
                        @php $fabric = $selection->resolved; @endphp
                        <div class="dl-fabric-row {{ $selection->is_available ? '' : 'dl-sel-gone' }}">
                            <img src="{{ $fabric ? $fabric->thumbUrl() : \App\Models\DesignFabric::placeholderUrl() }}" alt="">
                            <div class="flex-grow-1">
                                @if($fabric && $selection->is_available)
                                    <a href="{{ url('/design-library/fabrics/'.$fabric->id) }}"><strong>{{ $fabric->name }}</strong></a>
                                @else
                                    <strong>{{ $fabric->name ?? 'Removed fabric' }}</strong> <span class="badge badge-secondary">No longer available</span>
                                @endif
                                <div class="small text-muted">
                                    {{ $fabric->code ?? '' }}
                                    @if($selection->colour)
                                        · <span class="dl-swatch" style="background:{{ $selection->colour->hex ?: '#ddd' }};vertical-align:-3px;"></span> {{ $selection->colour->name }}
                                    @else
                                        · No specific colour
                                    @endif
                                </div>
                            </div>
                            <form method="POST" action="{{ url('/design-library/selections/'.$selection->id) }}">
                                @csrf @method('DELETE')
                                <button class="btn btn-sm btn-outline-danger" title="Remove"><i class="fas fa-times"></i></button>
                            </form>
                        </div>
                    @endforeach
                @endif
            </div>
        </div>
    </div>

    <div class="col-lg-4">
        <div class="card">
            <div class="card-header"><h3 class="card-title">Send to the IBA team</h3></div>
            <form method="POST" action="{{ url('/design-library/selections/submit') }}">
                @csrf
                <div class="card-body">
                    <p class="small text-muted mb-2">
                        <strong>{{ $availablePrints }}</strong> print(s) and <strong>{{ $availableFabrics }}</strong> fabric(s) ready to send.
                        Our team will check fabric compatibility, print suitability and development feasibility before confirming sampling.
                    </p>
                    <div class="form-group">
                        <label>Message (optional)</label>
                        <textarea name="message" rows="4" class="form-control" maxlength="2000" placeholder="Tell us about the style, quantities or any notes...">{{ old('message') }}</textarea>
                    </div>
                    <button name="action" value="sampling" class="btn btn-primary btn-block" {{ $availableTotal ? '' : 'disabled' }}>
                        <i class="fas fa-cube mr-1"></i> Request Sampling
                    </button>
                    <button name="action" value="review" class="btn btn-outline-primary btn-block" {{ $availableTotal ? '' : 'disabled' }}>
                        <i class="far fa-paper-plane mr-1"></i> Submit for Review only
                    </button>
                    <div class="small text-muted mt-2">"Request Sampling" opens a sample request pre-filled with these print and fabric codes.</div>
                </div>
            </form>
        </div>

        <div class="card">
            <div class="card-header"><h3 class="card-title">My previous submissions</h3></div>
            <div class="card-body p-0">
                <ul class="list-group list-group-flush">
                    @forelse($submissions as $sub)
                        <li class="list-group-item">
                            <div class="d-flex justify-content-between">
                                <strong>{{ $sub->reference }}</strong>
                                <span class="badge {{ $sub->statusBadge() }}">{{ $sub->statusLabel() }}</span>
                            </div>
                            <div class="small text-muted">{{ $sub->created_at->format('d M Y') }} · {{ $sub->selections_count }} item(s)
                                @if($sub->sampleRequest) · <a href="{{ url('/sample-requests') }}">Sample request: {{ $sub->sampleRequest->style_name }}</a>@endif
                            </div>
                        </li>
                    @empty
                        <li class="list-group-item text-muted text-center">Nothing submitted yet.</li>
                    @endforelse
                </ul>
            </div>
        </div>
    </div>
</div>
@endsection
