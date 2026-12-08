{{-- The ticket list (also sent by the live refresh, TicketController::list). --}}
<div class="list-group list-group-flush flex-fill">
    @forelse ($tickets as $ticket)
        <a href="{{ route('admin.tickets.show', [$ticket, 'tab' => $tab, 'q' => request('q')]) }}"
            @class([
                'list-group-item list-group-item-action py-3',
                'bg-primary-subtle' => $selected?->is($ticket),
            ])>
            <div class="d-flex justify-content-between gap-2">
                <span @class(['text-truncate', 'fw-bold' => $ticket->is_unread])>{{ $ticket->requester_name ?: $ticket->requester_email }}</span>
                <small
                    class="text-secondary text-nowrap">{{ $ticket->last_activity_at?->diffForHumans(short: true) }}</small>
            </div>
            <div @class(['small text-truncate', 'fw-semibold' => $ticket->is_unread])>
                @if ($ticket->is_unread)
                    <span class="badge bg-primary rounded-pill me-1" style="font-size: .6rem">{{ __('NEW') }}</span>
                @endif
                {{ $ticket->subject }}
            </div>
            <div class="d-flex align-items-center gap-2 mt-1 small">
                <span class="text-secondary"><i class="bi {{ $ticket->channelIcon() }}"
                        title="{{ $ticket->channelLabel() }}"></i> {{ $ticket->reference() }}</span>
                @if ($ticket->visitorOnline())
                    <span class="badge badge-soft-success" title="{{ __('Visitor is in the chat now') }}"><i
                            class="bi bi-circle-fill" style="font-size: .45rem"></i> {{ __('Live') }}</span>
                @endif
                <span
                    class="badge badge-soft-{{ $ticket->statusColor() }}">{{ \App\Modules\Tickets\Models\Ticket::STATUSES[$ticket->status] ?? $ticket->status }}</span>
                @if (in_array($ticket->priority, ['high', 'urgent'], true))
                    <span
                        class="badge badge-soft-{{ $ticket->priorityColor() }}">{{ ucfirst($ticket->priority) }}</span>
                @endif
                <span
                    class="ms-auto text-secondary text-truncate">{{ $ticket->assignee?->name ?? __('Unassigned') }}</span>
            </div>
        </a>
    @empty
        <x-admin.empty icon="bi-ticket-detailed" :message="$tab === 'open' ? 'No open tickets. Nice!' : 'No tickets here.'" />
    @endforelse
</div>
@if ($tickets->hasPages())
    <div class="p-2 border-top">{{ $tickets->links() }}</div>
@endif
