<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\DesignCategory;
use App\Models\DesignFabric;
use App\Models\DesignPrint;
use App\Models\DesignSelection;
use Illuminate\Http\Request;

class DesignLibraryWebController extends Controller
{
    // Landing page: choose between the Print Library and the Fabric Library.
    public function index(Request $request)
    {
        $companyId = $request->user()->company_id;

        $printCategories = DesignPrint::visibleTo($companyId)
            ->whereNotNull('category_id')
            ->selectRaw('category_id, count(*) as total')
            ->groupBy('category_id')
            ->orderByDesc('total')
            ->limit(6)
            ->get();
        $names = DesignCategory::whereIn('id', $printCategories->pluck('category_id'))->pluck('name', 'id');

        return view('design-library.index', [
            'stats' => [
                'prints' => DesignPrint::visibleTo($companyId)->count(),
                'fabrics' => DesignFabric::visibleTo($companyId)->count(),
                'selections' => DesignSelection::draftFor($request->user()->id)->count(),
            ],
            'topPrintCategories' => $printCategories->map(function ($row) use ($names) {
                return ['id' => $row->category_id, 'name' => $names[$row->category_id] ?? '—', 'total' => $row->total];
            }),
        ]);
    }
}
