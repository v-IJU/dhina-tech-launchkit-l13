<div class="table-responsive">
    <table class="table align-middle">
        <thead>
            <tr>
                <x-admin.datatable.th :table="$table" sort="code">{{ __('Code') }}</x-admin.datatable.th>
                <x-admin.datatable.th :table="$table" sort="name">{{ __('Store') }}</x-admin.datatable.th>
                <th>{{ __('GSTIN') }}</th>
                <th class="text-end">{{ __('Tills') }}</th>
                <th class="text-end">{{ __('Staff') }}</th>
                <x-admin.datatable.th :table="$table" sort="is_active">{{ __('Status') }}</x-admin.datatable.th>
                <th class="text-end">{{ __('Actions') }}</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($table->rows as $store)
                <tr>
                    <td class="fw-semibold">{{ $store->code }}</td>
                    <td>{{ $store->name }}<div class="small text-secondary">{{ $store->address }}</div></td>
                    <td class="text-nowrap">{{ $store->gstin ?: '—' }}</td>
                    <td class="text-end">{{ $store->registers_count }}</td>
                    <td class="text-end">{{ $store->users_count }}</td>
                    <td><x-admin.status-badge :status="(bool) $store->is_active" /></td>
                    <td class="text-end text-nowrap">
                        @can('stores.edit')
                            <a href="{{ route('admin.stores.edit', $store) }}" class="btn btn-sm btn-outline-secondary">{{ __('Open') }}</a>
                        @endcan
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="99"><x-admin.empty icon="bi-shop" :message="$table->emptyMessage('stores')" /></td>
                </tr>
            @endforelse
        </tbody>
    </table>
</div>
<x-admin.datatable.footer :table="$table" label="stores" />
