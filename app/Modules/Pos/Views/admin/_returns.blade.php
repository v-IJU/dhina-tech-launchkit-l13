@php($money = fn ($p) => \App\Modules\Catalog\Support\Money::format($p))
<div class="table-responsive">
    <table class="table align-middle">
        <thead>
            <tr>
                <th>{{ __('Credit note') }}</th>
                <x-admin.datatable.th :table="$table" sort="returned_at">{{ __('Returned') }}</x-admin.datatable.th>
                <th>{{ __('Original invoice') }}</th>
                <th>{{ __('Reason') }}</th>
                <th>{{ __('Refund') }}</th>
                <x-admin.datatable.th :table="$table" sort="total" class="text-end">{{ __('Amount') }}</x-admin.datatable.th>
            </tr>
        </thead>
        <tbody>
            @forelse ($table->rows as $return)
                <tr>
                    <td class="fw-semibold">{{ $return->credit_note_no }}</td>
                    <td class="small text-nowrap">{{ $return->returned_at?->timezone($return->store?->timezone ?? config('app.timezone'))->format('d M Y H:i') }}</td>
                    <td>@if ($return->sale)<a href="{{ route('admin.pos.sales.show', $return->sale) }}">{{ $return->sale->invoice_no }}</a>@endif</td>
                    <td class="small">{{ $return->reason }}</td>
                    <td class="small">{{ __(ucfirst(str_replace('_', ' ', $return->refund_method))) }}</td>
                    <td class="text-end fw-semibold">{{ $money($return->total) }}</td>
                </tr>
            @empty
                <tr><td colspan="99"><x-admin.empty icon="bi-arrow-counterclockwise" :message="$table->emptyMessage('returns')" /></td></tr>
            @endforelse
        </tbody>
    </table>
</div>
<x-admin.datatable.footer :table="$table" label="returns" />
