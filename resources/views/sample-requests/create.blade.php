@extends('layouts.admin')
@section('title', 'New Sample Request')

@section('content')
@include('sample-requests._form', ['sampleRequest' => $sampleRequest ?? new \App\Models\SampleRequest(), 'designSubmission' => $designSubmission ?? null])
@endsection
