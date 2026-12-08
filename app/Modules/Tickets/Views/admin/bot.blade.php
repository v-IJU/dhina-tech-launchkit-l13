{{-- Integrations › Website chat › Bot: the menu builder (WEBSITE_CHAT.md §11). --}}
@extends('layouts.admin')

@php
    $types = \App\Modules\Tickets\Models\ChatBotNode::TYPES;
    $icons = [
        'answer' => 'chat-left-text',
        'menu' => 'list-nested',
        'faq_group' => 'question-circle',
        'faq_search' => 'search',
        'link' => 'box-arrow-up-right',
        'form' => 'ui-checks',
        'webhook' => 'plug',
        'action' => 'gear',
        'handoff' => 'person',
    ];
    // What each button type is for, in plain words (guide + editor help).
    $help = [
        'answer' => [
            'Shows a fixed reply.',
            'Opening hours, address, delivery charges, a short policy.',
            'Opening hours',
            'We are open Mon–Sat, 9:30am–6:30pm.',
        ],
        'menu' => [
            'Groups related buttons, like a folder. Add the sub-buttons after saving.',
            '"Fees" opening [Due dates] [Pay online] [Scholarships].',
            'Fees',
            'What would you like to know about fees?',
        ],
        'faq_group' => [
            'Lists the questions of one FAQ group as buttons. Answers come from FAQs, so you edit them in one place.',
            '"Returns" listing every Returns FAQ.',
            'Returns',
            'Common questions about Returns:',
        ],
        'faq_search' => [
            'Lets the visitor type a question. The bot finds the best FAQ answer.',
            '"Ask a question": the visitor types "refund how long?".',
            'Ask a question',
            "Type your question below and I'll look for an answer.",
        ],
        'link' => [
            'Opens a page, starts a call or an email.',
            'Size chart, Pay fees online, Call us (tel:+91…).',
            'Pay online',
            'You can pay securely on our payment page.',
        ],
        'form' => [
            'Asks a few questions, then creates a ticket for your team with the answers.',
            'Request a callback, Get a quote, Book a visit.',
            'Request a callback',
            "Leave your number and we'll call you back.",
        ],
        'webhook' => [
            'Gets a live answer from another system (order software, ERP). A developer sets up the URL once.',
            '"Where is my order?" asking the order number.',
            'Where is my order?',
            'Please enter your order number.',
        ],
        'action' => [
            'Gets live data from this app, using a lookup your developer added.',
            '"Check my request": number + email → status.',
            'Check my request',
            'I can check that for you.',
        ],
        'handoff' => [
            'Opens the "talk to our team" form. It is already under every menu: add it only to put it somewhere specific.',
            'Inside "Admissions": "Talk to the admissions office".',
            'Talk to admissions',
            'Sure! Leave your details and our team will reply.',
        ],
    ];
    $q = fn(array $extra = []) => array_filter(['context' => $context] + $extra, fn($v) => $v !== null && $v !== '');
    $counts = $insights['counts'];
    $type = old('type', $form?->type ?? 'answer');
    $empty = ($tree[0] ?? collect())->isEmpty();
    $color = setting('chat_widget_color') ?: setting('brand_color', '#2563eb');
@endphp

