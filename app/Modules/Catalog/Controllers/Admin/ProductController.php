<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Controllers\Admin;

use App\Core\DataTable\DataTable;
use App\Http\Controllers\Controller;
use App\Modules\Catalog\Models\Barcode;
use App\Modules\Catalog\Models\Category;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\TaxRate;
use App\Modules\Catalog\Models\Variant;
use App\Modules\Catalog\Support\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * Products and their variants on one screen. Prices are typed in rupees and stored in paise.
 * Barcodes: several per variant, comma-separated. Removing a variant soft-deletes it, so old sales keep it.
 */
class ProductController extends Controller implements HasMiddleware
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
        $query = Product::query()->with(['category', 'taxRate', 'variants'])->withCount('variants');

        return DataTable::of($query, $request)
            ->search(fn (Builder $q, string $term) => $q->orWhere(fn ($w) => $w
                ->where('name', 'like', '%'.addcslashes($term, '%_\\').'%')
                ->orWhere('hsn_code', $term)
                ->orWhereHas('variants', fn ($v) => $v->where('sku', $term)
                    ->orWhereHas('barcodes', fn ($b) => $b->where('barcode', $term)))))
            ->sortable(['name', 'is_active', 'created_at'], default: 'name', direction: 'asc')
            ->filter('category', 'Category', Category::query()->orderBy('name')->pluck('name', 'id')->all(), fn ($q, $v) => $q->where('category_id', $v))
            ->status('is_active')
            ->render('catalog::admin.products.index', 'catalog::admin.products._table');
    }

    public function create(): View
    {
        $product = new Product;
        $product->setRelation('variants', collect([new Variant]));

        return view('catalog::admin.products.form', ['product' => $product] + $this->options());
    }

    public function store(Request $request): RedirectResponse
    {
        $product = DB::transaction(function () use ($request) {
            [$data, $variants] = $this->validated($request);
            $product = Product::create($data);
            $this->saveVariants($product, $variants);

            return $product;
        });

        return redirect()->route('admin.catalog.products.edit', $product)->with('success', __('Product created. Add opening stock under Stock › Adjust stock.'));
    }

    public function edit(Product $product): View
    {
        $product->load(['variants' => fn ($q) => $q->orderBy('id'), 'variants.barcodes']);

        return view('catalog::admin.products.form', ['product' => $product] + $this->options());
    }

    public function update(Request $request, Product $product): RedirectResponse
    {
        DB::transaction(function () use ($request, $product) {
            [$data, $variants] = $this->validated($request, $product);
            $product->update($data);
            $this->saveVariants($product, $variants);
        });

        return back()->with('success', __('Product saved. Tills get the change on their next sync.'));
    }

    public function destroy(Product $product): RedirectResponse
    {
        DB::transaction(function () use ($product) {
            $product->variants->each(fn (Variant $v) => $v->barcodes()->delete());
            $product->variants()->delete();
            $product->delete();
        });

        return back()->with('success', __('Product deleted. Past sales keep it.'));
    }

    /** @return array<string, mixed> */
    private function options(): array
    {
        return [
            'categories' => ['' => __('No category')] + Category::query()->orderBy('name')->pluck('name', 'id')->all(),
            'taxRates' => TaxRate::query()->where('is_active', true)->orderBy('rate_bp')->get()->mapWithKeys(fn (TaxRate $r) => [$r->id => $r->name])->all(),
            'units' => ['pcs' => __('Pieces'), 'kg' => __('Kilograms'), 'ltr' => __('Litres'), 'm' => __('Metres')],
        ];
    }

    /**
     * @return array{0: array<string, mixed>, 1: list<array<string, mixed>>}
     */
    private function validated(Request $request, ?Product $product = null): array
    {
        // "1,050.00" → "1050.00": people type prices the way they read them.
        $request->merge(['variants' => collect((array) $request->input('variants', []))->map(function ($v) {
            foreach (['price', 'mrp', 'cost'] as $k) {
                if (isset($v[$k]) && is_string($v[$k])) {
                    $v[$k] = str_replace([',', ' ', '₹'], '', $v[$k]);
                }
            }

            return $v;
        })->all()]);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'category_id' => ['nullable', 'integer', 'exists:catalog_categories,id'],
            'hsn_code' => ['nullable', 'regex:/^\d{4,8}$/'],
            'tax_rate_id' => ['required', 'integer', 'exists:catalog_tax_rates,id'],
            'unit' => ['required', 'in:pcs,kg,ltr,m'],
            'variants' => ['required', 'array', 'min:1'],
            'variants.*.id' => ['nullable', 'integer'],
            'variants.*.remove' => ['nullable', 'boolean'],
            'variants.*.is_active' => ['nullable', 'boolean'],
            'variants.*.sku' => ['required', 'string', 'max:64', 'distinct'],
            'variants.*.name' => ['nullable', 'string', 'max:191'],
            'variants.*.price' => ['required', 'numeric', 'min:0'],
            'variants.*.mrp' => ['nullable', 'numeric', 'min:0'],
            'variants.*.cost' => ['nullable', 'numeric', 'min:0'],
            'variants.*.barcodes' => ['nullable', 'string', 'max:500'],
        ]);

        $ownIds = $product ? $product->variants()->pluck('id')->all() : [];
        $variants = [];
        $seenBarcodes = [];
        foreach (array_values($data['variants']) as $i => $v) {
            $id = isset($v['id']) && in_array((int) $v['id'], $ownIds, true) ? (int) $v['id'] : null;
            if (! empty($v['remove'])) {
                $variants[] = ['id' => $id, 'remove' => true];

                continue;
            }
            if (Variant::withTrashed()->where('sku', $v['sku'])->when($id, fn ($q) => $q->whereKeyNot($id))->exists()) {
                throw ValidationException::withMessages(["variants.{$i}.sku" => __('SKU :sku is already used by another variant.', ['sku' => $v['sku']])]);
            }
            $price = Money::toPaise($v['price']);
            $mrp = Money::toPaise($v['mrp'] ?? null);
            if ($mrp !== null && $price > $mrp) {
                throw ValidationException::withMessages(["variants.{$i}.price" => __('The selling price cannot be above the MRP.')]);
            }
            $barcodes = array_values(array_unique(array_filter(array_map('trim', explode(',', (string) ($v['barcodes'] ?? ''))))));
            foreach ($barcodes as $code) {
                $taken = Barcode::where('barcode', $code)->when($id, fn ($q) => $q->where('variant_id', '!=', $id))->exists();
                if ($taken || isset($seenBarcodes[$code])) {
                    throw ValidationException::withMessages(["variants.{$i}.barcodes" => __('Barcode :code is already used.', ['code' => $code])]);
                }
                $seenBarcodes[$code] = true;
            }
            $variants[] = ['id' => $id, 'sku' => trim($v['sku']), 'name' => trim((string) ($v['name'] ?? '')), 'price' => $price, 'mrp' => $mrp,
                'cost' => Money::toPaise($v['cost'] ?? null), 'tax_rate_id' => null, 'barcodes' => $barcodes,
                'is_active' => (bool) ($v['is_active'] ?? false)];
        }
        if (! collect($variants)->contains(fn ($v) => empty($v['remove']))) {
            throw ValidationException::withMessages(['variants' => __('A product needs at least one variant.')]);
        }

        $product = collect($data)->except('variants')->all() + [
            'sold_by_weight' => $request->boolean('sold_by_weight'),
            'track_stock' => $request->boolean('track_stock'),
            'is_active' => $request->boolean('is_active'),
        ];

        return [$product, $variants];
    }

    /** @param list<array<string, mixed>> $variants */
    private function saveVariants(Product $product, array $variants): void
    {
        foreach ($variants as $v) {
            if (! empty($v['remove'])) {
                if ($v['id']) {
                    $variant = $product->variants()->find($v['id']);
                    $variant?->barcodes()->delete();
                    $variant?->delete();
                }

                continue;
            }
            $barcodes = $v['barcodes'];
            unset($v['barcodes']);
            $variant = $v['id'] ? $product->variants()->findOrFail($v['id']) : new Variant(['product_id' => $product->id]);
            $variant->fill(collect($v)->except('id')->all())->save();

            $current = $variant->barcodes()->pluck('barcode')->all();
            $variant->barcodes()->whereNotIn('barcode', $barcodes)->delete();
            foreach (array_diff($barcodes, $current) as $code) {
                Barcode::withTrashed()->where('barcode', $code)->forceDelete(); // a barcode removed earlier can be reused
                $variant->barcodes()->create(['barcode' => $code]);
            }
        }
    }
}
