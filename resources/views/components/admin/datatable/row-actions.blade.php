@props(['table', 'slug', 'record', 'permission' => null, 'label' => 'item'])
@php
    // Text props are translated here, so every screen using this component is translated (lang/xx.json).
    foreach (['label'] as $__prop) {
        if (isset($$__prop) && is_string($$__prop) && $$__prop !== '') {
            $$__prop = trans_text($$__prop);
        }
    }
@endphp
{{--
    Standard action buttons for a row: Edit + Delete, or Restore + Delete forever in the trash.
    Extra buttons go in the slot (shown before Edit, outside the trash).

    <x-admin.datatable.row-actions :table="$table" slug="faqs" :record="$faq" label="FAQ" />
    Routes used: admin.{slug}.edit / destroy / restore / force-delete
--}}
@php $permission ??= $slug; @endphp
<td class="actions">
    @if ($table->inTrash())
        @can($permission . '.delete')
            <x-admin.restore-button :action="route('admin.' . $slug . '.restore', $record)" />
            <x-admin.delete-button :action="route('admin.' . $slug . '.force-delete', $record)" :confirm="__('Delete this :item forever?', ['item' => $label])" body="This cannot be undone."
                button="Delete forever" />
        @endcan
    @else
        {{ $slot }}
        @can($permission . '.edit')
            <a href="{{ route('admin.' . $slug . '.edit', $record) }}" class="btn btn-sm btn-icon btn-outline-secondary"
                aria-label="{{ __('Edit') }}" data-bs-toggle="tooltip" title="{{ __('Edit') }}"><i
                    class="bi bi-pencil"></i></a>
        @endcan
        @can($permission . '.delete')
            <x-admin.delete-button :action="route('admin.' . $slug . '.destroy', $record)" :confirm="__('Delete this :item?', ['item' => $label])" body="It goes to the Trash and can be restored." />
        @endcan
    @endif
</td>
