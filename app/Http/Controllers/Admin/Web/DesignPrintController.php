<?php

namespace App\Http\Controllers\Admin\Web;

use App\Http\Controllers\Admin\Web\Concerns\ManagesDesignVisibility;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\DesignCategory;
use App\Models\DesignPrint;
use App\Services\DesignImageService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class DesignPrintController extends Controller
{
    use ManagesDesignVisibility;

    /** @var DesignImageService */
    private $images;

    public function __construct(DesignImageService $images)
    {
        $this->images = $images;
    }

    public function index(Request $request)
    {
        $query = DesignPrint::with('category')->withCount('companies');

        if ($request->filled('search')) {
            $query->search(trim($request->get('search')));
        }
        if ($request->filled('category_id')) {
            $query->where('category_id', $request->get('category_id'));
        }
        if ($request->filled('colour_family')) {
            $query->where('colour_family', $request->get('colour_family'));
        }
        if ($request->filled('print_scale')) {
            $query->where('print_scale', $request->get('print_scale'));
        }
        if ($request->filled('visibility')) {
            $query->where('visibility', $request->get('visibility'));
        }
        if ($request->get('status') === 'active') {
            $query->where('is_active', true);
        } elseif ($request->get('status') === 'hidden') {
            $query->where('is_active', false);
        }
        if ($request->filled('company_id')) {
            $companyId = (int) $request->get('company_id');
            $query->whereHas('companies', function ($q) use ($companyId) {
                $q->where('companies.id', $companyId);
            })->where('visibility', '!=', 'public');
        }

        $prints = $query->orderByDesc('design_prints.id')->paginate($this->perPage($request, 50))->withQueryString();

        return view('admin.design-library.prints.index', [
            'prints' => $prints,
            'categories' => DesignCategory::ofType('print')->orderBy('sort_order')->orderBy('name')->get(),
            'selectedCompany' => $request->filled('company_id') ? Company::find($request->get('company_id')) : null,
            'total' => DesignPrint::count(),
        ]);
    }

    public function create()
    {
        return view('admin.design-library.prints.form', $this->formData(new DesignPrint(['visibility' => 'public', 'is_active' => true])));
    }

    public function store(Request $request)
    {
        $data = $request->validate($this->rules(null, true));
        $this->assertClientsAssigned($data);

        $file = $request->file('image');
        $variants = $this->imageOrFail('image', function () use ($file, $data) {
            return $this->images->makeVariants($file->getRealPath(), 'print', $data['code']);
        });
        $originalPath = $this->images->storeOriginal($file->getRealPath(), 'print', $data['code'], $this->extensionOf($file));

        $print = DesignPrint::create([
            'code' => $data['code'],
            'name' => $data['name'] ?? null,
            'category_id' => $data['category_id'] ?? null,
            'colour_family' => ($data['colour_family'] ?? null) ?: $variants['colour_family'],
            'print_scale' => $data['print_scale'] ?? null,
            'tags' => $data['tags'] ?? null,
            'thumb_path' => $variants['thumb'],
            'preview_path' => $variants['preview'],
            'original_path' => $originalPath,
            'visibility' => $data['visibility'],
            'is_active' => $request->boolean('is_active', true),
            'created_by' => $request->user()->id,
        ]);
        $this->syncAssignedClients($print, $data);

        AuditLog::record('design_print.created', $print, null, $print->only('code', 'name', 'visibility'));

        return redirect('/admin/design-library/prints')->with('success', "Print {$print->code} added.");
    }

    public function edit(DesignPrint $print)
    {
        $print->load('companies');

        return view('admin.design-library.prints.form', $this->formData($print));
    }

    public function update(Request $request, DesignPrint $print)
    {
        $data = $request->validate($this->rules($print, false));
        $this->assertClientsAssigned($data);

        $before = $print->only('name', 'category_id', 'colour_family', 'print_scale', 'tags', 'visibility', 'is_active');

        $fields = [
            'name' => $data['name'] ?? null,
            'category_id' => $data['category_id'] ?? null,
            'colour_family' => $data['colour_family'] ?? null,
            'print_scale' => $data['print_scale'] ?? null,
            'tags' => $data['tags'] ?? null,
            'visibility' => $data['visibility'],
            'is_active' => $request->boolean('is_active'),
        ];

        if ($file = $request->file('image')) {
            $variants = $this->imageOrFail('image', function () use ($file, $print) {
                return $this->images->makeVariants($file->getRealPath(), 'print', $print->code);
            });
            $originalPath = $this->images->storeOriginal($file->getRealPath(), 'print', $print->code, $this->extensionOf($file));

            if ($print->original_path && $print->original_path !== $originalPath) {
                $this->images->deleteOriginal($print->original_path);
            }
            $fields += ['thumb_path' => $variants['thumb'], 'preview_path' => $variants['preview'], 'original_path' => $originalPath];
            if (empty($fields['colour_family'])) {
                $fields['colour_family'] = $variants['colour_family'];
            }
        }

        $print->update($fields);
        $this->syncAssignedClients($print, $data);

        AuditLog::record('design_print.updated', $print, $before, $print->fresh()->only(array_keys($before)));

        return redirect('/admin/design-library/prints')->with('success', "Print {$print->code} updated.");
    }

    public function destroy(DesignPrint $print)
    {
        AuditLog::record('design_print.deleted', $print, $print->only('code', 'name'), null);
        $this->deleteFiles($print);
        $print->delete();

        return back()->with('success', 'Print deleted.');
    }

    public function toggle(DesignPrint $print)
    {
        $print->update(['is_active' => ! $print->is_active]);
        AuditLog::record($print->is_active ? 'design_print.shown' : 'design_print.hidden', $print, null, ['code' => $print->code]);

        return back()->with('success', "Print {$print->code} is now ".($print->is_active ? 'visible' : 'hidden').'.');
    }

    /**
     * Actions on the ticked rows of the list: hide / show / delete, or manage
     * client access (set visibility, assign clients, remove clients).
     */
    public function bulk(Request $request)
    {
        $data = $request->validate([
            'action' => 'required|in:hide,show,delete,make_public,make_restricted,make_exclusive,assign,unassign',
            'ids' => 'required|array|min:1|max:500',
            'ids.*' => 'integer',
            'company_ids' => 'nullable|array',
            'company_ids.*' => 'integer|exists:companies,id',
        ], ['ids.required' => 'Tick at least one print first.', 'ids.min' => 'Tick at least one print first.']);

        $action = $data['action'];
        $companyIds = $data['company_ids'] ?? [];
        if (in_array($action, ['make_restricted', 'make_exclusive', 'assign', 'unassign'], true) && ! $companyIds) {
            return back()->with('error', 'Choose at least one client for this action.')->withInput();
        }

        $prints = DesignPrint::whereIn('id', $data['ids'])->get();
        if ($prints->isEmpty()) {
            return back()->with('error', 'None of the ticked prints exist any more.');
        }

        switch ($action) {
            case 'hide':
            case 'show':
                DesignPrint::whereIn('id', $prints->pluck('id'))->update(['is_active' => $action === 'show']);
                break;
            case 'delete':
                foreach ($prints as $print) {
                    $this->deleteFiles($print);
                    $print->delete();
                }
                break;
            case 'make_public':
                DesignPrint::whereIn('id', $prints->pluck('id'))->update(['visibility' => 'public']);
                break;
            case 'make_restricted':
            case 'make_exclusive':
                DesignPrint::whereIn('id', $prints->pluck('id'))->update(['visibility' => $action === 'make_exclusive' ? 'exclusive' : 'restricted']);
                foreach ($prints as $print) {
                    $print->companies()->syncWithoutDetaching($companyIds);
                }
                break;
            case 'assign':
                foreach ($prints as $print) {
                    $print->companies()->syncWithoutDetaching($companyIds);
                }
                break;
            case 'unassign':
                foreach ($prints as $print) {
                    $print->companies()->detach($companyIds);
                }
                break;
        }

        AuditLog::record('design_print.bulk_'.$action, $prints->first(), null, [
            'count' => $prints->count(), 'company_ids' => $companyIds, 'codes' => $prints->pluck('code')->take(50)->all(),
        ]);

        return back()->with('success', $prints->count().' print(s) updated.');
    }

    /** Admin-only download of the private original artwork. */
    public function original(DesignPrint $print)
    {
        abort_unless($print->original_path && Storage::disk('local')->exists($print->original_path), 404);

        return Storage::disk('local')->download($print->original_path, $print->code.'.'.pathinfo($print->original_path, PATHINFO_EXTENSION));
    }

    private function rules(?DesignPrint $print, bool $creating): array
    {
        return [
            'code' => $creating
                ? ['required', 'string', 'max:100', 'regex:'.\App\Services\DesignPrintImporter::CODE_PATTERN, 'unique:design_prints,code']
                : ['nullable'],
            'name' => 'nullable|string|max:255',
            'category_id' => ['nullable', Rule::exists('design_categories', 'id')->where('type', 'print')],
            'colour_family' => ['nullable', Rule::in(array_keys(DesignPrint::COLOUR_FAMILIES))],
            'print_scale' => ['nullable', Rule::in(array_keys(DesignPrint::SCALES))],
            'tags' => 'nullable|string|max:500',
            'image' => $this->imageRule($creating),
            'is_active' => 'nullable|boolean',
        ] + $this->visibilityRules();
    }

    private function formData(DesignPrint $print): array
    {
        return [
            'print' => $print,
            'categories' => DesignCategory::ofType('print')->orderBy('sort_order')->orderBy('name')->get(),
        ];
    }

    private function deleteFiles(DesignPrint $print): void
    {
        $this->images->deleteFiles($print->thumb_path, $print->preview_path);
        $this->images->deleteOriginal($print->original_path);
    }
}
