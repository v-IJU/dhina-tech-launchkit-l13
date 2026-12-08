{{-- "How to set up" for Gmail / Outlook one-click connect. Shown to people with integrations.manage. --}}
@php
    $callback = route('integrations.hub.callback', $key);
    $isGoogle = $key === 'google';
@endphp
<div class="small">
    <p class="mb-2">{!! __('One-click connect needs an app registered with :is_google (free). Pick <strong>one</strong> of these:', [
        'is_google' => e($isGoogle ? __('Google') : __('Microsoft')),
    ]) !!}</p>

    <div class="border rounded-3 p-3 mb-2">
        <div class="fw-semibold mb-1"><span
                class="badge badge-soft-success me-1">{{ __('Recommended for one client') }}</span>
            {{ __('A. The client\'s own :is_google', ['is_google' => $isGoogle ? __('Google Workspace') : __('Microsoft 365')]) }}
        </div>
        @if ($isGoogle)
            <p class="mb-1">{!! __(
                'For companies with email on their own domain through Google. The client\'s Workspace admin creates the app as <strong>Internal</strong>: no Google verification, no warning screen, no user limit. Plain',
            ) !!} @gmail{{ __('.com addresses can\'t use this, so use B.') }}</p>
        @else
            <p class="mb-1">{{ __('The client\'s Microsoft 365 admin registers the app in') }}
                <strong>{{ __('their') }}</strong> {{ __('Entra (entra.microsoft.com) as') }}
                <em>{{ __('"Accounts in this organizational directory only"') }}</em>{{ __('. No card, no admin-approval screen, no publisher verification. Set') }}
                <code>MICROSOFT_TENANT</code> {!! __('to their <strong>Directory (tenant) ID</strong>.') !!}
            </p>
        @endif
    </div>

    <div class="border rounded-3 p-3 mb-2">
        <div class="fw-semibold mb-1">
            {{ __('B. Your own :is_google app (personal account is fine)', ['is_google' => $isGoogle ? __('Google') : __('Microsoft')]) }}
        </div>
        @if ($isGoogle)
            <p class="mb-1">{!! __(
                'Your Gmail account, Google Cloud project, Audience <strong>External</strong>, then <strong>Publish app</strong>. Don\'t leave it in "Testing": Google then cuts the connection after 7 days. Until Google verifies it, users see "Google hasn\'t verified this app" (Advanced → Continue), and up to 100 users can connect.',
            ) !!}</p>
        @else
            <p class="mb-1">
                {{ __('A personal Microsoft account has no directory: sign up once at azure.microsoft.com/free (Visa or Mastercard for verification only, nothing is charged; RuPay is not accepted), then App registrations. Account type') }}
                <em>{{ __('"any organizational directory and personal Microsoft accounts"') }}</em>,
                <code>MICROSOFT_TENANT=common</code>{{ __('. Company tenants may need their IT admin to approve once (link on the Outlook card).') }}
            </p>
        @endif
    </div>

    <div class="bg-body-tertiary rounded-3 p-3 mb-2">
        <div class="fw-semibold mb-2">{{ __('Steps for A or B') }}</div>
        <ol class="mb-0 ps-3">
            @if ($isGoogle)
                <li>{!! __(
                    'console.cloud.google.com → new project → <strong>APIs &amp; Services → Library → Gmail API → Enable</strong>.',
                ) !!}</li>
                <li>{!! __(
                    '<strong>Google Auth Platform</strong> → Branding (name, support email) → Audience (Internal for A / External + Publish for B).',
                ) !!}</li>
                <li><strong>{{ __('Data access') }}</strong> {{ __('→ add scopes') }} <code>openid</code>,
                    <code>email</code>,
                    <code>…/auth/gmail.modify</code>, <code>…/auth/gmail.send</code>.
                </li>
                <li>{!! __('<strong>Clients → Create client → Web application</strong> → Authorised redirect URI:<br>') !!}<code class="user-select-all">{{ $callback }}</code></li>
                <li>{{ __('Put the client ID and secret in this site\'s') }} <code>.env</code>{{ __(', then run') }}
                    <code>php artisan
                        config:clear</code>:<br><code class="user-select-all">GOOGLE_CLIENT_ID=…</code><br><code
                        class="user-select-all">GOOGLE_CLIENT_SECRET=…</code>
                </li>
            @else
                <li>{!! __(
                    '<strong>App registrations → New registration</strong>, account type as in A or B. Redirect URI (type <em>Web</em>):<br>',
                ) !!}<code class="user-select-all">{{ $callback }}</code></li>
                <li>{!! __('<strong>Authentication → Add URI</strong> (IT admin approval page):<br>') !!}<code
                        class="user-select-all">{{ route('integrations.hub.consented') }}</code></li>
                <li><strong>{{ __('API permissions → Microsoft Graph → Delegated') }}</strong>:
                    <code>offline_access</code>,
                    <code>openid</code>, <code>email</code>, <code>User.Read</code>, <code>Mail.ReadWrite</code>,
                    <code>Mail.Send</code>.
                </li>
                <li>{!! __(
                    '<strong>Certificates &amp; secrets → New client secret</strong>: copy the <em>Value</em> and note the expiry date (renew before it).',
                ) !!}</li>
                <li>{{ __('Put these in this site\'s') }} <code>.env</code>{{ __(', then run') }} <code>php artisan
                        config:clear</code>:<br><code class="user-select-all">MICROSOFT_CLIENT_ID=…</code>
                    {!! __('(Application ID)<br>') !!}<code class="user-select-all">MICROSOFT_CLIENT_SECRET=…</code><br><code
                        class="user-select-all">MICROSOFT_TENANT=…</code> {{ __('(tenant ID for A,') }}
                    <code>common</code> {{ __('for B)') }}
                </li>
            @endif
        </ol>
        <div class="text-secondary mt-2">{{ __('The redirect URIs above come from this site\'s') }}
            <code>APP_URL</code>{{ __('. Use the live https address on the live server, and register both if you also test on localhost.') }}
        </div>
    </div>

    <div class="border rounded-3 p-3">
        <div class="fw-semibold mb-1">{{ __('C. Through the Connect Hub (many clients, nothing per client)') }}</div>
        <p class="mb-0">{{ __('If the hub is run for you, add the three') }} <code>INTEGRATIONS_HUB_*</code>
            {{ __('lines it gives you to') }}
            <code>.env</code>
            {{ __('instead of A or B. Why a hub: see "Why the Connect Hub?" at the top of this page.') }}
        </p>
    </div>
</div>
