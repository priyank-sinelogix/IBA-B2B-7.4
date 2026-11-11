<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Sample;
use App\Models\SampleComment;
use Illuminate\Http\Request;

class SampleWebController extends Controller
{
    public function index(Request $request)
    {
        $query = Sample::with('latestVersion')->withExists('unreadAdminComments')->where('company_id', $request->user()->company_id);

        if ($request->filled('status')) {
            $query->where('status', $request->get('status'));
        }
        if ($request->filled('search')) {
            $term = '%'.$request->get('search').'%';
            $query->where(function ($q) use ($term) {
                $q->where('sample_code', 'like', $term)
                    ->orWhere('style_name', 'like', $term)
                    ->orWhere('fabric', 'like', $term)
                    ->orWhere('color', 'like', $term);
            });
        }

        $samples = $query->latest('submitted_at')->paginate($this->perPage($request));

        return view('samples.index', compact('samples'));
    }

    public function show(Request $request, Sample $sample)
    {
        $this->authorizeCompany($request, $sample);
        $sample->load(['company.currency', 'versions.images', 'comments.user', 'sizeChartRows', 'skus', 'pricings']);

        return view('samples.show', compact('sample'));
    }

    public function approveSizeChart(Request $request, Sample $sample)
    {
        $this->authorizeCompany($request, $sample);

        $sample->update([
            'size_chart_status' => 'approved',
            'size_chart_approved_by' => $request->user()->id,
            'size_chart_approved_at' => now(),
        ]);

        AuditLog::record('sample.size_chart_approved', $sample, null, ['approved_by' => $request->user()->id]);

        return back()->with('success', 'Size chart approved.');
    }

    public function approve(Request $request, Sample $sample)
    {
        $this->authorizeCompany($request, $sample);

        if ($sample->status === 'approved') {
            return back()->with('error', 'This sample has already been approved.');
        }

        $before = $sample->only('status');
        $sample->update(['status' => 'approved']);

        SampleComment::create([
            'sample_id' => $sample->id,
            'sample_version_id' => optional($sample->latestVersion)->id,
            'user_id' => $request->user()->id,
            'comment' => $request->input('comment', ''),
            'action' => 'approve',
        ]);

        AuditLog::record('sample.approved', $sample, $before, $sample->only('status'));

        return back()->with('success', 'Sample approved.');
    }

    public function requestRevision(Request $request, Sample $sample)
    {
        $this->authorizeCompany($request, $sample);
        $request->validate(['comment' => 'required|string|max:2000']);

        $before = $sample->only('status');
        $sample->update(['status' => 'changes_requested']);

        SampleComment::create([
            'sample_id' => $sample->id,
            'sample_version_id' => optional($sample->latestVersion)->id,
            'user_id' => $request->user()->id,
            'comment' => $request->input('comment'),
            'action' => 'revise',
        ]);

        AuditLog::record('sample.revision_requested', $sample, $before, $sample->only('status'));

        return back()->with('success', 'Revision request sent.');
    }

    public function storeComment(Request $request, Sample $sample)
    {
        $this->authorizeCompany($request, $sample);
        $request->validate(['comment' => 'required|string|max:2000']);

        SampleComment::create([
            'sample_id' => $sample->id,
            'sample_version_id' => optional($sample->latestVersion)->id,
            'user_id' => $request->user()->id,
            'comment' => $request->input('comment'),
            'action' => 'comment',
        ]);

        AuditLog::record('sample.comment_added', $sample, null, ['comment' => $request->input('comment')]);

        return back()->with('success', 'Comment added.');
    }

    private function authorizeCompany(Request $request, Sample $sample): void
    {
        if ($sample->company_id !== $request->user()->company_id) {
            abort(403, 'Forbidden');
        }
    }
}
