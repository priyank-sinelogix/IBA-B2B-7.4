@extends('layouts.admin')
@section('title', $brandingAsset->name ?? 'Branding & Labels Detail')

@section('content')
<div class="row">
    <div class="col-lg-5">
        <div class="card">
            <div class="card-header"><h3 class="card-title">Current Version</h3></div>
            <div class="card-body text-center">
                <img src="{{ optional($brandingAsset->latestVersion)->coverUrl() ?? 'https://via.placeholder.com/300' }}" class="img-fluid rounded mb-3 lightbox-img" style="max-height:280px;object-fit:cover;">
                @if($brandingAsset->latestVersion && $brandingAsset->latestVersion->images->count() > 1)
                <div class="mb-3">
                    @foreach($brandingAsset->latestVersion->images as $img)
                        <img src="{{ $img->url() }}" width="56" height="56" style="object-fit:cover;border-radius:6px;" class="mr-1 mb-1 border lightbox-img">
                    @endforeach
                </div>
                @endif
                <h5>{{ $brandingAsset->name }}</h5>
                <p class="text-muted mb-1">Category: {{ $brandingAsset->categoryLabel() }}</p>
                <p class="text-muted">Applicable To: {{ $brandingAsset->applicable_to ?? '—' }}</p>

                <div class="d-flex flex-column align-items-center mt-3">
                    @if($brandingAsset->status === 'pending_customer_approval')
                        <span class="badge badge-pca p-2 mb-2"><i class="fas fa-hourglass-half mr-1"></i> New Version Uploaded — Awaiting Your Approval</span>
                    @elseif($brandingAsset->status === 'replied')
                        <span class="badge badge-replied p-2 mb-2"><i class="fas fa-reply mr-1"></i> IBA Team Added a Reply</span>
                    @endif
                <div class="d-flex justify-content-center">
                    @if($brandingAsset->status === 'approved')
                        <span class="badge badge-approved p-2"><i class="fas fa-check mr-1"></i> You Approved This Asset</span>
                    @else
                        <form method="POST" action="{{ url('/branding-assets/'.$brandingAsset->id.'/approve') }}" class="mr-2">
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
                    @forelse($brandingAsset->versions ?? [] as $version)
                    <li class="list-group-item d-flex align-items-center">
                        <img src="{{ $version->coverUrl() }}" width="40" height="40" style="object-fit:cover;border-radius:6px;" class="mr-3 lightbox-img">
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
                @forelse($brandingAsset->comments ?? [] as $comment)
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
                <form method="POST" action="{{ url('/branding-assets/'.$brandingAsset->id.'/comment') }}">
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

<div class="modal fade" id="reviseModal">
    <div class="modal-dialog">
        <form method="POST" action="{{ url('/branding-assets/'.$brandingAsset->id.'/revise') }}">
            @csrf
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Request a Revision</h5>
                    <button type="button" class="close" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button>
                </div>
                <div class="modal-body">
                    <div class="form-group">
                        <label>What needs to change?</label>
                        <textarea name="comment" class="form-control" rows="3" required></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-danger">Send Revision Request</button>
                </div>
            </div>
        </form>
    </div>
</div>
@endsection
