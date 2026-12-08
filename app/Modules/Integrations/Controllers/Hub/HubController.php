<?php

declare(strict_types=1);

namespace App\Modules\Integrations\Controllers\Hub;

use App\Http\Controllers\Controller;
use App\Modules\Integrations\Models\HubConnection;
use App\Modules\Integrations\Models\HubInstall;
use App\Modules\Integrations\Support\Hub\HubServer;
use App\Modules\Integrations\Support\Hub\ReconnectRequired;
use App\Modules\Integrations\Support\Hub\Signer;
use App\Modules\Integrations\Support\Providers;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use RuntimeException;

/**
 * Connect Hub endpoints. Browser: connect + callback. Installs (signed server calls): token, revoke, ping.
 * The callback URL is the one registered with Google / Microsoft:
 *   https://<hub>/integrations-hub/callback/google      https://<hub>/integrations-hub/callback/microsoft
 */
class HubController extends Controller
{
    public function connect(Request $request, HubServer $hub): RedirectResponse|Response
    {
        try {
            return redirect()->away($hub->start((string) $request->query('t')));
        } catch (RuntimeException $e) {
            return response()->view('integrations::hub.error', ['message' => $e->getMessage()], 400);
        }
    }

    public function callback(Request $request, string $provider, HubServer $hub): RedirectResponse|Response
    {
        try {
            return redirect()->away($hub->callback($provider, $request->query()));
        } catch (RuntimeException $e) {
            return response()->view('integrations::hub.error', ['message' => $e->getMessage()], 400);
        }
    }

    /**
     * Microsoft 365 companies that block user consent: their IT admin opens this once and approves the
     * app for the whole organisation. Register .../integrations-hub/microsoft/consented as a redirect URI too.
     */
    public function adminConsent(): RedirectResponse
    {
        abort_unless(Providers::hasLocalKeys('microsoft'), 404);

        return redirect()->away('https://login.microsoftonline.com/organizations/adminconsent?'.http_build_query([
            'client_id' => config('integrations.providers.microsoft.client_id'),
            'redirect_uri' => route('integrations.hub.consented'),
        ]));
    }

    public function consented(Request $request): Response
    {
        $ok = $request->query('admin_consent') === 'True';

        return response()->view('integrations::hub.error', [
            'title' => $ok ? 'Approved for your organisation' : 'Not approved',
            'message' => $ok
                ? 'Your Microsoft 365 users can now connect their mailboxes. Go back to the admin panel and click Connect.'
                : 'The approval was cancelled or failed: '.str((string) $request->query('error_description', $request->query('error', '')))->limit(200),
        ], $ok ? 200 : 400);
    }

    public function token(Request $request, HubServer $hub): JsonResponse
    {
        $connection = $this->connection($request);
        try {
            $connection = $hub->accessToken($connection);
        } catch (ReconnectRequired $e) {
            return response()->json(['message' => $e->getMessage()], 410);
        }

        return response()->json([
            'access_token' => $connection->access_token,
            'expires_in' => max(60, (int) now()->diffInSeconds($connection->expires_at, false)),
            'account' => $connection->account,
            'provider' => $connection->provider,
        ]);
    }

    public function revoke(Request $request, HubServer $hub): Response
    {
        $hub->revoke($this->connection($request));

        return response()->noContent();
    }

    public function ping(Request $request): JsonResponse
    {
        $install = $this->install($request);

        return response()->json(['ok' => true, 'install' => $install->name]);
    }

    private function install(Request $request): HubInstall
    {
        abort_unless(config('integrations.hub_server'), 404);
        $install = HubInstall::query()->where('install_id', (string) $request->header('X-Hub-Install'))->where('is_active', true)->first();
        abort_if(! $install || $install->install_id === HubInstall::LOCAL || ! Signer::verifyRequest($request, $install->secret), 401, __('Invalid signature.'));
        $install->forceFill(['last_seen_at' => now()])->saveQuietly();

        return $install;
    }

    private function connection(Request $request): HubConnection
    {
        $install = $this->install($request);
        $connection = HubConnection::query()->where('hub_install_id', $install->id)->find((string) $request->json('connection'));
        if ($connection === null) {
            abort(404, __('Connection not found. Please reconnect.'));
        }

        return $connection;
    }
}
