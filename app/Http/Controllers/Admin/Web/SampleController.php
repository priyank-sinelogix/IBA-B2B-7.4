<?php

namespace App\Http\Controllers\Admin\Web;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\Sample;
use App\Models\SampleVersion;
use App\Models\SampleVersionImage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class SampleController extends Controller
{
    public function index(Request $request)
    {
        $query = Sample::with(['company', 'latestVersion'])->withExists('unreadClientComments');

        if ($request->filled('company_id')) {
            $query->where('company_id', $request->get('company_id'));
        }
        if ($request->filled('status')) {
            $query->where('status', $request->get('status'));
        }
        if ($request->filled('search')) {
            $term = '%'.$request->get('search').'%';
            $query->where(function ($q) use ($term) {
                $q->where('sample_code', 'like', $term)
                    ->orWhere('style_name', 'like', $term)
                    ->orWhere('fabric', 'like', $term)
                    ->orWhere('color', 'like', $term);
            });
        }

        $samples = $query->latest('submitted_at')->paginate($this->perPage($request));
        $selectedCompany = $request->filled('company_id') ? Company::find($request->get('company_id')) : null;

        return view('admin.samples.index', compact('samples', 'selectedCompany'));
    }

    public function show(Sample $sample)
    {
        $sample->load(['company.currency', 'versions.images', 'comments.user', 'sizeChartRows', 'sizeChartApprovedBy', 'skus', 'pricings']);

        return view('admin.samples.show', compact('sample'));
    }

    /**
     * Saves the full Specifications x XS..5XL grid in one go (client-side "+" adds
     * blank rows, this replaces the whole set on submit). Re-opens approval since
     * the chart changed.
     */
    public function updateSizeChart(Request $request, Sample $sample)
    {
        $data = $request->validate([
            'specification' => 'array',
            'specification.*' => 'nullable|string|max:255',
            'xs' => 'array', 's' => 'array', 'm' => 'array', 'l' => 'array', 'xl' => 'array',
            'xxl' => 'array', 'xxxl' => 'array', 'xxxxl' => 'array', 'xxxxxl' => 'array',
        ]);

        $sample->sizeChartRows()->delete();

        $specs = $data['specification'] ?? [];
        foreach ($specs as $i => $spec) {
            if (! trim($spec ?? '')) {
                continue;
            }

            \App\Models\SizeChartRow::create([
                'sample_id' => $sample->id,
                'specification' => $spec,
                'xs' => $data['xs'][$i] ?? null,
                's' => $data['s'][$i] ?? null,
                'm' => $data['m'][$i] ?? null,
                'l' => $data['l'][$i] ?? null,
                'xl' => $data['xl'][$i] ?? null,
                'xxl' => $data['xxl'][$i] ?? null,
                'xxxl' => $data['xxxl'][$i] ?? null,
                'xxxxl' => $data['xxxxl'][$i] ?? null,
                'xxxxxl' => $data['xxxxxl'][$i] ?? null,
                'sort_order' => $i,
            ]);
        }

        // Any change to the chart re-opens it for client approval
        $sample->update(['size_chart_status' => 'pending', 'size_chart_approved_by' => null, 'size_chart_approved_at' => null]);

        AuditLog::record('sample.size_chart_updated', $sample, null, ['rows' => count($specs)]);

        return back()->with('success', 'Size chart saved and sent to client for approval.');
    }

    /**
     * Bulk-replaces the size chart from an uploaded CSV. Expected columns:
     * Specification,XS,S,M,L,XL,XXL,XXXL,XXXXL,XXXXXL (header row required).
     */
    public function importSizeChartCsv(Request $request, Sample $sample)
    {
        $request->validate([
            'csv_file' => 'required|file|mimes:csv,txt|max:2048',
        ]);

        $handle = fopen($request->file('csv_file')->getRealPath(), 'r');
        if (! $handle) {
            return back()->with('error', 'Could not read the uploaded file.');
        }

        $rows = [];
        fgetcsv($handle); // skip header row

        while (($line = fgetcsv($handle)) !== false) {
            $specification = trim($line[0] ?? '');
            if ($specification === '') {
                continue;
            }

            $rows[] = [
                'specification' => $specification,
                'xs' => $this->csvNum($line[1] ?? null),
                's' => $this->csvNum($line[2] ?? null),
                'm' => $this->csvNum($line[3] ?? null),
                'l' => $this->csvNum($line[4] ?? null),
                'xl' => $this->csvNum($line[5] ?? null),
                'xxl' => $this->csvNum($line[6] ?? null),
                'xxxl' => $this->csvNum($line[7] ?? null),
                'xxxxl' => $this->csvNum($line[8] ?? null),
                'xxxxxl' => $this->csvNum($line[9] ?? null),
            ];
        }
        fclose($handle);

        if (empty($rows)) {
            return back()->with('error', 'No valid rows found in the CSV file.');
        }

        $sample->sizeChartRows()->delete();

        foreach ($rows as $i => $row) {
            \App\Models\SizeChartRow::create($row + ['sample_id' => $sample->id, 'sort_order' => $i]);
        }

        $sample->update(['size_chart_status' => 'pending', 'size_chart_approved_by' => null, 'size_chart_approved_at' => null]);

        AuditLog::record('sample.size_chart_imported', $sample, null, ['rows' => count($rows)]);

        return back()->with('success', count($rows).' size chart row(s) imported from CSV and sent to client for approval.');
    }

    private function csvNum($value)
    {
        $value = trim((string) $value);
        return $value === '' ? null : (float) $value;
    }

    public function updateCode(Request $request, Sample $sample)
    {
        $data = $request->validate([
            'sample_code' => ['required', 'string', 'max:100', \Illuminate\Validation\Rule::unique('samples', 'sample_code')->ignore($sample->id)],
        ]);

        $before = $sample->only('sample_code');
        $sample->update(['sample_code' => $data['sample_code']]);

        AuditLog::record('sample.code_updated', $sample, $before, $sample->only('sample_code'));

        return back()->with('success', 'Sample code updated.');
    }

    public function storeComment(Request $request, Sample $sample)
    {
        $request->validate(['comment' => 'required|string|max:2000']);

        \App\Models\SampleComment::create([
            'sample_id' => $sample->id,
            'sample_version_id' => optional($sample->latestVersion)->id,
            'user_id' => $request->user()->id,
            'comment' => $request->input('comment'),
            'action' => 'comment',
        ]);

        // Only a reply to an open revision request earns the "replied"
        // status — it means "we've addressed what you asked for". Any other
        // state (pending, pending_customer_approval, approved, already
        // replied) already says what it needs to; a plain comment shouldn't
        // override it. The "New" badge covers notifying about the reply
        // itself, independent of this status.
        $statusBefore = $sample->status;
        if ($sample->status === 'changes_requested') {
            $sample->update(['status' => 'replied']);
        }

        AuditLog::record('sample.comment_added', $sample, ['status' => $statusBefore], ['comment' => $request->input('comment'), 'status' => $sample->status]);

        return back()->with('success', 'Comment added.');
    }

    public function create()
    {
        $sample = new Sample();
        return view('admin.samples.form', compact('sample'));
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'company_id' => 'required|exists:companies,id',
            'sample_code' => 'required|string|max:100|unique:samples,sample_code',
            'style_name' => 'required|string|max:255',
            'fabric' => 'nullable|string|max:255',
            'color' => 'nullable|string|max:100',
            'images' => 'required|array|min:1',
            'images.*' => 'image|max:40960',
            'notes' => 'nullable|string|max:1000',
        ]);

        $sample = Sample::create([
            'company_id' => $data['company_id'],
            'sample_code' => $data['sample_code'],
            'style_name' => $data['style_name'],
            'fabric' => $data['fabric'] ?? null,
            'color' => $data['color'] ?? null,
            'status' => 'pending',
            'submitted_by' => $request->user()->id,
            'submitted_at' => now(),
        ]);

        $this->storeVersion($request, $sample, 1);

        AuditLog::record('sample.created', $sample, null, $sample->only('sample_code', 'status'));

        return redirect('/admin/samples')->with('success', 'Sample created and sent to client for approval.');
    }

    public function edit(Sample $sample)
    {
        $sample->load(['company', 'versions.images', 'comments.user']);
        return view('admin.samples.form', compact('sample'));
    }

    public function update(Request $request, Sample $sample)
    {
        $data = $request->validate([
            'company_id' => 'required|exists:companies,id',
            'style_name' => 'required|string|max:255',
            'fabric' => 'nullable|string|max:255',
            'color' => 'nullable|string|max:100',
            'images' => 'nullable|array',
            'images.*' => 'image|max:40960',
            'notes' => 'nullable|string|max:1000',
        ]);

        $before = $sample->only('style_name', 'fabric', 'color', 'status');

        $sample->update([
            'company_id' => $data['company_id'],
            'style_name' => $data['style_name'],
            'fabric' => $data['fabric'] ?? null,
            'color' => $data['color'] ?? null,
        ]);

        // Uploading new images = new version, presented to the client for a
        // fresh decision — same "ball's in your court" state as a reply,
        // distinct from the untouched "pending" of a brand-new sample.
        if ($request->hasFile('images')) {
            $nextVersion = ($sample->versions()->max('version_no') ?? 0) + 1;
            $this->storeVersion($request, $sample, $nextVersion);
            $sample->update(['status' => 'pending_customer_approval']);
        }

        AuditLog::record('sample.updated', $sample, $before, $sample->fresh()->only('style_name', 'fabric', 'color', 'status'));

        return back()->with('success', 'Sample updated.');
    }

    /**
     * Remove one image from an already-saved version, without touching the
     * rest or forcing a whole new version upload. If the removed image was
     * the version's cover, the next remaining image (by sort order) is
     * promoted automatically. Refuses to drop the last image.
     */
    public function destroyVersionImage(Sample $sample, SampleVersion $version, SampleVersionImage $image)
    {
        abort_unless($version->sample_id === $sample->id && $image->sample_version_id === $version->id, 404);

        if ($version->images()->count() <= 1) {
            return back()->with('error', 'A version must have at least one image — upload a replacement before removing the last one.');
        }

        $wasCover = $version->image_path === $image->image_path;

        Storage::disk('public')->delete($image->image_path);
        $image->delete();

        if ($wasCover) {
            $nextCover = $version->images()->first();
            $version->update(['image_path' => $nextCover->image_path]);
        }

        AuditLog::record('sample.version_image_removed', $sample, null, ['version_id' => $version->id, 'image_path' => $image->image_path]);

        return back()->with('success', 'Image removed.');
    }

    public function destroy(Sample $sample)
    {
        AuditLog::record('sample.deleted', $sample, $sample->only('sample_code', 'status'), null);
        $sample->delete();

        return back()->with('success', 'Sample deleted.');
    }

    private function storeVersion(Request $request, Sample $sample, int $versionNo): void
    {
        $files = $request->file('images', []);

        // First image becomes the "cover" (image_path) for backward-compatible thumbnails;
        // every image (including the first) is also saved into the version's gallery.
        $coverPath = $files[0]->store('samples/'.$sample->id, 'public');

        $version = SampleVersion::create([
            'sample_id' => $sample->id,
            'version_no' => $versionNo,
            'image_path' => $coverPath,
            'notes' => $request->input('notes'),
            'uploaded_by' => $request->user()->id,
        ]);

        \App\Models\SampleVersionImage::create([
            'sample_version_id' => $version->id,
            'image_path' => $coverPath,
            'sort_order' => 0,
        ]);

        foreach (array_slice($files, 1) as $i => $file) {
            $path = $file->store('samples/'.$sample->id, 'public');
            \App\Models\SampleVersionImage::create([
                'sample_version_id' => $version->id,
                'image_path' => $path,
                'sort_order' => $i + 1,
            ]);
        }
    }
}
