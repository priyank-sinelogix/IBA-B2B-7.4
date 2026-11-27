<?php

namespace App\Http\Controllers\Admin\Web;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\DesignSelection;
use App\Models\DesignSubmission;
use Illuminate\Http\Request;

class DesignSubmissionController extends Controller
{
    public function index(Request $request)
    {
        $query = DesignSubmission::with(['company', 'user', 'sampleRequest'])->withCount('selections');

        if ($request->filled('company_id')) {
            $query->where('company_id', $request->get('company_id'));
        }
        if ($request->filled('status')) {
            $query->where('status', $request->get('status'));
        }
        if ($request->filled('search')) {
            $term = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], trim($request->get('search'))).'%';
            $query->where(function ($q) use ($term) {
                $q->where('reference', 'like', $term)
                    ->orWhere('message', 'like', $term)
                    ->orWhereHas('selections', function ($s) use ($term) {
                        $s->where('item_code', 'like', $term)->orWhere('item_name', 'like', $term);
                    });
            });
        }

        return view('admin.design-library.submissions.index', [
            'submissions' => $query->latest('id')->paginate($this->perPage($request, 25))->withQueryString(),
            'selectedCompany' => $request->filled('company_id') ? Company::find($request->get('company_id')) : null,
        ]);
    }

    public function show(DesignSubmission $submission)
    {
        $submission->load(['company', 'user', 'sampleRequest', 'selections']);
        DesignSelection::withResolvedItems($submission->selections);

        return view('admin.design-library.submissions.show', compact('submission'));
    }

    public function update(Request $request, DesignSubmission $submission)
    {
        $data = $request->validate([
            'status' => 'required|in:'.implode(',', array_keys(DesignSubmission::STATUSES)),
            'admin_notes' => 'nullable|string|max:3000',
        ]);

        $before = $submission->only('status', 'admin_notes');
        $submission->update($data);
        AuditLog::record('design_submission.updated', $submission, $before, $submission->only('status', 'admin_notes'));

        return back()->with('success', 'Submission updated.');
    }
}
