<?php

namespace App\Console\Commands;

use App\Models\Company;
use App\Models\DesignCategory;
use App\Services\DesignImageException;
use App\Services\DesignImageService;
use App\Services\DesignPrintImporter;
use Illuminate\Console\Command;

class ImportDesignPrints extends Command
{
    protected $signature = 'design:import-prints
        {source : Folder containing the print images (sub-folders are scanned too; file name = print code)}
        {--csv= : Metadata CSV (code,name,category,colour_family,print_scale,tags,visibility,companies)}
        {--category= : Put every imported print in this category (created if missing)}
        {--category-from-folder : Use each image\'s parent folder name as its category}
        {--visibility= : public, restricted or exclusive, for prints the CSV does not specify (left out: new prints are public, existing prints keep what they have)}
        {--company=* : Client code(s) to assign when visibility is restricted/exclusive (repeatable)}
        {--update : Re-process prints whose code already exists instead of skipping them}
        {--limit=0 : Stop after this many images (handy for a trial run)}
        {--dry-run : Check every file but save nothing}';

    protected $description = 'Bulk-import prints: generates WebP thumbnails + previews, keeps originals private, and creates the library entries.';

    public function handle(DesignPrintImporter $importer, DesignImageService $images): int
    {
        $source = rtrim((string) $this->argument('source'), '/\\');
        if (! is_dir($source)) {
            $this->error("Folder not found: {$source}");

            return self::FAILURE;
        }
        if (! DesignImageService::supportsWebp()) {
            $this->error('PHP GD has no WebP support on this machine — cannot generate thumbnails.');

            return self::FAILURE;
        }

        set_time_limit(0);
        @ini_set('memory_limit', '2048M');

        // null = "not given": new prints become public, existing prints keep their current visibility.
        $visibility = $this->option('visibility') !== null && $this->option('visibility') !== ''
            ? strtolower((string) $this->option('visibility'))
            : null;
        if ($visibility !== null && ! array_key_exists($visibility, \App\Models\DesignPrint::visibilityOptions())) {
            $this->error('--visibility must be public, restricted or exclusive.');

            return self::FAILURE;
        }

        $companyIds = [];
        if ($this->option('company')) {
            $companies = Company::whereIn('code', $this->option('company'))->get(['id', 'code']);
            $missing = array_diff($this->option('company'), $companies->pluck('code')->all());
            if ($missing) {
                $this->error('Unknown client code(s): '.implode(', ', $missing));

                return self::FAILURE;
            }
            $companyIds = $companies->pluck('id')->all();
        }

        $metadata = [];
        if ($this->option('csv')) {
            try {
                $metadata = $importer->readMetadata((string) $this->option('csv'));
            } catch (\Throwable $e) {
                $this->error($e->getMessage());

                return self::FAILURE;
            }
            $this->info(count($metadata).' rows read from the CSV.');
        }

        $categoryId = null;
        if ($this->option('category') && ! $this->option('dry-run')) {
            $categoryId = DesignCategory::firstOrCreate(['type' => 'print', 'name' => $this->option('category')])->id;
        }

        [$files, $unsupported] = $this->scan($source);
        if ($this->option('limit') > 0) {
            $files = array_slice($files, 0, (int) $this->option('limit'), true);
        }
        $this->info(count($files).' image(s) to process'.($this->option('dry-run') ? ' (dry run)' : '').'.');
        foreach ($unsupported as $ext => $count) {
            $this->warn("{$count} .{$ext} file(s) skipped — only JPG, PNG, WebP and GIF can be imported.");
        }

        $opts = [
            'update' => (bool) $this->option('update'),
            'dry_run' => (bool) $this->option('dry-run'),
            'category_id' => $categoryId,
            'visibility' => $visibility,
            'company_ids' => $companyIds,
            'max_pixels' => 200000000,
        ];

        $counts = ['created' => 0, 'updated' => 0, 'skipped' => 0, 'failed' => 0];
        $log = [];
        $bar = $this->output->createProgressBar(count($files));
        $bar->start();

        foreach ($files as $code => $path) {
            $meta = $metadata[$code] ?? [];
            if ($this->option('category-from-folder') && empty($meta['category'])) {
                $parent = basename(dirname($path));
                if ($parent !== '' && realpath(dirname($path)) !== realpath($source)) {
                    $meta['category'] = $parent;
                }
            }

            try {
                $result = $importer->importFile($path, basename($path), (string) $code, $meta, $opts);
                $counts[$result['status']]++;
                if ($result['message'] !== '' && $result['status'] !== 'skipped') {
                    $log[] = [$path, $code, 'warning', $result['message']];
                }
            } catch (DesignImageException | \InvalidArgumentException $e) {
                $counts['failed']++;
                $log[] = [$path, $code, 'failed', $e->getMessage()];
            } catch (\Throwable $e) {
                $counts['failed']++;
                $log[] = [$path, $code, 'failed', get_class($e).': '.$e->getMessage()];
            }

            $bar->advance();
            if (function_exists('gc_collect_cycles')) {
                gc_collect_cycles();
            }
        }
        $bar->finish();
        $this->newLine(2);

        $missingFiles = array_diff(array_keys($metadata), array_keys($files));
        if ($metadata && ! $this->option('limit')) {
            foreach ($missingFiles as $code) {
                $log[] = ['', $code, 'warning', 'In the CSV but no matching image file was found.'];
            }
        }

        $this->table(['Created', 'Updated', 'Skipped (exists)', 'Failed'], [[$counts['created'], $counts['updated'], $counts['skipped'], $counts['failed']]]);

        if ($log) {
            $logPath = storage_path('logs/design-import-'.date('Ymd-His').'.csv');
            $handle = fopen($logPath, 'wb');
            fputcsv($handle, ['file', 'code', 'level', 'message']);
            foreach ($log as $row) {
                fputcsv($handle, $row);
            }
            fclose($handle);
            $this->warn(count($log).' file(s) need attention — details in '.$logPath);
        }

        return $counts['failed'] > 0 ? self::FAILURE : self::SUCCESS;
    }

    /**
     * @return array{0: array<string,string>, 1: array<string,int>}  [code => absolute path, unsupported extension => count]
     */
    private function scan(string $source): array
    {
        $files = [];
        $unsupported = [];
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($source, \FilesystemIterator::SKIP_DOTS));

        foreach ($iterator as $file) {
            if (! $file->isFile()) {
                continue;
            }
            $extension = strtolower($file->getExtension());
            if (! in_array($extension, DesignImageService::EXTENSIONS, true)) {
                if (in_array($extension, ['tif', 'tiff', 'psd', 'ai', 'cdr', 'eps', 'pdf', 'bmp'], true)) {
                    $unsupported[$extension] = ($unsupported[$extension] ?? 0) + 1;
                }
                continue;
            }

            $code = trim($file->getBasename('.'.$file->getExtension()));
            if (isset($files[$code])) {
                $this->warn("Duplicate code \"{$code}\" — keeping {$files[$code]}, ignoring {$file->getPathname()}");
                continue;
            }
            $files[$code] = $file->getPathname();
        }

        ksort($files, SORT_NATURAL | SORT_FLAG_CASE);

        return [$files, $unsupported];
    }
}
