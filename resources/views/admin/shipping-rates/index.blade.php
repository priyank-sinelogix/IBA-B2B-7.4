@extends('admin.layouts.admin')
@section('title', 'Shipping Rates')

@section('title-actions')
    <span class="ml-2" style="font-size:.85rem;font-weight:400;">
        <a href="{{ url('/admin/shipping-rates/services') }}" class="btn btn-sm btn-outline-secondary"><i class="fas fa-truck-fast mr-1"></i> Services</a>
        <a href="{{ url('/admin/shipping-rates/countries') }}" class="btn btn-sm btn-outline-secondary"><i class="fas fa-earth-asia mr-1"></i> Countries</a>
    </span>
@endsection

@push('styles')
<style>.custom-control-label { font-weight: 400; }</style>
@endpush

@section('content')
@php
    $liveId = $live ? $live->id : null;
    $fmtWeight = function ($g) { return $g >= 1000 ? rtrim(rtrim(number_format($g / 1000, 3), '0'), '.').' kg' : number_format($g).' g'; };
@endphp

@foreach($scheduled as $s)
    <div class="alert alert-info py-2"><i class="far fa-clock mr-1"></i> <strong>Version {{ $s->version_no }}</strong> is published and goes live for customers on <strong>{{ $s->effective_date->format('d M Y') }}</strong>. Until then they keep seeing the current chart.</div>
@endforeach

