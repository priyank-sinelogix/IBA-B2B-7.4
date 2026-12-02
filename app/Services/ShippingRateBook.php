<?php

namespace App\Services;

use App\Models\ShippingRateVersion;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Everything that works on the saved rate chart: draft / publish lifecycle, customer
 * look-ups, bulk price changes and the checks shown to the admin before publishing.
 * Rates are read and written with the query builder — a full chart is ~30,000 rows per version.
 */
class ShippingRateBook
{
    /** A price that jumps by more than this factor to the next weight slab is listed for review. */
    const JUMP_RATIO = 1.5;
    const MAX_PRICE = 99999.99;

    // ------------------------------------------------------------------ versions

    /** Opens the single working draft (a copy of $from, or empty). Returns the existing draft if there is one. */
    public function startDraft(?ShippingRateVersion $from = null, ?int $userId = null, ?string $notes = null): ShippingRateVersion
    {
        if ($existing = ShippingRateVersion::draft()) {
            return $existing;
        }

        return DB::transaction(function () use ($from, $userId, $notes) {
            $draft = ShippingRateVersion::create([
                'version_no' => (int) ShippingRateVersion::max('version_no') + 1,
                'status' => ShippingRateVersion::DRAFT,
                'created_by' => $userId,
                'notes' => $notes ?: ($from ? 'Started from version '.$from->version_no : null),
            ]);

            if ($from) {
                $this->copyRates($from->id, $draft->id);
            }

            return $draft;
        });
    }

    public function discardDraft(): bool
    {
        $draft = ShippingRateVersion::draft();

        return $draft ? (bool) $draft->delete() : false; // rates go with it (cascade)
    }

    /** Replaces the current draft (if any) with a copy of an older version. */
    public function restoreAsDraft(ShippingRateVersion $version, ?int $userId = null): ShippingRateVersion
    {
        return DB::transaction(function () use ($version, $userId) {
            $this->discardDraft();

            return $this->startDraft($version, $userId, 'Restored from version '.$version->version_no);
        });
    }

    /**
     * @throws \InvalidArgumentException when the draft cannot be published as asked
     */
    public function publish(ShippingRateVersion $draft, string $effectiveDate, ?string $notes, ?int $userId): ShippingRateVersion
    {
        if (! $draft->isDraft()) {
            throw new \InvalidArgumentException('Only a draft can be published.');
        }
        if (! DB::table('shipping_rates')->where('version_id', $draft->id)->exists()) {
            throw new \InvalidArgumentException('The draft has no rates yet — upload or enter some before publishing.');
        }

        try {
            $date = Carbon::createFromFormat('Y-m-d', $effectiveDate)->startOfDay();
        } catch (\Throwable $e) {
            throw new \InvalidArgumentException('Please choose a valid effective date.');
        }

        // A chart dated earlier than the one customers see now would never become the live one.
        $live = ShippingRateVersion::live();
        if ($live && $date->lt($live->effective_date)) {
            throw new \InvalidArgumentException('The live chart is effective from '.$live->effective_date->format('d M Y').'. Choose that date or a later one.');
        }

        $draft->update([
            'status' => ShippingRateVersion::PUBLISHED,
            'effective_date' => $date->toDateString(),
            'notes' => $notes !== null && $notes !== '' ? $notes : $draft->notes,
            'published_at' => now(),
            'published_by' => $userId,
        ]);

        return $draft->fresh();
    }

    private function copyRates(int $fromId, int $toId): void
    {
        DB::insert(
            'INSERT INTO shipping_rates (version_id, country_id, service_id, weight_g, price)
             SELECT ?, country_id, service_id, weight_g, price FROM shipping_rates WHERE version_id = ?',
            [$toId, $fromId]
        );
    }

    // ------------------------------------------------------------------ customer look-up

