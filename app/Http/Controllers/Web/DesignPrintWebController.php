<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\DesignCategory;
use App\Models\DesignPrint;
use App\Models\DesignSelection;
use Illuminate\Http\Request;

class DesignPrintWebController extends Controller
{
    private const PER_PAGE_OPTIONS = [24, 48];

    public function index(Request $request)
    {
        $companyId = $request->user()->company_id;
        $query = DesignPrint::visibleTo($companyId)->with('category');

        $search = trim((string) $request->get('search'));
        if ($search !== '') {
            $query->search($search);
        }
        if ($request->filled('category')) {
            $query->whereIn('category_id', $this->listParam($request, 'category'));
        }
        if ($request->filled('colour')) {
            $query->whereIn('colour_family', $this->listParam($request, 'colour'));
        }
        if ($request->filled('scale')) {
            $query->whereIn('print_scale', $this->listParam($request, 'scale'));
        }

        $request->get('sort') === 'code'
            ? $query->orderBy('design_prints.code')
            : $query->orderByDesc('design_prints.id');

        $perPage = (int) $request->get('per_page', 24);
        $perPage = in_array($perPage, self::PER_PAGE_OPTIONS, true) ? $perPage : 24;

        $prints = $query->paginate($perPage)->withQueryString();

        return view('design-library.prints.index', [
            'prints' => $prints,
            'selectedIds' => $this->selectedIds($request, $prints->pluck('id')),
            'facets' => $this->facets($companyId),
            'perPage' => $perPage,
            'selectionCount' => DesignSelection::draftFor($request->user()->id)->count(),
        ]);
    }

    public function show(Request $request, DesignPrint $print)
    {
        abort_unless($this->canSee($print, $request->user()->company_id), 404);

        $print->load('category');

        // A few related designs from the same category, within what this client may see.
        $related = $print->category_id
            ? DesignPrint::visibleTo($request->user()->company_id)
                ->where('category_id', $print->category_id)->where('design_prints.id', '!=', $print->id)
                ->orderByDesc('design_prints.id')->limit(6)->get()
            : collect();

        return view('design-library.prints.show', [
            'print' => $print,
            'related' => $related,
            'selectedIds' => $this->selectedIds($request, $related->pluck('id')->push($print->id)),
            'selectionCount' => DesignSelection::draftFor($request->user()->id)->count(),
        ]);
    }

    /** Multi-value filter (?category[]=1&category[]=2), ignoring anything that is not a plain value. */
    private function listParam(Request $request, string $key): array
    {
        return array_values(array_filter((array) $request->get($key), 'is_scalar'));
    }

    private function canSee(DesignPrint $print, int $companyId): bool
    {
        return DesignPrint::visibleTo($companyId)->whereKey($print->id)->exists();
    }

    /** Print ids on this page that are already in the user's shortlist. */
    private function selectedIds(Request $request, $ids): array
    {
        return DesignSelection::draftFor($request->user()->id)
            ->where('item_type', 'print')->whereNull('fabric_colour_id')
            ->whereIn('item_id', $ids)->pluck('item_id')->all();
    }

    /** Filter options with how many designs this client can see for each. */
    private function facets(int $companyId): array
    {
        $count = function (string $column) use ($companyId) {
            return DesignPrint::visibleTo($companyId)->whereNotNull($column)
                ->selectRaw("$column as value, count(*) as total")->groupBy($column)->pluck('total', 'value')->all();
        };

        $categoryCounts = $count('category_id');

        return [
            'categories' => DesignCategory::ofType('print')->where('is_active', true)->orderBy('sort_order')->orderBy('name')->get()
                ->filter(function ($c) use ($categoryCounts) {
                    return isset($categoryCounts[$c->id]);
                })->map(function ($c) use ($categoryCounts) {
                    return ['id' => $c->id, 'name' => $c->name, 'total' => $categoryCounts[$c->id]];
                })->values()->all(),
            'colours' => $count('colour_family'),
            'scales' => $count('print_scale'),
        ];
    }
}
