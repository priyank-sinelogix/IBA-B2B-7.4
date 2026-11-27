<?php

namespace App\Http\Controllers\Admin\Web;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\DesignCategory;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class DesignCategoryController extends Controller
{
    public function index()
    {
        $categories = DesignCategory::withCount(['prints', 'fabrics'])->orderBy('type')->orderBy('sort_order')->orderBy('name')->get();

        return view('admin.design-library.categories', [
            'printCategories' => $categories->where('type', 'print'),
            'fabricCategories' => $categories->where('type', 'fabric'),
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'type' => 'required|in:print,fabric',
            'name' => ['required', 'string', 'max:100', Rule::unique('design_categories', 'name')->where('type', $request->input('type'))],
            'sort_order' => 'nullable|integer|min:0|max:65000',
        ]);

        $category = DesignCategory::create([
            'type' => $data['type'],
            'name' => trim($data['name']),
            'sort_order' => $data['sort_order'] ?? 0,
            'is_active' => true,
        ]);
        AuditLog::record('design_category.created', $category, null, $category->only('type', 'name'));

        return back()->with('success', "Category \"{$category->name}\" added.");
    }

    public function update(Request $request, DesignCategory $category)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('design_categories', 'name')->where('type', $category->type)->ignore($category->id)],
            'sort_order' => 'nullable|integer|min:0|max:65000',
        ]);

        $before = $category->only('name', 'sort_order');
        $category->update(['name' => trim($data['name']), 'sort_order' => $data['sort_order'] ?? 0]);
        AuditLog::record('design_category.updated', $category, $before, $category->only('name', 'sort_order'));

        return back()->with('success', 'Category updated.');
    }

    public function destroy(DesignCategory $category)
    {
        $used = $category->type === 'print' ? $category->prints()->count() : $category->fabrics()->count();
        if ($used > 0) {
            return back()->with('error', "\"{$category->name}\" is used by {$used} item(s). Move them to another category first.");
        }

        AuditLog::record('design_category.deleted', $category, $category->only('type', 'name'), null);
        $category->delete();

        return back()->with('success', 'Category deleted.');
    }
}
