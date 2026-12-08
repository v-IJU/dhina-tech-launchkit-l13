<?php

declare(strict_types=1);

namespace App\Core\Localization;

use App\Models\User;

/**
 * Admin panel languages (separate from the website's, see Locales).
 *  - default(): Settings > Languages > "Admin panel main language" (English unless changed)
 *  - enabled(): the default + the ones ticked in "Admin panel also in"
 *  - for($user): the user's own choice (My profile > Language) if enabled, else the default
 *
 * Adding a language: add lang/<code>.json (php artisan lang:missing <code> --write starts it), tick it in
 * Settings > Languages, users pick it in My profile. No code changes.
 */
final class AdminLocales
{
    public static function default(): string
    {
        $default = (string) (setting('admin_default_locale') ?: 'en');

        return array_key_exists($default, Locales::available()) ? $default : 'en';
    }

    /** @return list<string> default first */
    public static function enabled(): array
    {
        $extra = setting('admin_locales', []);
        $extra = is_array($extra) ? $extra : array_filter(array_map('trim', explode(',', (string) $extra)));
        $extra = array_values(array_intersect($extra, array_keys(Locales::available())));

        return array_values(array_unique([self::default(), ...$extra]));
    }

    public static function isMultilingual(): bool
    {
        return count(self::enabled()) > 1;
    }

    public static function isEnabled(?string $code): bool
    {
        return $code !== null && in_array($code, self::enabled(), true);
    }

    public static function for(?User $user): string
    {
        $choice = $user?->getAttribute('locale');

        return is_string($choice) && self::isEnabled($choice) ? $choice : self::default();
    }

    /** @return array<string, string> code => "Deutsch (German)" for dropdowns */
    public static function options(): array
    {
        $options = [];
        foreach (self::enabled() as $code) {
            $native = Locales::name($code, true);
            $name = Locales::name($code);
            $options[$code] = $native === $name ? $name : "{$native} ({$name})";
        }

        return $options;
    }
}
