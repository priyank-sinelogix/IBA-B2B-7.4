<?php

namespace App\Http\Controllers\Admin\Web;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\DesignFabric;
use App\Models\DesignPrint;
use Illuminate\Http\Request;

/**
 * "Assign by code" box on a client's page: paste a list of print or fabric
 * codes and give (or take away) this client's access to them.
 */
class DesignAssignmentController extends Controller
{
    public function assign(Request $request, Company $company)
    {
        $data = $request->validate([
            'type' => 'required|in:prints,fabrics',
            'action' => 'required|in:assign,unassign',
            'visibility' => 'required_if:action,assign|in:restricted,exclusive',
            'codes' => 'required|string|max:50000',
        ], ['codes.required' => 'Paste at least one code.']);

        $codes = array_values(array_unique(array_filter(preg_split('/[\s,;]+/', $data['codes']))));
        if (count($codes) > 2000) {
            return back()->with('error', 'Please paste at most 2,000 codes at a time.')->withInput();
        }

        $model = $data['type'] === 'prints' ? DesignPrint::class : DesignFabric::class;
        $label = $data['type'] === 'prints' ? 'print' : 'fabric';
        $items = $model::whereIn('code', $codes)->get();
        $unknown = array_values(array_diff($codes, $items->pluck('code')->all()));

        if ($data['action'] === 'assign') {
            foreach ($items as $item) {
                $item->companies()->syncWithoutDetaching([$company->id]);
                // A public item has to be locked down for the assignment to mean anything;
                // one that is already restricted/exclusive keeps the level it has.
                if ($item->visibility === 'public') {
                    $item->update(['visibility' => $data['visibility']]);
                }
            }
            $message = "{$items->count()} {$label}(s) assigned to {$company->name}.";
        } else {
            foreach ($items as $item) {
                $item->companies()->detach($company->id);
            }
            $message = "{$company->name} removed from {$items->count()} {$label}(s).";
        }

        if ($items->isNotEmpty()) {
            AuditLog::record('design_'.$label.'.client_'.$data['action'], $company, null, [
                'count' => $items->count(), 'codes' => $items->pluck('code')->take(100)->all(),
            ]);
        }
        if ($unknown) {
            $message .= ' Not found: '.implode(', ', array_slice($unknown, 0, 15)).(count($unknown) > 15 ? ' … (+'.(count($unknown) - 15).' more)' : '').'.';
        }

        return back()->with($items->isEmpty() ? 'error' : 'success', $message);
    }
}
