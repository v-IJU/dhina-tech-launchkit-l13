<?php

declare(strict_types=1);

namespace App\Modules\Tickets\Controllers\Admin;

use App\Core\Settings\SettingsRepository;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Integrations\Models\Integration;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Spatie\Permission\Models\Role;

/** Integrations → "Website chat" card: switch the widget on and set it up. */
class ChatWidgetController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [new Middleware('permission:integrations.manage')];
    }

    public function update(Request $request, SettingsRepository $settings): RedirectResponse
    {
        $data = $request->validate([
            'chat_widget_enabled' => ['boolean'],
            'chat_widget_title' => ['nullable', 'string', 'max:60'],
            'chat_widget_greeting' => ['nullable', 'string', 'max:500'],
            'chat_widget_color' => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'chat_widget_assign_to' => ['nullable', 'string', 'max:150', function (string $attribute, mixed $value, \Closure $fail) {
                $ok = str_starts_with((string) $value, 'role:')
                    ? Role::query()->where('name', substr((string) $value, 5))->exists()
                    : ctype_digit((string) $value) && User::query()->whereKey((int) $value)->exists();
                if (! $ok) {
                    $fail('Choose a person or a role from the list.');
                }
            }],
            'chat_widget_mailbox' => ['nullable', 'integer', Rule::exists('integrations', 'id')],
            'chat_widget_email_away' => ['boolean'],
            'chat_widget_reply_time' => ['nullable', 'string', 'max:80'],
        ]);

        $settings->set([
            'chat_widget_enabled' => $request->boolean('chat_widget_enabled'),
            'chat_widget_title' => $data['chat_widget_title'] ?? null,
            'chat_widget_greeting' => $data['chat_widget_greeting'] ?? null,
            'chat_widget_color' => $data['chat_widget_color'] ?? null,
            'chat_widget_assign_to' => $data['chat_widget_assign_to'] ?? null,
            'chat_widget_mailbox' => isset($data['chat_widget_mailbox']) ? (int) $data['chat_widget_mailbox'] : null,
            'chat_widget_email_away' => $request->boolean('chat_widget_email_away'),
            'chat_widget_reply_time' => $data['chat_widget_reply_time'] ?? null,
        ]);

        return back()->with('success', $request->boolean('chat_widget_enabled') ? __('Website chat is on: the chat bubble now shows on your website.') : __('Website chat settings saved (the bubble is off).'));
    }

    /** For the card: mailboxes the chat can send emails from. */
    public static function mailboxes(): Collection
    {
        return Integration::query()->whereIn('provider', ['microsoft', 'google', 'imap'])->orderBy('name')->get(['id', 'name', 'account', 'provider']);
    }
}
