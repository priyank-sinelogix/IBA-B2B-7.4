@extends('layouts.admin')
@section('title', 'Sampling & Approvals')

@section('content')
<div class="card">
    <div class="card-header d-flex justify-content-between align-items-center">
        <h3 class="card-title">All Samples</h3>
        <div>
            <a href="?status=pending" class="btn btn-sm {{ request('status')=='pending' ? 'btn-iba' : 'btn-outline-secondary' }}">Pending</a>
            <a href="?status=approved" class="btn btn-sm {{ request('status')=='approved' ? 'btn-iba' : 'btn-outline-secondary' }}">Approved</a>
            <a href="?status=changes_requested" class="btn btn-sm {{ request('status')=='changes_requested' ? 'btn-iba' : 'btn-outline-secondary' }}">Changes Requested</a>
            <a href="?status=pending_customer_approval" class="btn btn-sm {{ request('status')=='pending_customer_approval' ? 'btn-iba' : 'btn-outline-secondary' }}">Pending Your Approval</a>
            <a href="?status=replied" class="btn btn-sm {{ request('status')=='replied' ? 'btn-iba' : 'btn-outline-secondary' }}">Replied</a>
            <a href="?" class="btn btn-sm btn-outline-secondary">All</a>
        </div>
    </div>
    <div class="card-body p-0">
        <form class="d-flex flex-wrap p-3 border-bottom" method="GET" style="row-gap:.5rem;">
            <input type="hidden" name="status" value="{{ request('status') }}">
            @include('admin.partials.list-toolbar', ['searchPlaceholder' => 'Search code, style, fabric...'])
        </form>
        <div class="table-responsive">
        <table class="table table-hover mb-0">
            <thead>
                <tr>
                    <th></th><th>Sample Code</th><th>Style</th><th>Fabric</th><th>Color</th><th>Status</th><th>Submitted</th><th></th>
                </tr>
            </thead>
            <tbody>
            @forelse($samples ?? [] as $sample)
                <tr>
                    <td><img src="{{ optional($sample->latestVersion)->signedImageUrl() ?? 'https://via.placeholder.com/48' }}" width="44" height="44" style="object-fit:cover;border-radius:8px;"></td>
                    <td>
                        <a href="{{ url('/samples/'.$sample->id) }}">{{ $sample->sample_code }}</a>
                        @if($sample->unread_admin_comments_exists ?? false)
                            <span class="badge badge-danger ml-1" title="New comment from IBA team"><i class="fas fa-comment-dots"></i> New</span>
                        @endif
                    </td>
                    <td>{{ $sample->style_name }}</td>
                    <td>{{ $sample->fabric }}</td>
                    <td>{{ $sample->color }}</td>
                    <td>
                        @if($sample->status == 'pending') <span class="badge badge-pending">Pending</span>
                        @elseif($sample->status == 'approved') <span class="badge badge-approved">Approved</span>
                        @elseif($sample->status == 'pending_customer_approval') <span class="badge badge-pca">Pending Your Approval</span>
                        @elseif($sample->status == 'replied') <span class="badge badge-replied">Replied</span>
                        @else <span class="badge badge-changes">Changes Requested</span> @endif
                    </td>
                    <td>{{ optional($sample->submitted_at)->format('d M Y') }}</td>
                    <td>
                        <a href="{{ url('/samples/'.$sample->id) }}" class="btn btn-sm {{ ($sample->unread_admin_comments_exists ?? false) ? 'btn-success' : 'btn-outline-secondary' }}">Open</a>
                    </td>
                </tr>
            @empty
                <tr><td colspan="8" class="text-center text-muted p-4">
                    No records yet. This view expects <code>$samples</code> (paginated) from <code>SampleWebController@index</code>.
                </td></tr>
            @endforelse
            </tbody>
        </table>
        </div>
    </div>
    <div class="card-footer">
        {{ optional($samples ?? null)->links() }}
    </div>
</div>
@endsection
