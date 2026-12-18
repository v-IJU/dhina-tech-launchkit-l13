@php($money = fn ($p) => \App\Modules\Catalog\Support\Money::format($p))
<div class="table-responsive">
    <table class="table align-middle">
        <thead>
            <tr>
                <x-admin.datatable.th :table="$table" sort="name">{{ __('Product') }}</x-admin.datatable.th>
                <th>{{ __('Category') }}</th>
                <th>{{ __('GST') }}</th>
                <th class="text-end">{{ __('Variants') }}</th>
                <th class="text-end">{{ __('Price') }}</th>
                <x-admin.datatable.th :table="$table" sort="is_active">{{ __('Status') }}</x-admin.datatable.th>
                <th class="text-end">{{ __('Actions') }}</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($table->rows as $product)
                @php($prices = $product->variants->pluck('price'))
                <tr>
                    <td class="fw-semibold">{{ $product->name }}
                        <div class="small text-secondary">{{ $product->variants->pluck('sku')->take(3)->implode(', ') }}{{ $product->variants_count > 3 ? '…' : '' }}</div>
                    </td>
                    <td>{{ $product->category?->name ?? '—' }}</td>
                    <td>{{ $product->taxRate?->percent() }}</td>
                    <td class="text-end">{{ $product->variants_count }}</td>
                    <td class="text-end text-nowrap">
                        {{ $prices->isEmpty() ? '—' : ($prices->min() === $prices->max() ? $money($prices->min()) : $money($prices->min()) . ' – ' . $money($prices->max())) }}
                    </td>
                    <td><x-admin.status-badge :status="(bool) $product->is_active" /></td>
                    <td class="text-end text-nowrap">
                        @can('catalog.edit')
                            <a href="{{ route('admin.catalog.products.edit', $product) }}" class="btn btn-sm btn-outline-secondary">{{ __('Edit') }}</a>
                        @endcan
                        @can('catalog.delete')
                            <form method="POST" action="{{ route('admin.catalog.products.destroy', $product) }}" class="d-inline">@csrf @method('DELETE')
                                <button class="btn btn-sm btn-outline-danger" data-confirm="{{ __('Delete this product and its variants? Past sales keep them.') }}">{{ __('Delete') }}</button>
                            </form>
                        @endcan
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="99"><x-admin.empty icon="bi-box-seam" :message="$table->emptyMessage('products')" /></td>
                </tr>
            @endforelse
        </tbody>
    </table>
</div>
<x-admin.datatable.footer :table="$table" label="products" />
