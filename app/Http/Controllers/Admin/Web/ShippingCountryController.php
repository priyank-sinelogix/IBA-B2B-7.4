<?php

namespace App\Http\Controllers\Admin\Web;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\ShippingCountry;
use App\Models\ShippingRateVersion;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** The list of destination countries. New ones also appear automatically when a rate file names them. */
class ShippingCountryController extends Controller
{
    public function index(Request $request)
    {
        $live = ShippingRateVersion::live();
        $liveIds = $live
            ? DB::table('shipping_rates')->where('version_id', $live->id)->distinct()->pluck('country_id')->flip()->all()
            : [];

        $search = trim((string) $request->query('q'));
        $countries = ShippingCountry::when($search !== '', function ($q) use ($search) {
            $q->where('name', 'like', '%'.$search.'%');
        })->orderBy('name')->get();

        return view('admin.shipping-rates.countries', [
            'countries' => $countries,
            'liveIds' => $liveIds,
            'search' => $search,
            'live' => $live,
        ]);
    }

    public function store(Request $request)
    {
        $country = ShippingCountry::create($this->validated($request));
        AuditLog::record('shipping_country.created', $country, null, $country->only('name'));

        return back()->with('success', 'Country "'.$country->name.'" added. Add its rates through the draft editor or a rate file.');
    }

    public function update(Request $request, ShippingCountry $country)
    {
        $before = $country->only('name', 'is_active');
        $country->update($this->validated($request, $country->id));
        AuditLog::record('shipping_country.updated', $country, $before, $country->only('name', 'is_active'));

        return back()->with('success', 'Country "'.$country->name.'" saved.');
    }

    public function destroy(ShippingCountry $country)
    {
        if ($country->isUsed()) {
            return back()->with('error', '"'.$country->name.'" has rates in the saved charts, so it cannot be deleted. Untick Active to hide it from customers instead.');
        }

        AuditLog::record('shipping_country.deleted', $country, $country->only('name'), null);
        $country->delete();

        return back()->with('success', 'Country deleted.');
    }

    private function validated(Request $request, ?int $ignoreId = null): array
    {
        $data = $request->validate([
            'name' => 'required|string|max:150|unique:shipping_countries,name'.($ignoreId ? ",$ignoreId" : ''),
        ]);

        return [
            'name' => trim(preg_replace('/\s+/u', ' ', $data['name'])),
            'is_active' => $ignoreId ? $request->boolean('is_active') : true,
        ];
    }
}
