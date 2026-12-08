@props(['table', 'label' => 'entries'])
@php
    // Text props are translated here, so every screen using this component is translated (lang/xx.json).
    foreach (['label'] as $__prop) {
        if (isset($$__prop) && is_string($$__prop) && $$__prop !== '') {
            $$__prop = trans_text($$__prop);
        }
    }
@endphp
{{-- Footer: "Show [25] per page", "Showing 1–25 of 140", page links. Lives inside the table partial. --}}
@php $rows = $table->rows; @endphp
<div class="card-footer datatable-footer d-flex flex-wrap justify-content-between align-items-center gap-3">
    <div class="d-flex align-items-center gap-3 text-secondary small">
        <label class="d-flex align-items-center gap-2 mb-0">
            {{ __('Show') }}
            <select class="form-select form-select-sm" style="width: auto" data-datatable-per-page
                aria-label="{{ __('Rows per page') }}">
                @foreach ($table->perPageOptions() as $n)
                    <option value="{{ $table->url(['per_page' => $n, 'page' => null]) }}" @selected($table->currentPerPage() === $n)>
                        {{ $n }}</option>
                @endforeach
            </select>
        </label>
        <span>
            @if ($rows->total())
                {{ __('Showing :from–:to of :total :items', ['from' => number_format($rows->firstItem()), 'to' => number_format($rows->lastItem()), 'total' => number_format($rows->total()), 'items' => $label]) }}
            @else
                {{ __('No :items', ['items' => $label]) }}
            @endif
        </span>
    </div>
    @if ($rows->hasPages())
        <div data-datatable-pages>{{ $rows->onEachSide(1)->links() }}</div>
    @endif
</div>
