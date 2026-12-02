@extends('admin.layouts.admin')
@section('title', 'Preview — Version '.$version->version_no)

@section('title-actions')
    <a href="{{ url('/admin/shipping-rates') }}" class="btn btn-sm btn-outline-secondary ml-2" style="font-size:.85rem;font-weight:400;"><i class="fas fa-arrow-left mr-1"></i> Back to Shipping Rates</a>
@endsection

@section('content')
@if($version->isDraft())
    <div class="alert alert-warning py-2"><i class="fas fa-eye-slash mr-1"></i> <strong>Draft preview.</strong> This is exactly how customers will see these rates once you publish. Nobody else can see it yet.</div>
@elseif($isLive)
    <div class="alert alert-success py-2"><i class="fas fa-circle-check mr-1"></i> <strong>Live.</strong> This is what customers see now (effective {{ $version->effective_date->format('d M Y') }}).</div>
@else
    <div class="alert alert-secondary py-2"><i class="fas fa-box-archive mr-1"></i> <strong>Version {{ $version->version_no }}</strong> — effective {{ optional($version->effective_date)->format('d M Y') }}. {{ $version->effective_date && $version->effective_date->isFuture() ? 'Scheduled; not live yet.' : 'Superseded by a newer chart.' }}</div>
@endif

<div class="row">
    <div class="col-lg-8">
        @include('shipping-rates._lookup', [
            'actionUrl' => url('/admin/shipping-rates/versions/'.$version->id.'/preview'),
            'pdfUrl' => url('/admin/shipping-rates/versions/'.$version->id.'/pdf'),
            'contactUrl' => null,
        ])
    </div>
    <div class="col-lg-4">
        <div class="card">
            <div class="card-header"><h3 class="card-title"><i class="fas fa-file-pdf mr-1 text-danger"></i> Complete rate chart</h3></div>
            <div class="card-body">
                <a href="{{ url('/admin/shipping-rates/versions/'.$version->id.'/pdf') }}" target="_blank" class="btn btn-iba btn-block mb-2"><i class="fas fa-eye mr-1"></i> View PDF</a>
                <a href="{{ url('/admin/shipping-rates/versions/'.$version->id.'/pdf?download=1') }}" class="btn btn-outline-secondary btn-block"><i class="fas fa-download mr-1"></i> Download PDF</a>
                @if($version->isDraft())<div class="small text-muted mt-2">A draft's PDF is built on the spot; the final PDF is stored when you publish.</div>@endif
            </div>
        </div>
        @include('shipping-rates._notes')
    </div>
</div>
@endsection
