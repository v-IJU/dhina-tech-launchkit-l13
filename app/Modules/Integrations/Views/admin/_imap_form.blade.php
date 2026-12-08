@php
    $c = $integration ? (array) $integration->credentials : [];
    $v = fn(string $key, $default = '') => old($key, $c[$key] ?? $default);
@endphp
<form method="POST"
    action="{{ $integration ? route('admin.integrations.imap.update', $integration) : route('admin.integrations.imap.store') }}"
    class="row g-3">
    @csrf
    @if ($integration)
        @method('PUT') <input type="hidden" name="integration_id" value="{{ $integration->id }}">
    @endif
    <div class="col-md-6"><x-admin.form.input name="email" type="email" label="Email address" :value="old('email', $integration?->account)" required
            :id="'email' . ($integration->id ?? 'new')" /></div>
    <div class="col-md-6"><x-admin.form.input name="name" label="Name in the admin (optional)" :value="old('name', $integration?->name)"
            :placeholder="__('Support inbox')" :id="'name' . ($integration->id ?? 'new')" /></div>

    <div class="col-12">
        <h3 class="h6 fw-semibold mb-0 mt-2">{{ __('Incoming (IMAP)') }}</h3>
    </div>
    <div class="col-md-5"><x-admin.form.input name="imap_host" label="IMAP server" :value="$v('imap_host')" :placeholder="__('mail.yourdomain.com')"
            required :id="'ih' . ($integration->id ?? 'new')" /></div>
    <div class="col-md-2"><x-admin.form.input name="imap_port" type="number" label="Port" :value="$v('imap_port', 993)" required
            :id="'ip' . ($integration->id ?? 'new')" /></div>
    <div class="col-md-2"><x-admin.form.select name="imap_encryption" label="Security" :options="['ssl' => 'SSL/TLS', 'starttls' => 'STARTTLS', 'none' => 'None']"
            :value="$v('imap_encryption', 'ssl')" :id="'ie' . ($integration->id ?? 'new')" /></div>
    <div class="col-md-3"><x-admin.form.input name="folder" label="Folder" :value="$v('folder', 'INBOX')" :id="'if' . ($integration->id ?? 'new')" />
    </div>
    <div class="col-md-6"><x-admin.form.input name="username" label="Username" :value="$v('username')" required
            autocomplete="off" :id="'iu' . ($integration->id ?? 'new')" /></div>
    <div class="col-md-6"><x-admin.form.input name="password" type="password" label="Password" :required="!$integration"
            autocomplete="new-password" :hint="$integration ? 'Leave empty to keep the saved password.' : 'Stored encrypted.'" :id="'iw' . ($integration->id ?? 'new')" /></div>

    <div class="col-12">
        <h3 class="h6 fw-semibold mb-0 mt-2">{{ __('Outgoing (SMTP)') }}</h3>
    </div>
    <div class="col-md-5"><x-admin.form.input name="smtp_host" label="SMTP server" :value="$v('smtp_host')" :placeholder="__('mail.yourdomain.com')"
            required :id="'sh' . ($integration->id ?? 'new')" /></div>
    <div class="col-md-2"><x-admin.form.input name="smtp_port" type="number" label="Port" :value="$v('smtp_port', 465)" required
            :id="'sp' . ($integration->id ?? 'new')" /></div>
    <div class="col-md-2"><x-admin.form.select name="smtp_encryption" label="Security" :options="['ssl' => 'SSL/TLS', 'starttls' => 'STARTTLS', 'none' => 'None']"
            :value="$v('smtp_encryption', 'ssl')" :id="'se' . ($integration->id ?? 'new')" /></div>
    <div class="col-md-3 d-flex align-items-end"><x-admin.form.checkbox name="validate_cert"
            label="Check SSL certificate" :checked="(bool) $v('validate_cert', true)" :id="'vc' . ($integration->id ?? 'new')" /></div>
    <div class="col-md-6"><x-admin.form.input name="smtp_username" label="SMTP username" :value="$v('smtp_username')"
            hint="Empty = same as IMAP." autocomplete="off" :id="'su' . ($integration->id ?? 'new')" /></div>
    <div class="col-md-6"><x-admin.form.input name="smtp_password" type="password" label="SMTP password"
            hint="Empty = same as IMAP." autocomplete="new-password" :id="'sw' . ($integration->id ?? 'new')" /></div>

    <div class="col-12 d-flex align-items-center gap-3">
        <button class="btn btn-primary"><i class="bi bi-plug me-1"></i>
            {{ $integration ? __('Test and save') : __('Test and connect') }}</button>
        <small class="text-secondary">{{ __('We sign in to both servers before saving.') }}</small>
    </div>
</form>
