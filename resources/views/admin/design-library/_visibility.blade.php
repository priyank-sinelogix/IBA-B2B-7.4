{{-- Visibility + assigned clients. Expects $item (DesignPrint / DesignFabric, companies loaded when it exists). --}}
@php
    $currentVisibility = old('visibility', $item->visibility ?: 'public');
    $assignedIds = old('company_ids', $item->exists ? $item->companies->pluck('id')->all() : []);
    $assigned = $assignedIds ? \App\Models\Company::whereIn('id', $assignedIds)->orderBy('name')->get() : collect();
@endphp

<div class="form-group">
    <label>Who can see this?</label>
    <select name="visibility" id="dlVisibility" class="form-control" style="max-width:420px;">
        @foreach($item::visibilityOptions() as $value => $label)
            <option value="{{ $value }}" {{ $currentVisibility === $value ? 'selected' : '' }}>{{ $label }}</option>
        @endforeach
    </select>
    @error('visibility')<small class="text-danger">{{ $message }}</small>@enderror
    <small class="form-text text-muted">
        <strong>All clients</strong>: everyone sees it. <strong>Restricted</strong>: only the clients you pick below.
        <strong>Exclusive</strong>: same, and those clients see an "Exclusive" tag.
    </small>
</div>

<div class="form-group" id="dlClientsGroup" style="{{ $currentVisibility === 'public' ? 'display:none;' : '' }}">
    <label>Assigned clients</label>
    <select name="company_ids[]" id="dlCompanies" class="form-control" multiple>
        @foreach($assigned as $company)
            <option value="{{ $company->id }}" selected>{{ $company->name }}</option>
        @endforeach
    </select>
    @error('company_ids')<small class="text-danger">{{ $message }}</small>@enderror
</div>

@push('scripts')
<script>
    document.addEventListener('DOMContentLoaded', function () {
        ibaAjaxSelect2('#dlCompanies', 'companies', { placeholder: 'Search and add clients...' });
        var visibility = document.getElementById('dlVisibility');
        var group = document.getElementById('dlClientsGroup');
        visibility.addEventListener('change', function () {
            group.style.display = visibility.value === 'public' ? 'none' : '';
        });
    });
</script>
@endpush