    /** Active countries that have at least one rate (for an active service) in this version. */
    public function countriesWithRates(ShippingRateVersion $version)
    {
        return DB::table('shipping_countries as c')
            ->where('c.is_active', true)
            ->whereExists(function ($q) use ($version) {
                $q->select(DB::raw(1))
                    ->from('shipping_rates as r')
                    ->join('shipping_services as s', 's.id', '=', 'r.service_id')
                    ->whereColumn('r.country_id', 'c.id')
                    ->where('r.version_id', $version->id)
                    ->where('s.is_active', true);
            })
            ->orderBy('c.name')
            ->get(['c.id', 'c.name']);
    }

    /**
     * Everything the look-up page needs for one request: the country list, and (once a country and
     * a valid weight are given) the rate of every service plus the country's full slab table.
     * Shared by the customer page and the admin preview so both behave identically.
     *
     * @return array{countries:\Illuminate\Support\Collection,country:?object,weight:string,unit:string,weight_g:?int,results:?array,matrix:?array,error:?string}
     */
    public function search(ShippingRateVersion $version, $countryId, $weight, $unit): array
    {
        $unit = $unit === 'g' ? 'g' : 'kg'; // kilograms unless grams were asked for
        $out = [
            'countries' => $this->countriesWithRates($version),
            'country' => null,
            'weight' => trim((string) $weight),
            'unit' => $unit,
            'weight_g' => null,
            'results' => null,
            'matrix' => null,
            'error' => null,
        ];

        if ($countryId === null || $countryId === '') {
            return $out;
        }

        $out['country'] = $out['countries']->firstWhere('id', (int) $countryId);
        if (! $out['country']) {
            $out['error'] = 'Please choose a country from the list.';

            return $out;
        }
        $out['matrix'] = $this->matrix($version->id, $out['country']->id);

        if ($out['weight'] === '') {
            return $out;
        }

        $text = $out['weight'];
        if (strpos($text, ',') !== false && strpos($text, '.') === false) {
            $text = str_replace(',', '.', $text); // "1,5" typed as a decimal
        }
        $text = str_replace(',', '', $text);
        if (! is_numeric($text) || (float) $text <= 0) {
            $out['error'] = 'Enter a weight greater than zero.';

            return $out;
        }

        $grams = (int) ceil(round((float) $text * ($unit === 'kg' ? 1000 : 1), 6));
        if ($grams > (int) config('shipping_rates.max_input_weight_g')) {
            $out['error'] = 'That weight is above what this tool can price — please contact our team.';

            return $out;
        }

        $out['weight_g'] = max(1, $grams);
        $out['results'] = $this->lookup($version, $out['country']->id, $out['weight_g']);

        return $out;
    }

    /**
     * The rate of every active service for one country at a given weight.
     * A parcel is charged at the next listed weight slab at or above its weight; a service
     * whose chart stops below that weight gets price = null ("contact our team"). A service whose
     * chart only starts above that weight (e.g. a heavy-parcel service that begins at 5,500 g) also
     * gets price = null with below_range = true — the PDF shows a blank cell there, so the page must
     * not quote the first slab's rate for a much lighter parcel.
     *
     * @return array<int,array{id:int,name:string,is_ddp:bool,description:?string,price:?string,slab_g:?int,min_g:int,max_g:int,below_range:bool}>
     */
    public function lookup(ShippingRateVersion $version, int $countryId, int $weightG): array
    {
        $rows = DB::table('shipping_rates as r')
            ->join('shipping_services as s', 's.id', '=', 'r.service_id')
            ->where('r.version_id', $version->id)
            ->where('r.country_id', $countryId)
            ->where('s.is_active', true)
            ->orderBy('s.sort_order')->orderBy('s.name')->orderBy('r.weight_g')
            ->get(['r.service_id', 's.name', 's.is_ddp', 's.description', 'r.weight_g', 'r.price']);

        // Every slab weight this country has, across all services: the slab the parcel falls into.
        $ladder = [];
        foreach ($rows as $row) {
            $ladder[(int) $row->weight_g] = true;
        }
        ksort($ladder);
        $coverSlab = null;
        foreach (array_keys($ladder) as $w) {
            if ($w >= $weightG) {
                $coverSlab = $w;
                break;
            }
        }

        $out = [];
        foreach ($rows as $row) {
            $id = (int) $row->service_id;
            if (! isset($out[$id])) {
                $out[$id] = [
                    'id' => $id,
                    'name' => $row->name,
                    'is_ddp' => (bool) $row->is_ddp,
                    'description' => $row->description,
                    'price' => null,
                    'slab_g' => null,
                    'min_g' => (int) $row->weight_g, // rows come in ascending weight, so the first one is the lightest slab
                    'max_g' => 0,
                    'below_range' => false,
                ];
            }
            $out[$id]['max_g'] = (int) $row->weight_g;
            if ($out[$id]['slab_g'] === null && (int) $row->weight_g >= $weightG) {
                $out[$id]['slab_g'] = (int) $row->weight_g;
                $out[$id]['price'] = $row->price;
            }
        }

        foreach ($out as $id => $entry) {
            if ($coverSlab !== null && $coverSlab < $entry['min_g']) {
                $out[$id]['price'] = null;
                $out[$id]['slab_g'] = null;
                $out[$id]['below_range'] = true;
            }
        }

        return array_values($out);
    }

