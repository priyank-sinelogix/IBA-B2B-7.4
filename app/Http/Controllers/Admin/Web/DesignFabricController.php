<?php

namespace App\Http\Controllers\Admin\Web;

use App\Http\Controllers\Admin\Web\Concerns\ManagesDesignVisibility;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\DesignCategory;
use App\Models\DesignFabric;
use App\Services\DesignImageService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class DesignFabricController extends Controller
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
        $query = DesignFabric::with(['category', 'colours'])->withCount('companies');

        if ($request->filled('search')) {
            $query->search(trim($request->get('search')));
        }
        if ($request->filled('category_id')) {
            $query->where('category_id', $request->get('category_id'));
        }
        if ($request->filled('availability')) {
            $query->where('availability', $request->get('availability'));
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

        return view('admin.design-library.fabrics.index', [
            'fabrics' => $query->orderByDesc('design_fabrics.id')->paginate($this->perPage($request, 50))->withQueryString(),
            'categories' => DesignCategory::ofType('fabric')->orderBy('sort_order')->orderBy('name')->get(),
            'selectedCompany' => $request->filled('company_id') ? Company::find($request->get('company_id')) : null,
        ]);
    }

    public function create()
    {
        return view('admin.design-library.fabrics.form', $this->formData(new DesignFabric(['visibility' => 'public', 'is_active' => true, 'availability' => 'in_stock'])));
    }

    public function store(Request $request)
    {
        $data = $request->validate($this->rules(true));
        $this->assertClientsAssigned($data);

        $paths = ['thumb_path' => null, 'image_path' => null];
        if ($file = $request->file('image')) {
            $paths = $this->processImage($file->getRealPath(), $data['code']);
        }

        $fabric = DB::transaction(function () use ($request, $data, $paths) {
            $fabric = DesignFabric::create($this->fabricFields($data) + $paths + [
                'code' => $data['code'],
                'is_active' => $request->boolean('is_active', true),
                'created_by' => $request->user()->id,
            ]);
            $this->syncAssignedClients($fabric, $data);
            $this->syncColours($fabric, $request);

            return $fabric;
        });

        AuditLog::record('design_fabric.created', $fabric, null, $fabric->only('code', 'name', 'visibility'));

        return redirect('/admin/design-library/fabrics')->with('success', "Fabric {$fabric->code} added.");
    }

    public function edit(DesignFabric $fabric)
    {
        $fabric->load(['companies', 'colours']);

        return view('admin.design-library.fabrics.form', $this->formData($fabric));
    }

    public function update(Request $request, DesignFabric $fabric)
    {
        $data = $request->validate($this->rules(false));
        $this->assertClientsAssigned($data);

        $before = $fabric->only('name', 'category_id', 'composition', 'gsm', 'availability', 'visibility', 'is_active');
        $paths = [];
        if ($file = $request->file('image')) {
            $paths = $this->processImage($file->getRealPath(), $fabric->code);
        }

        DB::transaction(function () use ($request, $data, $fabric, $paths) {
            $fabric->update($this->fabricFields($data) + $paths + ['is_active' => $request->boolean('is_active')]);
            $this->syncAssignedClients($fabric, $data);
            $this->syncColours($fabric, $request);
        });

        AuditLog::record('design_fabric.updated', $fabric, $before, $fabric->fresh()->only(array_keys($before)));

        return redirect('/admin/design-library/fabrics')->with('success', "Fabric {$fabric->code} updated.");
    }

    public function destroy(DesignFabric $fabric)
    {
        AuditLog::record('design_fabric.deleted', $fabric, $fabric->only('code', 'name'), null);
        $this->images->deleteFiles($fabric->thumb_path, $fabric->image_path);
        $fabric->delete();

        return back()->with('success', 'Fabric deleted.');
    }

    public function toggle(DesignFabric $fabric)
    {
        $fabric->update(['is_active' => ! $fabric->is_active]);
        AuditLog::record($fabric->is_active ? 'design_fabric.shown' : 'design_fabric.hidden', $fabric, null, ['code' => $fabric->code]);

        return back()->with('success', "Fabric {$fabric->code} is now ".($fabric->is_active ? 'visible' : 'hidden').'.');
    }

    public function bulk(Request $request)
    {
        $data = $request->validate([
            'action' => 'required|in:hide,show,delete,make_public,make_restricted,make_exclusive,assign,unassign',
            'ids' => 'required|array|min:1|max:500',
            'ids.*' => 'integer',
            'company_ids' => 'nullable|array',
            'company_ids.*' => 'integer|exists:companies,id',
        ], ['ids.required' => 'Tick at least one fabric first.', 'ids.min' => 'Tick at least one fabric first.']);

        $action = $data['action'];
        $companyIds = $data['company_ids'] ?? [];
        if (in_array($action, ['make_restricted', 'make_exclusive', 'assign', 'unassign'], true) && ! $companyIds) {
            return back()->with('error', 'Choose at least one client for this action.')->withInput();
        }

        $fabrics = DesignFabric::whereIn('id', $data['ids'])->get();
        if ($fabrics->isEmpty()) {
            return back()->with('error', 'None of the ticked fabrics exist any more.');
        }
        $ids = $fabrics->pluck('id');

        switch ($action) {
            case 'hide':
            case 'show':
                DesignFabric::whereIn('id', $ids)->update(['is_active' => $action === 'show']);
                break;
            case 'delete':
                foreach ($fabrics as $fabric) {
                    $this->images->deleteFiles($fabric->thumb_path, $fabric->image_path);
                    $fabric->delete();
                }
                break;
            case 'make_public':
                DesignFabric::whereIn('id', $ids)->update(['visibility' => 'public']);
                break;
            case 'make_restricted':
            case 'make_exclusive':
                DesignFabric::whereIn('id', $ids)->update(['visibility' => $action === 'make_exclusive' ? 'exclusive' : 'restricted']);
                foreach ($fabrics as $fabric) {
                    $fabric->companies()->syncWithoutDetaching($companyIds);
                }
                break;
            case 'assign':
                foreach ($fabrics as $fabric) {
                    $fabric->companies()->syncWithoutDetaching($companyIds);
                }
                break;
            case 'unassign':
                foreach ($fabrics as $fabric) {
                    $fabric->companies()->detach($companyIds);
                }
                break;
        }

        AuditLog::record('design_fabric.bulk_'.$action, $fabrics->first(), null, [
            'count' => $fabrics->count(), 'company_ids' => $companyIds, 'codes' => $fabrics->pluck('code')->take(50)->all(),
        ]);

        return back()->with('success', $fabrics->count().' fabric(s) updated.');
    }

    private function rules(bool $creating): array
    {
        return [
            'code' => $creating
                ? ['required', 'string', 'max:100', 'regex:'.\App\Services\DesignPrintImporter::CODE_PATTERN, 'unique:design_fabrics,code']
                : ['nullable'],
            'name' => 'required|string|max:255',
            'category_id' => ['nullable', Rule::exists('design_categories', 'id')->where('type', 'fabric')],
            'composition' => 'nullable|string|max:255',
            'gsm' => 'nullable|integer|min:1|max:2000',
            'width' => 'nullable|string|max:50',
            'stretch' => ['nullable', Rule::in(array_keys(DesignFabric::STRETCH))],
            'garment_categories' => 'nullable|string|max:500',
            'availability' => ['required', Rule::in(array_keys(DesignFabric::AVAILABILITY))],
            'moq' => 'nullable|string|max:100',
            'description' => 'nullable|string|max:2000',
            'image' => $this->imageRule(false),
            'is_active' => 'nullable|boolean',
            'colour_name' => 'nullable|array|max:40',
            'colour_name.*' => 'nullable|string|max:100',
            'colour_hex' => 'nullable|array',
            'colour_hex.*' => ['nullable', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'colour_id' => 'nullable|array',
            'colour_id.*' => 'nullable|integer',
        ] + $this->visibilityRules();
    }

    private function fabricFields(array $data): array
    {
        return [
            'name' => $data['name'],
            'category_id' => $data['category_id'] ?? null,
            'composition' => $data['composition'] ?? null,
            'gsm' => $data['gsm'] ?? null,
            'width' => $data['width'] ?? null,
            'stretch' => $data['stretch'] ?? null,
            'garment_categories' => $data['garment_categories'] ?? null,
            'availability' => $data['availability'],
            'moq' => $data['moq'] ?? null,
            'description' => $data['description'] ?? null,
            'visibility' => $data['visibility'],
        ];
    }

    /** Fabrics have no private original — just a 1000px image and a 400px thumb. */
    private function processImage(string $path, string $code): array
    {
        $variants = $this->imageOrFail('image', function () use ($path, $code) {
            return $this->images->makeVariants($path, 'fabric', $code);
        });

        return ['thumb_path' => $variants['thumb'], 'image_path' => $variants['preview']];
    }

    /**
     * Colours are edited in place (by id) rather than wiped and re-created, so
     * a customer's saved selection of "Navy" keeps pointing at the same colour.
     */
    private function syncColours(DesignFabric $fabric, Request $request): void
    {
        $names = $request->input('colour_name', []);
        $hexes = $request->input('colour_hex', []);
        $ids = $request->input('colour_id', []);
        $existing = $fabric->colours()->get()->keyBy('id');
        $keep = [];

        foreach ($names as $i => $name) {
            $name = trim((string) $name);
            if ($name === '') {
                continue;
            }
            $attrs = ['name' => $name, 'hex' => ($hexes[$i] ?? '') ?: null, 'sort_order' => $i];
            $id = (int) ($ids[$i] ?? 0);

            if ($id && $existing->has($id)) {
                $existing[$id]->update($attrs);
                $keep[] = $id;
            } else {
                $keep[] = $fabric->colours()->create($attrs)->id;
            }
        }

        $fabric->colours()->whereNotIn('id', $keep ?: [0])->delete();
    }

    private function formData(DesignFabric $fabric): array
    {
        return [
            'fabric' => $fabric,
            'categories' => DesignCategory::ofType('fabric')->orderBy('sort_order')->orderBy('name')->get(),
        ];
    }
}
