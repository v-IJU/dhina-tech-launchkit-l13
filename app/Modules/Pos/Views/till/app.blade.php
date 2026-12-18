<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1">
    <meta name="theme-color" content="#0f172a">
    <meta name="robots" content="noindex, nofollow">
    <meta name="till-version" content="{{ $version }}">
    <title>{{ __('Point of sale') }}</title>
    <link rel="manifest" href="{{ url('pos/manifest.webmanifest') }}">
    <link rel="stylesheet" href="{{ url('pos/assets/till.css') }}?v={{ $version }}">
    <script type="module" src="{{ url('pos/assets/till.js') }}?v={{ $version }}"></script>
</head>

<body>
    <div id="app">
        {{-- 1. Link this device to a till with the one-time code from the back office --}}
        <section id="screen-activate" class="screen center" hidden>
            <form class="card narrow" id="activate-form">
                <h1>{{ __('Set up this till') }}</h1>
                <p class="muted">{{ __('In the back office open Stores and tills, pick the till and press "Activation code". Type the 8-character code here.') }}</p>
                <input id="activate-code" class="input big code" maxlength="8" autocomplete="off" autocapitalize="characters" required
                    aria-label="{{ __('Activation code') }}" placeholder="ABCD2345">
                <p class="error" id="activate-error" role="alert"></p>
                <button class="btn primary big">{{ __('Link this device') }}</button>
            </form>
        </section>

        {{-- 2. Who is selling: staff pick their name and type their PIN (checked offline) --}}
        <section id="screen-lock" class="screen center" hidden>
            <div class="card narrow">
                <h1 id="lock-title">{{ __('Who is selling?') }}</h1>
                <p class="muted" id="lock-store"></p>
                <div id="staff-list" class="staff-list"></div>
                <form id="pin-form" hidden>
                    <p id="pin-name" class="strong"></p>
                    <input id="pin-input" class="input big code" type="password" inputmode="numeric" maxlength="6" autocomplete="off"
                        aria-label="{{ __('PIN') }}" placeholder="••••">
                    <p class="error" id="pin-error" role="alert"></p>
                    <div class="row">
                        <button type="button" class="btn" id="pin-back">{{ __('Back') }}</button>
                        <button class="btn primary">{{ __('Sign in') }}</button>
                    </div>
                </form>
                <p class="muted small" id="lock-sync"></p>
            </div>
        </section>

        {{-- 3. Open a shift with the cash in the drawer --}}
        <section id="screen-shift" class="screen center" hidden>
            <form class="card narrow" id="shift-form">
                <h1>{{ __('Open a shift') }}</h1>
                <label for="shift-float">{{ __('Cash in the drawer now (₹)') }}</label>
                <input id="shift-float" class="input big" inputmode="decimal" value="0" required>
                <button class="btn primary big">{{ __('Start selling') }}</button>
            </form>
        </section>

        {{-- 4. Selling --}}
        <section id="screen-sell" class="screen sell" hidden>
            <header class="topbar">
                <div class="where"><strong id="bar-store"></strong> <span id="bar-till" class="muted"></span></div>
                <div id="bar-sync" class="sync" title=""></div>
                <nav class="menu">
                    <button class="btn" data-panel="sales">{{ __('Sales') }}</button>
                    <button class="btn" data-panel="held">{{ __('Held') }} <span id="held-count" class="badge" hidden></span></button>
                    <button class="btn" data-panel="shift">{{ __('Shift') }}</button>
                    <button class="btn" id="btn-lock"><span id="bar-user"></span> · {{ __('Lock') }}</button>
                </nav>
            </header>
            <div id="offline-lock" class="banner danger" hidden></div>
            <main class="sell-grid">
                <section class="catalog">
                    <input id="search" class="input big" autocomplete="off" placeholder="{{ __('Scan a barcode or type a name / SKU') }}"
                        aria-label="{{ __('Search') }}">
                    <div id="categories" class="chips"></div>
                    <div id="products" class="products"></div>
                </section>
                <aside class="cart">
                    <div class="cart-head">
                        <button class="btn small" id="btn-customer">{{ __('Customer') }}: <span id="cart-customer">{{ __('Walk-in') }}</span></button>
                    </div>
                    <ul id="cart-lines" class="lines"></ul>
                    <div class="totals" id="cart-totals"></div>
                    <div class="row">
                        <button class="btn" id="btn-hold">{{ __('Hold') }}</button>
                        <button class="btn" id="btn-clear">{{ __('Clear') }}</button>
                        <button class="btn primary big grow" id="btn-pay">{{ __('Pay') }}</button>
                    </div>
                </aside>
            </main>
        </section>
    </div>

    {{-- Pop-ups --}}
    <div id="modal" class="modal" hidden>
        <div class="modal-box" role="dialog" aria-modal="true" aria-labelledby="modal-title">
            <div class="modal-head">
                <h2 id="modal-title"></h2>
                <button class="btn small" id="modal-close" aria-label="{{ __('Close') }}">✕</button>
            </div>
            <div id="modal-body"></div>
        </div>
    </div>

    <div id="toast" class="toast" role="status" hidden></div>

    {{-- What is printed: receipts, credit notes, shift reports (80 mm) --}}
    <div id="print-area"></div>

    {{-- Texts the script shows, so lang/xx.json translates the till too --}}
    <script type="application/json" id="till-text">{!! json_encode($texts, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) !!}</script>
</body>

</html>
