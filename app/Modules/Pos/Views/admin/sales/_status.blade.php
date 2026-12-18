@php($labels = ['completed' => [__('Completed'), 'success'], 'partly_returned' => [__('Partly returned'), 'warning'], 'returned' => [__('Returned'), 'secondary'], 'voided' => [__('Voided'), 'danger']])
<span class="badge text-bg-{{ $labels[$status][1] ?? 'light' }}">{{ $labels[$status][0] ?? $status }}</span>
