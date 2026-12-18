@php($money = fn ($p) => \App\Modules\Catalog\Support\Money::format($p))
<div class="table-responsive">
    <table class="table align-middle">
        <thead>
            <tr>
                <x-admin.datatable.th :table="$table" sort="invoice_no">{{ __('Invoice') }}</x-admin.datatable.th>
                <x-admin.datatable.th :table="$table" sort="sold_at">{{ __('Sold') }}</x-admin.datatable.th>
                <th>{{ __('Store / till') }}</th>
                <th>{{ __('Cashier') }}</th>
                <th>{{ __('Customer') }}</th>
                <th class="text-end">{{ __('Items') }}</th>
                <x-admin.datatable.th :table="$table" sort="total" class="text-end">{{ __('Total') }}</x-admin.datatable.th>
                <th>{{ __('Status') }}</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($table->rows as $sale)
                <tr>
                    <td class="fw-semibold"><a href="{{ route('admin.pos.sales.show', $sale) }}">{{ $sale->invoice_no }}</a></td>
                    <td class="small text-nowrap">{{ $sale->sold_at?->timezone($sale->store?->timezone ?? config('app.timezone'))->format('d M Y H:i') }}</td>
                    <td>{{ $sale->store?->code }} · {{ $sale->register?->code }}</td>
                    <td class="small">{{ $sale->cashier?->name }}</td>
                    <td class="small">{{ $sale->customer?->name ?? '—' }}</td>
                    <td class="text-end">{{ $sale->lines_count }}</td>
                    <td class="text-end fw-semibold text-nowrap">{{ $money($sale->total) }}</td>
                    <td>@include('pos::admin.sales._status', ['status' => $sale->status])</td>
                </tr>
            @empty
                <tr>
                    <td colspan="99"><x-admin.empty icon="bi-receipt" :message="$table->emptyMessage('sales')" /></td>
                </tr>
            @endforelse
        </tbody>
    </table>
</div>
<x-admin.datatable.footer :table="$table" label="sales" />
