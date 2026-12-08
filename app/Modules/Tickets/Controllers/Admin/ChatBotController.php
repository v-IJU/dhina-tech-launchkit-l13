<?php

declare(strict_types=1);

namespace App\Modules\Tickets\Controllers\Admin;

use App\Core\Settings\SettingsRepository;
use App\Http\Controllers\Controller;
use App\Modules\Faqs\Models\Faq;
use App\Modules\Tickets\Models\ChatBotEvent;
use App\Modules\Tickets\Models\ChatBotNode;
use App\Modules\Tickets\Support\Bot\BotTemplates;
use App\Modules\Tickets\Support\Bot\ChatBot;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** Integrations › Website chat › Bot: the no-code menu builder, settings and insights. */
class ChatBotController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [new Middleware('permission:integrations.manage')];
    }

    public function index(Request $request): View
    {
        $context = ChatBot::cleanContext($request->query('context'));
        $nodes = ChatBotNode::query()->forContext($context)->orderBy('sort_order')->orderBy('id')->get();
        $edit = $request->query('edit') ? $nodes->firstWhere('id', (int) $request->query('edit')) : null;
        $adding = $request->has('add');

        return view('tickets::admin.bot', [
            'context' => $context,
            'contexts' => ChatBotNode::query()->whereNotNull('context')->distinct()->orderBy('context')->pluck('context'),
            'tree' => $nodes->groupBy(fn ($n) => (int) $n->parent_id),
            'edit' => $edit,
            'form' => $edit ?? ($adding ? new ChatBotNode(['parent_id' => $request->integer('add') ?: null, 'type' => 'answer', 'is_active' => true]) : null),
            'parents' => $nodes->whereIn('type', ['menu', 'answer', 'link'])->when($edit, fn ($c) => $c->where('id', '!=', $edit->id))->mapWithKeys(fn ($n) => [$n->id => $n->label])->all(),
            'groups' => module_enabled('faqs') ? Faq::query()->whereNotNull('group_name')->where('group_name', '!=', '')->distinct()->orderBy('group_name')->pluck('group_name', 'group_name')->all() : [],
            'actions' => collect(ChatBot::actions())->map(fn ($a) => $a->label())->all(),
            // For "How this button looks" in the editor (updates as you type).
            'previewData' => [
                'groups' => module_enabled('faqs') ? Faq::query()->where('is_active', true)->orderBy('sort_order')->get(['question', 'group_name'])->groupBy('group_name')->map(fn ($c) => $c->pluck('question')->take(6)->values())->all() : [],
                'actions' => collect(ChatBot::actions())->map(fn ($a) => array_column($a->fields(), 'label'))->all(),
            ],
            'templates' => BotTemplates::list(),
            'insights' => [
                'unanswered' => ChatBotEvent::query()->where('type', 'unanswered')->where('created_at', '>=', now()->subDays(30))
                    ->select('query', DB::raw('count(*) as total'), DB::raw('max(created_at) as last_at'))->groupBy('query')->orderByDesc('total')->limit(15)->get(),
                'unhelpful' => ChatBotEvent::query()->where('type', 'not_helpful')->whereNotNull('faq_id')->where('created_at', '>=', now()->subDays(30))
                    ->select('faq_id', DB::raw('count(*) as total'))->groupBy('faq_id')->orderByDesc('total')->limit(10)->get()
                    ->each(fn ($row) => $row->setAttribute('faq', Faq::query()->find($row->faq_id))),
                'counts' => ChatBotEvent::query()->where('created_at', '>=', now()->subDays(30))->select('type', DB::raw('count(*) as total'))->groupBy('type')->pluck('total', 'type'),
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $node = ChatBotNode::query()->create($this->validated($request) + ['sort_order' => 0]);
        $node->update(['sort_order' => ChatBotNode::query()->forContext($node->context)->where('parent_id', $node->parent_id)->max('sort_order') + 1]);

        return redirect()->route('admin.tickets.bot', ['context' => $node->context, 'edit' => $node->id])->with('success', __('Button “:label” added.', ['label' => $node->label]));
    }

    public function update(Request $request, ChatBotNode $node): RedirectResponse
    {
        $node->update($this->validated($request, $node));

        return redirect()->route('admin.tickets.bot', ['context' => $node->context, 'edit' => $node->id])->with('success', __('Saved.'));
    }

    public function destroy(ChatBotNode $node): RedirectResponse
    {
        $context = $node->context;
        $node->delete();   // its sub-buttons go too (cascade)

        return redirect()->route('admin.tickets.bot', ['context' => $context])->with('success', __('Button deleted.'));
    }

    /** ↑ / ↓ among its siblings. */
    public function move(Request $request, ChatBotNode $node): RedirectResponse
    {
        $siblings = ChatBotNode::query()->forContext($node->context)->where('parent_id', $node->parent_id)->orderBy('sort_order')->orderBy('id')->get()->values();
        $index = $siblings->search(fn ($n) => $n->id === $node->id);
        $swap = $siblings->get($request->input('direction') === 'up' ? $index - 1 : $index + 1);
        if ($swap) {
            $siblings->each(fn ($n, $i) => $n->sort_order = $i);
            [$node->sort_order, $swap->sort_order] = [$swap->sort_order, $node->sort_order];
            $siblings->each(fn ($n) => $n->isDirty('sort_order') ? $n->save() : null);
        }

        return redirect()->route('admin.tickets.bot', ['context' => $node->context]);
    }

    public function settings(Request $request, SettingsRepository $settings): RedirectResponse
    {
        $data = $request->validate(['chat_bot_name' => ['nullable', 'string', 'max:40']]);
        $settings->set(['chat_bot_enabled' => $request->boolean('chat_bot_enabled'), 'chat_bot_name' => $data['chat_bot_name'] ?? null]);

        return back()->with('success', __('Bot settings saved.'));
    }

    /** Live preview on the Bot page: the real bot answers, but nothing is logged in the insights. */
    public function preview(Request $request): JsonResponse
    {
        ChatBot::$record = false;
        $context = $request->input('context');

        $reply = match (true) {
            $request->filled('q') && $request->isMethod('post') => ChatBot::search((string) $request->input('q'), $context),
            $request->filled('run') => ChatBot::run((int) substr((string) $request->input('run'), 1), (array) $request->input('fields', []), $context),
            default => ChatBot::open((string) $request->input('node', 'main'), $context),
        };

        return response()->json(['data' => $reply]);
    }

    public function template(Request $request): RedirectResponse
    {
        $data = $request->validate(['template' => ['required', Rule::in(array_keys(BotTemplates::list()))], 'context' => ['nullable', 'string', 'max:60']]);
        $context = ChatBot::cleanContext($data['context'] ?? null);
        $added = BotTemplates::apply($data['template'], $context);

        return redirect()->route('admin.tickets.bot', array_filter(['context' => $context]))
            ->with($added ? 'success' : 'error', $added ? "Added {$added} buttons. Click a button to edit its text, and try it in the preview." : 'Nothing to add (no FAQ groups yet?).');
    }

    /** "Clear" on an insight row once it's handled (e.g. an FAQ was added). */
    public function dismiss(Request $request): RedirectResponse
    {
        $request->validate(['query' => ['nullable', 'string', 'max:500'], 'faq_id' => ['nullable', 'integer']]);
        ChatBotEvent::query()
            ->when($request->filled('faq_id'), fn ($q) => $q->where('type', 'not_helpful')->where('faq_id', $request->integer('faq_id')))
            ->when(! $request->filled('faq_id'), fn ($q) => $q->where('type', 'unanswered')->where('query', (string) $request->input('query')))
            ->delete();

        return back()->with('success', __('Cleared.'));
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, ?ChatBotNode $node = null): array
    {
        $data = $request->validate([
            'label' => ['required', 'string', 'max:80'],
            'type' => ['required', Rule::in(array_keys(ChatBotNode::TYPES))],
            'parent_id' => ['nullable', 'integer', Rule::exists('chat_bot_nodes', 'id')],
            'context' => ['nullable', 'string', 'max:60', 'regex:/^[A-Za-z0-9_\-.]+$/'],
            'content' => ['nullable', 'string', 'max:4000'],
            'url' => ['nullable', 'required_if:type,link', 'required_if:type,webhook', 'string', 'max:500', 'regex:#^(https?://|mailto:|tel:|/)#i'],
            'button' => ['nullable', 'string', 'max:40'],
            'group' => ['nullable', 'required_if:type,faq_group', 'string', 'max:120'],
            'fields' => ['nullable', 'required_if:type,form', 'string', 'max:2000'],
            'secret' => ['nullable', 'string', 'max:200'],
            'action' => ['nullable', 'required_if:type,action', Rule::in(array_keys(ChatBot::actions()))],
            'is_active' => ['boolean'],
        ], ['url.regex' => __('Use a full https:// link, a /page on this site, mailto: or tel:.')]);

        if ($data['type'] === 'webhook' && ! str_starts_with(strtolower((string) $data['url']), 'https://') && ! app()->isLocal()) {
            throw ValidationException::withMessages(['url' => __('Webhooks must use https://.')]);
        }

        $parent = isset($data['parent_id']) ? ChatBotNode::query()->find($data['parent_id']) : null;
        abort_if($parent && $node && ($parent->id === $node->id || $this->isDescendant($parent, $node)), 422, __('A button cannot sit inside itself.'));

        $config = match ($data['type']) {
            'link' => ['url' => $data['url'], 'button' => $data['button'] ?? null],
            'faq_group' => ['group' => $data['group']],
            'form' => ['fields' => $data['fields']],
            'webhook' => ['url' => $data['url'], 'fields' => $data['fields'] ?? '',
                // Kept encrypted; blank = keep the current one.
                'secret' => filled($data['secret'] ?? null) ? Crypt::encryptString($data['secret']) : $node?->setting('secret')],
            'action' => ['action' => $data['action']],
            default => [],
        };

        return [
            'label' => $data['label'],
            'type' => $data['type'],
            'parent_id' => $parent?->id,
            'context' => $parent ? $parent->context : ChatBot::cleanContext($data['context'] ?? null),
            'content' => $data['content'] ?? null,
            'config' => array_filter($config, fn ($v) => $v !== null && $v !== ''),
            'is_active' => $request->boolean('is_active'),
        ];
    }

    private function isDescendant(ChatBotNode $candidate, ChatBotNode $of): bool
    {
        for ($n = $candidate, $i = 0; $n && $i < 20; $n = $n->parent, $i++) {
            if ($n->id === $of->id) {
                return true;
            }
        }

        return false;
    }
}
