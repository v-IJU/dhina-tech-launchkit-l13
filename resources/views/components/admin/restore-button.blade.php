@props(['action', 'label' => null])
@php
    // Text props are translated here, so every screen using this component is translated (lang/xx.json).
    foreach (['label'] as $__prop) {
        if (isset($$__prop) && is_string($$__prop) && $$__prop !== '') {
            $$__prop = trans_text($$__prop);
        }
    }
@endphp
{{-- Restore a soft-deleted row from the trash. --}}
<form method="POST" action="{{ $action }}" class="d-inline">
    @csrf
    @method('PATCH')
    @if ($label)
        <button {{ $attributes->class(['btn btn-sm btn-outline-success']) }}>{{ $label }}</button>
    @else
        <button {{ $attributes->class(['btn btn-sm btn-icon btn-outline-success']) }} aria-label="{{ __('Restore') }}"
            data-bs-toggle="tooltip" title="{{ __('Restore') }}"><i class="bi bi-arrow-counterclockwise"></i></button>
    @endif
</form>
