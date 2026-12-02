<?php

namespace App\Services;

use App\Models\ShippingRateVersion;
use Dompdf\Adapter\CPDF;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Builds the downloadable country-wise rate chart from the saved rates of a version, so the
 * PDF can never disagree with the look-up customers use.
 *
 * It draws straight onto dompdf's PDF canvas instead of going through HTML: a full chart is
 * ~30,000 table cells over 200+ pages, which dompdf's HTML layout needs minutes and ~700 MB for,
 * while drawing the same pages directly takes a few seconds. A published version's PDF is made
 * once and kept on the private disk; a draft's PDF is rendered on request only.
 */
class ShippingRatePdf
{
    const PAGE_W = 595.28;
    const PAGE_H = 841.89;
    const MARGIN = 34;
    const TOP = 62;
    const BOTTOM = 788;
    const ROW_H = 10.4;
    const WEIGHT_COL = 52;

    private $canvas;
    private $font;
    private $bold;
    private $y = 0;
    private $version;

    // ------------------------------------------------------------------ storage

    /** Relative path (private "local" disk) where a version's PDF is kept. */
    public function pathFor(ShippingRateVersion $version): string
    {
        return 'shipping-rates/rate-chart-v'.$version->version_no.'.pdf';
    }

    public function filenameFor(ShippingRateVersion $version, ?string $country = null): string
    {
        $name = 'Sewgo-Shipping-Rates'.($country ? '-'.preg_replace('/[^A-Za-z0-9]+/', '-', $country) : '');

        return trim($name, '-').'-'.($version->effective_date ? $version->effective_date->format('Y-m-d') : 'draft-v'.$version->version_no).'.pdf';
    }

    /** Absolute path of a published version's PDF, creating it first if it is missing. */
    public function stored(ShippingRateVersion $version, bool $regenerate = false): string
    {
        $path = $this->pathFor($version);

        if ($regenerate || ! $version->pdf_path || ! Storage::disk('local')->exists($path)) {
            Storage::disk('local')->put($path, $this->render($version));
            $version->forceFill(['pdf_path' => $path, 'pdf_generated_at' => now()])->save();
        }

        return Storage::disk('local')->path($path);
    }

    // ------------------------------------------------------------------ rendering

    /** Renders the PDF bytes for the whole chart, or for one country when $countryId is given. Stores nothing. */
    public function render(ShippingRateVersion $version, ?int $countryId = null): string
    {
        @set_time_limit(0);
        $this->raiseMemory(256);

        $countries = $this->countries($version, $countryId);
        $dompdf = app('dompdf.wrapper')->getDomPDF();

        $this->version = $version;
        $this->canvas = new CPDF('a4', 'portrait', $dompdf);
        $metrics = $dompdf->getFontMetrics();
        $this->font = $metrics->getFont('helvetica', 'normal');
        $this->bold = $metrics->getFont('helvetica', 'bold');

        $this->canvas->add_info('Title', 'Sewgo Shipping Rates');
        $this->canvas->add_info('Author', 'Sewgo');

        $this->decorate();
        $this->cover($countries);
        foreach ($countries as $country) {
            $this->countryPages($country);
        }

        // "Page X of Y" is filled in once the page count is known.
        $this->canvas->page_text(self::PAGE_W - self::MARGIN - 54, self::PAGE_H - 40, 'Page {PAGE_NUM} of {PAGE_COUNT}', $this->font, 7, [0.32, 0.38, 0.45]);

        return $this->canvas->output();
    }

    private function cover(array $countries): void
    {
        $m = self::MARGIN;
        $width = self::PAGE_W - 2 * $m;
        $v = $this->version;

        $this->text($m, $this->y, 'Shipping Rates', $this->bold, 24, [0.06, 0.16, 0.29]);
        $this->y += 34;
        $this->text($m, $this->y, 'Country-wise rate chart  |  Currency: USD', $this->font, 10, [0.24, 0.30, 0.35]);
        $this->y += 15;
        $effective = $v->effective_date ? $v->effective_date->format('d F Y') : 'DRAFT (not yet published)';
        $meta = 'Effective from: '.$effective.($v->published_at ? '    |    Last updated: '.$v->published_at->format('d F Y') : '');
        $this->text($m, $this->y, $meta, $this->bold, 10, [0.12, 0.16, 0.2]);
        $this->y += 26;

        $this->text($m, $this->y, 'Important information', $this->bold, 11, [0.06, 0.16, 0.29]);
        $this->y += 17;
        foreach (config('shipping_rates.notes') as $i => $note) {
            $lines = $this->wrap(($i + 1).'.  '.$note, $this->font, 9, $width - 12);
            $this->ensureSpace(count($lines) * 12 + 4);
            foreach ($lines as $n => $line) {
                $this->text($m + ($n ? 14 : 0), $this->y, $line, $this->font, 9, [0.12, 0.16, 0.2]);
                $this->y += 12;
            }
            $this->y += 3;
        }

        $this->y += 8;
        $lines = $this->wrap('Disclaimer. '.config('shipping_rates.disclaimer'), $this->font, 8, $width - 14);
        $boxH = count($lines) * 10.5 + 10;
        $this->ensureSpace($boxH + 6);
        $this->canvas->filled_rectangle($m, $this->y, $width, $boxH, [0.96, 0.97, 0.98]);
        $this->canvas->rectangle($m, $this->y, $width, $boxH, [0.8, 0.83, 0.86], 0.5);
        foreach ($lines as $n => $line) {
            $this->text($m + 7, $this->y + 5 + $n * 10.5, $line, $this->font, 8, [0.2, 0.25, 0.3]);
        }
        $this->y += $boxH + 22;

        // Services in this chart
        $services = [];
        foreach ($countries as $country) {
            foreach ($country['services'] as $id => $s) {
                $services[$id] = $s;
            }
        }
        uasort($services, function ($a, $b) {
            return [$a['sort'], $a['name']] <=> [$b['sort'], $b['name']];
        });

        $this->ensureSpace(60);
        $this->text($m, $this->y, 'Services in this chart', $this->bold, 11, [0.06, 0.16, 0.29]);
        $this->y += 17;
        $colA = 150;
        $colB = 90;
        $this->headerCell($m, $this->y, $colA, 14, 'Service');
        $this->headerCell($m + $colA, $this->y, $colB, 14, 'Duties & taxes');
        $this->headerCell($m + $colA + $colB, $this->y, $width - $colA - $colB, 14, 'Description');
        $this->y += 14;
        $stripe = false;
        foreach ($services as $s) {
            $desc = $this->wrap((string) $s['description'], $this->font, 7.5, $width - $colA - $colB - 8);
            $h = max(1, count($desc)) * 9.5 + 4;
            if ($this->y + $h > self::BOTTOM) {
                $this->newPage();
            }
            if ($stripe) {
                $this->canvas->filled_rectangle($m, $this->y, $width, $h, [0.96, 0.97, 0.98]);
            }
            $stripe = ! $stripe;
            $this->text($m + 4, $this->y + 2.5, $s['name'], $this->bold, 7.5);
            $this->text($m + $colA + 4, $this->y + 2.5, $s['ddp'] ? 'Included (DDP)' : 'Not included', $this->font, 7.5, $s['ddp'] ? [0.04, 0.37, 0.84] : [0.2, 0.25, 0.3]);
            foreach ($desc as $n => $line) {
                $this->text($m + $colA + $colB + 4, $this->y + 2.5 + $n * 9.5, $line, $this->font, 7.5, [0.2, 0.25, 0.3]);
            }
            $this->y += $h;
        }
    }

    private function countryPages(array $country): void
    {
        $m = self::MARGIN;
        $gap = 14;
        $this->newPage();

        $services = array_values($country['services']);
        $ids = array_keys($country['services']);
        $n = max(1, count($services));
        $avail = self::PAGE_W - 2 * $m;

        // Few services -> the weight slabs are laid out in several side-by-side blocks so a country
        // usually fits on one page (like the supplied chart); many services -> one block, more pages.
        $minBlock = self::WEIGHT_COL + $n * 66;
        $blocks = max(1, min(4, (int) floor(($avail + $gap) / ($minBlock + $gap))));
        $blockW = ($avail - $gap * ($blocks - 1)) / $blocks;
        $colW = min(96, ($blockW - self::WEIGHT_COL) / $n);
        $blockW = self::WEIGHT_COL + $colW * $n;

        $this->text($m, $this->y, $country['name'], $this->bold, 15, [0.06, 0.16, 0.29]);
        $this->y += 22;
        foreach ($this->wrap('Rates in USD per parcel, by weight slab in grams. A parcel is charged at the next slab at or above its chargeable weight. A blank cell means the service has no rate for that weight.', $this->font, 7, $avail) as $line) {
            $this->text($m, $this->y, $line, $this->font, 7, [0.32, 0.38, 0.45]);
            $this->y += 9;
        }
        $this->y += 6;

        $headerLines = [];
        $lineCount = 1;
        foreach ($services as $s) {
            $headerLines[] = $this->wrap($s['name'], $this->bold, 7, $colW - 6);
            $lineCount = max($lineCount, count(end($headerLines)));
        }
        $hasDdp = (bool) array_filter($services, function ($s) {
            return $s['ddp'];
        });
        $headerH = $lineCount * 8.5 + 6 + ($hasDdp ? 8 : 0);

        $weights = array_keys($country['rows']);
        $total = count($weights);
        $next = 0;

        while ($next < $total) {
            if ($next > 0) {
                $this->newPage();
                $this->text($m, $this->y, $country['name'].' (continued)', $this->bold, 11, [0.06, 0.16, 0.29]);
                $this->y += 20;
            }

            $startY = $this->y;
            $perBlock = max(1, (int) floor((self::BOTTOM - $startY - $headerH) / self::ROW_H));
            $perBlock = min($perBlock, (int) ceil(($total - $next) / $blocks)); // balance the blocks on the last page

            for ($b = 0; $b < $blocks && $next < $total; $b++) {
                $slice = array_slice($weights, $next, $perBlock);
                $next += count($slice);
                $this->drawBlock($m + $b * ($blockW + $gap), $startY, $blockW, $colW, $services, $ids, $headerLines, $headerH, $slice, $country['rows']);
            }

            $this->y = $startY + $headerH + $perBlock * self::ROW_H;
        }
    }

