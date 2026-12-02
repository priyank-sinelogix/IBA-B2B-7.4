<?php

namespace App\Services;

use App\Models\ShippingCountry;
use App\Models\ShippingRateVersion;
use App\Models\ShippingService;
use App\Support\SimpleXlsx;
use Illuminate\Support\Facades\DB;

/**
 * Turns an uploaded rate file (.xlsx or .csv) into rows of the draft chart.
 *
 * Two layouts are understood, recognised from the header row of each sheet:
 *   long  : Country | Service | Weight (g) | Rate (USD)          (one price per row)
 *   wide  : Country | Weight (g) | <service> | <service> | ...   (one column per service)
 * "Weight (kg)" may be used instead of grams. Every sheet in a workbook is read; sheets whose
 * header is not recognised are reported and skipped.
 *
 * Countries and services that do not exist yet are created (and reported), so nothing about
 * the lists is hard-coded.
 */
class ShippingRateImporter
{
    const MODE_REPLACE = 'replace';
    const MODE_UPDATE = 'update';
    const MAX_ISSUES = 300;

    /** header (letters and digits only, lower case) => meaning */
    private const HEADERS = [
        'country' => 'country', 'destination' => 'country', 'countryname' => 'country', 'destinationcountry' => 'country',
        'service' => 'service', 'servicename' => 'service', 'method' => 'service', 'shippingmethod' => 'service', 'shippingservice' => 'service', 'carrier' => 'service',
        'weightg' => 'weight_g', 'weight' => 'weight_g', 'weightgrams' => 'weight_g', 'weightingrams' => 'weight_g', 'weightgm' => 'weight_g', 'weightgms' => 'weight_g', 'grams' => 'weight_g', 'gram' => 'weight_g', 'g' => 'weight_g',
        'weightkg' => 'weight_kg', 'weightinkg' => 'weight_kg', 'kg' => 'weight_kg',
        'rate' => 'price', 'rates' => 'price', 'rateusd' => 'price', 'rateinusd' => 'price', 'price' => 'price', 'priceusd' => 'price', 'usd' => 'price', 'amount' => 'price',
    ];

    /**
     * Reads the file without touching the database.
     *
     * @return array{rows:array,issues:array,sheets:array,duplicates:int}
     *         rows: [country, service, weight_g, price (float), "Sheet X row N"]
     */
    public function parse(string $path, string $originalName): array
    {
        $extension = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
        if ($extension === 'xlsx') {
            $sheets = SimpleXlsx::read($path);
        } elseif (in_array($extension, ['csv', 'txt'], true)) {
            $sheets = ['CSV' => $this->readCsv($path)];
        } else {
            throw new \InvalidArgumentException('Please upload an .xlsx or .csv file (older .xls files must be saved as .xlsx first).');
        }

        $rows = [];
        $issues = [];
        $info = [];
        $seen = [];
        $duplicates = 0;

        foreach ($sheets as $sheetName => $sheet) {
            $headerAt = $this->findHeaderRow($sheet);
            if ($headerAt === null) {
                $issues[] = $this->issue('warning', "Sheet \"{$sheetName}\"", 'Skipped — no header row with Country and Weight columns was found.');
                $info[$sheetName] = ['layout' => 'skipped', 'rows' => 0];
                continue;
            }

            [$layout, $map] = $this->mapHeader($sheet[$headerAt]);
            $count = 0;

            for ($i = $headerAt + 1, $n = count($sheet); $i < $n; $i++) {
                $line = $sheet[$i];
                if ($this->isBlankRow($line)) {
                    continue;
                }
                $where = "{$sheetName} row ".($i + 1);

                $country = $this->cleanName($line[$map['country']] ?? '');
                if ($country === '') {
                    $issues[] = $this->issue('error', $where, 'Country is empty.');
                    continue;
                }
                if (mb_strlen($country) > 150) {
                    $issues[] = $this->issue('error', $where, 'Country name is longer than 150 characters.');
                    continue;
                }

                $grams = $this->parseWeight($line[$map['weight']] ?? null, $map['weight_unit'], $why);
                if ($grams === null) {
                    $issues[] = $this->issue('error', $where, $why);
                    continue;
                }

                $cells = [];
                if ($layout === 'long') {
                    $service = $this->cleanName($line[$map['service']] ?? '');
                    if ($service === '') {
                        $issues[] = $this->issue('error', $where, 'Service is empty.');
                        continue;
                    }
                    $cells[$service] = $line[$map['price']] ?? null;
                } else {
                    foreach ($map['services'] as $column => $service) {
                        $cells[$service] = $line[$column] ?? null;
                    }
                }

                foreach ($cells as $service => $raw) {
                    $service = (string) $service; // a service called "2" would otherwise come back as an int key
                    if (mb_strlen($service) > 100) {
                        $issues[] = $this->issue('error', $where, "Service name \"{$service}\" is longer than 100 characters.");
                        continue;
                    }
                    $price = $this->parsePrice($raw, $note);
                    if ($price === false) {
                        $issues[] = $this->issue('error', $where." ({$service})", $note);
                        continue;
                    }
                    if ($price === null) {
                        continue; // blank cell = no rate for this slab
                    }
                    if ($note) {
                        $issues[] = $this->issue('warning', $where." ({$service})", $note);
                    }

                    $key = mb_strtolower($country).'|'.mb_strtolower($service).'|'.$grams;
                    if (isset($seen[$key])) {
                        $duplicates++;
                        $issues[] = $this->issue('warning', $where." ({$service})", 'Duplicate of '.$seen[$key][0].' for '.$country.' / '.$service.' / '.$grams.' g — the later value ('.number_format($price, 2).') is used.');
                        $rows[$seen[$key][1]] = [$country, $service, $grams, $price, $where];
                        continue;
                    }
                    $seen[$key] = [$where, count($rows)];
                    $rows[] = [$country, $service, $grams, $price, $where];
                    $count++;
                }
            }

            $info[$sheetName] = ['layout' => $layout, 'rows' => $count];
        }

        return ['rows' => $rows, 'issues' => $issues, 'sheets' => $info, 'duplicates' => $duplicates];
    }

