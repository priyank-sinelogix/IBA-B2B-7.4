{{-- Shared landing content for the customer and admin Design & Fabric Library pages.
     Expects $isAdmin (bool) and $stats. Customers also get $topPrintCategories. --}}
<style>
    .dfl-intro { color: #6c757d; max-width: 760px; }
    .dfl-card { border-radius: 14px; border: 1px solid #e9ecef; height: 100%; }
    .dfl-card.dfl-print { background: #fff5f5; border-color: #fbd9d9; }
    .dfl-card.dfl-fabric { background: #f2f7ff; border-color: #d3e3fb; }
    .dfl-icon { width: 52px; height: 52px; border-radius: 12px; display: flex; align-items: center; justify-content: center; font-size: 1.4rem; flex-shrink: 0; }
    .dfl-print .dfl-icon { background: #ffe1e1; color: #e0405a; }
    .dfl-fabric .dfl-icon { background: #dce9fd; color: #1d6fe0; }
    .dfl-feature { display: flex; align-items: flex-start; margin-bottom: 14px; }
    .dfl-feature i { width: 34px; height: 34px; border-radius: 9px; display: flex; align-items: center; justify-content: center; margin-right: 12px; background: #fff; flex-shrink: 0; }
    .dfl-print .dfl-feature i { color: #e0405a; }
    .dfl-fabric .dfl-feature i { color: #1d6fe0; }
    .dfl-feature strong { display: block; font-size: .9rem; }
    .dfl-feature span { font-size: .8rem; color: #6c757d; }
    .dfl-total { font-size: .85rem; color: #6c757d; margin-bottom: .9rem; }
    .dfl-total strong { color: #1f2d3d; font-size: 1.05rem; }
    .dfl-chip { display:inline-block; background:#fff; border:1px solid #f0cccc; border-radius:20px; padding:.2rem .7rem; font-size:.78rem; color:#344054; margin:0 .3rem .4rem 0; }
    .dfl-chip:hover { border-color:#e0405a; color:#e0405a; text-decoration:none; }
    .dfl-tool { display:block; background:#fff; border:1px solid #e9ecef; border-radius:12px; padding:1rem; color:#1f2d3d; height:100%; }
    .dfl-tool:hover { border-color:#1d6fe0; text-decoration:none; color:#1d6fe0; }
    .dfl-tool i { font-size:1.2rem; margin-bottom:.4rem; display:block; color:#1d6fe0; }
    .dfl-tool small { display:block; color:#6c757d; }
</style>

@php $base = $isAdmin ? '/admin/design-library' : '/design-library'; @endphp
<div class="d-flex flex-wrap justify-content-between align-items-start mb-3">
    <p class="dfl-intro mb-2">Explore our collection of fabrics and prints to create your next collection.</p>
    @unless($isAdmin)
        <a href="{{ url('/design-library/selections') }}" class="btn btn-outline-danger">
            <i class="far fa-heart mr-1"></i> My Selections <span class="dl-sel-count dl-selection-count">{{ $stats['selections'] ?? 0 }}</span>
        </a>
    @endunless
</div>

<div class="row">
    <div class="col-lg-6 mb-4">
        <div class="card dfl-card dfl-print shadow-none mb-0">
            <div class="card-body p-4">
                <div class="d-flex align-items-center mb-3">
                    <div class="dfl-icon mr-3"><i class="fas fa-palette"></i></div>
                    <div>
                        <h4 class="mb-1">Print Library</h4>
                        <div class="text-muted small">
                            {{ $isAdmin ? 'Manage the print designs shown to customers.' : 'Browse and shortlist our available print designs.' }}
                        </div>
                    </div>
                </div>

                <div class="dfl-total"><strong>{{ number_format($stats['prints']) }}</strong> {{ $isAdmin ? 'prints in total' : 'designs available to you' }}@if($isAdmin && ($stats['prints_hidden'] ?? 0) > 0) <span class="text-muted">· {{ number_format($stats['prints_hidden']) }} hidden</span>@endif</div>

                @if(! $isAdmin && ! empty($topPrintCategories) && count($topPrintCategories))
                    <div class="mb-3">
                        @foreach($topPrintCategories as $cat)
                            <a href="{{ url('/design-library/prints?category[]='.$cat['id']) }}" class="dfl-chip">{{ $cat['name'] }} <small class="text-muted">{{ number_format($cat['total']) }}</small></a>
                        @endforeach
                    </div>
                @endif

                <div class="dfl-feature"><i class="fas fa-search"></i><div><strong>Search &amp; Filter</strong><span>Find designs by print code, name, category, colour or scale.</span></div></div>
                <div class="dfl-feature"><i class="far fa-heart"></i><div><strong>Save to My Selections</strong><span>Shortlist your favourite prints.</span></div></div>
                <div class="dfl-feature"><i class="fas fa-cube"></i><div><strong>Request Sampling</strong><span>Use shortlisted prints on any garment style.</span></div></div>

                <a href="{{ url($base.'/prints') }}" class="btn btn-primary btn-block mt-3">
                    {{ $isAdmin ? 'Manage Print Library' : 'Explore Print Library' }} <i class="fas fa-arrow-right ml-1"></i>
                </a>
            </div>
        </div>
    </div>

    <div class="col-lg-6 mb-4">
        <div class="card dfl-card dfl-fabric shadow-none mb-0">
            <div class="card-body p-4">
                <div class="d-flex align-items-center mb-3">
                    <div class="dfl-icon mr-3"><i class="fas fa-layer-group"></i></div>
                    <div>
                        <h4 class="mb-1">Fabric Library</h4>
                        <div class="text-muted small">
                            {{ $isAdmin ? 'Manage fabrics, colours and specifications.' : 'Browse available fabrics, colour options and technical specifications.' }}
                        </div>
                    </div>
                </div>

                <div class="dfl-total"><strong>{{ number_format($stats['fabrics']) }}</strong> {{ $isAdmin ? 'fabrics in total' : 'fabrics available to you' }}@if($isAdmin && ($stats['fabrics_hidden'] ?? 0) > 0) <span class="text-muted">· {{ number_format($stats['fabrics_hidden']) }} hidden</span>@endif</div>

                <div class="dfl-feature"><i class="fas fa-list-check"></i><div><strong>Detailed Specifications</strong><span>GSM, composition, stretch, width and more.</span></div></div>
                <div class="dfl-feature"><i class="fas fa-fill-drip"></i><div><strong>Colour Options</strong><span>View available colourways.</span></div></div>
                <div class="dfl-feature"><i class="fas fa-box-open"></i><div><strong>Check Availability</strong><span>Availability status and minimum order requirements.</span></div></div>

                <a href="{{ url($base.'/fabrics') }}" class="btn btn-primary btn-block mt-3">
                    {{ $isAdmin ? 'Manage Fabric Library' : 'Explore Fabric Library' }} <i class="fas fa-arrow-right ml-1"></i>
                </a>
            </div>
        </div>
    </div>
</div>

@if($isAdmin)
<div class="row">
    <div class="col-6 col-lg-3 mb-3">
        <a href="{{ url('/admin/design-library/submissions') }}" class="dfl-tool">
            <i class="fas fa-inbox"></i><strong>Customer Selections</strong>
            <small>Review shortlists sent by clients @if(($stats['submissions_new'] ?? 0) > 0) · <span class="badge badge-danger">{{ $stats['submissions_new'] }} new</span> @endif</small>
        </a>
    </div>
    <div class="col-6 col-lg-3 mb-3">
        <a href="{{ url('/admin/design-library/import') }}" class="dfl-tool">
            <i class="fas fa-file-import"></i><strong>Bulk Import</strong><small>Upload prints with their codes in one go</small>
        </a>
    </div>
    <div class="col-6 col-lg-3 mb-3">
        <a href="{{ url('/admin/design-library/categories') }}" class="dfl-tool">
            <i class="fas fa-tags"></i><strong>Categories</strong><small>Print and fabric categories used as filters</small>
        </a>
    </div>
    <div class="col-6 col-lg-3 mb-3">
        <a href="{{ url('/admin/companies') }}" class="dfl-tool">
            <i class="fas fa-building"></i><strong>Assign to Clients</strong><small>Open a client to assign restricted prints and fabrics</small>
        </a>
    </div>
</div>
@endif
