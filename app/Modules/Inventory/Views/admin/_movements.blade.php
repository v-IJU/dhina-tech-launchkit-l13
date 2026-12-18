<div class="table-responsive">
    <table class="table align-middle">
        <thead>
            <tr>
                <x-admin.datatable.th :table="$table" sort="occurred_at">{{ __('When') }}</x-admin.datatable.th>
                <th>{{ __('Product') }}</th>
                <th>{{ __('Store') }}</th>
                <th>{{ __('Reason') }}</th>
                <x-admin.datatable.th :table="$table" sort="qty_change" class="text-end">{{ __('Change') }}</x-admin.datatable.th>
                <th>{{ __('By') }}</th>
                <th>{{ __('Note') }}</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($table->rows as $move)
                @php($qty = (float) $move->qty_change)
                <tr>
                    <td class="small text-nowrap">{{ $move->occurred_at?->format('d M Y H:i') }}</td>
                    <td>{{ $move->variant?->fullName() }}<div class="small text-secondary">{{ $move->variant?->sku }}</div></td>
                    <td>{{ $move->store?->code }}</td>
                    <td><span class="badge text-bg-light">{{ __(ucfirst(str_replace('_', ' ', $move->reason))) }}</span></td>
                    <td @class(['text-end fw-semibold', 'text-danger' => $qty < 0, 'text-success' => $qty > 0])>{{ ($qty > 0 ? '+' : '') . ($qty + 0) }}</td>
                    <td class="small">{{ $move->user?->name ?? '—' }}</td>
                    <td class="small text-secondary">{{ $move->note }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="99"><x-admin.empty icon="bi-clock-history" :message="$table->emptyMessage('movements')" /></td>
                </tr>
            @endforelse
        </tbody>
    </table>
</div>
<x-admin.datatable.footer :table="$table" label="movements" />
