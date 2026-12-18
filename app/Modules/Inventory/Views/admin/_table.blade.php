<div class="table-responsive">
    <table class="table align-middle">
        <thead>
            <tr>
                <x-admin.datatable.th :table="$table" sort="product">{{ __('Product') }}</x-admin.datatable.th>
                <th>{{ __('SKU') }}</th>
                <th>{{ __('Store') }}</th>
                <x-admin.datatable.th :table="$table" sort="quantity" class="text-end">{{ __('In stock') }}</x-admin.datatable.th>
                <x-admin.datatable.th :table="$table" sort="updated">{{ __('Last change') }}</x-admin.datatable.th>
            </tr>
        </thead>
        <tbody>
            @forelse ($table->rows as $level)
                @php($qty = (float) $level->quantity)
                <tr>
                    <td class="fw-semibold">{{ $level->variant?->fullName() }}</td>
                    <td class="small">{{ $level->variant?->sku }}</td>
                    <td>{{ $level->store?->code }}</td>
                    <td @class(['text-end fw-semibold', 'text-danger' => $qty < 0, 'text-warning' => $qty >= 0 && $level->low_stock_at !== null && $qty <= (float) $level->low_stock_at])>{{ $qty + 0 }}</td>
                    <td class="small text-secondary text-nowrap">{{ $level->updated_at?->diffForHumans() }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="99"><x-admin.empty icon="bi-stack" :message="$table->emptyMessage('stock levels')" /></td>
                </tr>
            @endforelse
        </tbody>
    </table>
</div>
<x-admin.datatable.footer :table="$table" label="stock levels" />