    /**
     * Writes parsed rows into the draft.
     *
     * @param  string  $mode    replace = the draft becomes exactly this file;
     *                          update  = only the country/service pairs in the file are replaced, the rest of the draft stays
     * @param  bool    $strict  when true and any row had an error, nothing is saved
     * @return array the report that is also stored on the draft
     */
    /** True when apply() would save nothing (empty file, or errors in strict mode) — lets the caller skip creating a draft. */
    public function wouldSaveNothing(array $parsed, bool $strict): bool
    {
        if (! $parsed['rows']) {
            return true;
        }
        foreach ($parsed['issues'] as $issue) {
            if ($strict && $issue['level'] === 'error') {
                return true;
            }
        }

        return false;
    }

    public function apply(?ShippingRateVersion $draft, array $parsed, string $mode, bool $strict, string $fileName): array
    {
        $errors = count(array_filter($parsed['issues'], function ($i) {
            return $i['level'] === 'error';
        }));

        $report = [
            'file' => $fileName,
            'at' => now()->toDateTimeString(),
            'mode' => $mode,
            'strict' => $strict,
            'applied' => false,
            'rows_in_file' => count($parsed['rows']),
            'rows_saved' => 0,
            'errors' => $errors,
            'warnings' => count($parsed['issues']) - $errors,
            'duplicates' => $parsed['duplicates'],
            'sheets' => $parsed['sheets'],
            'new_countries' => [],
            'new_services' => [],
            'issues' => array_slice($parsed['issues'], 0, self::MAX_ISSUES),
            'issues_total' => count($parsed['issues']),
        ];

        if (! $parsed['rows']) {
            $report['issues'][] = $this->issue('error', 'File', 'No rate rows were found in this file.');
            $report['errors']++;

            return $report;
        }
        if (($strict && $errors > 0) || ! $draft) {
            return $report; // nothing saved — the admin fixes the file and uploads again
        }

        DB::transaction(function () use ($draft, $parsed, $mode, &$report) {
            $countries = ShippingCountry::pluck('id', 'name')->mapWithKeys(function ($id, $name) {
                return [mb_strtolower($name) => $id];
            })->all();
            $services = ShippingService::pluck('id', 'name')->mapWithKeys(function ($id, $name) {
                return [mb_strtolower($name) => $id];
            })->all();
            $nextSort = (int) ShippingService::max('sort_order');

            $insert = [];
            $pairs = [];

            foreach ($parsed['rows'] as [$country, $service, $grams, $price]) {
                $ck = mb_strtolower($country);
                if (! isset($countries[$ck])) {
                    // The database may still treat "Cote d'Ivoire" and "Côte d'Ivoire" as the same name.
                    $found = ShippingCountry::where('name', $country)->first();
                    if ($found) {
                        $countries[$ck] = $found->id;
                    } else {
                        $countries[$ck] = ShippingCountry::create(['name' => $country, 'is_active' => true])->id;
                        $report['new_countries'][] = $country;
                    }
                }
                $sk = mb_strtolower($service);
                if (! isset($services[$sk])) {
                    $found = ShippingService::where('name', $service)->first();
                    if ($found) {
                        $services[$sk] = $found->id;
                    } else {
                        $services[$sk] = ShippingService::create(['name' => $service, 'is_ddp' => false, 'is_active' => true, 'sort_order' => ++$nextSort])->id;
                        $report['new_services'][] = $service;
                    }
                }

                $insert[] = ['version_id' => $draft->id, 'country_id' => $countries[$ck], 'service_id' => $services[$sk], 'weight_g' => $grams, 'price' => round($price, 2)];
                $pairs[$countries[$ck]][$services[$sk]] = true;
            }

            if ($mode === self::MODE_REPLACE) {
                DB::table('shipping_rates')->where('version_id', $draft->id)->delete();
            } else {
                foreach ($pairs as $countryId => $serviceSet) {
                    DB::table('shipping_rates')
                        ->where('version_id', $draft->id)->where('country_id', $countryId)
                        ->whereIn('service_id', array_keys($serviceSet))->delete();
                }
            }

            foreach (array_chunk($insert, 1000) as $chunk) {
                DB::table('shipping_rates')->insert($chunk);
            }

            $report['rows_saved'] = count($insert);
            $report['applied'] = true;
        });

        $draft->update(['source_file' => mb_substr($fileName, 0, 255), 'import_report' => $report]);

        return $report;
    }

