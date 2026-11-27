<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\DesignFabric;
use App\Models\DesignFabricColour;
use App\Models\DesignPrint;
use App\Models\DesignSelection;
use App\Models\DesignSubmission;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DesignSelectionWebController extends Controller
{
    private const MAX_SELECTIONS = 300;

    public function index(Request $request)
    {
        $user = $request->user();

        $drafts = DesignSelection::withResolvedItems(
            DesignSelection::draftFor($user->id)->with('colour')->orderBy('item_type')->orderByDesc('id')->get()
        );
        foreach ($drafts as $selection) {
            $selection->setAttribute('is_available', $this->isAvailable($selection, $user->company_id));
        }

        return view('design-library.selections', [
            'drafts' => $drafts,
            'prints' => $drafts->where('item_type', 'print'),
            'fabrics' => $drafts->where('item_type', 'fabric'),
            'submissions' => DesignSubmission::where('user_id', $user->id)->with('sampleRequest')->withCount('selections')->latest('id')->limit(20)->get(),
        ]);
    }

    /** Heart button on a card: adds the item to My Selections, or takes it out if it is already there. */
    public function toggle(Request $request)
    {
        [$type, $item, $colourId] = $this->resolveItem($request);

        $existing = $this->draftQuery($request, $type, $item->id, $colourId)->first();
        if ($existing) {
            $existing->delete();
            $selected = false;
        } else {
            $this->guardLimit($request);
            $this->create($request, $type, $item, $colourId);
            $selected = true;
        }

        return response()->json([
            'selected' => $selected,
            'count' => DesignSelection::draftFor($request->user()->id)->count(),
        ]);
    }

    /** "Add to My Selections" on a detail page (optionally for one fabric colour). Idempotent. */
    public function store(Request $request)
    {
        [$type, $item, $colourId] = $this->resolveItem($request);

        if (! $this->draftQuery($request, $type, $item->id, $colourId)->exists()) {
            $this->guardLimit($request);
            $this->create($request, $type, $item, $colourId);
        }

        if ($request->expectsJson()) {
            return response()->json(['selected' => true, 'count' => DesignSelection::draftFor($request->user()->id)->count()]);
        }

        return back()->with('success', $item->code.' added to My Selections.');
    }

    public function destroy(Request $request, DesignSelection $selection)
    {
        abort_unless($selection->user_id === $request->user()->id && $selection->design_submission_id === null, 404);
        $selection->delete();

        if ($request->expectsJson()) {
            return response()->json(['count' => DesignSelection::draftFor($request->user()->id)->count()]);
        }

        return back()->with('success', 'Removed from My Selections.');
    }

    /**
     * Sends the shortlist to the IBA team. "sampling" additionally carries the
     * codes forward into a new Sample Request (the form opens pre-filled).
     */
    public function submit(Request $request)
    {
        $data = $request->validate([
            'message' => 'nullable|string|max:2000',
            'action' => 'required|in:review,sampling',
        ]);

        $user = $request->user();
        $drafts = DesignSelection::withResolvedItems(DesignSelection::draftFor($user->id)->with('colour')->orderBy('item_type')->orderBy('id')->get());
        $usable = $drafts->filter(function ($s) use ($user) {
            return $this->isAvailable($s, $user->company_id);
        });

        if ($usable->isEmpty()) {
            return back()->with('error', $drafts->isEmpty()
                ? 'Your selection list is empty — add some prints or fabrics first.'
                : 'None of the items in your list are available any more — please remove them and pick again.');
        }

        $submission = DB::transaction(function () use ($user, $data, $usable, $drafts) {
            $submission = DesignSubmission::create([
                'company_id' => $user->company_id,
                'user_id' => $user->id,
                'message' => $data['message'] ?? null,
                'status' => 'submitted',
            ]);
            $submission->update(['reference' => 'DS-'.str_pad((string) $submission->id, 5, '0', STR_PAD_LEFT)]);

            foreach ($usable as $selection) {
                $item = $selection->resolved;
                $selection->update([
                    'design_submission_id' => $submission->id,
                    'item_code' => $item->code,
                    'item_name' => $selection->isPrint() ? $item->displayName() : $item->name,
                    'colour_name' => optional($selection->colour)->name,
                ]);
            }

            // Anything that became unavailable never reached the team — drop it from the draft.
            foreach ($drafts->diff($usable) as $stale) {
                $stale->delete();
            }

            return $submission;
        });

        AuditLog::record('design_submission.created', $submission, null, ['reference' => $submission->reference, 'items' => $usable->count()]);

        if ($data['action'] === 'sampling') {
            return redirect('/sample-requests/create?from_selection='.$submission->id)
                ->with('success', "Selection {$submission->reference} sent. Complete the sample request below to continue.");
        }

        return redirect('/design-library/selections')
            ->with('success', "Your selection ({$usable->count()} item(s)) was sent to the IBA team as {$submission->reference}.");
    }

    /** @return array{0:string,1:\Illuminate\Database\Eloquent\Model,2:?int} */
    private function resolveItem(Request $request): array
    {
        $data = $request->validate([
            'type' => 'required|in:print,fabric',
            'id' => 'required|integer',
            'colour_id' => 'nullable|integer',
        ]);

        $companyId = $request->user()->company_id;
        $model = $data['type'] === 'print' ? DesignPrint::class : DesignFabric::class;
        $item = $model::visibleTo($companyId)->find($data['id']);
        abort_unless($item, 404);

        $colourId = null;
        if ($data['type'] === 'fabric' && ! empty($data['colour_id'])) {
            abort_unless(DesignFabricColour::where('id', $data['colour_id'])->where('design_fabric_id', $item->id)->exists(), 422);
            $colourId = (int) $data['colour_id'];
        }

        return [$data['type'], $item, $colourId];
    }

    private function draftQuery(Request $request, string $type, int $itemId, ?int $colourId)
    {
        $query = DesignSelection::draftFor($request->user()->id)->where('item_type', $type)->where('item_id', $itemId);

        return $colourId ? $query->where('fabric_colour_id', $colourId) : $query->whereNull('fabric_colour_id');
    }

    private function create(Request $request, string $type, $item, ?int $colourId): DesignSelection
    {
        return DesignSelection::create([
            'company_id' => $request->user()->company_id,
            'user_id' => $request->user()->id,
            'item_type' => $type,
            'item_id' => $item->id,
            'fabric_colour_id' => $colourId,
        ]);
    }

    private function guardLimit(Request $request): void
    {
        abort_if(DesignSelection::draftFor($request->user()->id)->count() >= self::MAX_SELECTIONS, 422, 'My Selections is full ('.self::MAX_SELECTIONS.' items). Submit or remove some first.');
    }

    /** Still exists, still active, and this client is still allowed to see it. */
    private function isAvailable(DesignSelection $selection, int $companyId): bool
    {
        $item = $selection->resolved;
        if (! $item) {
            return false;
        }

        return get_class($item)::visibleTo($companyId)->whereKey($item->id)->exists();
    }
}
