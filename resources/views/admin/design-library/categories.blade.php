@extends('admin.layouts.admin')
@section('title', 'Library Categories')

@section('content')
<p class="text-muted">Categories are the filters customers use in the libraries. Lower "order" numbers appear first.</p>

<div class="row">
    @foreach([['print', 'Print categories', $printCategories, 'prints_count', 'prints'], ['fabric', 'Fabric types', $fabricCategories, 'fabrics_count', 'fabrics']] as [$type, $heading, $items, $countKey, $noun])
    <div class="col-lg-6">
        <div class="card">
            <div class="card-header"><h3 class="card-title">{{ $heading }}</h3></div>
            <div class="card-body p-0">
                <table class="table mb-0">
                    <thead><tr><th>Name</th><th style="width:90px;">Order</th><th style="width:70px;">{{ ucfirst($noun) }}</th><th style="width:150px;"></th></tr></thead>
                    <tbody>
                    @forelse($items as $category)
                        <tr>
                            <td><input type="text" name="name" form="catForm{{ $category->id }}" class="form-control form-control-sm" value="{{ $category->name }}" maxlength="100" required></td>
                            <td><input type="number" name="sort_order" form="catForm{{ $category->id }}" class="form-control form-control-sm" value="{{ $category->sort_order }}" min="0"></td>
                            <td>{{ number_format($category->{$countKey}) }}</td>
                            <td class="text-nowrap">
                                <button form="catForm{{ $category->id }}" class="btn btn-sm btn-outline-primary">Save</button>
                                <button type="button" class="btn btn-sm btn-outline-danger" onclick="dlAction('{{ url('/admin/design-library/categories/'.$category->id) }}', 'DELETE', 'Delete the category \'{{ addslashes($category->name) }}\'?')">Delete</button>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="text-center text-muted p-3">No {{ $heading === 'Fabric types' ? 'fabric types' : 'categories' }} yet.</td></tr>
                    @endforelse
                    </tbody>
                </table>
                {{-- Row forms live outside the table (a <form> can't sit between <tr>s); inputs point at them via form="". --}}
                @foreach($items as $category)
                    <form method="POST" action="{{ url('/admin/design-library/categories/'.$category->id) }}" id="catForm{{ $category->id }}">@csrf @method('PUT')</form>
                @endforeach
            </div>
            <form method="POST" action="{{ url('/admin/design-library/categories') }}" class="card-footer d-flex" style="gap:.5rem;">
                @csrf
                <input type="hidden" name="type" value="{{ $type }}">
                <input type="text" name="name" class="form-control form-control-sm" placeholder="New {{ $type === 'print' ? 'category' : 'fabric type' }} name" maxlength="100" required>
                <input type="number" name="sort_order" class="form-control form-control-sm" style="max-width:90px;" placeholder="Order" min="0">
                <button class="btn btn-sm btn-primary text-nowrap"><i class="fas fa-plus mr-1"></i> Add</button>
            </form>
        </div>
    </div>
    @endforeach
</div>
@if($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif
@endsection

@push('scripts')
    @include('admin.design-library._row-actions-js')
@endpush
