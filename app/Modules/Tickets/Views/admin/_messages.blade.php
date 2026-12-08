{{-- The conversation. Also returned by admin.tickets.thread for the live refresh of website chats. --}}
@foreach ($ticket->messages as $message)
    @if ($message->type === 'event')
        <div class="text-center small text-secondary"><i class="bi bi-arrow-left-right me-1"></i>{{ $message->body_text }}
            · {{ $message->created_at->diffForHumans() }}</div>
        @continue
    @endif
    @php
        $style = match ($message->type) {
            'customer' => 'bg-body border',
            'note' => 'border border-warning-subtle bg-warning-subtle',
            'auto' => 'border border-dashed bg-body text-secondary',
            default => 'border border-primary-subtle bg-primary-subtle',
        };
    @endphp
    <div @class([
        'rounded-3 p-3',
        $style,
        'ms-lg-5' => $message->type !== 'customer',
    ])>
        <div class="d-flex justify-content-between gap-2 small mb-2">
            <span class="fw-semibold">
                @if ($message->type === 'note')
                    <i class="bi bi-lock-fill text-warning me-1" title="{{ __('Internal note') }}"></i>
                @endif
                {{ $message->authorName() }}
                @if ($message->type === 'customer' && $message->from_name)
                    <span class="fw-normal text-secondary">&lt;{{ $message->from_email }}&gt;</span>
                @endif
                @if ($message->type === 'note')
                    <span class="fw-normal text-secondary"> {{ __('· internal note') }}</span>
                @endif
            </span>
            <span class="text-secondary text-nowrap"
                title="{{ $message->created_at->format('d M Y, H:i') }}">{{ $message->created_at->diffForHumans() }}</span>
        </div>
        @if ($message->cc)
            <div class="small text-secondary mb-2">{{ __('Cc: :cc', ['cc' => implode(', ', $message->cc)]) }}</div>
        @endif
        <div class="ticket-body text-break" style="line-height: 1.65">{!! $message->body_html !!}</div>
        @if ($message->quoted_html)
            <details class="mt-2">
                <summary class="small text-secondary">{{ __('Show earlier message') }}</summary>
                <div class="ticket-body text-secondary border-start ps-3 mt-2 small">{!! $message->quoted_html !!}</div>
            </details>
        @endif
        @if ($message->attachments->isNotEmpty())
            <div class="d-flex flex-wrap gap-2 mt-3">
                @foreach ($message->attachments as $file)
                    @continue($file->content_id && str_contains((string) $message->body_html, route('admin.tickets.attachment', $file)))
                    <a href="{{ route('admin.tickets.attachment', $file) }}" class="btn btn-sm btn-outline-secondary"
                        target="_blank" rel="noopener"><i
                            class="bi {{ $file->isImage() ? 'bi-image' : 'bi-paperclip' }} me-1"></i>{{ \Illuminate\Support\Str::limit($file->name, 40) }}
                        <span class="text-secondary">({{ $file->humanSize() }})</span></a>
                @endforeach
            </div>
        @endif
        @if ($message->isEmailed())
            <div class="small mt-2">
                @if ($message->delivery_status === 'chat')
                    <span class="text-success"><i class="bi bi-chat-dots"></i>
                        {{ $message->sent_at ? __('Seen in the chat') : __('Shown in the chat') }}</span>
                @elseif ($message->delivery_status === 'sent')
                    <span class="text-success"><i class="bi bi-check2-all"></i>
                        {{ __('Sent :sent_at', ['sent_at' => $message->sent_at?->diffForHumans()]) }}</span>
                @elseif ($message->delivery_status === 'failed')
                    <span class="text-danger"><i class="bi bi-exclamation-triangle"></i>
                        {{ __('Not sent: :delivery_error', ['delivery_error' => \Illuminate\Support\Str::limit((string) $message->delivery_error, 160)]) }}</span>
                    @can('tickets.reply')
                        <form method="POST" action="{{ route('admin.tickets.retry', [$ticket, $message]) }}"
                            class="d-inline">@csrf<button
                                class="btn btn-link btn-sm p-0 ms-2">{{ __('Try again') }}</button></form>
                    @endcan
                @else<span class="text-secondary"><i class="bi bi-clock"></i> {{ __('Sending…') }}</span>
                @endif
            </div>
        @endif
    </div>
@endforeach
