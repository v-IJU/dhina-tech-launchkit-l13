<?php

use App\Core\Modules\ModuleManager;
use App\Core\Settings\SettingsRepository;

if (! function_exists('setting')) {
    /**
     * Read a site setting: setting('site_name', 'Default').
     */
    function setting(string $key, mixed $default = null): mixed
    {
        return app(SettingsRepository::class)->get($key, $default);
    }
}

if (! function_exists('module_enabled')) {
    function module_enabled(string $slug): bool
    {
        return app(ModuleManager::class)->isEnabled($slug);
    }
}

if (! function_exists('admin_path')) {
    /**
     * Build a URL path inside the admin panel: admin_path('users') -> /admin/users
     */
    function admin_path(string $path = ''): string
    {
        return '/'.trim(config('starter.admin_path').'/'.ltrim($path, '/'), '/');
    }
}

if (! function_exists('initials')) {
    function initials(?string $name): string
    {
        $parts = preg_split('/\s+/', trim(preg_replace('/[^\pL\pN\s]/u', '', (string) $name))) ?: [];
        $letters = array_map(fn ($p) => mb_strtoupper(mb_substr($p, 0, 1)), array_slice(array_filter($parts), 0, 2));

        return implode('', $letters) ?: '?';
    }
}

if (! function_exists('avatar_color')) {
    /**
     * Stable colour for a name, used for initials avatars.
     */
    function avatar_color(?string $name): string
    {
        $colors = ['#2563eb', '#7c3aed', '#db2777', '#ea580c', '#16a34a', '#0891b2', '#b45309', '#4f46e5'];

        return $colors[abs(crc32((string) $name)) % count($colors)];
    }
}

if (! function_exists('frontend_url')) {
    /**
     * A URL on the separate frontend (FRONTEND_URL), or null when there is none.
     *   frontend_url('/reset-password', ['token' => …])  →  https://www.client.com/reset-password?token=…
     *
     * @param  array<string, mixed>  $query
     */
    function frontend_url(string $path = '/', array $query = []): ?string
    {
        $base = (string) config('starter.headless.frontend_url');
        if ($base === '') {
            return null;
        }

        return $base.'/'.ltrim($path, '/').($query ? '?'.http_build_query($query) : '');
    }
}

if (! function_exists('absolute_url')) {
    /**
     * Make a stored image / file URL absolute (the frontend runs on another domain).
     * "/storage/x.jpg" → "https://api.client.com/storage/x.jpg"; full URLs and null stay as they are.
     */
    function absolute_url(?string $url): ?string
    {
        if ($url === null || $url === '') {
            return null;
        }

        return preg_match('#^(https?:)?//#i', $url) ? $url : url($url);
    }
}

if (! function_exists('trans_text')) {
    /**
     * Translate a label that comes from data or config (menu labels, option labels, component props).
     * Unlike __(), always returns text: __('auth') would return the whole lang/en/auth.php array.
     * Non-strings (null, HtmlString…) and untranslated texts come back unchanged.
     */
    function trans_text(mixed $value, array $replace = []): mixed
    {
        if (! is_string($value) || $value === '') {
            return $value;
        }
        $translated = __($value, $replace);

        return is_string($translated) ? $translated : $value;
    }
}
