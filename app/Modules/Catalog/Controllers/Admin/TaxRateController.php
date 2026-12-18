<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Controllers\Admin;

use App\Core\DataTable\DataTable;
use App\Http\Controllers\Controller;
use App\Modules\Catalog\Models\TaxRate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** GST rates. A rate in use is never changed in place: create a new one, so old invoices keep theirs. */
class TaxRateController extends Controller implements HasMiddleware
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
        return DataTable::of(TaxRate::query()->withCount('products'), $request)
            ->search(['name'])
            ->sortable(['name', 'rate_bp', 'is_active'], default: 'rate_bp', direction: 'asc')
            ->status('is_active')
            ->render('catalog::admin.tax-rates.index', 'catalog::admin.tax-rates._table');
    }

    public function create(): View
    {
        return view('catalog::admin.tax-rates.form', ['rate' => new TaxRate]);
    }

    public function store(Request $request): RedirectResponse
    {
        TaxRate::create($this->validated($request));

        return redirect()->route('admin.catalog.tax-rates.index')->with('success', __('GST rate created.'));
    }

    public function edit(TaxRate $taxRate): View
    {
        return view('catalog::admin.tax-rates.form', ['rate' => $taxRate]);
    }

    public function update(Request $request, TaxRate $taxRate): RedirectResponse
    {
        $data = $this->validated($request);
        if (($data['rate_bp'] !== $taxRate->rate_bp || $data['cess_bp'] !== $taxRate->cess_bp) && $taxRate->products()->exists()) {
            return back()->withInput()->with('error', __('This rate is used by products. Create a new rate and move the products to it, so past invoices keep the old rate.'));
        }
        $taxRate->update($data);

        return redirect()->route('admin.catalog.tax-rates.index')->with('success', __('GST rate saved.'));
    }

    public function destroy(TaxRate $taxRate): RedirectResponse
    {
        if ($taxRate->products()->exists()) {
            return back()->with('error', __('This rate is used by products. Deactivate it instead.'));
        }
        $taxRate->delete();

        return back()->with('success', __('GST rate deleted.'));
    }

    /** @return array<string, mixed> */
    private function validated(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:60'],
            'rate' => ['required', 'numeric', 'between:0,100'],
            'cess' => ['nullable', 'numeric', 'between:0,400'],
        ]);

        return [
            'name' => $data['name'],
            'rate_bp' => (int) round((float) $data['rate'] * 100),
            'cess_bp' => (int) round((float) ($data['cess'] ?? 0) * 100),
            'is_active' => $request->boolean('is_active'),
        ];
    }
}
