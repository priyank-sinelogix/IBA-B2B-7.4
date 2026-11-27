<?php

namespace App\Http\Controllers\Admin\Web;

use App\Http\Controllers\Controller;
use App\Models\DesignFabric;
use App\Models\DesignPrint;
use App\Models\DesignSubmission;

class DesignLibraryController extends Controller
{
    // Landing page: counts plus the way into each management screen.
    public function index()
    {
        return view('admin.design-library.index', [
            'stats' => [
                'prints' => DesignPrint::count(),
                'prints_hidden' => DesignPrint::where('is_active', false)->count(),
                'fabrics' => DesignFabric::count(),
                'fabrics_hidden' => DesignFabric::where('is_active', false)->count(),
                'submissions_new' => DesignSubmission::where('status', 'submitted')->count(),
            ],
        ]);
    }
}
