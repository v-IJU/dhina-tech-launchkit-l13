@php($money = fn ($p) => \App\Modules\Catalog\Support\Money::format($p))
<div class="table-responsive">
    <table class="table align-middle">
        <thead>
            <tr>
                <th>{{ __('Invoice') }}</th>
                <x-admin.datatable.th :table="$table" sort="sold">{{ __('Sold') }}</x-admin.datatable.th>
                <th>{{ __('Store / till') }}</th>
                <th>{{ __('Item') }}</th>
                <th class="text-end">{{ __('Qty') }}</th>
                <th class="text-end">{{ __('Charged') }}</th>
                <th class="text-end">{{ __('Price at that time') }}</th>
                <th class="text-end">{{ __('Difference') }}</th>
                <th>{{ __('Type') }}</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($table->rows as $line)
                @php($sale = $line->sale)
                @php($catalog = $line->catalog_price !== null ? (int) $line->catalog_price : (int) $line->list_price)
                @php($oldPrice = $line->catalog_price !== null && (int) $line->list_price !== (int) $line->catalog_price)
                @php($diff = (int) round(((int) $line->unit_price - $catalog) * (float) $line->quantity))
                <tr>
                    <td class="fw-semibold">@if ($sale)<a href="{{ route('admin.pos.sales.show', $sale) }}">{{ $sale->invoice_no }}</a>@endif</td>
                    <td class="small text-nowrap">{{ $sale?->sold_at?->timezone($sale->store?->timezone ?? config('app.timezone'))->format('d M Y H:i') }}</td>
                    <td class="small">{{ $sale?->store?->code }} · {{ $sale?->register?->code }}<div class="text-secondary">{{ $sale?->cashier?->name }}</div></td>
                    <td>{{ $line->name }}<div class="small text-secondary">{{ $line->sku }}</div></td>
                    <td class="text-end">{{ (float) $line->quantity + 0 }}</td>
                    <td class="text-end fw-semibold">{{ $money($line->unit_price) }}</td>
                    <td class="text-end">{{ $money($catalog) }}</td>
                    <td @class(['text-end fw-semibold', 'text-danger' => $diff < 0, 'text-success' => $diff > 0])>{{ $diff > 0 ? '+' : '' }}{{ $money($diff) }}</td>
                    <td>
                        @if ($oldPrice)<span class="badge text-bg-warning">{{ __('Old price') }}</span>@endif
                        @if ((int) $line->unit_price !== (int) $line->list_price)<span class="badge text-bg-info">{{ __('Changed at till') }}</span>@endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="99"><x-admin.empty icon="bi-tags" :message="$table->emptyMessage('price differences')" /></td></tr>
            @endforelse
        </tbody>
    </table>
</div>
<x-admin.datatable.footer :table="$table" label="lines" />
