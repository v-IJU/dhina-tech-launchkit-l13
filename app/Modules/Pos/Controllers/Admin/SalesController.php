<?php

declare(strict_types=1);

namespace App\Modules\Pos\Controllers\Admin;

use App\Core\DataTable\DataTable;
use App\Http\Controllers\Controller;
use App\Modules\Pos\Models\Sale;
use App\Modules\Pos\Models\SaleLine;
use App\Modules\Pos\Models\SaleReturn;
use App\Modules\Pos\Models\Shift;
use App\Modules\Pos\Models\SyncError;
use App\Modules\Stores\Models\Store;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** Read-only back office for what the tills sent: sales, returns, shifts and sync problems. */
class SalesController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [new Middleware('permission:pos.reports')];
    }

    public function index(Request $request): Response
    {
        $query = Sale::query()->with(['store', 'register', 'cashier', 'customer'])->withCount('lines');

        return DataTable::of($query, $request)
            ->search(fn (Builder $q, string $term) => $q->orWhere('invoice_no', 'like', '%'.addcslashes($term, '%_\\').'%')->orWhere('id', $term))
            ->sortable(['sold_at', 'total', 'invoice_no'], default: 'sold_at')
            ->filter('store', 'Store', $this->stores(), fn ($q, $v) => $q->where('store_id', $v))
            ->filter('status', 'Status', ['completed' => __('Completed'), 'partly_returned' => __('Partly returned'), 'returned' => __('Returned'), 'voided' => __('Voided')])
            ->dateRange('sold_at', 'Date')
            ->render('pos::admin.sales.index', 'pos::admin.sales._table');
    }

    public function show(Sale $sale): View
    {
        return view('pos::admin.sales.show', ['sale' => $sale->load(['lines', 'payments', 'returns.lines', 'returns.cashier', 'store', 'register', 'cashier', 'customer'])]);
    }

    public function returns(Request $request): Response
    {
        return DataTable::of(SaleReturn::query()->with(['sale', 'store', 'cashier']), $request)
            ->search(fn (Builder $q, string $term) => $q->orWhere('credit_note_no', 'like', '%'.addcslashes($term, '%_\\').'%'))
            ->sortable(['returned_at', 'total'], default: 'returned_at')
            ->filter('store', 'Store', $this->stores(), fn ($q, $v) => $q->where('store_id', $v))
            ->dateRange('returned_at', 'Date')
            ->render('pos::admin.returns', 'pos::admin._returns');
    }

    public function shifts(Request $request): Response
    {
        return DataTable::of(Shift::query()->with(['store', 'register', 'openedBy', 'closedBy'])->withCount('sales'), $request)
            ->sortable(['opened_at', 'difference'], default: 'opened_at')
            ->filter('store', 'Store', $this->stores(), fn ($q, $v) => $q->where('store_id', $v))
            ->filter('status', 'Status', ['open' => __('Open'), 'closed' => __('Closed')])
            ->dateRange('opened_at', 'Date')
            ->render('pos::admin.shifts', 'pos::admin._shifts');
    }

    /**
     * Sale lines not charged at the catalog price of that moment:
     *  - "old price": the till still had an older price (it was offline, or had not synced yet, when the price changed);
     *  - "changed at till": staff changed the price on the bill (needs the price_override permission).
     */
    public function priceCheck(Request $request): Response
    {
        $catalogPrice = DB::table('catalog_price_history as h')->select('h.price')
            ->whereColumn('h.variant_id', 'pos_sale_lines.variant_id')
            ->whereColumn('h.changed_at', '<=', 'pos_sales.sold_at')
            ->orderByDesc('h.changed_at')->orderByDesc('h.id')->limit(1);
        $oldPrice = 'pos_sale_lines.list_price <> ('.$catalogPrice->toSql().')';
        $changed = 'pos_sale_lines.unit_price <> pos_sale_lines.list_price';

        $query = SaleLine::query()->with(['sale.store', 'sale.register', 'sale.cashier'])
            ->join('pos_sales', 'pos_sales.id', '=', 'pos_sale_lines.sale_id')
            ->select('pos_sale_lines.*')
            ->selectSub($catalogPrice, 'catalog_price')
            ->where(fn ($q) => $q->whereRaw($oldPrice)->orWhereRaw($changed));

        return DataTable::of($query, $request)
            ->search(fn (Builder $q, string $term) => $q->orWhere('pos_sales.invoice_no', 'like', '%'.addcslashes($term, '%_\\').'%')->orWhere('pos_sale_lines.sku', $term))
            ->sortable(['sold' => 'pos_sales.sold_at'], default: 'sold')
            ->filter('store', 'Store', $this->stores(), fn ($q, $v) => $q->where('pos_sales.store_id', $v))
            ->filter('kind', 'Type', ['old_price' => __('Old price'), 'changed' => __('Changed at till')], fn ($q, $v) => $v === 'old_price' ? $q->whereRaw($oldPrice) : $q->whereRaw($changed))
            ->dateRange('pos_sales.sold_at', 'Date')
            ->render('pos::admin.price-check', 'pos::admin._price-check');
    }

    public function syncErrors(Request $request): Response
    {
        return DataTable::of(SyncError::query()->with('register.store'), $request)
            ->search(['error', 'record_id'])
            ->sortable(['created_at'], default: 'created_at')
            ->filter('state', 'State', ['open' => __('Open'), 'resolved' => __('Resolved')], fn ($q, $v) => $v === 'open' ? $q->whereNull('resolved_at') : $q->whereNotNull('resolved_at'))
            ->render('pos::admin.sync-errors', 'pos::admin._sync-errors');
    }

    public function resolve(SyncError $error): RedirectResponse
    {
        $error->update(['resolved_at' => $error->resolved_at ? null : now()]);

        return back()->with('success', $error->resolved_at ? __('Marked as resolved.') : __('Opened again.'));
    }

    /** @return array<int, string> */
    private function stores(): array
    {
        return Store::query()->orderBy('code')->pluck('code', 'id')->all();
    }
}