<div class="row">
    {{-- ------------------------------------------------ LIVE --}}
    <div class="col-lg-5">
        <div class="card h-100">
            <div class="card-header d-flex justify-content-between align-items-center">
                <h3 class="card-title">Live chart <small class="text-muted">(what customers see)</small></h3>
                @if($live)<span class="badge badge-approved p-2">LIVE</span>@endif
            </div>
            <div class="card-body">
                @if($live)
                    <h4 class="mb-1">Version {{ $live->version_no }}</h4>
                    <div class="text-muted mb-3">
                        Effective from <strong>{{ $live->effective_date->format('d M Y') }}</strong><br>
                        Published {{ optional($live->published_at)->format('d M Y, H:i') }}@if($live->publisher) by {{ $live->publisher->name }}@endif
                        @if($live->notes)<br><em>{{ $live->notes }}</em>@endif
                    </div>
                    <div class="mb-3">
                        <span class="badge badge-light border p-2 mr-1">{{ number_format($liveSummary['countries']) }} countries</span>
                        <span class="badge badge-light border p-2 mr-1">{{ count($liveSummary['services']) }} services</span>
                        <span class="badge badge-light border p-2">{{ number_format($liveSummary['rates']) }} rates</span>
                    </div>
                    <a href="{{ url('/admin/shipping-rates/versions/'.$live->id.'/preview') }}" class="btn btn-sm btn-outline-primary mb-1"><i class="fas fa-eye mr-1"></i> Customer view</a>
                    <a href="{{ url('/admin/shipping-rates/versions/'.$live->id.'/pdf') }}" target="_blank" class="btn btn-sm btn-outline-secondary mb-1"><i class="fas fa-file-pdf mr-1"></i> PDF</a>
                    <a href="{{ url('/admin/shipping-rates/versions/'.$live->id.'/export') }}" class="btn btn-sm btn-outline-secondary mb-1"><i class="fas fa-file-excel mr-1"></i> {{ $xlsxOk ? 'Excel' : 'CSV' }}</a>
                @else
                    <div class="text-muted">No chart is live yet. Upload a rate file (below) to create the first draft, check it, then publish it.</div>
                @endif
            </div>
        </div>
    </div>

    {{-- ------------------------------------------------ DRAFT --}}
    <div class="col-lg-7">
        <div class="card h-100 {{ $draft ? 'card-outline card-warning' : '' }}">
            <div class="card-header d-flex justify-content-between align-items-center">
                <h3 class="card-title">Draft <small class="text-muted">(not visible to customers)</small></h3>
                @if($draft)<span class="badge badge-pending p-2">DRAFT</span>@endif
            </div>
            @if(! $draft)
                <div class="card-body">
                    <p class="text-muted">Changes are always made in a draft first, so customers never see half-finished rates. Start one by uploading a file (the box below), or:</p>
                    @if($live)
                        <form method="POST" action="{{ url('/admin/shipping-rates/draft/start') }}" class="d-inline">@csrf
                            <button class="btn btn-sm btn-primary"><i class="fas fa-copy mr-1"></i> Start a draft from the live chart</button>
                        </form>
                    @endif
                    <form method="POST" action="{{ url('/admin/shipping-rates/draft/start') }}" class="d-inline">@csrf <input type="hidden" name="from" value="empty">
                        <button class="btn btn-sm btn-outline-secondary">Start an empty draft</button>
                    </form>
                </div>
            @else
                @php $sum = $draftInfo['summary']; $cmp = $draftInfo['compare']; $health = $draftInfo['health']; @endphp
                <div class="card-body">
                    <div class="d-flex flex-wrap justify-content-between">
                        <div>
                            <h4 class="mb-1">Version {{ $draft->version_no }}</h4>
                            <div class="text-muted small">Started {{ $draft->created_at->format('d M Y, H:i') }}@if($draft->source_file) &middot; last file: {{ $draft->source_file }}@endif @if($draft->notes) &middot; {{ $draft->notes }}@endif</div>
                        </div>
                        <div>
                            <span class="badge badge-light border p-2 mr-1">{{ number_format($sum['countries']) }} countries</span>
                            <span class="badge badge-light border p-2 mr-1">{{ count($sum['services']) }} services</span>
                            <span class="badge badge-light border p-2">{{ number_format($sum['rates']) }} rates</span>
                        </div>
                    </div>

                    @if($sum['rates'] === 0)
                        <div class="alert alert-secondary mt-3 mb-0">The draft is empty. Upload a rate file, or add rates by hand with <em>Edit rates</em>.</div>
                    @endif

                    @if($live && $sum['rates'] > 0)
                        <div class="mt-3">
                            <strong>Compared with the live chart:</strong>
                            @if($cmp['added'] + $cmp['removed'] + $cmp['changed'] === 0)
                                <span class="text-muted">no differences.</span>
                            @else
                                <span class="badge badge-info p-1">{{ number_format($cmp['changed']) }} price(s) changed</span>
                                <span class="badge badge-approved p-1">{{ number_format($cmp['added']) }} added</span>
                                <span class="badge badge-changes p-1">{{ number_format($cmp['removed']) }} removed</span>
                                @foreach(['countries_added' => 'Countries added', 'countries_removed' => 'Countries removed', 'services_added' => 'Services added', 'services_removed' => 'Services removed'] as $key => $label)
                                    @if($cmp[$key])<div class="small mt-1"><strong>{{ $label }}:</strong> {{ implode(', ', array_slice($cmp[$key], 0, 12)) }}{{ count($cmp[$key]) > 12 ? ' … +'.(count($cmp[$key]) - 12) : '' }}</div>@endif
                                @endforeach
                            @endif
                        </div>
                    @endif

                    @if($sum['services'])
                        <div class="mt-3">
                            <strong>Services in this draft — check the DDP setting:</strong>
                            <div class="table-responsive">
                                <table class="table table-sm mb-0">
                                    <thead><tr><th>Service</th><th>Duties &amp; taxes</th><th class="text-right">Countries</th><th class="text-right">Rates</th></tr></thead>
                                    <tbody>
                                    @foreach($sum['services'] as $svc)
                                        <tr>
                                            <td>{{ $svc['name'] }} @if(! $svc['is_active'])<span class="badge badge-secondary">inactive — hidden</span>@endif</td>
                                            <td>@if($svc['is_ddp'])<span class="badge badge-primary">DDP — included</span>@else<span class="badge badge-warning">extra</span>@endif</td>
                                            <td class="text-right">{{ $svc['countries'] }}</td>
                                            <td class="text-right">{{ number_format($svc['rates']) }}</td>
                                        </tr>
                                    @endforeach
                                    </tbody>
                                </table>
                            </div>
                            <small class="text-muted">Wrong? Change it in <a href="{{ url('/admin/shipping-rates/services') }}">Services</a> — it applies immediately.</small>
                        </div>
                    @endif

                    @if($health['decreases']['count'] || $health['jumps']['count'])
                        <div class="mt-3">
                            <a data-toggle="collapse" href="#healthBox" class="text-dark"><i class="fas fa-triangle-exclamation text-warning mr-1"></i>
                                <strong>{{ $health['decreases']['count'] }}</strong> price drop(s) and <strong>{{ $health['jumps']['count'] }}</strong> sharp jump(s) between weight slabs — worth a look <small>(click)</small></a>
                            <div class="collapse mt-2" id="healthBox">
                                @foreach(['decreases' => 'Price goes DOWN as weight goes up', 'jumps' => 'Price jumps by more than 50% to the next slab'] as $key => $label)
                                    @if($health[$key]['count'])
                                        <div class="small font-weight-bold mt-2">{{ $label }} ({{ $health[$key]['count'] }})</div>
                                        <div style="max-height:220px;overflow:auto;">
                                            <table class="table table-sm small mb-0">
                                                @foreach($health[$key]['items'] as $it)
                                                    <tr><td>{{ $it['country'] }}</td><td>{{ $it['service'] }}</td><td>{{ number_format($it['from_g']) }} g: ${{ number_format($it['from_price'], 2) }}</td><td>→ {{ number_format($it['to_g']) }} g: ${{ number_format($it['to_price'], 2) }}</td></tr>
                                                @endforeach
                                            </table>
                                        </div>
                                        @if($health[$key]['count'] > count($health[$key]['items']))<div class="small text-muted">…and {{ $health[$key]['count'] - count($health[$key]['items']) }} more.</div>@endif
                                    @endif
                                @endforeach
                                <div class="small text-muted mt-1">These are shown for review only — the rates are kept exactly as supplied.</div>
                            </div>
                        </div>
                    @endif
                </div>

                <div class="card-footer">
                    <div class="mb-3">
                        <a href="{{ url('/admin/shipping-rates/draft') }}" class="btn btn-sm btn-primary"><i class="fas fa-pen mr-1"></i> Edit rates</a>
                        <a href="{{ url('/admin/shipping-rates/versions/'.$draft->id.'/preview') }}" class="btn btn-sm btn-outline-primary"><i class="fas fa-eye mr-1"></i> Preview as customer</a>
                        <a href="{{ url('/admin/shipping-rates/versions/'.$draft->id.'/pdf') }}" target="_blank" class="btn btn-sm btn-outline-secondary"><i class="fas fa-file-pdf mr-1"></i> Preview PDF</a>
                        <a href="{{ url('/admin/shipping-rates/versions/'.$draft->id.'/export') }}" class="btn btn-sm btn-outline-secondary"><i class="fas fa-file-excel mr-1"></i> {{ $xlsxOk ? 'Excel' : 'CSV' }}</a>
                        <form method="POST" action="{{ url('/admin/shipping-rates/draft/discard') }}" class="d-inline" onsubmit="return confirm('Discard this draft? Everything in it is lost. The live chart is not affected.')">@csrf
                            <button class="btn btn-sm btn-outline-danger"><i class="fas fa-trash mr-1"></i> Discard draft</button>
                        </form>
                    </div>

                    <form method="POST" action="{{ url('/admin/shipping-rates/draft/publish') }}" class="border rounded p-3 bg-light"
                          onsubmit="return confirm('Publish version {{ $draft->version_no }}? Customers will see these rates from the effective date.')">
                        @csrf
                        <div class="form-row align-items-end">
                            <div class="form-group col-md-4 mb-2">
                                <label class="mb-1 small font-weight-bold">Effective date *</label>
                                <input type="date" name="effective_date" class="form-control form-control-sm" required
                                       min="{{ $live ? $live->effective_date->format('Y-m-d') : '' }}"
                                       value="{{ old('effective_date', now()->format('Y-m-d')) }}">
                            </div>
                            <div class="form-group col-md-5 mb-2">
                                <label class="mb-1 small font-weight-bold">Note (internal, optional)</label>
                                <input type="text" name="notes" maxlength="255" class="form-control form-control-sm" placeholder="e.g. Fuel surcharge update" value="{{ old('notes') }}">
                            </div>
                            <div class="form-group col-md-3 mb-2">
                                <button class="btn btn-success btn-sm btn-block" {{ $sum['rates'] === 0 ? 'disabled' : '' }}><i class="fas fa-rocket mr-1"></i> Publish</button>
                            </div>
                        </div>
                        <small class="text-muted">Today or a past date = live immediately. A future date = goes live on that day. The PDF is generated at the same time.</small>
                    </form>
                </div>
            @endif
        </div>
    </div>
