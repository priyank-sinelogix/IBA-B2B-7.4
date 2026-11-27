<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\DesignCategory;
use App\Models\DesignFabric;
use App\Models\DesignSelection;
use Illuminate\Http\Request;

class DesignFabricWebController extends Controller
{
    private const PER_PAGE_OPTIONS = [24, 48];

    public function index(Request $request)
    {
        $companyId = $request->user()->company_id;
        $query = DesignFabric::visibleTo($companyId)->with(['category', 'colours']);

        $search = trim((string) $request->get('search'));
        if ($search !== '') {
            $query->search($search);
        }
        if ($ids = $this->listParam($request, 'category')) {
            $query->whereIn('category_id', $ids);
        }
        if ($keys = $this->listParam($request, 'composition')) {
            $query->composition($keys);
        }
        if ($ranges = $this->listParam($request, 'gsm')) {
            $query->where(function ($w) use ($ranges) {
                foreach ($ranges as $key) {
                    $w->orWhere(function ($r) use ($key) {
                        $r->gsmRange((string) $key);
                    });
                }
            });
        }
        if ($stretch = $this->listParam($request, 'stretch')) {
            $query->whereIn('stretch', $stretch);
        }
        if ($availability = $this->listParam($request, 'availability')) {
            $query->whereIn('availability', $availability);
        }

        $request->get('sort') === 'name'
            ? $query->orderBy('design_fabrics.name')
            : $query->orderByDesc('design_fabrics.id');

        $perPage = (int) $request->get('per_page', 24);
        $perPage = in_array($perPage, self::PER_PAGE_OPTIONS, true) ? $perPage : 24;
        $fabrics = $query->paginate($perPage)->withQueryString();

        $categoryCounts = DesignFabric::visibleTo($companyId)->whereNotNull('category_id')
            ->selectRaw('category_id, count(*) as total')->groupBy('category_id')->pluck('total', 'category_id');

        return view('design-library.fabrics.index', [
            'fabrics' => $fabrics,
            'selectedIds' => DesignSelection::draftFor($request->user()->id)
                ->where('item_type', 'fabric')->whereNull('fabric_colour_id')
                ->whereIn('item_id', $fabrics->pluck('id'))->pluck('item_id')->all(),
            'categories' => DesignCategory::ofType('fabric')->where('is_active', true)->orderBy('sort_order')->orderBy('name')->get()
                ->filter(function ($c) use ($categoryCounts) {
                    return isset($categoryCounts[$c->id]);
                })->map(function ($c) use ($categoryCounts) {
                    return ['id' => $c->id, 'name' => $c->name, 'total' => $categoryCounts[$c->id]];
                })->values()->all(),
            'perPage' => $perPage,
            'selectionCount' => DesignSelection::draftFor($request->user()->id)->count(),
        ]);
    }

    public function show(Request $request, DesignFabric $fabric)
    {
        abort_unless(DesignFabric::visibleTo($request->user()->company_id)->whereKey($fabric->id)->exists(), 404);

        $fabric->load(['category', 'colours']);

        $selected = DesignSelection::draftFor($request->user()->id)->where('item_type', 'fabric')->where('item_id', $fabric->id)->get();

        return view('design-library.fabrics.show', [
            'fabric' => $fabric,
            'selectedColourKeys' => $selected->map(function ($s) {
                return (string) ($s->fabric_colour_id ?? 0);
            })->all(),
            'selectionCount' => DesignSelection::draftFor($request->user()->id)->count(),
        ]);
    }

    private function listParam(Request $request, string $key): array
    {
        return array_values(array_filter((array) $request->get($key), 'is_scalar'));
    }
}
