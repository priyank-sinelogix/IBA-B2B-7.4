<?php

namespace App\Http\Controllers\Admin\Web;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\ShippingService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** The list of shipping services (DHL-ECOMM, FPO, ...). Fully admin-managed — nothing is hard-coded. */
class ShippingServiceController extends Controller
{
    public function index()
    {
        $live = \App\Models\ShippingRateVersion::live();
        $draft = \App\Models\ShippingRateVersion::draft();

        $counts = function ($version) {
            return $version
                ? DB::table('shipping_rates')->where('version_id', $version->id)->select('service_id', DB::raw('COUNT(DISTINCT country_id) as countries'))->groupBy('service_id')->pluck('countries', 'service_id')->all()
                : [];
        };

        return view('admin.shipping-rates.services', [
            'services' => ShippingService::orderBy('sort_order')->orderBy('name')->get(),
            'liveCounts' => $counts($live),
            'draftCounts' => $counts($draft),
            'live' => $live,
            'draft' => $draft,
        ]);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $data['sort_order'] = $data['sort_order'] ?? ((int) ShippingService::max('sort_order') + 1);
        $service = ShippingService::create($data);

        AuditLog::record('shipping_service.created', $service, null, $service->only('name', 'is_ddp'));

        return back()->with('success', 'Service "'.$service->name.'" added.');
    }

    public function update(Request $request, ShippingService $service)
    {
        $before = $service->only('name', 'is_ddp', 'is_active', 'sort_order');
        $data = $this->validated($request, $service->id);
        $data['sort_order'] = $data['sort_order'] ?? $service->sort_order;
        $service->update($data);
        AuditLog::record('shipping_service.updated', $service, $before, $service->only('name', 'is_ddp', 'is_active', 'sort_order'));

        return back()->with('success', 'Service "'.$service->name.'" saved. Customers see the change straight away (it also applies to older versions).');
    }

    public function destroy(ShippingService $service)
    {
        if ($service->isUsed()) {
            return back()->with('error', '"'.$service->name.'" has rates in the saved charts, so it cannot be deleted. Untick Active to hide it from customers instead.');
        }

        AuditLog::record('shipping_service.deleted', $service, $service->only('name'), null);
        $service->delete();

        return back()->with('success', 'Service deleted.');
    }

    private function validated(Request $request, ?int $ignoreId = null): array
    {
        $data = $request->validate([
            'name' => 'required|string|max:100|unique:shipping_services,name'.($ignoreId ? ",$ignoreId" : ''),
            'description' => 'nullable|string|max:255',
            'sort_order' => 'nullable|integer|min:0|max:100000',
        ]);

        return [
            'name' => trim(preg_replace('/\s+/u', ' ', $data['name'])),
            'description' => $data['description'] ?? null,
            'sort_order' => $data['sort_order'] ?? null,
            'is_ddp' => $request->boolean('is_ddp'),
            'is_active' => $ignoreId ? $request->boolean('is_active') : true,
        ];
    }
}
