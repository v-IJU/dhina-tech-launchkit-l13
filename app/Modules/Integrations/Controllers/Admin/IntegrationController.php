<?php

declare(strict_types=1);

namespace App\Modules\Integrations\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Integrations\Models\Integration;
use App\Modules\Integrations\Support\HubClient;
use App\Modules\Integrations\Support\Mail\Mailboxes;
use App\Modules\Integrations\Support\Providers;
use App\Modules\Tickets\Jobs\FetchMailbox;
use App\Modules\Tickets\Support\InboundProcessor;
use App\Modules\Tickets\Support\TicketAssigner;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use RuntimeException;
use Spatie\Permission\Models\Role;
use Throwable;

/**
 * Admin → System → Integrations: one card per service, "Connect" in one click.
 * OAuth (Gmail, Outlook): this app → Connect Hub → Google / Microsoft sign-in → hub → back here.
 * IMAP: a form; the connection is tested before it's saved.
 */
class IntegrationController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:integrations.view', only: ['index']),
            new Middleware('permission:integrations.manage', except: ['index']),
        ];
    }

    public function index(): View
    {
        return view('integrations::admin.index', [
            'providers' => Providers::all(),
            'integrations' => Integration::query()->with('connectedBy')->latest()->get()->groupBy('provider'),
            'remoteHub' => HubClient::remote(),
            'staff' => User::query()->where('status', 'active')->orderBy('name')->get()->filter(fn (User $u) => $u->isSuperAdmin() || $u->can('tickets.view'))->values(),
            'ticketRoles' => class_exists(TicketAssigner::class) ? TicketAssigner::roles() : collect(),
            'hubStatus' => match (true) {
                HubClient::remote() => 'remote',
                Providers::hasLocalKeys('google') || Providers::hasLocalKeys('microsoft') => 'local',
                default => 'none',
            },
            'adminConsentUrl' => HubClient::remote()
                ? config('integrations.hub.url').'/integrations-hub/microsoft/admin-consent'
                : (Providers::hasLocalKeys('microsoft') ? route('integrations.hub.admin-consent') : null),
        ]);
    }

    /** "Connect Gmail": off to the hub (or this app's own OAuth when it has provider keys). */
    public function connect(Request $request, string $provider): RedirectResponse
    {
        abort_unless(Providers::isOAuth($provider) && Providers::enabled($provider), 404);
        if (! Providers::available($provider)) {
            return back()->with('error', Providers::label($provider).' needs the Connect Hub. See INTEGRATIONS.md (INTEGRATIONS_HUB_URL).');
        }

        $nonce = Str::random(32);
        $request->session()->put('integrations.nonce', $nonce);
        $request->session()->put('integrations.reconnect', $request->integer('reconnect') ?: null);

        return redirect()->away(HubClient::connectUrl($provider, route('admin.integrations.callback'), $nonce));
    }

    /** Back from the hub with a signed result. */
    public function callback(Request $request): RedirectResponse
    {
        $nonce = (string) $request->session()->pull('integrations.nonce', '');
        $reconnectId = $request->session()->pull('integrations.reconnect');
        try {
            $result = HubClient::complete((string) $request->query('hub'), $nonce);
        } catch (RuntimeException $e) {
            return redirect()->route('admin.integrations.index')->with('error', $e->getMessage());
        }

        $reconnect = $reconnectId ? Integration::query()->find($reconnectId) : null;
        if ($reconnect) {
            HubClient::disconnect($reconnect);   // drop the old token on the hub
            $reconnect->update([
                'connection_ref' => $result['connection'],
                'account' => $result['account'] ?? $reconnect->account,
                'status' => Integration::CONNECTED, 'last_error' => null, 'error_count' => 0,
            ]);
            $integration = $reconnect;
        } else {
            $integration = Integration::query()->create([
                'provider' => $result['provider'],
                'name' => ($result['account'] ?? Providers::label($result['provider'])),
                'account' => $result['account'],
                'connection_ref' => $result['connection'],
                'status' => Integration::CONNECTED,
                'settings' => ['tickets' => true],
                'connected_by' => $request->user()?->id,
            ]);
        }

        activity('integrations')->performedOn($integration)->event('updated')->log('Connected '.Providers::label($integration->provider).' '.$integration->account);

        return redirect()->route('admin.integrations.index')->with('success', Providers::label($integration->provider).' connected: '.$integration->account.'. New emails arrive within a minute.');
    }

    public function storeImap(Request $request): RedirectResponse
    {
        $data = $this->validateImap($request);
        $integration = new Integration([
            'provider' => 'imap',
            'name' => ($data['name'] ?? '') ?: $data['email'],
            'account' => strtolower($data['email']),
            'credentials' => $this->credentials($data),
            'settings' => ['tickets' => true],
            'connected_by' => $request->user()?->id,
        ]);
        $this->testOrFail($integration);
        $integration->save();

        return redirect()->route('admin.integrations.index')->with('success', __('Mailbox :account connected.', ['account' => $integration->account]));
    }

    public function updateImap(Request $request, Integration $integration): RedirectResponse
    {
        abort_unless($integration->provider === 'imap', 404);
        $data = $this->validateImap($request, $integration);
        $integration->fill([
            'name' => ($data['name'] ?? '') ?: $data['email'],
            'account' => strtolower($data['email']),
            'credentials' => $this->credentials($data, (array) $integration->credentials),
            'status' => Integration::CONNECTED, 'last_error' => null, 'error_count' => 0,
        ]);
        $this->testOrFail($integration);
        $integration->save();

        return redirect()->route('admin.integrations.index')->with('success', __('Mailbox :account updated.', ['account' => $integration->account]));
    }

    /** Name, "create tickets", default assignee. */
    public function update(Request $request, Integration $integration): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'tickets' => ['boolean'],
            'assign_to' => ['nullable', 'string', 'max:150', function (string $attribute, mixed $value, \Closure $fail) {
                $ok = str_starts_with((string) $value, 'role:')
                    ? Role::query()->where('name', substr((string) $value, 5))->exists()
                    : ctype_digit((string) $value) && User::query()->whereKey((int) $value)->exists();
                if (! $ok) {
                    $fail('Choose a person or a role from the list.');
                }
            }],
        ]);
        $integration->name = $data['name'];
        $integration->putSetting('tickets', $request->boolean('tickets'));
        $assign = $data['assign_to'] ?? null;
        $integration->putSetting('assign_to', $assign === null ? null : (str_starts_with($assign, 'role:') ? $assign : (int) $assign));
        $integration->save();

        return back()->with('success', __('Saved.'));
    }

    public function test(Integration $integration): RedirectResponse
    {
        try {
            Mailboxes::driver($integration)->test($integration);
            $integration->markHealthy();
        } catch (Throwable $e) {
            return back()->with('error', "{$integration->name}: ".$e->getMessage());
        }

        return back()->with('success', __(':name works.', ['name' => $integration->name]));
    }

    /** "Fetch now" instead of waiting for the next minute. */
    public function sync(Integration $integration): RedirectResponse
    {
        if (! class_exists(FetchMailbox::class) || ! module_enabled('tickets')) {
            return back()->with('error', __('Turn on the Tickets module first.'));
        }
        $created = (new FetchMailbox($integration->id, force: true))->handle(app(InboundProcessor::class));
        $integration->refresh();

        return $integration->status === Integration::CONNECTED
            ? back()->with('success', __(':name: :created new email(s).', ['name' => $integration->name, 'created' => $created]))
            : back()->with('error', "{$integration->name}: {$integration->last_error}");
    }

    public function destroy(Integration $integration): RedirectResponse
    {
        HubClient::disconnect($integration);
        $integration->delete();
        activity('integrations')->event('deleted')->log('Disconnected '.Providers::label($integration->provider).' '.$integration->account);

        return redirect()->route('admin.integrations.index')->with('success', __(':name disconnected. Existing tickets are kept.', ['name' => $integration->name]));
    }

    /** @return array<string, mixed> */
    private function validateImap(Request $request, ?Integration $existing = null): array
    {
        return $request->validate([
            'name' => ['nullable', 'string', 'max:100'],
            'email' => ['required', 'email', 'max:255'],
            'imap_host' => ['required', 'string', 'max:255'],
            'imap_port' => ['required', 'integer', 'between:1,65535'],
            'imap_encryption' => ['required', Rule::in(['ssl', 'starttls', 'none'])],
            'username' => ['required', 'string', 'max:255'],
            'password' => [$existing ? 'nullable' : 'required', 'string', 'max:500'],
            'folder' => ['nullable', 'string', 'max:100'],
            'smtp_host' => ['required', 'string', 'max:255'],
            'smtp_port' => ['required', 'integer', 'between:1,65535'],
            'smtp_encryption' => ['required', Rule::in(['ssl', 'starttls', 'none'])],
            'smtp_username' => ['nullable', 'string', 'max:255'],
            'smtp_password' => ['nullable', 'string', 'max:500'],
            'validate_cert' => ['boolean'],
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $old
     * @return array<string, mixed>
     */
    private function credentials(array $data, array $old = []): array
    {
        return [
            'imap_host' => $data['imap_host'], 'imap_port' => (int) $data['imap_port'], 'imap_encryption' => $data['imap_encryption'],
            'username' => $data['username'], 'password' => ($data['password'] ?? '') !== '' ? $data['password'] : ($old['password'] ?? ''),
            'folder' => ($data['folder'] ?? '') ?: 'INBOX',
            'smtp_host' => $data['smtp_host'], 'smtp_port' => (int) $data['smtp_port'], 'smtp_encryption' => $data['smtp_encryption'],
            'smtp_username' => $data['smtp_username'] ?? null,
            'smtp_password' => ($data['smtp_password'] ?? '') !== '' ? $data['smtp_password'] : ($old['smtp_password'] ?? null),
            'validate_cert' => (bool) ($data['validate_cert'] ?? true),
        ];
    }

    private function testOrFail(Integration $integration): void
    {
        try {
            Mailboxes::driver($integration)->test($integration);
        } catch (Throwable $e) {
            throw ValidationException::withMessages(['imap_host' => 'Connection test failed: '.$e->getMessage()]);
        }
    }
}