    // ------------------------------------------------------------------ sample / export files

    /** Rows for a downloadable template or an export of a version. */
    public function longRows(int $versionId): array
    {
        $rows = [['Country', 'Service', 'Weight (g)', 'Rate (USD)']];
        $q = DB::table('shipping_rates as r')
            ->join('shipping_countries as c', 'c.id', '=', 'r.country_id')
            ->join('shipping_services as s', 's.id', '=', 'r.service_id')
            ->where('r.version_id', $versionId)
            ->orderBy('c.name')->orderBy('s.sort_order')->orderBy('s.name')->orderBy('r.weight_g');

        foreach ($q->select(['c.name as country', 's.name as service', 'r.weight_g', 'r.price'])->cursor() as $row) {
            $rows[] = [$row->country, $row->service, (int) $row->weight_g, (float) $row->price];
        }

        return $rows;
    }

    // ------------------------------------------------------------------ helpers

    private function readCsv(string $path): array
    {
        $handle = fopen($path, 'rb');
        if (! $handle) {
            throw new \RuntimeException('Could not open the CSV file.');
        }

        $first = (string) fgets($handle);
        rewind($handle);
        $delimiter = ',';
        foreach ([';', "\t"] as $candidate) {
            if (substr_count($first, $candidate) > substr_count($first, $delimiter)) {
                $delimiter = $candidate;
            }
        }

        $rows = [];
        while (($line = fgetcsv($handle, 0, $delimiter)) !== false) {
            if ($line === [null]) {
                $rows[] = [];
                continue;
            }
            if (! $rows) {
                $line[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) $line[0]); // Excel's UTF-8 marker
            }
            $rows[] = $line;
        }
        fclose($handle);

