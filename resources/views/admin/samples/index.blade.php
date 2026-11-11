@extends('admin.layouts.admin')
@section('title', 'Samples')

@section('content')
<div class="card">
    <div class="card-header d-flex justify-content-between align-items-center">
        <h3 class="card-title">All Samples</h3>
        <a href="{{ url('/admin/samples/create') }}" class="btn btn-sm btn-primary"><i class="fas fa-plus mr-1"></i> New Sample</a>
    </div>
    <div class="card-body p-0">
        <form class="d-flex flex-wrap p-3 border-bottom" method="GET" style="row-gap:.5rem;">
            <select name="company_id" id="companyFilterSelect" class="form-control mr-2" style="max-width:220px;">
                <option value=""></option>
                @if($selectedCompany ?? null)
                    <option value="{{ $selectedCompany->id }}" selected>{{ $selectedCompany->name }}</option>
                @endif
            </select>
            <script>
                document.addEventListener('DOMContentLoaded', function () {
                    ibaAjaxSelect2('#companyFilterSelect', 'companies', { placeholder: 'All Clients', allowClear: true });
                    $('#companyFilterSelect').on('select2:select select2:clear', function () { $(this).closest('form').submit(); });
                });
            </script>
            <select name="status" class="form-control mr-2" style="max-width:200px;" onchange="this.form.submit()">
                <option value="">All Status</option>
                <option value="pending" {{ request('status')=='pending'?'selected':'' }}>Pending</option>
                <option value="approved" {{ request('status')=='approved'?'selected':'' }}>Approved</option>
                <option value="changes_requested" {{ request('status')=='changes_requested'?'selected':'' }}>Changes Requested</option>
                <option value="pending_customer_approval" {{ request('status')=='pending_customer_approval'?'selected':'' }}>Pending Customer Approval</option>
                <option value="replied" {{ request('status')=='replied'?'selected':'' }}>Replied</option>
            </select>
            @include('admin.partials.list-toolbar', ['searchPlaceholder' => 'Search code, style, fabric...'])
        </form>

        <div class="table-responsive">
        <table class="table table-hover mb-0">
            <thead><tr><th></th><th>Code</th><th>Client</th><th>Style</th><th>Status</th><th>Submitted</th><th></th></tr></thead>
            <tbody>
            @forelse($samples as $sample)
                <tr>
                    <td><img src="{{ optional($sample->latestVersion)->signedImageUrl() ?? 'https://via.placeholder.com/44' }}" style="width:40px;height:40px;object-fit:cover;border-radius:6px;"></td>
                    <td>
                        <a href="{{ url('/admin/samples/'.$sample->id) }}">{{ $sample->sample_code }}</a>
                        @if($sample->unread_client_comments_exists ?? false)
                            <span class="badge badge-danger ml-1" title="New reply from client"><i class="fas fa-comment-dots"></i> New</span>
                        @endif
                    </td>
                    <td>{{ $sample->company->name }}</td>
                    <td>{{ $sample->style_name }}</td>
                    <td>
                        @if($sample->status == 'pending') <span class="badge badge-pending">Pending</span>
                        @elseif($sample->status == 'approved') <span class="badge badge-approved">Approved</span>
                        @elseif($sample->status == 'pending_customer_approval') <span class="badge badge-pca">Pending Customer Approval</span>
                        @elseif($sample->status == 'replied') <span class="badge badge-replied">Replied</span>
                        @else <span class="badge badge-changes">Changes Requested</span> @endif
                    </td>
                    <td>{{ optional($sample->submitted_at)->format('d M Y') }}</td>
                    <td>
                        <a href="{{ url('/admin/samples/'.$sample->id) }}" class="btn btn-sm {{ ($sample->unread_client_comments_exists ?? false) ? 'btn-success' : 'btn-outline-primary' }}">View</a>
                        <a href="{{ url('/admin/samples/'.$sample->id.'/edit') }}" class="btn btn-sm btn-outline-secondary">Edit</a>
                        <form method="POST" action="{{ url('/admin/samples/'.$sample->id) }}" class="d-inline" onsubmit="return confirm('Delete this sample?')">
                            @csrf @method('DELETE')
                            <button class="btn btn-sm btn-outline-danger">Delete</button>
                        </form>
                    </td>
                </tr>
            @empty
                <tr><td colspan="7" class="text-center text-muted p-4">No samples yet.</td></tr>
            @endforelse
            </tbody>
        </table>
        </div>
    </div>
    <div class="card-footer">{{ $samples->appends(request()->query())->links() }}</div>
</div>
@endsection
