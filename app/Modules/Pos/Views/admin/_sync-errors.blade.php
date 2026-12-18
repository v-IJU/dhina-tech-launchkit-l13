<div class="table-responsive">
    <table class="table align-middle">
        <thead>
            <tr>
                <x-admin.datatable.th :table="$table" sort="created_at">{{ __('When') }}</x-admin.datatable.th>
                <th>{{ __('Till') }}</th>
                <th>{{ __('Record') }}</th>
                <th>{{ __('Problem') }}</th>
                <th class="text-end">{{ __('Actions') }}</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($table->rows as $error)
                <tr @class(['text-secondary' => $error->resolved_at])>
                    <td class="small text-nowrap">{{ $error->created_at?->format('d M Y H:i') }}</td>
                    <td>{{ $error->register?->store?->code }} · {{ $error->register?->code }}</td>
                    <td class="small">{{ __(ucfirst($error->record_type)) }}<div class="text-secondary font-monospace">{{ \Illuminate\Support\Str::limit((string) $error->record_id, 13) }}</div></td>
                    <td class="small">{{ $error->error }}</td>
                    <td class="text-end">
                        <form method="POST" action="{{ route('admin.pos.sync-errors.resolve', $error) }}">@csrf @method('PATCH')
                            <button class="btn btn-sm btn-outline-secondary">{{ $error->resolved_at ? __('Open again') : __('Resolved') }}</button>
                        </form>
                    </td>
                </tr>
            @empty
                <tr><td colspan="99"><x-admin.empty icon="bi-check2-circle" :message="$table->emptyMessage('problems')" /></td></tr>
            @endforelse
        </tbody>
    </table>
</div>
<x-admin.datatable.footer :table="$table" label="problems" />
