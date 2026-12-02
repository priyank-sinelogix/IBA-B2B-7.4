@extends('layouts.admin')
@section('title', 'Shipping Rates')

@push('styles')
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/select2@4.0.13/dist/css/select2.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/select2-bootstrap4-theme@1.0.0/dist/select2-bootstrap4.min.css">
@endpush
@push('scripts')
    <script src="https://cdn.jsdelivr.net/npm/select2@4.0.13/dist/js/select2.min.js"></script>
@endpush

@section('content')
@if(! $version)
    <div class="card">
        <div class="card-body text-center text-muted p-5">
            <i class="fas fa-ship fa-2x mb-3" style="color:#b8c2cc;"></i>
            <h5 class="mb-1">Shipping rates are not available yet</h5>
            <p class="mb-0">The rate chart will appear here as soon as it is published. Please check back shortly.</p>
        </div>
    </div>
@else
    <div class="d-flex flex-wrap align-items-center justify-content-between mb-3">
        <div class="text-muted">
            <i class="far fa-calendar-check mr-1"></i> Rates effective from <strong>{{ $version->effective_date->format('d M Y') }}</strong>
            &middot; Last updated: <strong>{{ ($version->published_at ?: $version->effective_date)->format('d M Y') }}</strong>
            &middot; all rates in USD
        </div>
    </div>

    <div class="row">
        <div class="col-lg-8">
            @include('shipping-rates._lookup', [
                'actionUrl' => url('/shipping-rates'),
                'pdfUrl' => url('/shipping-rates/pdf'),
                'contactUrl' => url('/messages'),
            ])
        </div>
        <div class="col-lg-4">
            <div class="card">
                <div class="card-header"><h3 class="card-title"><i class="fas fa-file-pdf mr-1 text-danger"></i> Complete rate chart</h3></div>
                <div class="card-body">
                    <p class="small text-muted mb-3">Every country, service and weight slab in one PDF, with the effective date and disclaimer. Effective {{ $version->effective_date->format('d M Y') }}.</p>
                    <a href="{{ url('/shipping-rates/pdf') }}" target="_blank" class="btn btn-iba btn-block mb-2"><i class="fas fa-eye mr-1"></i> View PDF</a>
                    <a href="{{ url('/shipping-rates/pdf?download=1') }}" class="btn btn-outline-secondary btn-block"><i class="fas fa-download mr-1"></i> Download PDF</a>
                </div>
            </div>
            @include('shipping-rates._notes')
        </div>
    </div>
@endif
@endsection
