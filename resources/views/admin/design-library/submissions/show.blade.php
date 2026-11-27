@extends('admin.layouts.admin')
@section('title', 'Selection '.$submission->reference)

@section('content')
<div class="row">
    <div class="col-lg-8">
        <div class="card">
            <div class="card-header"><h3 class="card-title">Items ({{ $submission->selections->count() }})</h3></div>
            <div class="card-body p-0">
                <table class="table mb-0">
                    <thead><tr><th></th><th>Type</th><th>Code</th><th>Name</th><th>Colour</th><th></th></tr></thead>
                    <tbody>
                    @foreach($submission->selections as $sel)
                        @php $item = $sel->resolved; @endphp
                        <tr>
                            <td><img src="{{ $item ? $item->thumbUrl() : \App\Models\DesignPrint::placeholderUrl() }}" style="width:44px;height:44px;object-fit:cover;border-radius:6px;"></td>
                            <td class="text-capitalize">{{ $sel->item_type }}</td>
                            <td>{{ $sel->item_code }}</td>
                            <td>{{ $sel->item_name }}</td>
                            <td>{{ $sel->colour_name ?: '—' }}</td>
                            <td class="text-right">
                                @if($item)
                                    <a href="{{ url('/admin/design-library/'.$sel->item_type.'s/'.$item->id.'/edit') }}" class="btn btn-sm btn-outline-secondary">Open</a>
                                @else
                                    <span class="badge badge-secondary">Deleted</span>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="col-lg-4">
        <div class="card">
            <div class="card-header"><h3 class="card-title">Details</h3></div>
            <div class="card-body">
                <dl class="row mb-0">
                    <dt class="col-5">Client</dt><dd class="col-7"><a href="{{ url('/admin/companies/'.$submission->company_id) }}">{{ optional($submission->company)->name }}</a></dd>
                    <dt class="col-5">From</dt><dd class="col-7">{{ optional($submission->user)->name }}</dd>
                    <dt class="col-5">Sent</dt><dd class="col-7">{{ $submission->created_at->format('d M Y, H:i') }}</dd>
                    <dt class="col-5">Status</dt><dd class="col-7"><span class="badge {{ $submission->statusBadge() }}">{{ $submission->statusLabel() }}</span></dd>
                    <dt class="col-5">Sample request</dt>
                    <dd class="col-7">@if($submission->sampleRequest)<a href="{{ url('/admin/sample-requests/'.$submission->sampleRequest->id) }}">{{ $submission->sampleRequest->style_name }}</a>@else — @endif</dd>
                </dl>
                @if($submission->message)
                    <hr>
                    <div class="small text-muted">Client's message</div>
                    <div style="white-space:pre-line;">{{ $submission->message }}</div>
                @endif
            </div>
        </div>

        <div class="card">
            <div class="card-header"><h3 class="card-title">Review</h3></div>
            <form method="POST" action="{{ url('/admin/design-library/submissions/'.$submission->id) }}">
                @csrf @method('PUT')
                <div class="card-body">
                    @if($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif
                    <div class="form-group">
                        <label>Status</label>
                        <select name="status" class="form-control">
                            @foreach(\App\Models\DesignSubmission::STATUSES as $key => $label)<option value="{{ $key }}" {{ old('status', $submission->status) === $key ? 'selected' : '' }}>{{ $label }}</option>@endforeach
                        </select>
                    </div>
                    <div class="form-group mb-0">
                        <label>Internal notes</label>
                        <textarea name="admin_notes" rows="4" class="form-control" maxlength="3000" placeholder="Fabric compatibility, print suitability, feasibility...">{{ old('admin_notes', $submission->admin_notes) }}</textarea>
                        <small class="text-muted">Not shown to the client.</small>
                    </div>
                </div>
                <div class="card-footer"><button class="btn btn-primary">Save</button></div>
            </form>
        </div>
    </div>
</div>
@endsection
