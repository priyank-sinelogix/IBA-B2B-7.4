@extends('layouts.admin')
@section('title', $sample->sample_code ?? 'Sample Detail')

@section('content')
<div class="row">
    <div class="col-lg-5">
        <div class="card">
            <div class="card-header"><h3 class="card-title">Current Version</h3></div>
            <div class="card-body text-center">
                <img src="{{ optional($sample->latestVersion)->signedImageUrl() ?? 'https://via.placeholder.com/300' }}" class="img-fluid rounded mb-3 lightbox-img" style="max-height:280px;object-fit:cover;">
                @if($sample->latestVersion && $sample->latestVersion->images->count() > 1)
                <div class="mb-3">
                    @foreach($sample->latestVersion->images as $img)
                        <img src="{{ $img->url() }}" width="56" height="56" style="object-fit:cover;border-radius:6px;" class="mr-1 mb-1 border lightbox-img">
                    @endforeach
                </div>
                @endif
                <h5>{{ $sample->style_name }}</h5>
                <p class="text-muted mb-1">Fabric: {{ $sample->fabric }}</p>
                <p class="text-muted">Color: {{ $sample->color }}</p>

                <div class="d-flex flex-column align-items-center mt-3">
                    @if($sample->status === 'pending_customer_approval')
                        <span class="badge badge-pca p-2 mb-2"><i class="fas fa-hourglass-half mr-1"></i> New Version Uploaded — Awaiting Your Approval</span>
                    @elseif($sample->status === 'replied')
                        <span class="badge badge-replied p-2 mb-2"><i class="fas fa-reply mr-1"></i> IBA Team Added a Reply</span>
                    @endif
                <div class="d-flex justify-content-center">
                    @if($sample->status === 'approved')
                        <span class="badge badge-approved p-2"><i class="fas fa-check mr-1"></i> You Approved This Sample</span>
                    @else
                        <form method="POST" action="{{ url('/samples/'.$sample->id.'/approve') }}" class="mr-2">
                            @csrf
                            <button class="btn btn-success"><i class="fas fa-check mr-1"></i> Approve</button>
                        </form>
                        <button class="btn btn-outline-danger" data-toggle="modal" data-target="#reviseModal">
                            <i class="fas fa-redo mr-1"></i> Request Revision
                        </button>
                    @endif
                </div>
                </div>
            </div>
        </div>

        <div class="card">
            <div class="card-header"><h3 class="card-title">Version History</h3></div>
            <div class="card-body p-0">
                <ul class="list-group list-group-flush">
                    @forelse($sample->versions ?? [] as $version)
                    <li class="list-group-item d-flex align-items-center">
                        <img src="{{ $version->signedImageUrl() }}" width="40" height="40" style="object-fit:cover;border-radius:6px;" class="mr-3 lightbox-img">
                        <div>
                            <div class="font-weight-bold small">Version {{ $version->version_no }}</div>
                            <div class="text-muted small">{{ $version->notes }}</div>
                        </div>
                        <span class="text-muted small ml-auto">{{ $version->created_at->format('d M Y') }}</span>
                    </li>
                    @empty
                    <li class="list-group-item text-muted text-center">No versions yet.</li>
                    @endforelse
                </ul>
            </div>
        </div>
    </div>

    <div class="col-lg-7">
        <div class="card">
            <div class="card-header"><h3 class="card-title">Comments & Approval History</h3></div>
            <div class="card-body" style="max-height:520px;overflow-y:auto;">
                @forelse($sample->comments ?? [] as $comment)
                <div class="d-flex mb-3">
                    <div class="rounded-circle bg-light d-flex align-items-center justify-content-center mr-3" style="width:36px;height:36px;flex-shrink:0;">
                        {{ substr($comment->user->name ?? 'U', 0, 1) }}
                    </div>
                    <div>
                        <div class="font-weight-bold small">
                            {{ $comment->user->name ?? 'User' }}
                            @if($comment->action == 'approve') <span class="badge badge-approved ml-1">Approved</span>
                            @elseif($comment->action == 'revise') <span class="badge badge-changes ml-1">Revision Requested</span>
                            @endif
                        </div>
                        <div class="text-muted small">{{ $comment->comment }}</div>
                        <div class="text-muted" style="font-size:.75rem;">{{ $comment->created_at->diffForHumans() }}</div>
                    </div>
                </div>
                @empty
                <p class="text-muted text-center">No comments yet.</p>
                @endforelse
            </div>

            <!-- Neutral reply — posts a comment only, no status change. "Approve" / "Request Revision" above are the actions that change status. -->
            <div class="card-footer">
                <form method="POST" action="{{ url('/samples/'.$sample->id.'/comment') }}">
                    @csrf
                    <div class="form-group mb-2">
                        <textarea name="comment" class="form-control" rows="2" placeholder="Ask a question or add a note..." required></textarea>
                    </div>
                    <button class="btn btn-sm btn-primary">Post Comment</button>
                </form>
            </div>
        </div>
    </div>