    /**
     * The whole slab table of one country: services as columns, weights as rows.
     *
     * @param  bool  $onlyActive  customers only ever see active services
     * @return array{services:array,rows:array<int,array<int,string>>}  rows: weight_g => [service_id => price]
     */
    public function matrix(int $versionId, int $countryId, bool $onlyActive = true, ?array $onlyServiceIds = null): array
    {
        $q = DB::table('shipping_rates as r')
            ->join('shipping_services as s', 's.id', '=', 'r.service_id')
            ->where('r.version_id', $versionId)
            ->where('r.country_id', $countryId);
        if ($onlyActive) {
            $q->where('s.is_active', true);
        }
        if ($onlyServiceIds !== null) {
            $q->whereIn('r.service_id', $onlyServiceIds);
        }

        $services = [];
        $rows = [];
        foreach ($q->orderBy('s.sort_order')->orderBy('s.name')->orderBy('r.weight_g')->get(['r.service_id', 's.name', 's.is_ddp', 's.is_active', 'r.weight_g', 'r.price']) as $row) {
            $services[$row->service_id] = ['id' => (int) $row->service_id, 'name' => $row->name, 'is_ddp' => (bool) $row->is_ddp, 'is_active' => (bool) $row->is_active];
            $rows[(int) $row->weight_g][(int) $row->service_id] = $row->price;
        }
        ksort($rows);

        return ['services' => array_values($services), 'rows' => $rows];
    }

    // ------------------------------------------------------------------ admin edits (draft)

    /**
     * Replaces the rates of the given services for one country. $rows is weight_g => [service_id => price];
     * an empty / null price means "no rate here".
     *
     * @throws \InvalidArgumentException
     */
    public function saveGrid(ShippingRateVersion $draft, int $countryId, array $serviceIds, array $rows): int
    {
        $this->assertDraft($draft);
        $serviceIds = array_values(array_unique(array_map('intval', $serviceIds)));
        $insert = [];

        foreach ($rows as $weight => $prices) {
            if (! is_numeric($weight) || (int) $weight != $weight || (int) $weight <= 0 || (int) $weight > config('shipping_rates.max_input_weight_g')) {
                throw new \InvalidArgumentException('Weight "'.$weight.'" is not valid — use whole grams, greater than zero.');
            }
            foreach ($prices as $serviceId => $price) {
                $serviceId = (int) $serviceId;
                if ($price === null || trim((string) $price) === '') {
                    continue;
                }
                if (! in_array($serviceId, $serviceIds, true)) {
                    continue;
                }
                $price = str_replace(',', '', trim((string) $price));
                if (! is_numeric($price) || (float) $price <= 0 || (float) $price > self::MAX_PRICE) {
                    throw new \InvalidArgumentException('The rate "'.$price.'" at '.(int) $weight.' g is not a valid price.');
                }
                $insert[] = [
                    'version_id' => $draft->id,
                    'country_id' => $countryId,
                    'service_id' => $serviceId,
                    'weight_g' => (int) $weight,
                    'price' => round((float) $price, 2),
                ];
            }
        }

        DB::transaction(function () use ($draft, $countryId, $serviceIds, $insert) {
            DB::table('shipping_rates')
                ->where('version_id', $draft->id)->where('country_id', $countryId)
                ->whereIn('service_id', $serviceIds)->delete();
            foreach (array_chunk($insert, 500) as $chunk) {
                DB::table('shipping_rates')->insert($chunk);
            }
        });

        return count($insert);
    }

