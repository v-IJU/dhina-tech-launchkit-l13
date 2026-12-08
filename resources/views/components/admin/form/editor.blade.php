@props(['name', 'label' => null, 'value' => null, 'required' => false, 'hint' => null, 'id' => null])
@php
    // Text props are translated here, so every screen using this component is translated (lang/xx.json).
    foreach (['label', 'hint'] as $__prop) {
        if (isset($$__prop) && is_string($$__prop) && $$__prop !== '') {
            $$__prop = trans_text($$__prop);
        }
    }
@endphp
{{-- Rich text editor (Trix). HTML is cleaned with HTML Purifier on save. --}}
@php
    $id = $id ?? 'f_' . str_replace(['[', ']', '.'], '_', $name);
    $key = str_replace(['[', ']'], ['.', ''], $name);
@endphp
<div {{ $attributes->only('class') }}>
    @if ($label)
        <label for="{{ $id }}" @class(['form-label', 'required' => $required])>{{ $label }}</label>
    @endif
    <input type="hidden" name="{{ $name }}" id="{{ $id }}" value="{{ old($key, $value) }}">
    <trix-editor input="{{ $id }}" @class([
        'form-control trix-content',
        'is-invalid' => $errors->has($key),
    ]) aria-label="{{ $label }}"></trix-editor>
    @error($key)
        <div class="invalid-feedback d-block">{{ $message }}</div>
    @enderror
    @if ($hint)
        <div class="form-text">{!! $hint !!}</div>
    @endif
</div>
