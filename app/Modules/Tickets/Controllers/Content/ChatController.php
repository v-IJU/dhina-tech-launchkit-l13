<?php

declare(strict_types=1);

namespace App\Modules\Tickets\Controllers\Content;

use App\Http\Controllers\Controller;
use App\Modules\Tickets\Models\Ticket;
use App\Modules\Tickets\Support\Bot\ChatBot;
use App\Modules\Tickets\Support\ChatWidget;
use App\Modules\Tickets\Support\TicketRealtime;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Website chat widget API (used by /chat-widget.js, on this site or a separate frontend).
 * The visitor's token goes in the X-Chat-Token header.
 */
#[Group('Content · Chat', 'Website chat widget: every chat becomes a ticket. Token in X-Chat-Token.', weight: 35)]
class ChatController extends Controller
{
    /**
     * Widget settings
     *
     * @unauthenticated
     */
    public function config(): JsonResponse
    {
        return response()->json(['data' => ChatWidget::config() + ['bot' => ChatBot::enabled()]])->header('Cache-Control', 'public, max-age=60');
    }

    /**
     * Bot: open a button
     *
     * The main menu (node=main) or what a button leads to. Reply: text, buttons, input (search / form), handoff.
     *
     * @queryParam node string main, n12 (menu node), g:Orders (FAQ group), f:5 (FAQ), search, handoff, yes:5 / no:5 (feedback). Example: main
     * @queryParam context string Menu for a context, e.g. a school. Example: school-12
     *
     * @unauthenticated
     */
    public function bot(Request $request): JsonResponse
    {
        abort_unless(ChatWidget::enabled(), 404);

        return response()->json(['data' => ChatBot::open((string) $request->query('node', 'main'), $request->query('context'), $request->query('q'))])
            ->header('Cache-Control', 'no-store, private');
    }

    /**
     * Bot: search the FAQs
     *
     * @bodyParam q string required The visitor's question. Example: how long does a refund take
     * @bodyParam context string Example: school-12
     *
     * @unauthenticated
     */
    public function search(Request $request): JsonResponse
    {
        abort_unless(ChatWidget::enabled(), 404);
        $data = $request->validate(['q' => ['required', 'string', 'max:300'], 'context' => ['nullable', 'string', 'max:60']]);

        return response()->json(['data' => ChatBot::search($data['q'], $data['context'] ?? null)]);
    }

    /**
     * Bot: run a lookup
     *
     * Submits the fields of a webhook / project-action button and returns the answer.
     *
     * @bodyParam node string required Example: n7
     * @bodyParam fields object The visitor's answers. Example: {"reference": "TKT-00042", "email": "priya@example.com"}
     *
     * @unauthenticated
     */
    public function run(Request $request): JsonResponse
    {
        abort_unless(ChatWidget::enabled(), 404);
        $data = $request->validate(['node' => ['required', 'string', 'regex:/^n\d+$/'], 'fields' => ['nullable', 'array'], 'context' => ['nullable', 'string', 'max:60']]);

        return response()->json(['data' => ChatBot::run((int) substr($data['node'], 1), (array) ($data['fields'] ?? []), $data['context'] ?? null)]);
    }

    /**
     * Start a chat
     *
     * Creates a ticket and returns the visitor's token (store it; it's the only way back to this chat).
     * Limited to 5 a minute per visitor. Send a hidden empty "website" field (honeypot).
     *
     * @bodyParam name string required Example: Priya
     * @bodyParam email string required Example: priya@example.com
     * @bodyParam message string required Example: Do you deliver to Coimbatore?
     * @bodyParam page string Page the chat started on. Example: /services
     *
     * @unauthenticated
     */
    public function start(Request $request): JsonResponse
    {
        abort_unless(ChatWidget::enabled(), 404);
        if ($request->filled('website')) {
            return response()->json(['token' => str_repeat('x', 48), 'messages' => []], 201);   // bot: fake success
        }

        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'max:255'],
            'message' => ['required_without:node', 'nullable', 'string', 'max:5000'],
            'page' => ['nullable', 'string', 'max:255'],
            'context' => ['nullable', 'string', 'max:60'],
            // From the bot: "Collect details" form node + its answers, and the conversation so far.
            'node' => ['nullable', 'string', 'max:20'],
            'fields' => ['nullable', 'array'],
            'transcript' => ['nullable', 'array', 'max:60'],
            'transcript.*.from' => ['required_with:transcript', 'in:bot,visitor'],
            'transcript.*.text' => ['required_with:transcript', 'string', 'max:2000'],
        ]);

        $form = ChatBot::formNode($data['node'] ?? null);
        if ($form) {
            $answers = ChatBot::cleanFields(ChatBot::fieldsOf($form), (array) ($data['fields'] ?? []));
            $lines = collect(ChatBot::fieldsOf($form))->map(fn ($f) => $f['label'].': '.($answers[$f['name']] ?: '-'))->implode("\n");
            $data['message'] = trim($form->label."\n".$lines."\n\n".($data['message'] ?? ''));
            $data['subject'] = $form->label.' · '.$data['name'];
        }
        abort_if(trim((string) ($data['message'] ?? '')) === '', 422, __('Please write a message.'));

        [$ticket, $token] = ChatWidget::start($data, $request);
        ChatWidget::attachBotContext($ticket, (array) ($data['transcript'] ?? []), $data['context'] ?? null, $form);

        return response()->json(['token' => $token, 'reference' => $ticket->reference(), 'messages' => ChatWidget::messagesFor($ticket), 'channel' => TicketRealtime::visitorChannel($ticket)], 201);
    }

    /**
     * Chat messages
     *
     * The visitor's messages and staff replies after the given id. The widget polls this every few seconds.
     *
     * @queryParam after integer Only messages with a higher id. Example: 0
     * @queryParam seen integer Last message id the visitor has seen (panel open, tab visible). Example: 0
     *
     * @unauthenticated
     */
    public function messages(Request $request): JsonResponse
    {
        $ticket = $this->ticket($request);
        ChatWidget::markSeen($ticket, $request->integer('seen'));

        return response()->json([
            'messages' => ChatWidget::messagesFor($ticket, $request->integer('after')),
            'status' => $ticket->status,
            // Resolved / closed: the widget shows "This conversation has ended" + "Start a new chat".
            'ended' => ChatWidget::ended($ticket),
            // WebSockets on: the widget listens here and polls only as a safety net (WEBSITE_CHAT.md §14).
            'channel' => TicketRealtime::visitorChannel($ticket),
        ])->header('Cache-Control', 'no-store, private');
    }

    /**
     * Send a message
     *
     * 409 when the conversation has ended (ticket resolved or closed): start a new chat instead.
     *
     * @bodyParam body string required Example: Thanks!
     *
     * @unauthenticated
     */
    public function send(Request $request): JsonResponse
    {
        $ticket = $this->ticket($request);
        if (ChatWidget::ended($ticket)) {
            return response()->json(['message' => __('This conversation has ended. Please start a new chat.'), 'ended' => true], 409);
        }
        $data = $request->validate(['body' => ['required', 'string', 'max:5000']]);
        ChatWidget::markSeen($ticket, $request->integer('seen'));
        ChatWidget::post($ticket, $data['body'], $request);

        return response()->json(['messages' => ChatWidget::messagesFor($ticket, $request->integer('after'))], 201);
    }

    private function ticket(Request $request): Ticket
    {
        abort_unless(ChatWidget::enabled(), 404);
        $ticket = ChatWidget::findByToken($request->header('X-Chat-Token'));
        if ($ticket === null) {
            abort(404, __('Chat not found.'));
        }

        return $ticket;
    }
}