@section('content')
    <x-admin.page-header title="Chat bot" :breadcrumbs="['Main', 'Integrations', 'Website chat', 'Bot']">
        <button class="btn btn-outline-secondary btn-sm" type="button" data-bs-toggle="collapse" data-bs-target="#botGuide"><i
                class="bi bi-book me-1"></i> {{ __('How it works') }}</button>
        <a href="{{ route('admin.integrations.index') }}" class="btn btn-outline-secondary btn-sm"><i
                class="bi bi-arrow-left me-1"></i> {{ __('Integrations') }}</a>
    </x-admin.page-header>

    {{-- Guide: open until the first buttons exist --}}
    <div class="collapse {{ $empty && !$form ? 'show' : '' }}" id="botGuide">
        <div class="card mb-4 border-primary-subtle">
            <div class="card-body">
                <div class="d-flex align-items-start mb-3">
                    <h2 class="h5 fw-bold mb-0 me-auto"><i
                            class="bi bi-robot me-2 text-primary"></i>{{ __('How the chat bot works') }}
                    </h2>
                    <button type="button" class="btn-close" data-bs-toggle="collapse" data-bs-target="#botGuide"
                        aria-label="{{ __('Hide') }}"></button>
                </div>
                <p class="text-secondary mb-4">{!! __(
                    'When a visitor opens the chat bubble, the bot answers first with buttons and your FAQs. If it can\'t help, <b>"Talk to a person"</b> is always there: it creates a ticket for your team with the whole bot conversation. So the bot saves your team time, and never blocks a customer.',
                ) !!}</p>

                <div class="row g-3 mb-4">
                    @foreach ([['1', 'Start the menu', 'Pick a <b>Quick start</b> (below) or click <b>+ Button</b>. No buttons at all? The bot uses your FAQ groups.'], ['2', 'Write the answers', 'Click a button in the menu to edit its text. Use <b>Open more buttons</b> to make a sub-menu.'], ['3', 'Try it', 'The <b>Live preview</b> on the right is the real bot: click through it like a visitor.'], ['4', 'Improve weekly', '<b>Insights</b> shows what visitors asked that the bot couldn\'t answer. Click <b>Add FAQ</b> to fix it.']] as [$n, $title, $text])
                        <div class="col-md-6 col-xl-3">
                            <div class="d-flex gap-2 h-100 p-3 rounded-3 bg-body-tertiary">
                                <span class="badge rounded-pill text-bg-primary align-self-start">{{ $n }}</span>
                                <div>
                                    <div class="fw-semibold">{{ $title }}</div><small
                                        class="text-secondary">{!! $text !!}</small>
                                </div>
                            </div>
                        </div>
                    @endforeach
                </div>

                <h3 class="h6 fw-bold">{{ __('What each button can do') }}</h3>
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-2">
                        <thead>
                            <tr>
                                <th>{{ __('Button type') }}</th>
                                <th>{{ __('What it does') }}</th>
                                <th>{{ __('Use it for') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($types as $key => $label)
                                <tr>
                                    <td class="text-nowrap"><i class="bi bi-{{ $icons[$key] }} me-1 text-secondary"></i>
                                        {{ $label }}</td>
                                    <td class="small">{{ $help[$key][0] }}</td>
                                    <td class="small text-secondary">{{ $help[$key][1] }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <small class="text-secondary">{!! __(
                    'Different menu on a page (a school, a branch)? Use <b>Start a context menu</b> under the menu. The visitor can always go back with <b>↩ Main menu</b>.',
                ) !!}</small>
            </div>
        </div>
    </div>

    <div class="row g-4">
        <div class="col-xl-7">
            {{-- Settings --}}
            <form method="POST" action="{{ route('admin.tickets.bot.settings') }}" class="card mb-4">
                @csrf @method('PATCH')
                <div class="card-body row g-3 align-items-end">
                    <div class="col-md-6"><x-admin.form.checkbox name="chat_bot_enabled"
                            label="Bot answers first (buttons + FAQ search)" :checked="(bool) setting('chat_bot_enabled', true)" /></div>
                    <div class="col-md-4"><x-admin.form.input name="chat_bot_name" label="Bot name" :value="setting('chat_bot_name')"
                            :placeholder="__('Assistant')" maxlength="40" /></div>
                    <div class="col-md-2"><button class="btn btn-primary w-100">{{ __('Save') }}</button></div>
                    @unless (\App\Modules\Tickets\Support\ChatWidget::enabled())
                        <div class="col-12">
                            <div class="alert alert-warning py-2 mb-0 small">
                                {{ __('The chat bubble is off, so visitors don\'t see the bot yet. Turn it on in') }} <a
                                    href="{{ route('admin.integrations.index') }}">{{ __('Integrations › Website chat › Set up') }}</a>{{ __('. You can still build and try it here.') }}
                            </div>
                        </div>
                    @endunless
                </div>
            </form>

            {{-- Menu tree --}}
            <div class="card mb-4">
                <div class="card-header d-flex flex-wrap align-items-center gap-2">
                    <h2 class="h6 fw-bold mb-0 me-auto">{{ __('Menu') }}</h2>
                    <form method="GET" data-auto-submit>
                        <select name="context" class="form-select form-select-sm" style="min-width: 180px">
                            <option value="">{{ __('Default menu (every page)') }}</option>
                            @foreach ($contexts as $c)
                                <option value="{{ $c }}" @selected($context === $c)>
                                    {{ __('Context: :c', ['c' => $c]) }}</option>
                            @endforeach
                        </select>
                    </form>
                    <a href="{{ route('admin.tickets.bot', $q(['add' => 0])) }}#editor" class="btn btn-sm btn-primary"><i
                            class="bi bi-plus-lg me-1"></i> {{ __('Button') }}</a>
                </div>
                <div class="card-body">
                    @if ($context)
                        <p class="small text-secondary">{{ __('Shown where the script tag has') }}
                            <code>data-context="{{ $context }}"</code>{{ __('. While this menu is empty, the default menu is used there.') }}
                        </p>
                    @endif

                    @if ($empty)
                        <p class="text-secondary small mb-3">
                            <i
                                class="bi bi-info-circle me-1"></i>{{ __('No buttons yet:context. :context2 Start with a ready menu and edit the texts:', ['context' => $context ? __(' for this context') : '', 'context2' => $context ? __('The default menu is used.') : __('Right now visitors see your FAQ groups + "Ask a question" + "Talk to a person" (see the preview).')]) }}
                        </p>
                        <div class="row g-2">
                            @foreach ($templates as $key => $template)
                                <div class="col-sm-6">
                                    <form method="POST" action="{{ route('admin.tickets.bot.template') }}" class="h-100">
                                        @csrf
                                        <input type="hidden" name="template" value="{{ $key }}">
                                        <input type="hidden" name="context" value="{{ $context }}">
                                        <button class="btn btn-outline-secondary text-start w-100 h-100 p-3">
                                            <i class="bi bi-{{ $template['icon'] }} text-primary me-1"></i> <span
                                                class="fw-semibold">{{ trans_text($template['title']) }}</span>
                                            <small class="d-block text-secondary mt-1">{{ trans_text($template['text']) }}</small>
                                        </button>
                                    </form>
                                </div>
                            @endforeach
                        </div>
                    @else
                        <p class="small text-secondary mb-2">
                            {{ __('Click a button to edit it. Arrows change the order visitors see.') }}</p>
                        @include('tickets::admin._bot_tree', ['parent' => 0, 'depth' => 0])
                    @endif

                    @unless ($context)
                        <form method="GET" class="d-flex flex-wrap gap-2 mt-4 pt-3 border-top">
                            <input type="hidden" name="add" value="0">
                            <input name="context" class="form-control form-control-sm"
                                placeholder="{{ __('New context, e.g. school-12') }}" pattern="[A-Za-z0-9_\-.]+" required
                                style="max-width: 240px">
                            <button class="btn btn-sm btn-outline-secondary">{{ __('Start a context menu') }}</button>
                            <small
                                class="text-secondary w-100">{{ __('Only for a different menu on some pages (a school, a branch). Most sites don\'t need this.') }}</small>
                        </form>
                    @endunless
                </div>
            </div>

            @if ($form)
                {{-- Add / edit a button --}}
                <form method="POST" id="editor"
                    action="{{ $form->exists ? route('admin.tickets.bot.update', $form) : route('admin.tickets.bot.store') }}"
                    class="card mb-4 border-primary" data-bot-editor data-preview='@json($previewData)'>
                    @csrf
                    @if ($form->exists)
                        @method('PUT')
                    @endif
                    <input type="hidden" name="context" value="{{ $context }}">
                    <div class="card-header d-flex align-items-center">
                        <h2 class="h6 fw-bold mb-0 me-auto">
                            {{ $form->exists ? __('Edit button: ') . $form->label : __('New button') }}</h2>
                        <a href="{{ route('admin.tickets.bot', $q()) }}" class="btn-close"
                            aria-label="{{ __('Close') }}"></a>
                    </div>
                    <div class="card-body">
                        <div class="row g-3">
                            <div class="col-md-7">
                                <div class="row g-3">
                                    <div class="col-12"><x-admin.form.input name="label" label="Button text"
                                            :value="$form->label" required maxlength="80" :placeholder="__('e.g. Returns & refunds')"
                                            hint="What the visitor taps. Short: 1–4 words." /></div>
                                    <div class="col-12"><x-admin.form.select name="type" id="botType"
                                            label="What happens when tapped" :options="$types" :value="$type"
                                            required /></div>
                                    <div class="col-12">
                                        @foreach ($help as $key => $h)
                                            <div class="alert alert-info py-2 px-3 small mb-0" data-show-when="#botType"
                                                data-show-value="{{ $key }}">
                                                <i class="bi bi-lightbulb me-1"></i>{{ $h[0] }} <span
                                                    class="text-secondary">{{ __('Example: :h', ['h' => $h[1]]) }}</span>
                                            </div>
                                        @endforeach
                                    </div>
                                    <div class="col-12"><x-admin.form.select name="parent_id" label="Show it in"
                                            :options="$parents" placeholder="Main menu (first screen)" :value="$form->parent_id"
                                            hint="Pick a menu button to make this a sub-button." /></div>

                                    <div class="col-12">
                                        <x-admin.form.textarea name="content" label="Bot message" rows="4"
                                            :value="$form->content" />
                                        <div class="form-text" data-show-when="#botType" data-show-value="answer">
                                            {{ __('This is the answer the visitor reads.') }}</div>
                                        <div class="form-text" data-show-when="#botType"
                                            data-show-value="menu,faq_group,faq_search,link,form,webhook,action,handoff">
                                            {{ __('Optional: the line shown above the buttons or fields. Leave empty for a standard text.') }}
                                        </div>
                                    </div>
                                    <div class="col-12" data-show-when="#botType" data-show-value="faq_group">
                                        <x-admin.form.select name="group" label="FAQ group" :options="$groups"
                                            placeholder="Choose…" :value="$form->setting('group')"
                                            hint="Its questions become buttons. Add or edit them in FAQs." />
                                    </div>
                                    <div class="col-12" data-show-when="#botType" data-show-value="link,webhook">
                                        <x-admin.form.input name="url" label="URL" :value="$form->setting('url')"
                                            :placeholder="__('https://…')" />
                                        <div class="form-text" data-show-when="#botType" data-show-value="link">
                                            {{ __('A page (') }}<code>https://…</code> {{ __('or') }}
                                            <code>/page</code>{{ __('), a phone (') }}<code>tel:+91…</code>{{ __(') or an email (') }}<code>mailto:…</code>).
                                        </div>
                                        <div class="form-text" data-show-when="#botType" data-show-value="webhook">
                                            {{ __('The https address your developer gives you.') }}</div>
                                    </div>
                                    <div class="col-12" data-show-when="#botType" data-show-value="link">
                                        <x-admin.form.input name="button" label="Link button text" :value="$form->setting('button')"
                                            :placeholder="__('Open ↗')" maxlength="40" />
                                    </div>
                                    <div class="col-12" data-show-when="#botType" data-show-value="form,webhook">
                                        <x-admin.form.textarea name="fields" label="Questions to ask" rows="4"
                                            :value="$form->setting('fields')" :placeholder="__(
                                                'phone | Phone number | tel | required time | Best time to call',
                                            )"
                                            hint="One question per line: <code>name | Question | type | required</code>. Type: text, email, tel, number, textarea. Name and email are asked automatically for forms." />
                                    </div>
                                    <div class="col-12" data-show-when="#botType" data-show-value="webhook">
                                        <x-admin.form.input name="secret" type="password"
                                            label="Signing secret (from your developer)"
                                            placeholder="{{ $form->setting('secret') ? '•••••• (saved: leave blank to keep)' : 'optional' }}"
                                            autocomplete="new-password"
                                            hint="Technical details: WEBSITE_CHAT.md §12.3." />
                                    </div>
                                    <div class="col-12" data-show-when="#botType" data-show-value="action">
                                        <x-admin.form.select name="action" label="Lookup" :options="$actions"
                                            placeholder="Choose…" :value="$form->setting('action')"
                                            hint="Lookups your developer added with <code>php artisan make:bot-action</code> (WEBSITE_CHAT.md §12). The questions come from the lookup." />
                                    </div>
                                    <div class="col-12"><x-admin.form.checkbox name="is_active"
                                            label="Active (untick to hide without deleting)" :checked="(bool) old('is_active', $form->is_active ?? true)" /></div>
                                </div>
                            </div>
                            <div class="col-md-5">
                                <div class="position-sticky" style="top: 1rem">
                                    <div class="small fw-semibold text-secondary mb-2"><i
                                            class="bi bi-eye me-1"></i>{{ __('How this button looks') }}</div>
                                    <div class="rounded-3 border p-3 bg-body-tertiary" data-bot-mini
                                        style="--bot-color: {{ $color }}"></div>
                                    <small
                                        class="text-secondary d-block mt-2">{{ __('Updates as you type. Save, then try the whole bot in the Live preview.') }}</small>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="card-footer d-flex flex-wrap gap-2">
                        <button class="btn btn-primary">{{ $form->exists ? __('Save') : __('Add button') }}</button>
                        @if ($form->exists && in_array($form->type, ['menu', 'answer', 'link'], true))
                            <a href="{{ route('admin.tickets.bot', $q(['add' => $form->id])) }}#editor"
                                class="btn btn-outline-secondary"><i class="bi bi-plus-lg me-1"></i>
                                {{ __('Add a sub-button') }}</a>
                        @endif
                    </div>
                </form>
            @endif
        </div>

        <div class="col-xl-5">
            <div class="position-sticky" style="top: 1rem">
                {{-- Live preview: the real bot, nothing logged --}}
                <div class="card mb-4">
                    <div class="card-header d-flex align-items-center">
                        <h2 class="h6 fw-bold mb-0 me-auto"><i class="bi bi-phone me-1"></i> {{ __('Live preview') }}
                        </h2>
                        <button type="button" class="btn btn-sm btn-outline-secondary" data-bot-restart><i
                                class="bi bi-arrow-counterclockwise me-1"></i> {{ __('Restart') }}</button>
                    </div>
                    <div class="card-body p-0">
                        <div data-bot-preview data-url="{{ route('admin.tickets.bot.preview') }}"
                            data-context="{{ $context }}" data-name="{{ setting('chat_bot_name') ?: 'Assistant' }}"
                            data-title="{{ setting('chat_widget_title') ?: 'Chat with us' }}"
                            style="--bot-color: {{ $color }}"></div>
                    </div>
                    <div class="card-footer small text-secondary">
                        {{ __('This is the real bot: click the buttons, type a question. Tries here don\'t count in Insights. Forms are shown but not sent.') }}
                    </div>
                </div>

                {{-- Insights --}}
                <div class="card">
                    <div class="card-header">
                        <h2 class="h6 fw-bold mb-0">{{ __('Insights') }} <small
                                class="text-secondary fw-normal">{{ __('last 30 days') }}</small>
                        </h2>
                    </div>
                    <div class="card-body">
                        <div class="row text-center g-2 mb-3">
                            <div class="col">
                                <div class="fs-5 fw-bold">{{ (int) ($counts['helpful'] ?? 0) }}</div><small
                                    class="text-secondary">{{ __('👍 helped') }}</small>
                            </div>
                            <div class="col">
                                <div class="fs-5 fw-bold">{{ (int) ($counts['not_helpful'] ?? 0) }}</div><small
                                    class="text-secondary">{{ __('👎 didn\'t') }}</small>
                            </div>
                            <div class="col">
                                <div class="fs-5 fw-bold">{{ (int) ($counts['unanswered'] ?? 0) }}</div><small
                                    class="text-secondary">{{ __('no answer') }}</small>
                            </div>
                            <div class="col">
                                <div class="fs-5 fw-bold">{{ (int) ($counts['handoff'] ?? 0) }}</div><small
                                    class="text-secondary">{{ __('to a person') }}</small>
                            </div>
                        </div>

                        <h3 class="h6 fw-semibold">{{ __('Questions the bot couldn\'t answer') }}</h3>
                        @forelse ($insights['unanswered'] as $row)
                            <div class="d-flex align-items-center gap-2 py-1 border-bottom">
                                <span class="badge text-bg-light">{{ $row->total }}×</span>
                                <span class="flex-fill small text-break">{{ $row->query }}</span>
                                @if (module_enabled('faqs'))
                                    <a href="{{ route('admin.faqs.create', ['question' => $row->query]) }}"
                                        class="btn btn-sm btn-outline-primary py-0"
                                        target="_blank">{{ __('Add FAQ') }}</a>
                                @endif
                                <form method="POST" action="{{ route('admin.tickets.bot.dismiss') }}">@csrf<input
                                        type="hidden" name="query" value="{{ $row->query }}"><button
                                        class="btn btn-sm btn-link text-secondary py-0"
                                        title="{{ __('Clear') }}">✕</button></form>
                            </div>
                        @empty
                            <p class="small text-secondary">
                                {{ __('Nothing yet. Questions visitors type that no FAQ answers will show here.') }}</p>
                        @endforelse

                        <h3 class="h6 fw-semibold mt-4">{{ __('Answers marked 👎') }}</h3>
                        @forelse ($insights['unhelpful'] as $row)
                            <div class="d-flex align-items-center gap-2 py-1 border-bottom">
                                <span class="badge text-bg-light">{{ $row->total }}×</span>
                                <span class="flex-fill small">{{ $row->faq?->question ?? __('Deleted FAQ') }}</span>
                                @if ($row->faq)
                                    <a href="{{ route('admin.faqs.edit', $row->faq) }}"
                                        class="btn btn-sm btn-outline-primary py-0"
                                        target="_blank">{{ __('Improve') }}</a>
                                @endif
                                <form method="POST" action="{{ route('admin.tickets.bot.dismiss') }}">@csrf<input
                                        type="hidden" name="faq_id" value="{{ $row->faq_id }}"><button
                                        class="btn btn-sm btn-link text-secondary py-0"
                                        title="{{ __('Clear') }}">✕</button></form>
                            </div>
                        @empty
                            <p class="small text-secondary">{{ __('Nothing yet.') }}</p>
                        @endforelse
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection
