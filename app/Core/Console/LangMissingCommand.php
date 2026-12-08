<?php

declare(strict_types=1);

namespace App\Core\Console;

use App\Core\Localization\Locales;
use Illuminate\Console\Command;
use Symfony\Component\Finder\Finder;

/**
 * Lists the texts not yet translated into a language, from every __('...') in the code plus the labels
 * modules and settings define (menus, permissions, setting labels and hints, component defaults).
 *
 *   php artisan lang:missing de            # what is missing in lang/de.json
 *   php artisan lang:missing de --write    # add the missing texts to lang/de.json (English for now) to translate
 */
class LangMissingCommand extends Command
{
    protected $signature = 'lang:missing {locale : Language code, e.g. de, hi, ar} {--write : Add the missing texts to lang/<locale>.json}';

    protected $description = 'List (or add) texts not yet translated into a language';

    public function handle(): int
    {
        $locale = (string) $this->argument('locale');
        if (! preg_match('/^[a-z]{2,3}(_[A-Z]{2})?$/', $locale)) {
            $this->components->error('Use a language code like de, hi or pt_BR.');

            return self::FAILURE;
        }
        if (! array_key_exists($locale, Locales::available())) {
            $this->components->warn("{$locale} is not in config/starter.php 'locales'; add it there to offer it in Settings > Languages.");
        }

        $file = lang_path("{$locale}.json");
        $existing = is_file($file) ? (array) json_decode((string) file_get_contents($file), true) : [];
        $keys = self::collectKeys();
        $missing = array_values(array_diff($keys, array_keys($existing)));

        $this->components->info(count($keys).' texts in the app, '.count($existing).' in lang/'.$locale.'.json, '.count($missing).' missing.');

        if ($missing === []) {
            return self::SUCCESS;
        }
        if (! $this->option('write')) {
            foreach (array_slice($missing, 0, 50) as $key) {
                $this->line('  '.$key);
            }
            if (count($missing) > 50) {
                $this->line('  … and '.(count($missing) - 50).' more. Run with --write to add them all to the file.');
            }

            return self::SUCCESS;
        }

        foreach ($missing as $key) {
            $existing[$key] = $key;   // English until translated; the app keeps working meanwhile
        }
        ksort($existing, SORT_NATURAL | SORT_FLAG_CASE);
        file_put_contents($file, json_encode($existing, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)."\n");
        $this->components->info(count($missing)." texts added to lang/{$locale}.json. Translate the values (keep :placeholders and <tags> as they are).");

        return self::SUCCESS;
    }

    /** @return list<string> */
    public static function collectKeys(): array
    {
        $keys = [];
        $add = function (string $s) use (&$keys) {
            if ($s !== '' && preg_match('/[A-Za-z]/', $s)) {
                $keys[$s] = true;
            }
        };
        $str = "'((?:[^'\\\\]|\\\\.)*)'";
        $unquote = fn (string $s) => str_replace(["\\'", '\\\\'], ["'", '\\'], $s);

        // 1. __('...'), @lang('...'), trans('...') in code and views
        foreach (Finder::create()->files()->in([app_path(), resource_path('views')])->name('*.php') as $f) {
            $code = (string) file_get_contents($f->getRealPath());
            preg_match_all("/(?:__|trans|@lang)\\(\\s*{$str}/", $code, $m);
            array_map(fn ($s) => $add($unquote($s)), $m[1]);

            // 2. labels defined in PHP arrays ('label' => 'Text', 'hint' => ..., 'description' => ..., 'title' => ...)
            if (! str_ends_with($f->getFilename(), '.blade.php')) {
                preg_match_all("/'(?:label|hint|description|title|group|message)'\\s*=>\\s*{$str}/", $code, $m);
                array_map(fn ($s) => $add($unquote($s)), $m[1]);
            }
        }

        // 3. component @props defaults ('message' => 'Nothing here yet.')
        foreach (Finder::create()->files()->in(resource_path('views/components'))->name('*.blade.php') as $f) {
            if (preg_match('/@props\((\[.*?\])\)/s', (string) file_get_contents($f->getRealPath()), $props)) {
                preg_match_all("/=>\\s*{$str}/", $props[1], $m);
                array_map(fn ($s) => $add($unquote($s)), array_filter($m[1], fn ($s) => str_contains($s, ' ') || ctype_upper($s[0] ?? 'x')));
            }
        }

        // 4. module.json: menu labels and groups, permission labels
        foreach (glob(app_path('Modules/*/module.json')) ?: [] as $json) {
            $def = (array) json_decode((string) file_get_contents($json), true);
            foreach ($def['permissions'] ?? [] as $p) {
                $add((string) ($p['label'] ?? ''));
            }
            $menus = $def['menu'] ?? [];
            while ($menus) {
                $item = array_shift($menus);
                $add((string) ($item['label'] ?? ''));
                $add((string) ($item['group'] ?? ''));
                array_push($menus, ...($item['children'] ?? []));
            }
        }
        foreach ((array) config('starter.menu_groups', []) as $key => $value) {
            $add((string) (is_string($key) ? $key : $value));
        }
        foreach (['View', 'Create', 'Edit', 'Delete', 'Home', 'Active', 'Inactive'] as $word) {
            $add($word);
        }

        $list = array_keys($keys);
        sort($list, SORT_NATURAL | SORT_FLAG_CASE);

        return $list;
    }
}