    /**
     * Raises or lowers prices in the draft by a percentage or a fixed amount.
     *
     * @param  int[]|null  $serviceIds  null = every service
     * @param  int[]|null  $countryIds  null = every country
     * @throws \InvalidArgumentException when a result would be zero/negative or too large
     */
    public function adjust(ShippingRateVersion $draft, ?array $serviceIds, ?array $countryIds, string $type, float $value): int
    {
        $this->assertDraft($draft);
        if (! in_array($type, ['percent', 'fixed'], true)) {
            throw new \InvalidArgumentException('Unknown adjustment type.');
        }
        if ($value == 0.0) {
            throw new \InvalidArgumentException('Enter a change other than zero.');
        }

        $expr = $type === 'percent'
            ? 'ROUND(price * '.sprintf('%.6F', 1 + $value / 100).', 2)'
            : 'ROUND(price + '.sprintf('%.2F', $value).', 2)';

        $q = DB::table('shipping_rates')->where('version_id', $draft->id);
        if ($serviceIds) {
            $q->whereIn('service_id', array_map('intval', $serviceIds));
        }
        if ($countryIds) {
            $q->whereIn('country_id', array_map('intval', $countryIds));
        }

        if ((clone $q)->whereRaw("($expr) <= 0 OR ($expr) > ".self::MAX_PRICE)->exists()) {
            throw new \InvalidArgumentException('That change would push at least one rate to zero/negative or above the limit, so nothing was changed.');
        }

        return $q->update(['price' => DB::raw($expr)]);
    }

    private function assertDraft(ShippingRateVersion $version): void
    {
        if (! $version->isDraft()) {
            throw new \InvalidArgumentException('Published versions cannot be edited — start a draft instead.');
        }
    }

    // ------------------------------------------------------------------ summaries and checks

    /** @return array{rates:int,countries:int,services:array} */
    public function summary(ShippingRateVersion $version): array
    {
        $services = DB::table('shipping_rates as r')
            ->join('shipping_services as s', 's.id', '=', 'r.service_id')
            ->where('r.version_id', $version->id)
            ->groupBy('s.id', 's.name', 's.is_ddp', 's.is_active', 's.sort_order')
            ->orderBy('s.sort_order')->orderBy('s.name')
            ->get(['s.id', 's.name', 's.is_ddp', 's.is_active', DB::raw('COUNT(*) as rates'), DB::raw('COUNT(DISTINCT r.country_id) as countries')]);

        return [
            'rates' => (int) $services->sum('rates'),
            'countries' => (int) DB::table('shipping_rates')->where('version_id', $version->id)->distinct()->count('country_id'),
            'services' => $services->map(function ($s) {
                return ['id' => (int) $s->id, 'name' => $s->name, 'is_ddp' => (bool) $s->is_ddp, 'is_active' => (bool) $s->is_active, 'rates' => (int) $s->rates, 'countries' => (int) $s->countries];
            })->all(),
        ];
    }

    /** Rate / country / service counts for many versions at once (version history table). */
    public function statsFor(array $versionIds): array
    {
        if (! $versionIds) {
            return [];
        }

        $stats = [];
        foreach (DB::table('shipping_rates')->whereIn('version_id', $versionIds)->groupBy('version_id')
            ->get(['version_id', DB::raw('COUNT(*) as rates'), DB::raw('COUNT(DISTINCT country_id) as countries'), DB::raw('COUNT(DISTINCT service_id) as services')]) as $row) {
            $stats[(int) $row->version_id] = ['rates' => (int) $row->rates, 'countries' => (int) $row->countries, 'services' => (int) $row->services];
        }

        return $stats;
    }