</div>

<div class="row mt-3">
    {{-- ------------------------------------------------ UPLOAD --}}
    <div class="col-lg-5">
        <div class="card">
            <div class="card-header"><h3 class="card-title"><i class="fas fa-upload mr-1"></i> Upload a rate file</h3></div>
            <form method="POST" action="{{ url('/admin/shipping-rates/upload') }}" enctype="multipart/form-data">
                @csrf
                <div class="card-body">
                    <div class="form-group">
                        <label>File ({{ $xlsxOk ? 'Excel .xlsx or ' : '' }}CSV) *</label>
                        <input type="file" name="file" class="form-control-file" accept=".xlsx,.csv,.txt" required>
                        @error('file')<div class="text-danger small">{{ $message }}</div>@enderror
                        @if(! $xlsxOk)<div class="small text-warning mt-1">Excel reading is not available on this server (PHP zip extension missing) — save the sheet as CSV.</div>@endif
                    </div>
                    <div class="form-group">
                        <div class="custom-control custom-radio">
                            <input type="radio" id="modeReplace" name="mode" value="replace" class="custom-control-input" {{ old('mode', 'replace') === 'replace' ? 'checked' : '' }}>
                            <label class="custom-control-label" for="modeReplace"><strong>Replace the whole chart</strong> — the draft becomes exactly what is in the file.</label>
                        </div>
                        <div class="custom-control custom-radio mt-1">
                            <input type="radio" id="modeUpdate" name="mode" value="update" class="custom-control-input" {{ old('mode') === 'update' ? 'checked' : '' }}>
                            <label class="custom-control-label" for="modeUpdate"><strong>Update only what is in the file</strong> — countries/services named in the file are replaced, everything else stays as it is.</label>
                        </div>
                    </div>
                    <div class="custom-control custom-checkbox mb-2">
                        <input type="checkbox" id="strict" name="strict" value="1" class="custom-control-input" checked>
                        <label class="custom-control-label" for="strict">Stop if any row has an error (recommended — nothing is saved until the file is clean)</label>
                    </div>
                    <div class="small text-muted">
                        @if($draft)The file is applied to the current draft (version {{ $draft->version_no }}).@else A new draft is created.@endif
                        Customers see nothing until you publish.
                    </div>
                </div>
                <div class="card-footer">
                    <button class="btn btn-primary" onclick="this.innerHTML='<i class=\'fas fa-spinner fa-spin mr-1\'></i> Importing…';"><i class="fas fa-upload mr-1"></i> Upload to draft</button>
                </div>
            </form>
            <div class="card-body border-top small">
                <strong>File layout</strong> — header row required, every sheet is read:<br>
                <span class="d-block mt-1"><strong>One rate per row:</strong> <code>Country | Service | Weight (g) | Rate (USD)</code>
                    <a href="{{ url('/admin/shipping-rates/sample/long') }}">sample</a> · <a href="{{ url('/admin/shipping-rates/sample/long?format=csv') }}">csv</a></span>
                <span class="d-block mt-1"><strong>One column per service:</strong> <code>Country | Weight (g) | DHL E-COMM | FPO | …</code>
                    <a href="{{ url('/admin/shipping-rates/sample/wide') }}">sample</a> · <a href="{{ url('/admin/shipping-rates/sample/wide?format=csv') }}">csv</a></span>
                <ul class="pl-3 mt-2 mb-0">
                    <li>Use <code>Weight (kg)</code> instead of grams if you prefer; a cell like <code>1.5 kg</code> also works.</li>
                    <li>A blank price means "no rate for that weight". Services and countries not seen before are created automatically.</li>
                    <li>New services start as <em>duties extra</em> — tick DDP in Services for any that include duties &amp; taxes.</li>
                </ul>
            </div>
        </div>
    </div>

    {{-- ------------------------------------------------ REPORT --}}
    <div class="col-lg-7">
        @if($report)
            @php $errs = $report['errors'] ?? 0; @endphp
            <div class="card {{ ! $report['applied'] ? 'card-outline card-danger' : '' }}">
                <div class="card-header">
                    <h3 class="card-title">Last upload: {{ $report['file'] ?? '' }} <small class="text-muted">{{ $report['at'] ?? '' }} &middot; {{ ($report['mode'] ?? '') === 'update' ? 'update mode' : 'replace mode' }}</small></h3>
                </div>
                <div class="card-body">
                    @if(! $report['applied'])
                        <div class="alert alert-danger py-2"><strong>Nothing was imported.</strong> Fix the rows below in the file and upload it again.</div>
                    @endif
                    <div class="mb-2">
                        <span class="badge badge-light border p-2 mr-1">{{ number_format($report['rows_in_file']) }} rates read</span>
                        @if($report['applied'])<span class="badge badge-approved p-2 mr-1">{{ number_format($report['rows_saved']) }} saved</span>@endif
                        <span class="badge {{ $errs ? 'badge-changes' : 'badge-light border' }} p-2 mr-1">{{ $errs }} error(s)</span>
                        <span class="badge {{ ($report['warnings'] ?? 0) ? 'badge-pending' : 'badge-light border' }} p-2">{{ $report['warnings'] ?? 0 }} warning(s)</span>
                    </div>
                    @if(! empty($report['new_countries']))<div class="small mb-1"><strong>New countries created ({{ count($report['new_countries']) }}):</strong> {{ implode(', ', array_slice($report['new_countries'], 0, 15)) }}{{ count($report['new_countries']) > 15 ? ' …' : '' }}</div>@endif
                    @if(! empty($report['new_services']))<div class="small mb-1 text-danger"><strong>New services created ({{ count($report['new_services']) }}) — set their DDP flag:</strong> {{ implode(', ', $report['new_services']) }} <a href="{{ url('/admin/shipping-rates/services') }}">open Services</a></div>@endif
                    @if(! empty($report['sheets']))
                        <div class="small text-muted mb-2">
                            @foreach($report['sheets'] as $sheet => $info){{ $sheet }}: {{ $info['layout'] === 'skipped' ? 'skipped' : $info['rows'].' rates ('.$info['layout'].' layout)' }}{{ ! $loop->last ? ' · ' : '' }}@endforeach
                        </div>
                    @endif
                    @if(! empty($report['issues']))
                        <div style="max-height:300px;overflow:auto;">
                            <table class="table table-sm small mb-0">
                                <thead><tr><th style="width:70px;">Level</th><th>Where</th><th>Problem</th></tr></thead>
                                <tbody>
                                @foreach($report['issues'] as $issue)
                                    <tr>
                                        <td><span class="badge {{ $issue['level'] === 'error' ? 'badge-changes' : 'badge-pending' }}">{{ $issue['level'] }}</span></td>
                                        <td>{{ $issue['where'] }}</td>
                                        <td>{{ $issue['message'] }}</td>
                                    </tr>
                                @endforeach
                                </tbody>
                            </table>
                        </div>
                        @if(($report['issues_total'] ?? 0) > count($report['issues']))<div class="small text-muted mt-1">Showing the first {{ count($report['issues']) }} of {{ $report['issues_total'] }}.</div>@endif
                    @else
                        <div class="small text-muted">No problems found in the file.</div>
                    @endif
                </div>
            </div>
        @endif
    </div>