</div>

<!-- Size Chart -->
@if($sample->sizeChartRows->count())
<div class="row">
    <div class="col-lg-12">
        <div class="card">
            <div class="card-header d-flex justify-content-between align-items-center">
                <h3 class="card-title">
                    Size Chart
                    @if($sample->size_chart_status == 'approved')
                        <span class="badge badge-approved ml-2">You Approved This</span>
                    @else
                        <span class="badge badge-pending ml-2">Awaiting Your Approval</span>
                    @endif
                </h3>
                @if($sample->size_chart_status != 'approved')
                <form method="POST" action="{{ url('/samples/'.$sample->id.'/size-chart/approve') }}">
                    @csrf
                    <button class="btn btn-sm btn-success"><i class="fas fa-check mr-1"></i> Approve Size Chart</button>
                </form>
                @endif
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                <table class="table table-bordered mb-0">
                    <thead>
                        <tr>
                            <th>Specifications</th>
                            <th>XS</th><th>S</th><th>M</th><th>L</th><th>XL</th><th>2XL</th><th>3XL</th><th>4XL</th><th>5XL</th>
                        </tr>
                    </thead>
                    <tbody>
                    @foreach($sample->sizeChartRows as $row)
                        <tr>
                            <td>{{ $row->specification }}</td>
                            <td>{{ \App\Models\SizeChartRow::fmt($row->xs) }}</td><td>{{ \App\Models\SizeChartRow::fmt($row->s) }}</td><td>{{ \App\Models\SizeChartRow::fmt($row->m) }}</td><td>{{ \App\Models\SizeChartRow::fmt($row->l) }}</td>
                            <td>{{ \App\Models\SizeChartRow::fmt($row->xl) }}</td><td>{{ \App\Models\SizeChartRow::fmt($row->xxl) }}</td><td>{{ \App\Models\SizeChartRow::fmt($row->xxxl) }}</td><td>{{ \App\Models\SizeChartRow::fmt($row->xxxxl) }}</td><td>{{ \App\Models\SizeChartRow::fmt($row->xxxxxl) }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
                </div>
            </div>
        </div>
    </div>
</div>
@endif

@if($sample->pricings->count())
<div class="row">
    <div class="col-lg-12">
        <div class="card">
            <div class="card-header"><h3 class="card-title">Pricing</h3></div>
            <div class="card-body p-0">
                <div class="table-responsive">
                <table class="table table-hover mb-0">
                    <thead>
                        <tr><th>Style</th><th>Fabric</th><th class="text-right">Fabric Cost</th><th class="text-right">Accessories</th><th class="text-right">Operational Cost</th><th class="text-right">Stitching Cost</th><th class="text-right">COGP</th><th class="text-right">Margin</th><th class="text-right">Price</th></tr>
                    </thead>
                    <tbody>
                    @foreach($sample->pricings as $p)
                        <tr>
                            <td>{{ $p->style }}</td><td>{{ $p->fabric }}</td>
                            <td class="text-right">{{ \App\Support\Currency::display($p->fabric_cost, $sample->company->currency ?? null) }}</td>
                            <td class="text-right">{{ \App\Support\Currency::display($p->accessories_cost, $sample->company->currency ?? null) }}</td>
                            <td class="text-right">{{ \App\Support\Currency::display($p->operational_cost, $sample->company->currency ?? null) }}</td>
                            <td class="text-right">{{ \App\Support\Currency::display($p->stitching_cost, $sample->company->currency ?? null) }}</td>
                            <td class="text-right">{{ \App\Support\Currency::display($p->cogp, $sample->company->currency ?? null) }}</td>
                            <td class="text-right">{{ \App\Support\Currency::display($p->margin, $sample->company->currency ?? null) }}</td>
                            <td class="text-right"><strong>{{ \App\Support\Currency::display($p->price_usd, $sample->company->currency ?? null) }}</strong></td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
                </div>
            </div>
        </div>
    </div>
</div>
@endif

<!-- Revise Modal -->
<div class="modal fade" id="reviseModal">
    <div class="modal-dialog">
        <form method="POST" action="{{ url('/samples/'.$sample->id.'/revise') }}">
            @csrf
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Request Revision — {{ $sample->sample_code }}</h5>
                    <button type="button" class="close" data-dismiss="modal">&times;</button>
                </div>
                <div class="modal-body">
                    <textarea name="comment" class="form-control" rows="4" placeholder="Describe the changes needed..." required></textarea>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-iba">Send Revision Request</button>
                </div>
            </div>
        </form>
    </div>
</div>
@endsection
