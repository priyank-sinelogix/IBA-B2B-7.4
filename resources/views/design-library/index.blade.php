@extends('layouts.admin')
@section('title', 'Design & Fabric Library')

@push('styles')
    @include('design-library._styles')
@endpush

@section('content')
    @include('partials.design-library-landing', ['isAdmin' => false])
@endsection

@push('scripts')
    @include('design-library._toggle-js')
@endpush
