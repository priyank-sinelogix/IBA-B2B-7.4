<div class="card col-lg-10 p-0">
    <div class="card-header"><h3 class="card-title">{{ $sampleRequest->exists ? 'Edit Sample Request' : 'Request a New Sample Development' }}</h3></div>
    <form method="POST" action="{{ $sampleRequest->exists ? url('/sample-requests/'.$sampleRequest->id) : url('/sample-requests') }}" enctype="multipart/form-data">
        @csrf
        @if($sampleRequest->exists) @method('PUT') @endif
        <div class="card-body">
            @if ($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif

            @if($designSubmission ?? null)
                <input type="hidden" name="design_submission_id" value="{{ $designSubmission->id }}">
                <div class="alert alert-info">
                    <i class="fas fa-swatchbook mr-1"></i>
                    Pre-filled from your Design Library selection <strong>{{ $designSubmission->reference }}</strong>. Add a style name and anything else below, then submit.
                </div>
            @endif

            <div class="form-group">
                <label>Style Name</label>
                <input type="text" name="style_name" class="form-control" value="{{ old('style_name', $sampleRequest->style_name) }}" required>
            </div>
            <div class="form-row">
                <div class="form-group col-12 col-sm-4">
                    <label>Fabric Preference</label>
                    <input type="text" name="fabric_preference" class="form-control" value="{{ old('fabric_preference', $sampleRequest->fabric_preference) }}" placeholder="e.g. Moss Crepe Spandex">
                </div>
                <div class="form-group col-12 col-sm-4">
                    <label>Colour Preference</label>
                    <input type="text" name="colour_preference" class="form-control" value="{{ old('colour_preference', $sampleRequest->colour_preference) }}">
                </div>
                <div class="form-group col-12 col-sm-4">
                    <label>Print Preference</label>
                    <input type="text" name="print_preference" class="form-control" value="{{ old('print_preference', $sampleRequest->print_preference) }}">
                </div>
            </div>
            <div class="form-group">
                <label>Description / Notes</label>
                <textarea name="description" class="form-control" rows="4" placeholder="Describe the style, fit, references, inspiration...">{{ old('description', $sampleRequest->description) }}</textarea>
            </div>

            @if($sampleRequest->exists && $sampleRequest->images->count())
            <div class="form-group">
                <label>Current Reference Images</label>
                <div class="d-flex flex-wrap">
                    @foreach($sampleRequest->images as $img)
                    <div class="text-center mr-3 mb-2">
                        <img src="{{ $img->url() }}" width="70" height="70" style="object-fit:cover;border-radius:6px;" class="border mb-1">
                        <div class="form-check">
                            <input type="checkbox" name="delete_images[]" value="{{ $img->id }}" class="form-check-input" id="delImg{{ $img->id }}">
                            <label class="form-check-label small text-danger" for="delImg{{ $img->id }}">Remove</label>
                        </div>
                    </div>
                    @endforeach
                </div>
            </div>
            @endif

            <div class="form-group">
                <label>{{ $sampleRequest->exists ? 'Add More Reference Images (optional)' : 'Reference Images (optional — you can select multiple)' }}</label>
                <div>
                    <button type="button" id="refImagesAddBtn" class="btn btn-sm btn-outline-primary mb-2"><i class="fas fa-plus mr-1"></i> Add Images</button>
                    <input type="file" name="reference_images[]" id="refImagesInput" class="d-none" accept="image/*" multiple>
                </div>
                <small class="text-muted d-block mb-1">Click the star on any thumbnail to set it as the main image.</small>
                <div id="refImagePreview" class="mip-grid"></div>
            </div>

            <hr>

            <div class="d-flex justify-content-between align-items-center mb-2">
                <label class="mb-0"><strong>Size Chart (optional)</strong> — let IBA know the measurements you need</label>
                <div>
                    <a href="{{ asset('templates/size-chart-sample.csv') }}" class="btn btn-sm btn-outline-secondary" download><i class="fas fa-download mr-1"></i> Sample CSV</a>
                    <input type="file" accept=".csv,text/csv" id="sizeChartCsvInput" style="display:none;">
                    <button type="button" class="btn btn-sm btn-outline-success" onclick="document.getElementById('sizeChartCsvInput').click();"><i class="fas fa-file-csv mr-1"></i> Upload CSV</button>
                    <button type="button" class="btn btn-sm btn-outline-primary" onclick="addSizeChartRow()"><i class="fas fa-plus mr-1"></i> Add Row</button>
                </div>
            </div>
            <div class="table-responsive">
            <table class="table table-bordered mb-0" id="sizeChartTable">
                <thead>
                    <tr>
                        <th style="min-width:180px;">Specifications</th>
                        <th>XS</th><th>S</th><th>M</th><th>L</th><th>XL</th><th>2XL</th><th>3XL</th><th>4XL</th><th>5XL</th><th></th>
                    </tr>
                </thead>
                <tbody id="sizeChartBody">
                    @forelse($sampleRequest->sizeChartRows ?? [] as $row)
                    <tr>
                        <td><input type="text" name="specification[]" class="form-control form-control-sm" value="{{ $row->specification }}"></td>
                        <td><input type="number" step="0.01" name="xs[]" class="form-control form-control-sm" value="{{ \App\Models\SizeChartRow::fmt($row->xs) }}"></td>
                        <td><input type="number" step="0.01" name="s[]" class="form-control form-control-sm" value="{{ \App\Models\SizeChartRow::fmt($row->s) }}"></td>
                        <td><input type="number" step="0.01" name="m[]" class="form-control form-control-sm" value="{{ \App\Models\SizeChartRow::fmt($row->m) }}"></td>
                        <td><input type="number" step="0.01" name="l[]" class="form-control form-control-sm" value="{{ \App\Models\SizeChartRow::fmt($row->l) }}"></td>
                        <td><input type="number" step="0.01" name="xl[]" class="form-control form-control-sm" value="{{ \App\Models\SizeChartRow::fmt($row->xl) }}"></td>
                        <td><input type="number" step="0.01" name="xxl[]" class="form-control form-control-sm" value="{{ \App\Models\SizeChartRow::fmt($row->xxl) }}"></td>
                        <td><input type="number" step="0.01" name="xxxl[]" class="form-control form-control-sm" value="{{ \App\Models\SizeChartRow::fmt($row->xxxl) }}"></td>
                        <td><input type="number" step="0.01" name="xxxxl[]" class="form-control form-control-sm" value="{{ \App\Models\SizeChartRow::fmt($row->xxxxl) }}"></td>
                        <td><input type="number" step="0.01" name="xxxxxl[]" class="form-control form-control-sm" value="{{ \App\Models\SizeChartRow::fmt($row->xxxxxl) }}"></td>
                        <td><button type="button" class="btn btn-sm btn-outline-danger" onclick="this.closest('tr').remove()">&times;</button></td>
                    </tr>
                    @empty
                    <tr>
                        <td><input type="text" name="specification[]" class="form-control form-control-sm" placeholder="e.g. Chest Width"></td>
                        <td><input type="number" step="0.01" name="xs[]" class="form-control form-control-sm"></td>
                        <td><input type="number" step="0.01" name="s[]" class="form-control form-control-sm"></td>
                        <td><input type="number" step="0.01" name="m[]" class="form-control form-control-sm"></td>
                        <td><input type="number" step="0.01" name="l[]" class="form-control form-control-sm"></td>
                        <td><input type="number" step="0.01" name="xl[]" class="form-control form-control-sm"></td>
                        <td><input type="number" step="0.01" name="xxl[]" class="form-control form-control-sm"></td>
                        <td><input type="number" step="0.01" name="xxxl[]" class="form-control form-control-sm"></td>
                        <td><input type="number" step="0.01" name="xxxxl[]" class="form-control form-control-sm"></td>
                        <td><input type="number" step="0.01" name="xxxxxl[]" class="form-control form-control-sm"></td>
                        <td><button type="button" class="btn btn-sm btn-outline-danger" onclick="this.closest('tr').remove()">&times;</button></td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
            </div>
        </div>
        <div class="card-footer">
            <button class="btn btn-iba">{{ $sampleRequest->exists ? 'Save Changes' : 'Submit Request' }}</button>
            <a href="{{ url('/sample-requests') }}" class="btn btn-outline-secondary">Cancel</a>
        </div>
    </form>
</div>

<script>
    function buildSizeChartRow(values) {
        values = values || [];
        var row = document.createElement('tr');
        var cols = ['specification', 'xs', 's', 'm', 'l', 'xl', 'xxl', 'xxxl', 'xxxxl', 'xxxxxl'];
        cols.forEach(function (name, i) {
            var td = document.createElement('td');
            var input = document.createElement('input');
            input.className = 'form-control form-control-sm';
            input.name = name + '[]';
            input.type = i === 0 ? 'text' : 'number';
            if (i > 0) input.step = '0.01';
            if (values[i] !== undefined) input.value = values[i];
            td.appendChild(input);
            row.appendChild(td);
        });
        var actionTd = document.createElement('td');
        actionTd.innerHTML = '<button type="button" class="btn btn-sm btn-outline-danger" onclick="this.closest(\'tr\').remove()">&times;</button>';
        row.appendChild(actionTd);
        return row;
    }

    function addSizeChartRow() {
        document.getElementById('sizeChartBody').appendChild(buildSizeChartRow());
    }

    // Parse a CSV (Specification,XS,S,M,L,XL,XXL,XXXL,XXXXL,XXXXXL) client-side and
    // replace the size chart rows with it — works for both create and edit since
    // it just fills the same inputs that get submitted with the form either way.
    document.getElementById('sizeChartCsvInput').addEventListener('change', function (e) {
        var file = e.target.files[0];
        if (!file) return;

        var reader = new FileReader();
        reader.onload = function (ev) {
            var lines = ev.target.result.split(/\r?\n/).filter(function (l) { return l.trim() !== ''; });
            lines.shift(); // skip header row

            var tbody = document.getElementById('sizeChartBody');
            tbody.innerHTML = '';
            lines.forEach(function (line) {
                var cells = line.split(',').map(function (c) { return c.trim(); });
                if (!cells[0]) return;
                tbody.appendChild(buildSizeChartRow(cells));
            });
        };
        reader.readAsText(file);
        e.target.value = '';
    });

    initMultiImagePicker({
        inputId: 'refImagesInput',
        addBtnId: 'refImagesAddBtn',
        previewId: 'refImagePreview',
        required: false
    });
</script>
