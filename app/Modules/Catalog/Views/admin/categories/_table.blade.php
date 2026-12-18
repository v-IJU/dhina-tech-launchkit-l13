<div class="table-responsive">
    <table class="table align-middle">
        <thead>
            <tr>
                <x-admin.datatable.th :table="$table" sort="name">{{ __('Category') }}</x-admin.datatable.th>
                <th>{{ __('Parent') }}</th>
                <x-admin.datatable.th :table="$table" sort="sort_order">{{ __('Order on the till') }}</x-admin.datatable.th>
                <x-admin.datatable.th :table="$table" sort="is_active">{{ __('Status') }}</x-admin.datatable.th>
                <th class="text-end">{{ __('Actions') }}</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($table->rows as $category)
                <tr>
                    <td class="fw-semibold">
                        @if ($category->color)
                            <span class="d-inline-block rounded me-1 align-middle" style="width:.9rem;height:.9rem;background:{{ $category->color }}"></span>
                        @endif
                        {{ $category->name }}
                    </td>
                    <td>{{ $category->parent?->name ?? '—' }}</td>
                    <td>{{ $category->sort_order }}</td>
                    <td><x-admin.status-badge :status="(bool) $category->is_active" /></td>
                    <td class="text-end text-nowrap">
                        @can('catalog.edit')
                            <a href="{{ route('admin.catalog.categories.edit', $category) }}" class="btn btn-sm btn-outline-secondary">{{ __('Edit') }}</a>
                        @endcan
                        @can('catalog.delete')
                            <form method="POST" action="{{ route('admin.catalog.categories.destroy', $category) }}" class="d-inline">@csrf @method('DELETE')
                                <button class="btn btn-sm btn-outline-danger" data-confirm="{{ __('Delete this category?') }}">{{ __('Delete') }}</button>
                            </form>
                        @endcan
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="99"><x-admin.empty icon="bi-tags" :message="$table->emptyMessage('categories')" /></td>
                </tr>
            @endforelse
        </tbody>
    </table>
</div>
<x-admin.datatable.footer :table="$table" label="categories" />
