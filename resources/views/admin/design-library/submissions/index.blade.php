@extends('admin.layouts.admin')
@section('title', 'Customer Selections')

@section('content')
<div class="card">
    <div class="card-header"><h3 class="card-title">Shortlists sent by clients</h3></div>
    <div class="card-body p-0">
        <form class="d-flex flex-wrap p-3 border-bottom" method="GET" style="row-gap:.5rem;">
            <select name="company_id" id="companyFilterSelect" class="form-control mr-2" style="max-width:220px;">
                <option value=""></option>
                @if($selectedCompany ?? null)<option value="{{ $selectedCompany->id }}" selected>{{ $selectedCompany->name }}</option>@endif
            </select>
            <script>
                document.addEventListener('DOMContentLoaded', function () {
                    ibaAjaxSelect2('#companyFilterSelect', 'companies', { placeholder: 'All Clients', allowClear: true });
                    $('#companyFilterSelect').on('select2:select select2:clear', function () { $(this).closest('form').submit(); });
                });
            </script>
            <select name="status" class="form-control mr-2" style="max-width:200px;" onchange="this.form.submit()">
                <option value="">All status</option>
                @foreach(\App\Models\DesignSubmission::STATUSES as $key => $label)<option value="{{ $key }}" {{ request('status') === $key ? 'selected' : '' }}>{{ $label }}</option>@endforeach
            </select>
            @include('admin.partials.list-toolbar', ['searchPlaceholder' => 'Reference, code, message...'])
        </form>

        <div class="table-responsive">
        <table class="table table-hover mb-0">
            <thead><tr><th>Reference</th><th>Client</th><th>Submitted by</th><th>Items</th><th>Status</th><th>Sample request</th><th>Sent</th><th></th></tr></thead>
            <tbody>
            @forelse($submissions as $s)
                <tr>
                    <td><a href="{{ url('/admin/design-library/submissions/'.$s->id) }}">{{ $s->reference }}</a></td>
                    <td>{{ optional($s->company)->name }}</td>
                    <td>{{ optional($s->user)->name }}</td>
                    <td>{{ $s->selections_count }}</td>
                    <td><span class="badge {{ $s->statusBadge() }}">{{ $s->statusLabel() }}</span></td>
                    <td>@if($s->sampleRequest)<a href="{{ url('/admin/sample-requests/'.$s->sampleRequest->id) }}">{{ $s->sampleRequest->style_name }}</a>@else — @endif</td>
                    <td>{{ $s->created_at->format('d M Y') }}</td>
                    <td><a href="{{ url('/admin/design-library/submissions/'.$s->id) }}" class="btn btn-sm {{ $s->status === 'submitted' ? 'btn-success' : 'btn-outline-primary' }}">View</a></td>
                </tr>
            @empty
                <tr><td colspan="8" class="text-center text-muted p-4">No selections have been sent yet.</td></tr>
            @endforelse
            </tbody>
        </table>
        </div>
    </div>
    <div class="card-footer">{{ $submissions->links() }}</div>
</div>
@endsection
