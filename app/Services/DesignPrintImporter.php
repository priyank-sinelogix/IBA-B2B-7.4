<?php

namespace App\Services;

use App\Models\Company;
use App\Models\DesignCategory;
use App\Models\DesignPrint;
use Illuminate\Support\Facades\DB;

/**
 * Creates / updates one print from an image file. Shared by the
 * `design:import-prints` command (for the full 10,000+ catalogue) and the
 * admin "Bulk Import" page (for smaller browser uploads), so both behave the same.
 */
class DesignPrintImporter
{
    const CODE_PATTERN = '/^[A-Za-z0-9][A-Za-z0-9._\- ]{0,98}$/';

    /** @var DesignImageService */
    private $images;

    public function __construct(DesignImageService $images)
    {
        $this->images = $images;
    }

    /**
     * @param array $meta  optional per-print data: name, category, colour_family, print_scale, tags, visibility, companies (codes)
     * @param array $opts  update (bool), dry_run (bool), category_id, visibility, company_ids, created_by, max_pixels
     * @return array{status:string,message:string,print:?DesignPrint}  status: created | updated | skipped
     *
     * @throws DesignImageException when the file itself cannot be processed
     */
    public function importFile(string $absPath, string $originalName, string $code, array $meta = [], array $opts = []): array
    {
        $code = trim($code);
        if (! preg_match(self::CODE_PATTERN, $code)) {
            throw new DesignImageException("\"{$code}\" is not a valid print code (letters, numbers, space . _ - only).");
        }

        $existing = DesignPrint::where('code', $code)->first();
        if ($existing && empty($opts['update'])) {
            return ['status' => 'skipped', 'message' => 'Already exists (use update to refresh it).', 'print' => $existing];
        }

        $maxPixels = $opts['max_pixels'] ?? 60000000;
        $extension = strtolower(pathinfo($originalName, PATHINFO_EXTENSION)) ?: 'jpg';
        $this->images->inspect($absPath, $maxPixels);

        if (! empty($opts['dry_run'])) {
            return ['status' => $existing ? 'updated' : 'created', 'message' => 'Dry run — nothing saved.', 'print' => $existing];
        }

        $warnings = [];
        [$fields, $companyIds] = $this->resolveFields($meta, $opts, $existing, $warnings);

        $variants = $this->images->makeVariants($absPath, 'print', $code, $maxPixels);
        $originalPath = $this->images->storeOriginal($absPath, 'print', $code, $extension);

        if (empty($fields['colour_family'])) {
            $fields['colour_family'] = $variants['colour_family'];
        }

        $oldPaths = $existing ? [$existing->thumb_path, $existing->preview_path] : [];
        $oldOriginal = $existing ? $existing->original_path : null;

        $print = DB::transaction(function () use ($existing, $code, $fields, $companyIds, $variants, $originalPath, $opts) {
            $payload = $fields + [
                'thumb_path' => $variants['thumb'],
                'preview_path' => $variants['preview'],
                'original_path' => $originalPath,
            ];

            if ($existing) {
                $existing->update($payload);
                $print = $existing;
            } else {
                $print = DesignPrint::create($payload + [
                    'code' => $code,
                    'is_active' => true,
                    'created_by' => $opts['created_by'] ?? null,
                ]);
            }

            if ($print->visibility !== 'public') {
                $print->companies()->syncWithoutDetaching($companyIds);
            }

            return $print;
        });

        // Same code → same file names, so nothing is orphaned on a re-import
        // unless the extension of the original changed.
        if ($oldOriginal && $oldOriginal !== $originalPath) {
            $this->images->deleteOriginal($oldOriginal);
        }
        $this->images->deleteFiles(...array_diff($oldPaths, [$variants['thumb'], $variants['preview']]));

        if ($print->visibility !== 'public' && ! $print->companies()->exists()) {
            $warnings[] = 'visibility is '.$print->visibility.' but no clients are assigned — hidden from everyone until assigned';
        }

        return [
            'status' => $existing ? 'updated' : 'created',
            'message' => implode('; ', $warnings),
            'print' => $print,
        ];
    }

