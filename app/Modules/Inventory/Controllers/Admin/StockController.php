<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Controllers\Admin;

use App\Core\DataTable\DataTable;
use App\Http\Controllers\Controller;
use App\Modules\Catalog\Models\Variant;
use App\Modules\Inventory\Models\StockLevel;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Support\StockService;
use App\Modules\Stores\Models\Store;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** Stock per store, its history, and manual adjustments (opening stock, counts, damage). */
class StockController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:inventory.view', only: ['index', 'movements']),
            new Middleware('permission:inventory.adjust', only: ['adjustForm', 'adjust']),
        ];
    }

    public function index(Request $request): Response
    {
        $query = StockLevel::query()->with(['variant.product', 'store'])
            ->select('stock_levels.*')
            ->join('catalog_variants', 'catalog_variants.id', '=', 'stock_levels.variant_id')
            ->join('catalog_products', 'catalog_products.id', '=', 'catalog_variants.product_id');

        return DataTable::of($query, $request)
            ->search(fn (Builder $q, string $term) => $q->orWhere('catalog_products.name', 'like', '%'.addcslashes($term, '%_\\').'%')->orWhere('catalog_variants.sku', $term))
            ->sortable(['product' => 'catalog_products.name', 'quantity' => 'stock_levels.quantity', 'updated' => 'stock_levels.updated_at'], default: 'product', direction: 'asc')
            ->filter('store', 'Store', $this->stores(), fn ($q, $v) => $q->where('stock_levels.store_id', $v))
            ->filter('level', 'Level', ['negative' => __('Below zero'), 'low' => __('Low'), 'zero' => __('Zero')], fn ($q, $v) => match ($v) {
                'negative' => $q->where('stock_levels.quantity', '<', 0),
                'zero' => $q->where('stock_levels.quantity', 0),
                default => $q->whereNotNull('stock_levels.low_stock_at')->whereColumn('stock_levels.quantity', '<=', 'stock_levels.low_stock_at'),
            })
            ->render('inventory::admin.index', 'inventory::admin._table', [
                // Below zero = sold more than the system thought was there: count the shelf and correct it.
                'belowZero' => StockLevel::query()->where('quantity', '<', 0)->count(),
            ]);
    }

    public function movements(Request $request): Response
    {
        return DataTable::of(StockMovement::query()->with(['variant.product', 'store', 'user']), $request)
            ->search(fn (Builder $q, string $term) => $q->orWhereHas('variant', fn ($v) => $v->where('sku', $term))->orWhere('source_id', $term))
            ->sortable(['occurred_at', 'qty_change'], default: 'occurred_at')
            ->filter('store', 'Store', $this->stores(), fn ($q, $v) => $q->where('store_id', $v))
            ->filter('reason', 'Reason', collect(StockMovement::REASONS)->mapWithKeys(fn ($r) => [$r => __(ucfirst(str_replace('_', ' ', $r)))])->all())
            ->dateRange('occurred_at', 'Date')
            ->render('inventory::admin.movements', 'inventory::admin._movements');
    }

    public function adjustForm(): View
    {
        return view('inventory::admin.adjust', ['stores' => $this->stores()]);
    }

    public function adjust(Request $request, StockService $stock): RedirectResponse
    {
        $data = $request->validate([
            'store_id' => ['required', 'integer', 'exists:stores,id'],
            'code' => ['required', 'string', 'max:64'],
            'mode' => ['required', 'in:add,remove,count'],
            'quantity' => ['required', 'numeric', 'min:0', 'max:9999999'],
            'reason' => ['required', 'in:opening,adjustment,damage,purchase'],
            'note' => ['required_unless:reason,opening', 'nullable', 'string', 'max:255'],
        ]);

        $variant = Variant::query()->where('sku', $data['code'])
            ->orWhereHas('barcodes', fn ($q) => $q->where('barcode', $data['code']))->first();
        if (! $variant) {
            throw ValidationException::withMessages(['code' => __('No variant has this SKU or barcode.')]);
        }

        $current = (float) $stock->quantity((int) $data['store_id'], $variant->id);
        $qty = (float) $data['quantity'];
        $change = match ($data['mode']) {
            'add' => $qty,
            'remove' => -$qty,
            default => $qty - $current, // a count: the difference to what the system thinks
        };
        if (abs($change) < 0.0005) {
            return back()->with('success', __('Nothing to change: the stock is already :qty.', ['qty' => $current + 0]));
        }

        $stock->move((int) $data['store_id'], $variant->id, number_format($change, 3, '.', ''), $data['reason'], [
            'source_type' => 'adjustment', 'user_id' => $request->user()->id, 'note' => $data['note'] ?? null,
        ]);

        return back()->with('success', __(':item: stock :from → :to.', [
            'item' => $variant->fullName(), 'from' => $current + 0, 'to' => $current + $change,
        ]));
    }

    /** @return array<int, string> */
    private function stores(): array
    {
        return Store::query()->orderBy('code')->get()->mapWithKeys(fn (Store $s) => [$s->id => $s->code.' · '.$s->name])->all();
    }
}