    /** One header + a run of weight rows, with light grid lines. */
    private function drawBlock(float $x0, float $y0, float $blockW, float $colW, array $services, array $ids, array $headerLines, float $headerH, array $weights, array $rows): void
    {
        $this->canvas->filled_rectangle($x0, $y0, $blockW, $headerH, [0.89, 0.91, 0.92]);
        $this->text($x0 + 4, $y0 + 3, 'Weight (g)', $this->bold, 7);
        foreach ($services as $i => $s) {
            $x = $x0 + self::WEIGHT_COL + $i * $colW;
            foreach ($headerLines[$i] as $k => $line) {
                $this->text($x + ($colW - $this->width($line, $this->bold, 7)) / 2, $y0 + 3 + $k * 8.5, $line, $this->bold, 7);
            }
            if ($s['ddp']) {
                $label = 'DDP: duties incl.';
                $this->text($x + ($colW - $this->width($label, $this->font, 5.5)) / 2, $y0 + $headerH - 9, $label, $this->font, 5.5, [0.04, 0.37, 0.84]);
            }
        }

        $y = $y0 + $headerH;
        foreach ($weights as $k => $weight) {
            if ($k % 2) {
                $this->canvas->filled_rectangle($x0, $y, $blockW, self::ROW_H, [0.96, 0.97, 0.98]);
            }
            $this->text($x0 + 4, $y + 1.6, number_format($weight), $this->font, 7);
            foreach ($ids as $i => $id) {
                if (isset($rows[$weight][$id])) {
                    $label = number_format((float) $rows[$weight][$id], 2);
                    $this->text($x0 + self::WEIGHT_COL + ($i + 1) * $colW - 4 - $this->width($label, $this->font, 7), $y + 1.6, $label, $this->font, 7);
                }
            }
            $y += self::ROW_H;
        }

        $grey = [0.8, 0.83, 0.86];
        $this->canvas->line($x0, $y0, $x0, $y, $grey, 0.4);
        for ($i = 0; $i <= count($services); $i++) {
            $x = $x0 + self::WEIGHT_COL + $i * $colW;
            $this->canvas->line($x, $y0, $x, $y, $grey, 0.4);
        }
        $this->canvas->line($x0, $y, $x0 + $blockW, $y, $grey, 0.4);
    }

    // ------------------------------------------------------------------ drawing helpers

    private function decorate(): void
    {
        $m = self::MARGIN;
        $effective = $this->version->effective_date ? 'Effective '.$this->version->effective_date->format('d M Y') : 'DRAFT - not published';

        $this->text($m, 30, 'Sewgo  |  Shipping Rates', $this->bold, 8, [0.06, 0.16, 0.29]);
        $right = $effective.'  |  All rates in USD';
        $this->text(self::PAGE_W - $m - $this->width($right, $this->font, 8), 30, $right, $this->font, 8, [0.32, 0.38, 0.45]);
        $this->canvas->line($m, 44, self::PAGE_W - $m, 44, [0.6, 0.65, 0.7], 0.6);

        $this->canvas->line($m, self::PAGE_H - 46, self::PAGE_W - $m, self::PAGE_H - 46, [0.6, 0.65, 0.7], 0.6);
        $this->text($m, self::PAGE_H - 40, 'Duties & taxes are included only for services marked DDP. Rates are indicative; final charges are confirmed at dispatch.', $this->font, 6.5, [0.32, 0.38, 0.45]);

        $this->y = self::TOP;
    }

    private function newPage(): void
    {
        $this->canvas->new_page();
        $this->decorate();
    }