    /**
     * Reads a metadata CSV (header row required). Recognised columns:
     * code, name, category, colour_family (or colour), print_scale (or scale),
     * tags, visibility, companies (comma-separated client codes).
     *
     * @return array<string,array> keyed by print code
     */
    public function readMetadata(string $csvPath): array
    {
        $handle = fopen($csvPath, 'rb');
        if (! $handle) {
            throw new \RuntimeException('Could not open the CSV file.');
        }

        $firstLine = fgets($handle);
        rewind($handle);
        $delimiter = ',';
        foreach ([';', "\t"] as $candidate) {
            if (substr_count((string) $firstLine, $candidate) > substr_count((string) $firstLine, $delimiter)) {
                $delimiter = $candidate;
            }
        }

        $aliases = ['colour' => 'colour_family', 'color' => 'colour_family', 'color_family' => 'colour_family', 'scale' => 'print_scale', 'client_codes' => 'companies', 'clients' => 'companies'];
        $header = null;
        $rows = [];

        while (($line = fgetcsv($handle, 0, $delimiter)) !== false) {
            if ($line === [null] || $line === []) {
                continue;
            }
            if ($header === null) {
                $header = array_map(function ($h) use ($aliases) {
                    $h = strtolower(trim(preg_replace('/^\xEF\xBB\xBF/', '', (string) $h)));
                    $h = str_replace([' ', '-'], '_', $h);

                    return $aliases[$h] ?? $h;
                }, $line);
                if (! in_array('code', $header, true)) {
                    fclose($handle);
                    throw new \RuntimeException('The CSV needs a "code" column in its header row.');
                }
                continue;
            }

            $row = [];
            foreach ($header as $i => $column) {
                $row[$column] = isset($line[$i]) ? trim($line[$i]) : '';
            }
            if (($row['code'] ?? '') !== '') {
                $rows[$row['code']] = $row;
            }
        }
        fclose($handle);

        return $rows;
    }

    /** Normalises one row of metadata + the run-wide options into [DB fields, client ids to assign]. */
    private function resolveFields(array $meta, array $opts, ?DesignPrint $existing, array &$warnings): array
    {
        $fields = [];

        if (($meta['name'] ?? '') !== '') {
            $fields['name'] = mb_substr($meta['name'], 0, 255);
        }
        if (($meta['tags'] ?? '') !== '') {
            $fields['tags'] = mb_substr($meta['tags'], 0, 500);
        }

        if (($meta['category'] ?? '') !== '') {
            $fields['category_id'] = DesignCategory::firstOrCreate(['type' => 'print', 'name' => mb_substr($meta['category'], 0, 100)])->id;
        } elseif (! empty($opts['category_id'])) {
            $fields['category_id'] = $opts['category_id'];
        }

        $family = $this->matchFamily($meta['colour_family'] ?? '');
        if ($family) {
            $fields['colour_family'] = $family;
        } elseif ($existing && $existing->colour_family) {
            $fields['colour_family'] = $existing->colour_family; // keep an admin's correction
        } elseif (($meta['colour_family'] ?? '') !== '') {
            $warnings[] = 'unknown colour family "'.$meta['colour_family'].'" ignored';
        }

        $scale = strtolower($meta['print_scale'] ?? '');
        if (isset(DesignPrint::SCALES[$scale])) {
            $fields['print_scale'] = $scale;
        } elseif ($scale !== '') {
            $warnings[] = 'unknown print scale "'.$meta['print_scale'].'" ignored';
        }

        $visibility = strtolower($meta['visibility'] ?? '') ?: ($opts['visibility'] ?? ($existing ? $existing->visibility : 'public'));
        if (! isset(DesignPrint::visibilityOptions()[$visibility])) {
            // Never guess on a confidentiality setting: a typo must not quietly make a restricted print public.
            throw new \InvalidArgumentException('unknown visibility "'.$visibility.'" (use public, restricted or exclusive) — nothing was imported for this print.');
        }
        $fields['visibility'] = $visibility;

        $companyIds = (array) ($opts['company_ids'] ?? []);
        if (($meta['companies'] ?? '') !== '') {
            $codes = array_filter(array_map('trim', explode(',', $meta['companies'])));
            $found = Company::whereIn('code', $codes)->get(['id', 'code']);
            $companyIds = array_merge($companyIds, $found->pluck('id')->all());
            foreach (array_diff($codes, $found->pluck('code')->all()) as $unknown) {
                $warnings[] = 'unknown client code "'.$unknown.'"';
            }
        }
        return [$fields, array_values(array_unique($companyIds))];
    }

    private function matchFamily(string $value): ?string
    {
        $value = strtolower(trim($value));
        foreach (array_keys(DesignPrint::COLOUR_FAMILIES) as $family) {
            if (strtolower($family) === $value) {
                return $family;
            }
        }

        return null;
    }
}
