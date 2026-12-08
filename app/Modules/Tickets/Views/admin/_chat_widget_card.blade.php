{{-- Integrations page: Website chat card (Tickets module). --}}
@php
    $on = \App\Modules\Tickets\Support\ChatWidget::enabled();
    $assign = (string) setting('chat_widget_assign_to');
    $mailboxes = \App\Modules\Tickets\Controllers\Admin\ChatWidgetController::mailboxes();
@endphp
<div class="card mb-4">
    <div class="card-body">
        <div class="d-flex flex-wrap align-items-center gap-3">
            <span class="d-inline-flex align-items-center justify-content-center rounded-3 bg-body-tertiary"
                style="width: 44px; height: 44px"><i class="bi bi-chat-dots fs-4"></i></span>
            <div class="flex-fill">
                <h2 class="h6 fw-bold mb-0">{{ __('Website chat') }} <span
                        class="badge badge-soft-{{ $on ? 'success' : 'secondary' }} ms-1">{{ $on ? __('On') : __('Off') }}</span>
                </h2>
                <small
                    class="text-secondary">{{ __('A chat bubble on your website. Each chat becomes a ticket; replies show in the chat, or go by email if the visitor has left. Nothing to connect, no approvals.') }}</small>
            </div>
            @can('integrations.manage')
                <a class="btn btn-sm btn-outline-primary" href="{{ route('admin.tickets.bot') }}"><i
                        class="bi bi-robot me-1"></i> {{ __('Bot') }}</a>
                <button class="btn btn-sm btn-outline-primary" type="button" data-bs-toggle="collapse"
                    data-bs-target="#chatWidget"><i class="bi bi-sliders me-1"></i> {{ __('Set up') }}</button>
            @endcan
        </div>

        @can('integrations.manage')
            <div class="collapse {{ $errors->hasAny(['chat_widget_title', 'chat_widget_greeting', 'chat_widget_color', 'chat_widget_assign_to', 'chat_widget_mailbox']) ? 'show' : '' }}"
                id="chatWidget">
                <form method="POST" action="{{ route('admin.tickets.chat-widget') }}" class="row g-3 mt-2 pt-3 border-top">
                    @csrf @method('PATCH')
                    <div class="col-12"><x-admin.form.checkbox name="chat_widget_enabled"
                            label="Show the chat bubble on the website" :checked="(bool) setting('chat_widget_enabled', false)" /></div>
                    <div class="col-md-4"><x-admin.form.input name="chat_widget_title" label="Title" :value="setting('chat_widget_title')"
                            :placeholder="__('Chat with us')" maxlength="60" /></div>
                    <div class="col-md-2"><x-admin.form.input name="chat_widget_color" type="color" label="Colour"
                            :value="setting('chat_widget_color') ?: setting('brand_color', '#2563eb')" class="form-control-color w-100" /></div>
                    <div class="col-md-6">
                        <label class="form-label" for="cwAssign">{{ __('New chats go to') }}</label>
                        <select id="cwAssign" name="chat_widget_assign_to" class="form-select">
                            <option value="">{{ __('Nobody (unassigned, everyone is notified)') }}</option>
                            @if ($ticketRoles->isNotEmpty())
                                <optgroup label="Share between a role (fewest open tickets first)">
                                    @foreach ($ticketRoles as $role)
                                        <option value="role:{{ $role->name }}" @selected($assign === 'role:' . $role->name)>
                                            {{ __('Role: :name', ['name' => \Illuminate\Support\Str::headline($role->name)]) }}
                                        </option>
                                    @endforeach
                                </optgroup>
                            @endif
                            <optgroup label="One person">
                                @foreach ($staff as $user)
                                    <option value="{{ $user->id }}" @selected($assign === (string) $user->id)>{{ $user->name }}
                                    </option>
                                @endforeach
                            </optgroup>
                        </select>
                    </div>
                    <div class="col-md-6"><x-admin.form.input name="chat_widget_reply_time"
                            label="Reply time shown to visitors" :value="setting('chat_widget_reply_time')" :placeholder="__('We usually reply within an hour')" maxlength="80"
                            hint="Shown on the “talk to a person” form, so visitors know what to expect. Empty = not shown." />
                    </div>
                    <div class="col-12"><x-admin.form.textarea name="chat_widget_greeting" label="Greeting" rows="2"
                            :value="setting('chat_widget_greeting')" :placeholder="__(
                                'Hi! 👋 How can we help? Leave your message and email: we\'ll reply here, or by email if you\'ve left.',
                            )" />
                    </div>
                    <div class="col-md-6">
                        <x-admin.form.select name="chat_widget_mailbox" label="Send emails from" :options="$mailboxes
                            ->mapWithKeys(fn($m) => [$m->id => $m->name . ' (' . $m->account . ')'])
                            ->all()"
                            placeholder="Site's normal email (MAIL_* in .env)" :value="setting('chat_widget_mailbox')"
                            hint="Pick a connected mailbox so the visitor's email replies come back into the same ticket." />
                    </div>
                    <div class="col-md-6 d-flex align-items-end"><x-admin.form.checkbox name="chat_widget_email_away"
                            label="Email our replies when the visitor has left the chat" :checked="(bool) setting('chat_widget_email_away', true)" /></div>
                    <div class="col-12 d-flex flex-wrap align-items-center gap-3">
                        <button class="btn btn-primary">{{ __('Save') }}</button>
                        <small class="text-secondary">{{ __('Separate website (Next.js…)? Add') }} <code
                                class="user-select-all">&lt;script src="{{ route('chat-widget.js') }}"
                                defer&gt;&lt;/script&gt;</code> {{ __('to it, and its domain to') }}
                            <code>CORS_ALLOWED_ORIGINS</code>.</small>
                    </div>
                </form>
            </div>
        @endcan
    </div>
</div>
