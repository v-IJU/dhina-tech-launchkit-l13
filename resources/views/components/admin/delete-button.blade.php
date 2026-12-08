@props([
    'action',
    'confirm' => 'Delete this item?',
    'body' => 'This action cannot be undone.',
    'label' => null,
    'button' => 'Delete',
])
@php
    // Text props are translated here, so every screen using this component is translated (lang/xx.json).
    foreach (['confirm', 'body', 'label', 'button'] as $__prop) {
        if (isset($$__prop) && is_string($$__prop) && $$__prop !== '') {
            $$__prop = trans_text($$__prop);
        }
    }
@endphp
{{-- Delete with a confirmation dialog. --}}
<form method="POST" action="{{ $action }}" class="d-inline" data-confirm="{{ $confirm }}"
    data-confirm-body="{{ $body }}" data-confirm-button="{{ $button }}">
    @csrf
    @method('DELETE')
    @if ($label)
        <button {{ $attributes->class(['btn btn-sm btn-outline-danger']) }}>{{ $label }}</button>
    @else
        <button {{ $attributes->class(['btn btn-sm btn-icon btn-outline-danger']) }} aria-label="{{ __('Delete') }}"
            data-bs-toggle="tooltip" title="{{ __('Delete') }}"><i class="bi bi-trash"></i></button>
    @endif
</form>