        return $rows;
    }

    private function findHeaderRow(array $sheet): ?int
    {
        foreach (array_slice($sheet, 0, 15, true) as $i => $line) {
            if ($this->isBlankRow($line)) {
                continue;
            }
            $meanings = array_map(function ($cell) {
                return self::HEADERS[$this->normalise($cell)] ?? null;
            }, $line);
            if (in_array('country', $meanings, true) && (in_array('weight_g', $meanings, true) || in_array('weight_kg', $meanings, true))) {
                return $i;
            }
        }

        return null;
    }

    /** @return array{0:string,1:array} layout (long|wide) and column map */
    private function mapHeader(array $header): array
    {
        $map = ['country' => null, 'service' => null, 'weight' => null, 'weight_unit' => 'g', 'price' => null, 'services' => []];
        $extra = [];

        foreach ($header as $column => $cell) {
            $meaning = self::HEADERS[$this->normalise($cell)] ?? null;
            if ($meaning === 'country' && $map['country'] === null) {
                $map['country'] = $column;
            } elseif ($meaning === 'service' && $map['service'] === null) {
                $map['service'] = $column;
            } elseif (in_array($meaning, ['weight_g', 'weight_kg'], true) && $map['weight'] === null) {
                $map['weight'] = $column;
                $map['weight_unit'] = $meaning === 'weight_kg' ? 'kg' : 'g';
            } elseif ($meaning === 'price' && $map['price'] === null) {
                $map['price'] = $column;
            } elseif ($this->cleanName($cell) !== '') {
                $extra[$column] = $this->cleanName($cell);
            }
        }

        if ($map['service'] !== null && $map['price'] !== null) {
            return ['long', $map];
        }

        $map['services'] = $extra; // every other titled column is a service
        return ['wide', $map];
    }

    private function normalise($cell): string
    {
        return preg_replace('/[^a-z0-9]/', '', mb_strtolower((string) $cell));
    }

    private function cleanName($value): string
    {
        $value = is_float($value) && floor($value) == $value ? (string) (int) $value : (string) $value;

        return trim(preg_replace('/\s+/u', ' ', str_replace("\xC2\xA0", ' ', $value)));
    }

    private function isBlankRow(array $line): bool
    {
        foreach ($line as $cell) {
            if ($cell !== null && trim((string) $cell) !== '') {
                return false;
            }
        }

        return true;
    }

    /** @return int|null grams, or null with $why set */
    private function parseWeight($raw, string $unit, &$why): ?int
    {
        $why = '';
        if ($raw === null || trim((string) $raw) === '') {
            $why = 'Weight is empty.';

            return null;
        }

        $text = is_string($raw) ? mb_strtolower(trim($raw)) : $raw;
        $factor = $unit === 'kg' ? 1000 : 1;
        if (is_string($text)) {
            if (! preg_match('/^([\d.,]+)\s*(kgs?|kilograms?|g|gm|gms|grams?)?$/', $text, $m)) {
                $why = 'Weight "'.$raw.'" is not a number.';

                return null;
            }
            $number = str_replace(',', '', $m[1]);
            if (! is_numeric($number)) {
                $why = 'Weight "'.$raw.'" is not a number.';

                return null;
            }
            $text = (float) $number;
            if (! empty($m[2])) {
                $factor = strpos($m[2], 'k') === 0 ? 1000 : 1;
            }
        }

        $grams = (float) $text * $factor;
        if (abs($grams - round($grams)) > 0.0001) {
            $why = 'Weight "'.$raw.'" is not a whole number of grams.';

            return null;
        }
        $grams = (int) round($grams);
        if ($grams <= 0) {
            $why = 'Weight must be greater than zero.';

            return null;
        }
        if ($grams > config('shipping_rates.max_input_weight_g')) {
            $why = 'Weight "'.$raw.'" is unrealistically large.';

            return null;
        }

        return $grams;
    }

    /**
     * @return float|false|null  null = blank (no rate), false = invalid ($note says why), float = price
     *                           $note may carry a warning for a valid price (e.g. "rounded")
     */
    private function parsePrice($raw, &$note)
    {
        $note = '';
        if ($raw === null || (is_string($raw) && trim($raw) === '')) {
            return null;
        }

        if (is_string($raw)) {
            $text = trim(str_ireplace(['usd', '$'], '', $raw));
            if (in_array(mb_strtolower($text), ['', '-', '--', 'n/a', 'na', 'x', 'nil'], true)) {
                return null;
            }
            if (preg_match('/^\d{1,3}(,\d{3})+(\.\d+)?$/', $text)) {
                $text = str_replace(',', '', $text);
            } elseif (preg_match('/^\d+,\d{1,2}$/', $text)) {
                $text = str_replace(',', '.', $text);
            }
            if (! is_numeric($text)) {
                $note = 'Rate "'.$raw.'" is not a number.';

                return false;
            }
            $value = (float) $text;
        } elseif (is_bool($raw) || ! is_numeric($raw)) {
            $note = 'Rate "'.(is_bool($raw) ? ($raw ? 'TRUE' : 'FALSE') : $raw).'" is not a number.';

            return false;
        } else {
            $value = (float) $raw;
        }

        if ($value <= 0) {
            $note = 'Rate must be greater than zero (found '.$value.').';

            return false;
        }
        if ($value > ShippingRateBook::MAX_PRICE) {
            $note = 'Rate '.$value.' is above the allowed maximum.';

            return false;
        }
        if (abs($value - round($value, 2)) > 0.0001) {
            $note = 'Rate '.$value.' was rounded to '.number_format(round($value, 2), 2).'.';
        }

        return round($value, 2);
    }

    private function issue(string $level, string $where, string $message): array
    {
        return ['level' => $level, 'where' => $where, 'message' => $message];
    }
}