    /**
     * What changed in $draft compared with $base.
     *
     * @return array{added:int,removed:int,changed:int,countries_added:array,countries_removed:array,services_added:array,services_removed:array}
     */
    public function compare(ShippingRateVersion $draft, ?ShippingRateVersion $base): array
    {
        $empty = ['added' => 0, 'removed' => 0, 'changed' => 0, 'countries_added' => [], 'countries_removed' => [], 'services_added' => [], 'services_removed' => []];
        if (! $base) {
            return $empty;
        }

        $join = 'l.version_id = ? AND l.country_id = d.country_id AND l.service_id = d.service_id AND l.weight_g = d.weight_g';
        $added = DB::selectOne("SELECT COUNT(*) c FROM shipping_rates d LEFT JOIN shipping_rates l ON $join WHERE d.version_id = ? AND l.version_id IS NULL", [$base->id, $draft->id])->c;
        $changed = DB::selectOne("SELECT COUNT(*) c FROM shipping_rates d JOIN shipping_rates l ON $join WHERE d.version_id = ? AND d.price <> l.price", [$base->id, $draft->id])->c;
        $removed = DB::selectOne("SELECT COUNT(*) c FROM shipping_rates d LEFT JOIN shipping_rates l ON $join WHERE d.version_id = ? AND l.version_id IS NULL", [$draft->id, $base->id])->c;

        $ids = function ($column, $versionId) {
            return DB::table('shipping_rates')->where('version_id', $versionId)->distinct()->pluck($column)->all();
        };
        $names = function ($table, array $idList) {
            return $idList ? DB::table($table)->whereIn('id', $idList)->orderBy('name')->pluck('name')->all() : [];
        };

        $dc = $ids('country_id', $draft->id);
        $bc = $ids('country_id', $base->id);
        $ds = $ids('service_id', $draft->id);
        $bs = $ids('service_id', $base->id);

        return [
            'added' => (int) $added,
            'removed' => (int) $removed,
            'changed' => (int) $changed,
            'countries_added' => $names('shipping_countries', array_values(array_diff($dc, $bc))),
            'countries_removed' => $names('shipping_countries', array_values(array_diff($bc, $dc))),
            'services_added' => $names('shipping_services', array_values(array_diff($ds, $bs))),
            'services_removed' => $names('shipping_services', array_values(array_diff($bs, $ds))),
        ];
    }

    /**
     * Rates worth a second look before publishing: a price that DROPS as the weight goes up, or
     * that jumps sharply to the next slab. These are reported, never blocked — the chart is kept as supplied.
     *
     * @return array{decreases:array{count:int,items:array},jumps:array{count:int,items:array}}
     */
    public function health(ShippingRateVersion $version, int $limit = 100): array
    {
        $countries = DB::table('shipping_countries')->pluck('name', 'id')->all();
        $services = DB::table('shipping_services')->pluck('name', 'id')->all();
        $report = ['decreases' => ['count' => 0, 'items' => []], 'jumps' => ['count' => 0, 'items' => []]];

        $prev = null;
        $rows = DB::table('shipping_rates')->where('version_id', $version->id)
            ->orderBy('country_id')->orderBy('service_id')->orderBy('weight_g')
            ->cursor();

        foreach ($rows as $row) {
            if ($prev && $prev->country_id === $row->country_id && $prev->service_id === $row->service_id) {
                $kind = null;
                if ((float) $row->price < (float) $prev->price) {
                    $kind = 'decreases';
                } elseif ((float) $prev->price > 0 && (float) $row->price > (float) $prev->price * self::JUMP_RATIO) {
                    $kind = 'jumps';
                }
                if ($kind) {
                    $report[$kind]['count']++;
                    if (count($report[$kind]['items']) < $limit) {
                        $report[$kind]['items'][] = [
                            'country' => $countries[$row->country_id] ?? '#'.$row->country_id,
                            'service' => $services[$row->service_id] ?? '#'.$row->service_id,
                            'from_g' => (int) $prev->weight_g, 'from_price' => $prev->price,
                            'to_g' => (int) $row->weight_g, 'to_price' => $row->price,
                        ];
                    }
                }
            }
            $prev = $row;
        }

        return $report;
    }
}
