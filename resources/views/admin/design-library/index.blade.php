@extends('admin.layouts.admin')
@section('title', 'Design & Fabric Library')

@section('content')
    @include('partials.design-library-landing', ['isAdmin' => true])
@endsection
