@php($money = fn ($p) => \App\Modules\Catalog\Support\Money::format($p))
<div class="table-responsive">
    <table class="table align-middle">
        <thead>
            <tr>
                <x-admin.datatable.th :table="$table" sort="opened_at">{{ __('Opened') }}</x-admin.datatable.th>
                <th>{{ __('Closed') }}</th>
                <th>{{ __('Store / till') }}</th>
                <th>{{ __('Cashier') }}</th>
                <th class="text-end">{{ __('Sales') }}</th>
                <th class="text-end">{{ __('Float') }}</th>
                <th class="text-end">{{ __('Expected cash') }}</th>
                <th class="text-end">{{ __('Counted') }}</th>
                <x-admin.datatable.th :table="$table" sort="difference" class="text-end">{{ __('Difference') }}</x-admin.datatable.th>
            </tr>
        </thead>
        <tbody>
            @forelse ($table->rows as $shift)
                @php($tz = $shift->store?->timezone ?? config('app.timezone'))
                <tr>
                    <td class="small text-nowrap">{{ $shift->opened_at?->timezone($tz)->format('d M Y H:i') }}</td>
                    <td class="small text-nowrap">{{ $shift->closed_at ? $shift->closed_at->timezone($tz)->format('d M H:i') : __('Open') }}</td>
                    <td>{{ $shift->store?->code }} · {{ $shift->register?->code }}</td>
                    <td class="small">{{ $shift->openedBy?->name }}</td>
                    <td class="text-end">{{ $shift->sales_count }}</td>
                    <td class="text-end">{{ $money($shift->opening_float) }}</td>
                    <td class="text-end">{{ $money($shift->expected_cash) }}</td>
                    <td class="text-end">{{ $money($shift->counted_cash) }}</td>
                    <td @class(['text-end fw-semibold', 'text-danger' => $shift->difference !== null && $shift->difference !== 0])>{{ $money($shift->difference) }}</td>
                </tr>
            @empty
                <tr><td colspan="99"><x-admin.empty icon="bi-clock" :message="$table->emptyMessage('shifts')" /></td></tr>
            @endforelse
        </tbody>
    </table>
</div>
<x-admin.datatable.footer :table="$table" label="shifts" />
