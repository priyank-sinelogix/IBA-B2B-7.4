@extends('admin.layouts.admin')
@section('title', 'Bulk Import Prints')

@section('content')
@php $results = session('import_results'); @endphp
@if(! $webpOk)
    <div class="alert alert-danger">This server's PHP GD library has no WebP support, so thumbnails cannot be generated here.</div>
@endif
@if(session('error'))<div class="alert alert-danger">{{ session('error') }}</div>@endif
@if($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif

@if($results)
<div class="card">
    <div class="card-header"><h3 class="card-title">Import result</h3></div>
    <div class="card-body">
        <div class="mb-3">
            <span class="badge badge-approved p-2 mr-1">{{ $results['counts']['created'] }} created</span>
            <span class="badge badge-info p-2 mr-1">{{ $results['counts']['updated'] }} updated</span>
            <span class="badge badge-secondary p-2 mr-1">{{ $results['counts']['skipped'] }} skipped (already exist)</span>
            <span class="badge badge-changes p-2">{{ $results['counts']['failed'] }} failed</span>
        </div>
        @if(! empty($results['unmatched_csv_codes']))
            <div class="alert alert-warning py-2 small">In the CSV but no image was uploaded for: {{ implode(', ', array_slice($results['unmatched_csv_codes'], 0, 30)) }}{{ count($results['unmatched_csv_codes']) > 30 ? ' …' : '' }}</div>
        @endif
        <div class="table-responsive" style="max-height:340px;overflow:auto;">
            <table class="table table-sm mb-0">
                <thead><tr><th>File</th><th>Code</th><th>Result</th><th>Note</th></tr></thead>
                <tbody>
                @foreach($results['rows'] as [$file, $code, $status, $message])
                    <tr>
                        <td>{{ $file }}</td><td>{{ $code }}</td>
                        <td><span class="badge {{ $status === 'failed' ? 'badge-changes' : ($status === 'skipped' ? 'badge-secondary' : 'badge-approved') }}">{{ ucfirst($status) }}</span></td>
                        <td class="small text-muted">{{ $message }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
        <a href="{{ url('/admin/design-library/prints') }}" class="btn btn-sm btn-outline-primary mt-3">View the Print Library</a>
    </div>
</div>
@endif

<div class="row">
    <div class="col-lg-7">
        <div class="card">
            <div class="card-header"><h3 class="card-title">Upload a batch of prints</h3></div>
            <form method="POST" action="{{ url('/admin/design-library/import') }}" enctype="multipart/form-data">
                @csrf
                <div class="card-body">
                    <div class="form-group">
                        <label>Print images * <small class="text-muted">(up to {{ $maxFiles }} at a time)</small></label>
                        <input type="file" name="images[]" class="form-control-file" accept="image/jpeg,image/png,image/webp,image/gif" multiple required>
                        <small class="text-muted">The <strong>file name is the print code</strong> — <code>FLR-1024.jpg</code> becomes print FLR-1024. JPG, PNG, WebP or GIF.</small>
                    </div>
                    <div class="form-group">
                        <label>Details sheet (CSV, optional)</label>
                        <input type="file" name="csv" class="form-control-file" accept=".csv,text/csv,text/plain">
                        <small class="text-muted">Adds names, categories, colour, scale, tags and client access per code.
                            <a href="{{ asset('templates/design-prints-sample.csv') }}" download>Download a sample CSV</a>.</small>
                    </div>
                    <div class="form-row">
                        <div class="form-group col-md-6">
                            <label>Category for all (optional)</label>
                            <select name="category_id" class="form-control">
                                <option value="">— Use the CSV / none —</option>
                                @foreach($categories as $c)<option value="{{ $c->id }}" {{ (string) old('category_id') === (string) $c->id ? 'selected' : '' }}>{{ $c->name }}</option>@endforeach
                            </select>
                        </div>
                        <div class="form-group col-md-6">
                            <label>Who can see them?</label>
                            <select name="visibility" id="dlVisibility" class="form-control">
                                @foreach(\App\Models\DesignPrint::visibilityOptions() as $value => $label)<option value="{{ $value }}" {{ old('visibility', 'public') === $value ? 'selected' : '' }}>{{ $label }}</option>@endforeach
                            </select>
                        </div>
                    </div>
                    <div class="form-group" id="dlClientsGroup" style="{{ old('visibility', 'public') === 'public' ? 'display:none;' : '' }}">
                        <label>Assigned clients</label>
                        <select name="company_ids[]" id="dlCompanies" class="form-control" multiple>
                            @foreach(old('company_ids') ? \App\Models\Company::whereIn('id', old('company_ids'))->get() : [] as $company)<option value="{{ $company->id }}" selected>{{ $company->name }}</option>@endforeach
                        </select>
                    </div>
                    <div class="form-group form-check">
                        <input type="checkbox" name="update" value="1" class="form-check-input" id="updateExisting">
                        <label class="form-check-label" for="updateExisting">Replace the images of prints that already exist (otherwise they are skipped)</label>
                    </div>
                </div>
                <div class="card-footer">
                    <button class="btn btn-primary" {{ $webpOk ? '' : 'disabled' }} onclick="this.innerHTML='<i class=\'fas fa-spinner fa-spin mr-1\'></i> Processing — please wait…';">Import</button>
                </div>
            </form>
        </div>
    </div>

    <div class="col-lg-5">
        <div class="card">
            <div class="card-header"><h3 class="card-title">Importing the full catalogue (10,000+)</h3></div>
            <div class="card-body small">
                <p>For the whole library, don't use the browser. Copy the image folders to the server (SFTP / rsync), then run this on the server — it works through the folders, makes the WebP thumbnails, keeps the originals private, and can safely be re-run:</p>
<pre class="bg-light p-2 border rounded">php artisan design:import-prints /path/to/prints \
  --csv=/path/to/details.csv \
  --category-from-folder</pre>
                <ul class="pl-3 mb-2">
                    <li><code>--category-from-folder</code> uses each sub-folder name as the category.</li>
                    <li><code>--limit=200</code> imports just a sample first. <code>--dry-run</code> checks everything and saves nothing.</li>
                    <li><code>--update</code> re-processes prints that already exist.</li>
                    <li><code>--visibility=exclusive --company=CLIENTCODE</code> assigns everything imported to a client.</li>
                </ul>
                <p class="mb-2"><strong>CSV columns</strong> (header row required, only <code>code</code> is mandatory):</p>
                <code>code, name, category, colour_family, print_scale, tags, visibility, companies</code>
                <p class="mt-2 mb-0 text-muted">Colour family is detected from the image when left blank. TIFF / PSD / AI files can't be read — export those to JPG or PNG first.</p>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
    document.addEventListener('DOMContentLoaded', function () {
        ibaAjaxSelect2('#dlCompanies', 'companies', { placeholder: 'Search and add clients...' });
        var visibility = document.getElementById('dlVisibility');
        var group = document.getElementById('dlClientsGroup');
        visibility.addEventListener('change', function () { group.style.display = visibility.value === 'public' ? 'none' : ''; });
    });
</script>
@endpush