    private function ensureSpace(float $needed): void
    {
        if ($this->y + $needed > self::BOTTOM) {
            $this->newPage();
        }
    }

    private function headerCell(float $x, float $y, float $w, float $h, string $label): void
    {
        $this->canvas->filled_rectangle($x, $y, $w, $h, [0.89, 0.91, 0.92]);
        $this->text($x + 4, $y + 3.5, $label, $this->bold, 7.5);
    }

    private function text(float $x, float $y, string $text, string $font, float $size, array $color = [0.12, 0.16, 0.2]): void
    {
        $this->canvas->text($x, $y, $this->clean($text), $font, $size, $color);
    }

    private function width(string $text, string $font, float $size): float
    {
        return $this->canvas->get_text_width($this->clean($text), $font, $size);
    }

    /** Word-wraps to a width; a single over-long word is broken by characters. */
    private function wrap(string $text, string $font, float $size, float $width): array
    {
        $text = trim($text);
        if ($text === '') {
            return [];
        }

        $lines = [];
        $line = '';
        foreach (preg_split('/\s+/u', $text) as $word) {
            while ($this->width($word, $font, $size) > $width && mb_strlen($word) > 1) {
                $cut = mb_strlen($word) - 1;
                while ($cut > 1 && $this->width(mb_substr($word, 0, $cut), $font, $size) > $width) {
                    $cut--;
                }
                if ($line !== '') {
                    $lines[] = $line;
                    $line = '';
                }
                $lines[] = mb_substr($word, 0, $cut);
                $word = mb_substr($word, $cut);
            }
            $try = $line === '' ? $word : $line.' '.$word;
            if ($line !== '' && $this->width($try, $font, $size) > $width) {
                $lines[] = $line;
                $line = $word;
            } else {
                $line = $try;
            }
        }
        if ($line !== '') {
            $lines[] = $line;
        }

        return $lines;
    }

    /** The built-in PDF fonts speak Windows-1252; swap typographic punctuation and drop anything outside it. */
    private function clean(string $s): string
    {
        $s = strtr($s, ["\u{2013}" => '-', "\u{2014}" => '-', "\u{2018}" => "'", "\u{2019}" => "'", "\u{201C}" => '"', "\u{201D}" => '"', "\u{2026}" => '...', "\u{00A0}" => ' ']);

        return mb_convert_encoding(mb_convert_encoding($s, 'Windows-1252', 'UTF-8'), 'UTF-8', 'Windows-1252');
    }

    private function raiseMemory(int $megabytes): void
    {
        $limit = ini_get('memory_limit');
        if ($limit === '-1') {
            return;
        }
        $bytes = (int) $limit;
        switch (strtolower(substr($limit, -1))) {
            case 'g':
                $bytes *= 1024;
                // no break
            case 'm':
                $bytes *= 1024;
                // no break
            case 'k':
                $bytes *= 1024;
        }
        if ($bytes < $megabytes * 1048576) {
            @ini_set('memory_limit', $megabytes.'M');
        }
    }

    // ------------------------------------------------------------------ data

    /**
     * @return array<int,array{name:string,services:array,rows:array}>  rows: weight_g => [service_id => price]
     */
    private function countries(ShippingRateVersion $version, ?int $onlyCountryId): array
    {
        $q = DB::table('shipping_rates as r')
            ->join('shipping_countries as c', 'c.id', '=', 'r.country_id')
            ->join('shipping_services as s', 's.id', '=', 'r.service_id')
            ->where('r.version_id', $version->id)
            ->where('c.is_active', true)
            ->where('s.is_active', true);
        if ($onlyCountryId) {
            $q->where('r.country_id', $onlyCountryId);
        }

        $countries = [];
        $rows = $q->orderBy('c.name')->orderBy('r.weight_g')
            ->select(['c.id as cid', 'c.name as country', 's.id as sid', 's.name as service', 's.is_ddp', 's.description', 's.sort_order', 'r.weight_g', 'r.price'])
            ->cursor();

        foreach ($rows as $row) {
            if (! isset($countries[$row->cid])) {
                $countries[$row->cid] = ['name' => $row->country, 'services' => [], 'rows' => []];
            }
            $countries[$row->cid]['services'][$row->sid] = [
                'name' => $row->service,
                'ddp' => (bool) $row->is_ddp,
                'description' => $row->description,
                'sort' => (int) $row->sort_order,
            ];
            $countries[$row->cid]['rows'][(int) $row->weight_g][$row->sid] = $row->price;
        }

        foreach ($countries as &$country) {
            uasort($country['services'], function ($a, $b) {
                return [$a['sort'], $a['name']] <=> [$b['sort'], $b['name']];
            });
        }
        unset($country);

        return array_values($countries);
    }
}
