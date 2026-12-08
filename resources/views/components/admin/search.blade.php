@props(['placeholder' => 'Search…', 'name' => 'q'])
@php
    // Text props are translated here, so every screen using this component is translated (lang/xx.json).
    foreach (['placeholder'] as $__prop) {
        if (isset($$__prop) && is_string($$__prop) && $$__prop !== '') {
            $$__prop = trans_text($$__prop);
        }
    }
@endphp
<div {{ $attributes->class(['position-relative']) }}>
    <label for="search_{{ $name }}" class="visually-hidden">{{ $placeholder }}</label>
    <i class="bi bi-search position-absolute text-secondary" style="left: 12px; top: 11px"></i>
    <input type="search" id="search_{{ $name }}" name="{{ $name }}" value="{{ request($name) }}"
        class="form-control ps-5" placeholder="{{ $placeholder }}">
</div>
