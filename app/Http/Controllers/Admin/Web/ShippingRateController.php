<?php

namespace App\Http\Controllers\Admin\Web;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\ShippingRateVersion;
use App\Services\ShippingRateBook;
use App\Services\ShippingRateImporter;
use App\Services\ShippingRatePdf;
use App\Support\SimpleXlsx;
use Illuminate\Http\Request;

/**
 * Admin side of "Shipping Rates": the overview, upload -> draft -> preview -> publish workflow,
 * version history, PDF and Excel downloads. Editing individual rates lives in ShippingRateEditorController.
 */
class ShippingRateController extends Controller
{
    /** @var ShippingRateBook */
    private $book;

    public function __construct(ShippingRateBook $book)
    {
        $this->book = $book;
    }

    public function index()
    {
        $live = ShippingRateVersion::live();
        $draft = ShippingRateVersion::draft();

        $versions = ShippingRateVersion::with('publisher')
            ->where('status', ShippingRateVersion::PUBLISHED)
            ->orderByDesc('effective_date')->orderByDesc('version_no')
            ->get();

        $draftInfo = null;
        if ($draft) {
            $draftInfo = [
                'summary' => $this->book->summary($draft),
                'compare' => $this->book->compare($draft, $live),
                'health' => $this->book->health($draft),
            ];
        }

        return view('admin.shipping-rates.index', [
            'live' => $live,
            'draft' => $draft,
            'draftInfo' => $draftInfo,
            'scheduled' => ShippingRateVersion::scheduled(),
            'versions' => $versions,
            'stats' => $this->book->statsFor($versions->pluck('id')->all()),
            'liveSummary' => $live ? $this->book->summary($live) : null,
            'xlsxOk' => SimpleXlsx::available(),
            'report' => session('upload_report') ?: ($draft ? $draft->import_report : null),
        ]);
    }

    // ------------------------------------------------------------------ draft lifecycle

    public function upload(Request $request, ShippingRateImporter $importer)
    {
        $data = $request->validate([
            'file' => 'required|file|max:20480',
            'mode' => 'required|in:replace,update',
        ]);

        $file = $request->file('file');
        $name = $file->getClientOriginalName();
        $strict = $request->boolean('strict');

        @set_time_limit(300);
        @ini_set('memory_limit', '512M');

        try {
            $parsed = $importer->parse($file->getRealPath(), $name);
        } catch (\Throwable $e) {
            return back()->with('error', $e->getMessage());
        }

        $draft = ShippingRateVersion::draft();
        if (! $draft && ! $importer->wouldSaveNothing($parsed, $strict)) {
            // "Update" builds on the live chart; "replace" starts from nothing.
            $draft = $this->book->startDraft($data['mode'] === 'update' ? ShippingRateVersion::live() : null, auth()->id());
        }

        $report = $importer->apply($draft, $parsed, $data['mode'], $strict, $name);

        if ($report['applied']) {
            AuditLog::record('shipping_rates.uploaded', $draft, null, [
                'file' => $name, 'mode' => $data['mode'], 'rows' => $report['rows_saved'],
                'new_countries' => count($report['new_countries']), 'new_services' => count($report['new_services']),
            ]);
        }

        $message = $report['applied']
            ? 'Imported '.number_format($report['rows_saved']).' rates into the draft. Review the checks below, then publish.'
            : 'Nothing was imported — '.($report['errors'] ?: 'the file had no usable').' '.($report['errors'] ? 'row(s) have errors. Fix them and upload again (or untick "Stop if any row has an error").' : 'rows.');

        return redirect('/admin/shipping-rates')
            ->with($report['applied'] ? 'success' : 'error', $message)
            ->with('upload_report', $report);
    }

    public function startDraft(Request $request)
    {
        if (ShippingRateVersion::draft()) {
            return back()->with('error', 'A draft already exists.');
        }

        $live = $request->input('from') === 'empty' ? null : ShippingRateVersion::live();
        $draft = $this->book->startDraft($live, auth()->id());
        AuditLog::record('shipping_rates.draft_started', $draft, null, ['from' => $live ? $live->version_no : null]);

        return redirect('/admin/shipping-rates/draft')->with('success', $live ? 'Draft started from the live chart. Edit rates below, or upload a file.' : 'Empty draft started.');
    }

    public function discardDraft()
    {
        $draft = ShippingRateVersion::draft();
        if ($draft) {
            AuditLog::record('shipping_rates.draft_discarded', $draft, null, ['version' => $draft->version_no]);
            $this->book->discardDraft();
        }

        return redirect('/admin/shipping-rates')->with('success', 'Draft discarded.');
    }