</div>

{{-- ------------------------------------------------ HISTORY --}}
<div class="card mt-3">
    <div class="card-header"><h3 class="card-title"><i class="fas fa-clock-rotate-left mr-1"></i> Version history <small class="text-muted">(published charts are kept, read-only)</small></h3></div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover mb-0">
                <thead><tr><th>Version</th><th>Effective</th><th>Status</th><th>Published</th><th>Note</th><th class="text-right">Rates</th><th></th></tr></thead>
                <tbody>
                @forelse($versions as $v)
                    @php $st = $stats[$v->id] ?? ['rates' => 0, 'countries' => 0, 'services' => 0]; @endphp
                    <tr>
                        <td><strong>Version {{ $v->version_no }}</strong></td>
                        <td>{{ $v->effective_date->format('d M Y') }}</td>
                        <td>
                            @if($v->id === $liveId)<span class="badge badge-approved">Live</span>
                            @elseif($v->effective_date->isFuture())<span class="badge badge-info">Scheduled</span>
                            @else<span class="badge badge-secondary">Superseded</span>@endif
                        </td>
                        <td class="small">{{ optional($v->published_at)->format('d M Y, H:i') }}@if($v->publisher)<br><span class="text-muted">{{ $v->publisher->name }}</span>@endif</td>
                        <td class="small text-muted">{{ $v->notes }}</td>
                        <td class="text-right small">{{ number_format($st['rates']) }}<br><span class="text-muted">{{ $st['countries'] }} countries · {{ $st['services'] }} services</span></td>
                        <td class="text-right text-nowrap">
                            <a href="{{ url('/admin/shipping-rates/versions/'.$v->id.'/preview') }}" class="btn btn-sm btn-outline-secondary" title="Customer view"><i class="fas fa-eye"></i></a>
                            <a href="{{ url('/admin/shipping-rates/versions/'.$v->id.'/pdf') }}" target="_blank" class="btn btn-sm btn-outline-secondary" title="PDF"><i class="fas fa-file-pdf"></i></a>
                            <a href="{{ url('/admin/shipping-rates/versions/'.$v->id.'/export') }}" class="btn btn-sm btn-outline-secondary" title="Download as {{ $xlsxOk ? 'Excel' : 'CSV' }}"><i class="fas fa-file-excel"></i></a>
                            <form method="POST" action="{{ url('/admin/shipping-rates/versions/'.$v->id.'/regenerate-pdf') }}" class="d-inline">@csrf
                                <button class="btn btn-sm btn-outline-secondary" title="Regenerate PDF"><i class="fas fa-rotate"></i></button>
                            </form>
                            <form method="POST" action="{{ url('/admin/shipping-rates/versions/'.$v->id.'/restore') }}" class="d-inline"
                                  onsubmit="return confirm('Copy version {{ $v->version_no }} into a new draft?{{ $draft ? ' Your current draft will be replaced.' : '' }} Customers are not affected until you publish.')">@csrf
                                <button class="btn btn-sm btn-outline-primary" title="Copy into a new draft">Restore as draft</button>
                            </form>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="text-center text-muted p-4">Nothing has been published yet.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
