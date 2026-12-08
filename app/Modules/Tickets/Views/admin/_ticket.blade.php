@php use App\Modules\Tickets\Models\Ticket; @endphp
<div class="p-4 border-bottom">
    <div class="d-flex flex-wrap justify-content-between gap-3">
        <div class="min-w-0">
            <div class="small text-secondary mb-1">
                {{ $ticket->reference() }} · <i class="bi {{ $ticket->channelIcon() }}"></i>
                {{ $ticket->channelLabel() }}@if ($ticket->integration)
                    {{ __('· via :account', ['account' => $ticket->integration->account]) }}@endif
                @if ($ticket->channel === 'chat')
                    · <span data-visitor-status>
                        @if ($ticket->visitorOnline())
                            <span class="text-success"><i class="bi bi-circle-fill" style="font-size: .5rem"></i>
                                {{ __('Visitor is in the chat') }}</span>
                        @else
                            {{ __('Visitor left :visitor_last_seen_at', ['visitor_last_seen_at' => $ticket->visitor_last_seen_at?->diffForHumans()]) }}
                        @endif
                    </span>
                    @if ($ticket->page) {{ __('· from') }}
                        <code>{{ $ticket->page }}</code>
                    @endif
                @endif
            </div>
            <h2 class="h5 fw-bold mb-1">{{ $ticket->subject }}</h2>
            <div class="small text-secondary">
                {{ $ticket->requester_name ?: __('Customer') }} · <a
                    href="mailto:{{ $ticket->requester_email }}">{{ $ticket->requester_email }}</a>
                @if ($ticket->requester_phone) · <a
                        href="tel:{{ $ticket->requester_phone }}">{{ $ticket->requester_phone }}</a>@endif
                {{ __('· opened :created_at', ['created_at' => $ticket->created_at->diffForHumans()]) }}
                @if ($ticket->first_response_at)
                    {{ __('· first reply after :first_response_at', ['first_response_at' => $ticket->created_at->diffForHumans($ticket->first_response_at, true)]) }}
                @endif
            </div>
        </div>
        @can('tickets.delete')
            <div><x-admin.delete-button :action="route('admin.tickets.destroy', $ticket)" confirm="Delete {{ $ticket->reference() }}?"
                    body="The conversation and its attachments are deleted." label="Delete" /></div>
        @endcan
    </div>

    @can('tickets.manage')
        <form method="POST" action="{{ route('admin.tickets.update', $ticket) }}" class="row g-2 mt-2" data-auto-submit>
            @csrf @method('PATCH')
            <div class="col-sm-4"><label class="form-label small mb-1" for="tStatus">{{ __('Status') }}</label>
                <select id="tStatus" name="status" class="form-select form-select-sm">
                    @foreach (Ticket::STATUSES as $k => $l)
                        <option value="{{ $k }}" @selected($ticket->status === $k)>{{ $l }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-sm-4"><label class="form-label small mb-1" for="tPriority">{{ __('Priority') }}</label>
                <select id="tPriority" name="priority" class="form-select form-select-sm">
                    @foreach (Ticket::PRIORITIES as $k => $l)
                        <option value="{{ $k }}" @selected($ticket->priority === $k)>{{ $l }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-sm-4"><label class="form-label small mb-1" for="tAssignee">{{ __('Assigned to') }}</label>
                <select id="tAssignee" name="assigned_to" class="form-select form-select-sm">
                    <option value="">{{ __('Unassigned') }}</option>
                    @foreach ($staff as $user)
                        <option value="{{ $user->id }}" @selected($ticket->assigned_to === $user->id)>
                            {{ $user->name }}{{ $user->id === auth()->id() ? __(' (me)') : '' }}</option>
                    @endforeach
                </select>
            </div>
            <noscript>
                <div class="col-12"><button class="btn btn-sm btn-outline-secondary">{{ __('Update') }}</button></div>
            </noscript>
        </form>
    @else
        <div class="mt-2 d-flex gap-2"><span
                class="badge badge-soft-{{ $ticket->statusColor() }}">{{ Ticket::STATUSES[$ticket->status] }}</span><span
                class="badge badge-soft-{{ $ticket->priorityColor() }}">{{ Ticket::PRIORITIES[$ticket->priority] }}</span><span
                class="badge badge-soft-secondary">{{ $ticket->assignee?->name ?? __('Unassigned') }}</span></div>
    @endcan
</div>

<div class="p-4 flex-fill d-flex flex-column gap-3 bg-body-tertiary" style="max-height: 70vh; overflow-y: auto"
    data-scroll-bottom
    @if ($ticket->channel === 'chat') data-live-thread="{{ route('admin.tickets.thread', $ticket) }}" data-live-key="{{ \App\Modules\Tickets\Controllers\Admin\TicketController::threadKey($ticket) }}" @if (\App\Modules\Tickets\Support\TicketRealtime::enabled()) data-live-channel="{{ \App\Modules\Tickets\Support\TicketRealtime::agentChannel($ticket->id) }}" @endif
    @endif>
    @include('tickets::admin._messages')
</div>

@can('tickets.reply')
    <div class="border-top p-3">
        <ul class="nav nav-tabs-soft mb-3" role="tablist">
            <li class="nav-item"><button class="nav-link py-1 active" data-bs-toggle="tab" data-bs-target="#replyPane"
                    type="button" role="tab"><i class="bi bi-reply me-1"></i> {{ __('Reply to customer') }}</button>
            </li>
            <li class="nav-item"><button class="nav-link py-1" data-bs-toggle="tab" data-bs-target="#notePane"
                    type="button" role="tab"><i class="bi bi-lock me-1"></i> {{ __('Internal note') }}</button></li>
        </ul>
        <div class="tab-content">
            <div class="tab-pane fade show active" id="replyPane" role="tabpanel">
                <form method="POST" action="{{ route('admin.tickets.reply', [$ticket] + request()->only('tab', 'q')) }}"
                    enctype="multipart/form-data" class="d-flex flex-column gap-2">
                    @csrf
                    @if ($ticket->channel === 'chat')
                        <div class="small text-secondary">
                            {{ __('Shows in the visitor\'s chat window while they\'re there') }}
                            @if (\App\Modules\Tickets\Support\ChatWidget::emailWhenAway())
                                {{ __('(otherwise emailed to :requester_email)', ['requester_email' => $ticket->requester_email]) }}
                            @endif
                        </div>
                    @else
                        <div class="small text-secondary">
                            {{ __('To :requester_email from :account', ['requester_email' => $ticket->requester_email, 'account' => $ticket->integration?->account ?? config('mail.from.address')]) }}
                            @if (!$ticket->integration)
                                <span
                                    class="text-warning">{{ __('(no mailbox: sent with the site\'s normal email)') }}</span>
                            @endif
                        </div>
                    @endif
                    <x-admin.form.editor name="body" required />
                    <div class="row g-2 align-items-end">
                        <div class="col-md-5"><input name="cc" class="form-control form-control-sm"
                                placeholder="{{ __('Cc (optional, comma separated)') }}" value="{{ old('cc') }}">
                        </div>
                        <div class="col-md-4"><input type="file" name="attachments[]" multiple
                                class="form-control form-control-sm" aria-label="{{ __('Attachments') }}"></div>
                        <div class="col-md-3"><select name="status" class="form-select form-select-sm"
                                aria-label="{{ __('Status after sending') }}">
                                <option value="pending" selected>{{ __('Send, waiting on customer') }}</option>
                                <option value="resolved">{{ __('Send and resolve') }}</option>
                                <option value="open">{{ __('Send, keep open') }}</option>
                            </select></div>
                    </div>
                    @error('attachments.*')
                        <div class="text-danger small">{{ $message }}</div>
                    @enderror
                    <div class="text-end"><button class="btn btn-primary"><i class="bi bi-send me-1"></i>
                            {{ __('Send reply') }}</button></div>
                </form>
            </div>
            <div class="tab-pane fade" id="notePane" role="tabpanel">
                <form method="POST" action="{{ route('admin.tickets.note', [$ticket] + request()->only('tab', 'q')) }}"
                    class="d-flex flex-column gap-2">
                    @csrf
                    <x-admin.form.textarea name="note" rows="3" :placeholder="__('Only your team sees this. The customer never gets it.')" required />
                    <div class="text-end"><button class="btn btn-warning"><i class="bi bi-lock me-1"></i>
                            {{ __('Add note') }}</button></div>
                </form>
            </div>
        </div>
    </div>
@endcan

@if ($history->isNotEmpty())
    <div class="border-top p-3 small">
        <div class="text-secondary mb-1">
            {{ __('Other tickets from :requester_email', ['requester_email' => $ticket->requester_email]) }}</div>
        @foreach ($history as $old)
            <a href="{{ route('admin.tickets.show', $old) }}" class="d-block text-truncate">{{ $old->reference() }}
                · {{ $old->subject }} <span
                    class="text-secondary">({{ \App\Modules\Tickets\Models\Ticket::STATUSES[$old->status] ?? $old->status }})</span></a>
        @endforeach
    </div>
@endif
