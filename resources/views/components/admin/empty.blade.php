@props(['icon' => 'bi-inbox', 'message' => 'Nothing here yet.'])
@php
    // Text props are translated here, so every screen using this component is translated (lang/xx.json).
    foreach (['message'] as $__prop) {
        if (isset($$__prop) && is_string($$__prop) && $$__prop !== '') {
            $$__prop = trans_text($$__prop);
        }
    }
@endphp
<div {{ $attributes->class(['empty-state']) }}>
    <i class="bi {{ $icon }}"></i>
    <div>{{ $message }}</div>
    @if (trim($slot))
        <div class="mt-3">{{ $slot }}</div>
    @endif
</div>
