<?php

namespace App\Http\Controllers\Admin\Web;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\ShippingCountry;
use App\Models\ShippingRateVersion;
use App\Models\ShippingService;
use App\Services\ShippingRateBook;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Hand-editing the draft: pick a country (or a service) and change rates in a grid, or move many
 * prices at once. Published versions are never edited — changes always go through the draft.
 */
class ShippingRateEditorController extends Controller
{
    /** @var ShippingRateBook */
    private $book;

    public function __construct(ShippingRateBook $book)
    {
        $this->book = $book;
    }

    /** Countries in the draft; optionally only those that carry one service (method-wise editing). */
    public function index(Request $request)
    {
        $draft = $this->draftOrRedirect();
        if (! $draft instanceof ShippingRateVersion) {
            return $draft;
        }

        $serviceId = (int) $request->query('service') ?: null;

        $q = DB::table('shipping_rates as r')
            ->join('shipping_countries as c', 'c.id', '=', 'r.country_id')
            ->join('shipping_services as s', 's.id', '=', 'r.service_id')
            ->where('r.version_id', $draft->id);
        if ($serviceId) {
            $q->whereIn('r.country_id', function ($sub) use ($draft, $serviceId) {
                $sub->select('country_id')->from('shipping_rates')->where('version_id', $draft->id)->where('service_id', $serviceId);
            });
        }

        $countries = [];
        foreach ($q->orderBy('c.name')->orderBy('s.sort_order')->orderBy('s.name')
            ->groupBy('c.id', 'c.name', 's.id', 's.name', 's.sort_order', 's.is_ddp')
            ->get(['c.id as country_id', 'c.name as country', 's.id as service_id', 's.name as service', 's.is_ddp', DB::raw('COUNT(*) as slabs'), DB::raw('MAX(r.weight_g) as max_g')]) as $row) {
            $countries[$row->country_id]['name'] = $row->country;
            $countries[$row->country_id]['services'][] = ['id' => $row->service_id, 'name' => $row->service, 'ddp' => (bool) $row->is_ddp, 'slabs' => (int) $row->slabs, 'max_g' => (int) $row->max_g];
        }

        $used = array_keys($countries);

        return view('admin.shipping-rates.editor', [
            'draft' => $draft,
            'countries' => $countries,
            'services' => ShippingService::orderBy('sort_order')->orderBy('name')->get(),
            'serviceId' => $serviceId,
            'addable' => ShippingCountry::where('is_active', true)->whereNotIn('id', $used)->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function edit(Request $request, ShippingCountry $country)
    {
        $draft = $this->draftOrRedirect();
        if (! $draft instanceof ShippingRateVersion) {
            return $draft;
        }

        $onlyService = (int) $request->query('service') ?: null;
        $matrix = $this->book->matrix($draft->id, $country->id, false, $onlyService ? [$onlyService] : null);

        // Services the admin asked to add as a new (empty) column.
        $shown = array_column($matrix['services'], 'id');
        $extraIds = array_diff(array_map('intval', (array) $request->query('extra', [])), $shown);
        if ($onlyService && ! in_array($onlyService, $shown, true)) {
            $extraIds[] = $onlyService;
        }
        $columns = $matrix['services'];
        foreach (ShippingService::whereIn('id', $extraIds)->orderBy('sort_order')->orderBy('name')->get() as $s) {
            $columns[] = ['id' => $s->id, 'name' => $s->name, 'is_ddp' => $s->is_ddp, 'is_active' => $s->is_active];
        }

        $otherServices = ShippingService::whereNotIn('id', array_column($columns, 'id'))->orderBy('sort_order')->orderBy('name')->get(['id', 'name']);

        // The grid is drawn by JavaScript from these two plain arrays.
        $jsRows = [];
        foreach ($matrix['rows'] as $weight => $prices) {
            $jsRows[] = ['w' => (string) $weight, 'p' => array_map(function ($p) {
                return number_format((float) $p, 2, '.', '');
            }, $prices)];
        }

        return view('admin.shipping-rates.grid', [
            'draft' => $draft,
            'country' => $country,
            'columns' => $columns,
            'jsRows' => $jsRows,
            'onlyService' => $onlyService,
            'otherServices' => $otherServices,
            'jsOthers' => $otherServices->map(function ($s) {
                return ['id' => $s->id, 'name' => $s->name];
            })->values()->all(),
        ]);
    }

    public function update(Request $request, ShippingCountry $country)
    {
        $draft = $this->draftOrRedirect();
        if (! $draft instanceof ShippingRateVersion) {
            return $draft;
        }

        // The grid is sent as one JSON field: a full 30 kg table has far more inputs than PHP's max_input_vars allows.
        $payload = json_decode((string) $request->input('payload'), true);
        if (! is_array($payload) || ! isset($payload['services'], $payload['rows']) || ! is_array($payload['services']) || ! is_array($payload['rows'])) {
            return back()->with('error', 'The grid data could not be read. Please try again.');
        }

        $serviceIds = array_map('intval', $payload['services']);
        if (ShippingService::whereIn('id', $serviceIds)->count() !== count(array_unique($serviceIds))) {
            return back()->with('error', 'Unknown service in the grid.');
        }

        $rows = [];
        foreach ($payload['rows'] as $row) {
            $weight = isset($row['w']) ? trim((string) $row['w']) : '';
            $prices = isset($row['p']) && is_array($row['p']) ? $row['p'] : [];
            if ($weight === '') {
                if (array_filter($prices, function ($p) {
                    return trim((string) $p) !== '';
                })) {
                    return back()->with('error', 'A row has prices but no weight.');
                }
                continue; // an untouched blank row
            }
            if (isset($rows[(int) $weight])) {
                return back()->with('error', 'The weight '.(int) $weight.' g appears twice.');
            }
            $rows[(int) $weight] = $prices;
        }

        try {
            $saved = $this->book->saveGrid($draft, $country->id, $serviceIds, $rows);
        } catch (\InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        AuditLog::record('shipping_rates.grid_saved', $draft, null, ['country' => $country->name, 'rates' => $saved]);

        return redirect('/admin/shipping-rates/draft')->with('success', $country->name.': '.$saved.' rate(s) saved in the draft.');
    }

    public function adjust(Request $request)
    {
        $draft = $this->draftOrRedirect();
        if (! $draft instanceof ShippingRateVersion) {
            return $draft;
        }

        $data = $request->validate([
            'service_id' => 'nullable|integer|exists:shipping_services,id',
            'country_ids' => 'nullable|array',
            'country_ids.*' => 'integer|exists:shipping_countries,id',
            'type' => 'required|in:percent,fixed',
            'value' => 'required|numeric|between:-100000,100000',
        ]);

        try {
            $changed = $this->book->adjust(
                $draft,
                ! empty($data['service_id']) ? [(int) $data['service_id']] : null,
                $data['country_ids'] ?? null,
                $data['type'],
                (float) $data['value']
            );
        } catch (\InvalidArgumentException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        AuditLog::record('shipping_rates.adjusted', $draft, null, $data + ['rates_changed' => $changed]);

        return back()->with('success', number_format($changed).' rate(s) changed in the draft.');
    }

    private function draftOrRedirect()
    {
        $draft = ShippingRateVersion::draft();

        return $draft ?: redirect('/admin/shipping-rates')->with('error', 'Start a draft first (from the live chart, or by uploading a file).');
    }
}
