<div class="table-responsive">
    <table class="table align-middle">
        <thead>
            <tr>
                <x-admin.datatable.th :table="$table" sort="name">{{ __('Name') }}</x-admin.datatable.th>
                <x-admin.datatable.th :table="$table" sort="rate_bp">{{ __('Rate') }}</x-admin.datatable.th>
                <th>{{ __('Cess') }}</th>
                <th class="text-end">{{ __('Products') }}</th>
                <x-admin.datatable.th :table="$table" sort="is_active">{{ __('Status') }}</x-admin.datatable.th>
                <th class="text-end">{{ __('Actions') }}</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($table->rows as $rate)
                <tr>
                    <td class="fw-semibold">{{ $rate->name }}</td>
                    <td>{{ $rate->percent() }}</td>
                    <td>{{ $rate->cess_bp ? rtrim(rtrim(number_format($rate->cess_bp / 100, 2), '0'), '.') . '%' : '—' }}</td>
                    <td class="text-end">{{ $rate->products_count }}</td>
                    <td><x-admin.status-badge :status="(bool) $rate->is_active" /></td>
                    <td class="text-end text-nowrap">
                        @can('catalog.edit')
                            <a href="{{ route('admin.catalog.tax-rates.edit', $rate) }}" class="btn btn-sm btn-outline-secondary">{{ __('Edit') }}</a>
                        @endcan
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="99"><x-admin.empty icon="bi-percent" :message="$table->emptyMessage('rates')" /></td>
                </tr>
            @endforelse
        </tbody>
    </table>
</div>
<x-admin.datatable.footer :table="$table" label="rates" />