    public function publish(Request $request, ShippingRatePdf $pdf)
    {
        $data = $request->validate([
            'effective_date' => 'required|date_format:Y-m-d',
            'notes' => 'nullable|string|max:255',
        ]);

        $draft = ShippingRateVersion::draft();
        if (! $draft) {
            return back()->with('error', 'There is no draft to publish.');
        }

        try {
            $version = $this->book->publish($draft, $data['effective_date'], $data['notes'] ?? null, auth()->id());
        } catch (\InvalidArgumentException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        AuditLog::record('shipping_rates.published', $version, null, [
            'version' => $version->version_no, 'effective_date' => $data['effective_date'],
        ]);

        $warning = null;
        try {
            $pdf->stored($version, true);
        } catch (\Throwable $e) {
            report($e);
            $warning = ' The PDF could not be generated just now — use "Regenerate PDF" in the version list.';
        }

        $live = ShippingRateVersion::live();
        $when = $live && $live->id === $version->id ? 'It is live for customers now.' : 'It goes live for customers on '.$version->effective_date->format('d M Y').'.';

        return redirect('/admin/shipping-rates')->with($warning ? 'error' : 'success', 'Version '.$version->version_no.' published. '.$when.$warning);
    }

    // ------------------------------------------------------------------ versions

    public function preview(Request $request, ShippingRateVersion $version)
    {
        $search = $this->book->search($version, $request->query('country'), $request->query('weight'), $request->query('unit'));

        return view('admin.shipping-rates.preview', $search + [
            'version' => $version,
            'isLive' => ($live = ShippingRateVersion::live()) && $live->id === $version->id,
        ]);
    }

    public function pdf(Request $request, ShippingRateVersion $version, ShippingRatePdf $pdf)
    {
        $countryId = $request->query('country') ? (int) $request->query('country') : null;
        $disposition = $request->boolean('download') ? 'attachment' : 'inline';

        if ($version->isDraft() || $countryId) {
            $name = $countryId ? optional(\App\Models\ShippingCountry::find($countryId))->name : null;

            return response($pdf->render($version, $countryId), 200, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => $disposition.'; filename="'.$pdf->filenameFor($version, $name).'"',
            ]);
        }

        return response()->file($pdf->stored($version), [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => $disposition.'; filename="'.$pdf->filenameFor($version).'"',
        ]);
    }

    public function regeneratePdf(ShippingRateVersion $version, ShippingRatePdf $pdf)
    {
        if ($version->isDraft()) {
            return back()->with('error', 'Drafts get their PDF when they are published.');
        }

        try {
            $pdf->stored($version, true);
        } catch (\Throwable $e) {
            report($e);

            return back()->with('error', 'The PDF could not be generated: '.$e->getMessage());
        }

        return back()->with('success', 'PDF regenerated for version '.$version->version_no.'.');
    }

    public function restore(ShippingRateVersion $version)
    {
        if ($version->isDraft()) {
            return back()->with('error', 'That is already the draft.');
        }

        $draft = $this->book->restoreAsDraft($version, auth()->id());
        AuditLog::record('shipping_rates.restored', $draft, null, ['from_version' => $version->version_no]);

        return redirect('/admin/shipping-rates')->with('success', 'Version '.$version->version_no.' copied into a new draft. Nothing changes for customers until you publish it.');
    }

    // ------------------------------------------------------------------ files

    public function export(Request $request, ShippingRateVersion $version, ShippingRateImporter $importer)
    {
        $rows = $importer->longRows($version->id);
        $base = 'shipping-rates-v'.$version->version_no.($version->effective_date ? '-'.$version->effective_date->format('Y-m-d') : '-draft');

        return $this->download($rows, $base, $request->query('format'));
    }

    /** A small example file in either layout, so admins see exactly what to upload. */
    public function sample(Request $request, string $layout)
    {
        if ($layout === 'wide') {
            $rows = [
                ['Country', 'Weight (g)', 'DHL E-COMM', 'FPO', 'FPO-CD'],
                ['Spain', 50, 11.55, 9.8, 10.2],
                ['Spain', 100, 12.1, 10.4, 10.9],
                ['Spain', 150, 12.7, null, 11.5],
                ['France', 50, 12.05, 10.1, null],
            ];
        } else {
            $layout = 'long';
            $rows = [
                ['Country', 'Service', 'Weight (g)', 'Rate (USD)'],
                ['Spain', 'DHL E-COMM', 50, 11.55],
                ['Spain', 'DHL E-COMM', 100, 12.1],
                ['Spain', 'FPO', 50, 9.8],
                ['France', 'FPO', 50, 10.1],
            ];
        }

        return $this->download($rows, 'shipping-rates-sample-'.$layout, $request->query('format'));
    }

    private function download(array $rows, string $baseName, ?string $format)
    {
        if ($format !== 'csv' && SimpleXlsx::available()) {
            $tmp = tempnam(sys_get_temp_dir(), 'rates');
            SimpleXlsx::write($tmp, ['Rates' => $rows], ['Rates' => [0]]);

            return response()->download($tmp, $baseName.'.xlsx', [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            ])->deleteFileAfterSend(true);
        }

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'wb');
            fwrite($out, "\xEF\xBB\xBF"); // lets Excel read UTF-8 country names correctly
            foreach ($rows as $row) {
                fputcsv($out, $row);
            }
            fclose($out);
        }, $baseName.'.csv', ['Content-Type' => 'text/csv']);
    }
}
