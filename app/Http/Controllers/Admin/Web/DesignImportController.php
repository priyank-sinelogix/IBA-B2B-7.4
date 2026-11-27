<?php

namespace App\Http\Controllers\Admin\Web;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\DesignCategory;
use App\Models\DesignPrint;
use App\Services\DesignImageException;
use App\Services\DesignImageService;
use App\Services\DesignPrintImporter;
use Illuminate\Http\Request;

/**
 * Browser version of the bulk import — for a few dozen prints at a time. The
 * full 10,000+ catalogue should go through `php artisan design:import-prints`.
 */
class DesignImportController extends Controller
{
    public function index()
    {
        return view('admin.design-library.import', [
            'categories' => DesignCategory::ofType('print')->orderBy('sort_order')->orderBy('name')->get(),
            'maxFiles' => $this->maxFiles(),
            'webpOk' => DesignImageService::supportsWebp(),
        ]);
    }

    public function store(Request $request, DesignPrintImporter $importer)
    {
        $maxFiles = $this->maxFiles();

        $data = $request->validate([
            'images' => 'required|array|min:1|max:'.$maxFiles,
            'images.*' => 'file|max:40960',
            'csv' => 'nullable|file|mimes:csv,txt|max:5120',
            'category_id' => ['nullable', \Illuminate\Validation\Rule::exists('design_categories', 'id')->where('type', 'print')],
            'visibility' => 'required|in:public,restricted,exclusive',
            'company_ids' => 'nullable|array',
            'company_ids.*' => 'integer|exists:companies,id',
        ], [
            'images.max' => "You can upload up to {$maxFiles} images in one go. For more, use the import command (see the note below).",
        ]);

        if ($data['visibility'] !== 'public' && empty($data['company_ids'])) {
            return back()->withInput()->withErrors(['company_ids' => 'Select at least one client for restricted or exclusive prints.']);
        }
        if (! DesignImageService::supportsWebp()) {
            return back()->withInput()->with('error', 'This server\'s PHP GD library has no WebP support, so thumbnails cannot be generated.');
        }

        $metadata = [];
        if ($request->hasFile('csv')) {
            try {
                $metadata = $importer->readMetadata($request->file('csv')->getRealPath());
            } catch (\Throwable $e) {
                return back()->withInput()->withErrors(['csv' => $e->getMessage()]);
            }
        }

        @set_time_limit(300);
        @ini_set('memory_limit', '1024M');

        $opts = [
            'update' => $request->boolean('update'),
            'category_id' => $data['category_id'] ?? null,
            'visibility' => $data['visibility'],
            'company_ids' => $data['company_ids'] ?? [],
            'created_by' => $request->user()->id,
            'max_pixels' => 60000000,
        ];

        $rows = [];
        $counts = ['created' => 0, 'updated' => 0, 'skipped' => 0, 'failed' => 0];

        foreach ($request->file('images') as $file) {
            $name = $file->getClientOriginalName();
            $code = trim(pathinfo($name, PATHINFO_FILENAME));

            if (! $file->isValid()) {
                $counts['failed']++;
                $rows[] = [$name, $code, 'failed', 'Upload failed ('.$file->getErrorMessage().').'];
                continue;
            }

            try {
                $result = $importer->importFile($file->getRealPath(), $name, $code, $metadata[$code] ?? [], $opts);
                $counts[$result['status']]++;
                $rows[] = [$name, $code, $result['status'], $result['message']];
            } catch (DesignImageException $e) {
                $counts['failed']++;
                $rows[] = [$name, $code, 'failed', $e->getMessage()];
            } catch (\Throwable $e) {
                report($e);
                $counts['failed']++;
                $rows[] = [$name, $code, 'failed', 'Unexpected error while processing this file.'];
            }
        }

        $unmatched = array_diff(array_keys($metadata), array_map(function ($f) {
            return trim(pathinfo($f->getClientOriginalName(), PATHINFO_FILENAME));
        }, $request->file('images')));

        $first = DesignPrint::latest('id')->first();
        if ($first) {
            AuditLog::record('design_print.bulk_import', $first, null, $counts + ['files' => count($rows)]);
        }

        return back()->with('import_results', [
            'counts' => $counts,
            'rows' => $rows,
            'unmatched_csv_codes' => array_values($unmatched),
        ]);
    }

    /** PHP silently drops files beyond max_file_uploads, so never promise more than that. */
    private function maxFiles(): int
    {
        $php = (int) ini_get('max_file_uploads');

        return max(1, min(100, $php > 0 ? $php : 20));
    }
}
