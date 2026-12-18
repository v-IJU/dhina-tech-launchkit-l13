<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Controllers\Admin;

use App\Core\DataTable\DataTable;
use App\Http\Controllers\Controller;
use App\Modules\Catalog\Models\Category;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** Till button groups. One level of sub-categories. */
class CategoryController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:catalog.view', only: ['index']),
            new Middleware('permission:catalog.create', only: ['create', 'store']),
            new Middleware('permission:catalog.edit', only: ['edit', 'update']),
            new Middleware('permission:catalog.delete', only: ['destroy']),
        ];
    }

    public function index(Request $request): Response
    {
        return DataTable::of(Category::query()->with('parent'), $request)
            ->search(['name'])
            ->sortable(['name', 'sort_order', 'is_active'], default: 'sort_order', direction: 'asc')
            ->status('is_active')
            ->render('catalog::admin.categories.index', 'catalog::admin.categories._table');
    }

    public function create(): View
    {
        return view('catalog::admin.categories.form', ['category' => new Category, 'parents' => $this->parents()]);
    }

    public function store(Request $request): RedirectResponse
    {
        Category::create($this->validated($request));

        return redirect()->route('admin.catalog.categories.index')->with('success', __('Category created.'));
    }

    public function edit(Category $category): View
    {
        return view('catalog::admin.categories.form', ['category' => $category, 'parents' => $this->parents($category)]);
    }

    public function update(Request $request, Category $category): RedirectResponse
    {
        $category->update($this->validated($request));

        return redirect()->route('admin.catalog.categories.index')->with('success', __('Category saved.'));
    }

    public function destroy(Category $category): RedirectResponse
    {
        $category->delete();

        return back()->with('success', __('Category deleted. Its products stay, without a category.'));
    }

    /** @return array<int|string, string> */
    private function parents(?Category $except = null): array
    {
        return ['' => __('None (top level)')] + Category::query()->whereNull('parent_id')
            ->when($except, fn ($q) => $q->whereKeyNot($except->id))->orderBy('name')->pluck('name', 'id')->all();
    }

    /** @return array<string, mixed> */
    private function validated(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'parent_id' => ['nullable', 'integer', 'exists:catalog_categories,id'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
            'color' => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/'],
        ]);

        return $data + ['is_active' => $request->boolean('is_active'), 'sort_order' => (int) ($data['sort_order'] ?? 0)];
    }
}
