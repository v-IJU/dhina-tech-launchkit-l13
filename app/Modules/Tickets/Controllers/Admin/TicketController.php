<?php

declare(strict_types=1);

namespace App\Modules\Tickets\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Integrations\Models\Integration;
use App\Modules\Tickets\Jobs\EmailUnseenChatReply;
use App\Modules\Tickets\Jobs\SendTicketMessage;
use App\Modules\Tickets\Models\Ticket;
use App\Modules\Tickets\Models\TicketAttachment;
use App\Modules\Tickets\Models\TicketMessage;
use App\Modules\Tickets\Support\ChatWidget;
use App\Modules\Tickets\Support\EmailBody;
use App\Modules\Tickets\Support\TicketFiles;
use App\Modules\Tickets\Support\TicketMailer;
use App\Notifications\AdminAlert;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class TicketController extends Controller implements HasMiddleware
{
    public const TABS = ['open' => 'Open', 'mine' => 'Mine', 'unassigned' => 'Unassigned', 'done' => 'Resolved', 'all' => 'All'];

    public static function middleware(): array
    {
        return [
            new Middleware('permission:tickets.view', only: ['index', 'show', 'attachment', 'thread']),
            new Middleware('permission:tickets.reply', only: ['reply', 'note', 'retry']),
            new Middleware('permission:tickets.manage', only: ['create', 'store', 'update']),
            new Middleware('permission:tickets.delete', only: ['destroy']),
        ];
    }

    public function index(Request $request): View
    {
        return view('tickets::admin.index', $this->listData($request) + ['selected' => null]);
    }

    /**
     * Live ticket list (tabs + list): the list page asks after every change (Reverb) or every 20 s.
     * Sends the page's key back; the HTML only when something changed.
     */
    public function list(Request $request): JsonResponse
    {
        $data = $this->listData($request) + ['selected' => $request->integer('selected') ? Ticket::query()->find($request->integer('selected')) : null];
        // Page links must open the normal list page, not this JSON endpoint.
        $data['tickets']->withPath(route('admin.tickets.index'))->appends(['key' => null, 'selected' => null]);
        $tabs = view('tickets::admin._tabs', $data)->render();
        $list = view('tickets::admin._list', $data)->render();
        $key = md5($tabs.$list);

        return response()->json($request->query('key') === $key ? ['key' => $key] : ['key' => $key, 'tabs' => $tabs, 'list' => $list]);
    }

    /**
     * What the conversation looks like right now (last message, edits, visitor online, status). The page is
     * rendered with it (data-live-key), so a change between rendering and the first live check isn't missed.
     */
    public static function threadKey(Ticket $ticket, ?bool $online = null): string
    {
        $latest = $ticket->messages()->reorder()->selectRaw('max(id) as id, max(updated_at) as at')->first();

        return ($latest->id ?? 0).'-'.($latest->at ?? '').'-'.(($online ?? $ticket->visitorOnline()) ? 1 : 0).'-'.$ticket->status;
    }

    /** Sidebar "Tickets" badge. */
    public function unread(): JsonResponse
    {
        return response()->json(['count' => Ticket::query()->active()->where('is_unread', true)->count()]);
    }

    public function show(Request $request, Ticket $ticket): View
    {
        if ($ticket->is_unread) {
            $ticket->forceFill(['is_unread' => false])->saveQuietly();
        }
        $ticket->load(['messages.user', 'messages.attachments', 'assignee', 'integration']);

        return view('tickets::admin.index', $this->listData($request) + [
            'selected' => $ticket,
            'staff' => User::query()->where('status', 'active')->orderBy('name')->get()->filter(fn (User $u) => $u->isSuperAdmin() || $u->can('tickets.view'))->values(),
            'history' => Ticket::query()->where('requester_email', $ticket->requester_email)->whereKeyNot($ticket->id)->latest()->limit(5)->get(),
        ]);
    }

    /** Staff reply: saved on the ticket and emailed from the connected mailbox. */
    public function reply(Request $request, Ticket $ticket): RedirectResponse
    {
        $data = $request->validate([
            'body' => ['required', 'string', 'max:100000'],
            'cc' => ['nullable', 'string', 'max:1000'],
            'status' => ['required', Rule::in(array_keys(Ticket::STATUSES))],
            'attachments' => ['nullable', 'array', 'max:10'],
            'attachments.*' => ['file', 'max:'.((int) config('integrations.mail.max_attachment_mb', 20) * 1024)],
        ]);
        $html = EmailBody::clean($data['body']);
        abort_if(trim(strip_tags($html, '<img>')) === '', 422, __('Write a reply first.'));
        $cc = array_values(array_filter(array_map('trim', preg_split('/[,;\s]+/', (string) ($data['cc'] ?? '')) ?: []), fn ($e) => filter_var($e, FILTER_VALIDATE_EMAIL)));

        $takesIt = $ticket->assigned_to === null;
        DB::transaction(function () use ($request, $ticket, $html, $cc, $data) {
            // Website chat: in the chat window while the visitor is there; email when they've left (setting).
            $chatOnly = $ticket->channel === 'chat' && ($ticket->visitorOnline() || ! ChatWidget::emailWhenAway());
            $message = TicketMailer::queueReply($ticket, $html.($chatOnly ? '' : TicketMailer::signature($request->user())), $request->user(), $cc, 'reply', $chatOnly);
            // (Needs a real queue: the "sync" queue ignores the delay.)
            if ($chatOnly && ChatWidget::emailWhenAway() && config('queue.default') !== 'sync') {
                // Visitor leaves before their bubble fetches it → emailed after all.
                EmailUnseenChatReply::dispatch($message->id)->delay(now()->addMinutes(ChatWidget::UNSEEN_EMAIL_MINUTES))->afterCommit();
            }
            foreach ($request->file('attachments', []) as $file) {
                $message->attachments()->create([
                    'path' => TicketFiles::store($file), 'name' => $file->getClientOriginalName(),
                    'mime' => $file->getMimeType(), 'size' => (int) $file->getSize(),
                ]);
            }
            $ticket->update([
                'status' => $data['status'],
                'resolved_at' => in_array($data['status'], ['resolved', 'closed'], true) ? now() : null,
                'first_response_at' => $ticket->first_response_at ?? now(),
                'last_agent_reply_at' => now(),
                'last_activity_at' => now(),
                'assigned_to' => $ticket->assigned_to ?? $request->user()->id,   // whoever answers first owns it
                'is_unread' => false,
            ]);
        });

        if ($takesIt) {
            $ticket->logEvent($request->user(), "{$request->user()->name} replied first and took this ticket");
        }

        $where = $ticket->channel === 'chat' && $ticket->messages()->reorder('id', 'desc')->where('type', 'reply')->value('delivery_status') === 'chat' ? 'in the chat' : 'to '.$ticket->requester_email;

        return redirect()->route('admin.tickets.show', [$ticket] + $request->only('tab', 'q'))->with('success', 'Reply sent '.$where.'.');
    }

    /** Live refresh of the conversation (website chats): the open ticket page asks every few seconds. */
    public function thread(Request $request, Ticket $ticket): JsonResponse
    {
        $online = $ticket->visitorOnline();
        $key = self::threadKey($ticket, $online);
        if ($ticket->is_unread) {
            $ticket->forceFill(['is_unread' => false])->saveQuietly();
        }
        // Nothing changed since the page's last check: skip rendering the conversation.
        if ($request->query('key') === $key) {
            return response()->json(['key' => $key, 'online' => $online, 'html' => null]);
        }
        $ticket->load(['messages.user', 'messages.attachments']);

        return response()->json([
            'key' => $key,
            'html' => view('tickets::admin._messages', ['ticket' => $ticket])->render(),
            'online' => $online,
        ]);
    }

    /** Internal note: only staff see it, never emailed. */
    public function note(Request $request, Ticket $ticket): RedirectResponse
    {
        $data = $request->validate(['note' => ['required', 'string', 'max:20000']]);
        $ticket->messages()->create(['type' => 'note', 'user_id' => $request->user()->id, 'body_html' => EmailBody::textToHtml($data['note']), 'body_text' => $data['note']]);
        $ticket->update(['last_activity_at' => now()]);

        return redirect()->route('admin.tickets.show', [$ticket] + $request->only('tab', 'q'))->with('success', __('Note added.'));
    }

    /** Status, priority, assignee (sidebar). */
    public function update(Request $request, Ticket $ticket): RedirectResponse
    {
        $data = $request->validate([
            'status' => ['sometimes', Rule::in(array_keys(Ticket::STATUSES))],
            'priority' => ['sometimes', Rule::in(array_keys(Ticket::PRIORITIES))],
            'assigned_to' => ['sometimes', 'nullable', 'integer', Rule::exists('users', 'id')],
        ]);
        if (array_key_exists('status', $data)) {
            $data['resolved_at'] = in_array($data['status'], ['resolved', 'closed'], true) ? ($ticket->resolved_at ?? now()) : null;
        }
        $before = $ticket->only(['status', 'priority', 'assigned_to']);
        $ticket->update($data);
        $ticket->load('assignee');
        $me = $request->user();

        // History lines, so everyone sees who moved the ticket and when.
        if ($ticket->assigned_to !== $before['assigned_to']) {
            $ticket->logEvent($me, $ticket->assignee
                ? ($ticket->assigned_to === $me->id ? "{$me->name} took this ticket" : "{$me->name} assigned this to {$ticket->assignee->name}")
                : "{$me->name} unassigned this ticket");
            if ($ticket->assignee && $ticket->assigned_to !== $me->id) {
                $ticket->assignee->notify(new AdminAlert("{$me->name} assigned {$ticket->reference()} to you", route('admin.tickets.show', $ticket), 'bi-person-check'));
            }
        }
        if ($ticket->status !== $before['status']) {
            $ticket->logEvent($me, "{$me->name} changed the status to ".(Ticket::STATUSES[$ticket->status] ?? $ticket->status));
        }
        if ($ticket->priority !== $before['priority']) {
            $ticket->logEvent($me, "{$me->name} set the priority to ".(Ticket::PRIORITIES[$ticket->priority] ?? $ticket->priority));
        }

        return back()->with('success', __('Ticket updated.'));
    }

    public function create(): View
    {
        return view('tickets::admin.create', ['mailboxes' => Integration::query()->whereIn('provider', ['microsoft', 'google', 'imap'])->orderBy('name')->get()]);
    }

    /** New ticket by staff (phone call, walk-in…). Optionally emails the customer. */
    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'requester_name' => ['nullable', 'string', 'max:100'],
            'requester_email' => ['required', 'email', 'max:255'],
            'requester_phone' => ['nullable', 'string', 'max:40'],
            'subject' => ['required', 'string', 'max:250'],
            'body' => ['required', 'string', 'max:100000'],
            'priority' => ['required', Rule::in(array_keys(Ticket::PRIORITIES))],
            'integration_id' => ['nullable', Rule::exists('integrations', 'id')],
            'send_email' => ['boolean'],
        ]);

        $ticket = DB::transaction(function () use ($request, $data) {
            $ticket = Ticket::query()->create([
                'subject' => $data['subject'], 'status' => 'open', 'priority' => $data['priority'], 'channel' => 'manual',
                'integration_id' => $data['integration_id'] ?? null,
                'requester_name' => $data['requester_name'] ?? null, 'requester_email' => strtolower($data['requester_email']),
                'requester_phone' => $data['requester_phone'] ?? null,
                'assigned_to' => $request->user()->id, 'created_by' => $request->user()->id,
                'is_unread' => false, 'last_activity_at' => now(),
            ]);
            $html = EmailBody::clean($data['body']);
            if ($request->boolean('send_email')) {
                TicketMailer::queueReply($ticket, $html.TicketMailer::signature($request->user()), $request->user());
                $ticket->update(['first_response_at' => now(), 'last_agent_reply_at' => now(), 'status' => 'pending']);
            } else {
                $ticket->messages()->create(['type' => 'note', 'user_id' => $request->user()->id, 'body_html' => $html, 'body_text' => strip_tags($html)]);
            }

            return $ticket;
        });

        return redirect()->route('admin.tickets.show', $ticket)->with('success', __('Ticket :reference created.', ['reference' => $ticket->reference()]));
    }

    /** Try a failed reply again (e.g. after reconnecting the mailbox). */
    public function retry(Ticket $ticket, TicketMessage $message): RedirectResponse
    {
        abort_unless($message->ticket_id === $ticket->id && $message->delivery_status === 'failed', 404);
        $message->forceFill(['delivery_status' => 'queued', 'delivery_error' => null])->save();
        SendTicketMessage::dispatch($message->id);

        return back()->with('success', __('Sending again.'));
    }

    public function attachment(TicketAttachment $attachment): StreamedResponse
    {
        $disk = TicketFiles::disk();
        abort_unless($disk->exists($attachment->path), 404);
        $inline = $attachment->isImage();

        return $disk->response($attachment->path, $attachment->name, [
            'Content-Type' => $inline ? (string) $attachment->mime : 'application/octet-stream',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, max-age=3600',
        ], $inline ? 'inline' : 'attachment');
    }

    public function destroy(Ticket $ticket): RedirectResponse
    {
        $paths = TicketAttachment::query()->whereIn('ticket_message_id', $ticket->messages()->pluck('id'))->pluck('path');
        $ticket->delete();
        $paths->each(fn ($p) => TicketFiles::delete($p));

        return redirect()->route('admin.tickets.index')->with('success', __('Ticket :reference deleted.', ['reference' => $ticket->reference()]));
    }

    /** @return array<string, mixed> */
    private function listData(Request $request): array
    {
        $tab = array_key_exists((string) $request->query('tab'), self::TABS) ? (string) $request->query('tab') : 'open';
        $userId = (int) $request->user()->id;
        $filters = [
            'open' => fn ($q) => $q->active(),
            'mine' => fn ($q) => $q->active()->where('assigned_to', $userId),
            'unassigned' => fn ($q) => $q->active()->whereNull('assigned_to'),
            'done' => fn ($q) => $q->whereIn('status', ['resolved', 'closed']),
            'all' => fn ($q) => $q,
        ];

        $tickets = Ticket::query()->with('assignee:id,name')
            ->tap($filters[$tab])
            ->when($request->string('q')->toString(), function ($q, $term) {
                $id = (int) preg_replace('/\D/', '', $term);
                $q->where(fn ($q) => $q->where('subject', 'like', "%{$term}%")->orWhere('requester_email', 'like', "%{$term}%")
                    ->orWhere('requester_name', 'like', "%{$term}%")->when($id > 0, fn ($q) => $q->orWhere('id', $id)));
            })
            ->orderByDesc('is_unread')->orderByDesc('last_activity_at')
            ->paginate(25)->withQueryString();

        $counts = [];
        foreach ($filters as $key => $filter) {
            $counts[$key] = $key === 'all' ? null : Ticket::query()->tap($filter)->count();
        }

        return ['tickets' => $tickets, 'tab' => $tab, 'counts' => $counts];
    }
}
