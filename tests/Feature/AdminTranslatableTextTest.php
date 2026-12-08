<?php

namespace Tests\Feature;

use Illuminate\Support\Str;
use Symfony\Component\Finder\Finder;
use Tests\TestCase;

/**
 * Admin panel text must be translatable: every visible text in admin views goes through __()
 * (so a lang/xx.json file translates it). Fails with file:line for any plain English left in a view.
 *
 * Not a problem? Brand names and codes are allowed below; a text that must stay as is can be printed with
 * {{ 'Text' }}.
 */
class AdminTranslatableTextTest extends TestCase
{
    /** Words that are the same in every language. */
    private const ALLOWED = ['API', 'CSV', 'MCP', 'URL', 'IMAP', 'SMTP', 'OAuth', '2FA', 'ID', 'IP', 'JSON', 'PDF', 'SKU',
        'Stripe', 'Razorpay', 'Google', 'Microsoft', 'Gmail', 'Outlook', 'Zoho', 'cPanel', 'Sentry', 'Claude', 'ChatGPT',
        'Cursor', 'OpenAI', 'Anthropic', 'Gemini', 'WhatsApp', 'Excel', 'Laravel', 'Horizon', 'Telescope', 'Reverb', 'Redis'];

    private const ATTRS = ['placeholder', 'title', 'aria-label', 'alt', 'data-confirm', 'data-confirm-body', 'data-confirm-button'];

    /** @return list<string> */
    public static function adminViewDirs(): array
    {
        return array_values(array_filter([
            resource_path('views/admin'), resource_path('views/auth'), resource_path('views/errors'),
            resource_path('views/components/admin'), ...glob(app_path('Modules/*/Views/admin'), GLOB_ONLYDIR),
        ], 'is_dir'));
    }

    public function test_admin_views_have_no_untranslated_text(): void
    {
        $files = iterator_to_array(Finder::create()->files()->in(self::adminViewDirs())->name('*.blade.php'));
        $files[] = new \SplFileInfo(resource_path('views/layouts/admin.blade.php'));
        $files[] = new \SplFileInfo(resource_path('views/layouts/auth.blade.php'));

        $problems = [];
        foreach ($files as $file) {
            $path = Str::after($file->getRealPath(), base_path().'/');
            foreach (self::untranslated((string) file_get_contents($file->getRealPath())) as [$line, $text]) {
                $problems[] = "{$path}:{$line}  \"{$text}\"";
            }
        }

        $this->assertSame([], $problems, "Wrap these in {{ __('...') }} (lang/xx.json translates them):\n".implode("\n", $problems));
    }

    /** @return list<array{int, string}> */
    public static function untranslated(string $src): array
    {
        $found = [];
        // 1. Blank out everything that is not plain markup text, keeping line numbers (replace with spaces/newlines).
        $blank = fn (string $m) => preg_replace('/[^\n]/', ' ', $m);
        $src = preg_replace_callback('/\{\{--.*?--\}\}/s', fn ($m) => $blank($m[0]), $src);
        $src = preg_replace_callback('/@php\b(?!\s*\().*?@endphp/s', fn ($m) => $blank($m[0]), $src);
        $src = preg_replace_callback('#<(script|style|code|pre|kbd|textarea|svg)\b.*?</\1>#si', fn ($m) => $blank($m[0]), $src);
        $src = preg_replace_callback('/<!--.*?-->/s', fn ($m) => $blank($m[0]), $src);
        $src = preg_replace_callback('/\{!!.*?!!\}|\{\{.*?\}\}/s', fn ($m) => $blank($m[0]), $src);
        $src = self::blankDirectives($src, $blank);

        // 2. Static user-facing attributes on plain HTML tags.
        $tagRe = '/<[a-zA-Z\/!](?:"[^"]*"|\'[^\']*\'|[^\'">])*>/s';
        preg_match_all($tagRe, $src, $tags, PREG_OFFSET_CAPTURE);
        foreach ($tags[0] as [$tag, $offset]) {
            if (str_starts_with($tag, '<x-')) {
                continue;   // component props: the component translates its text props itself
            }
            foreach (self::ATTRS as $attr) {
                if (preg_match('/\s'.preg_quote($attr, '/').'="([^"]*)"/', $tag, $a) && self::isText($a[1])) {
                    $found[] = [substr_count(substr($src, 0, $offset), "\n") + 1, trim($a[1])];
                }
            }
        }

        // 3. Text between tags.
        $text = preg_replace_callback($tagRe, fn ($m) => $blank($m[0]), $src);
        foreach (explode("\n", $text) as $n => $line) {
            if (self::isText($line)) {
                $found[] = [$n + 1, trim(preg_replace('/\s+/', ' ', html_entity_decode($line)))];
            }
        }

        return $found;
    }

    private static function blankDirectives(string $src, \Closure $blank): string
    {
        $out = '';
        $len = strlen($src);
        for ($i = 0; $i < $len; $i++) {
            if ($src[$i] === '@' && preg_match('/\G@[A-Za-z_]+/', $src, $m, 0, $i)
                && ($i === 0 || ! preg_match('/[A-Za-z0-9._\-+]/', $src[$i - 1]) || preg_match('/\G@(if|else|elseif|endif|foreach|endforeach|can|endcan|unless|endunless|isset|endisset|error|enderror|class|checked|selected|disabled)\b/', $src, $x, 0, $i))) {
                $j = $i + strlen($m[0]);
                $k = $j;
                while ($k < $len && ($src[$k] === ' ' || $src[$k] === "\t")) {
                    $k++;
                }
                if ($k < $len && $src[$k] === '(') {
                    $depth = 0;
                    for (; $k < $len; $k++) {
                        $depth += $src[$k] === '(' ? 1 : ($src[$k] === ')' ? -1 : 0);
                        if ($depth === 0) {
                            break;
                        }
                    }
                    $j = $k + 1;
                }
                $out .= $blank(substr($src, $i, $j - $i));
                $i = $j - 1;

                continue;
            }
            $out .= $src[$i];
        }

        return $out;
    }

    private static function isText(string $s): bool
    {
        $s = trim(html_entity_decode($s));
        if ($s === '' || ! preg_match('/[A-Za-z]{2,}/', $s)) {
            return false;
        }
        // codes, paths, URLs, placeholders like e.g. "acme.test" or "/blog/:slug"
        if (preg_match('#^(https?://|/|[a-z0-9_.\-]+\.[a-z]{2,}$|[a-z0-9_.\-:*/]+$)#i', $s) && ! str_contains($s, ' ')) {
            return false;
        }
        $words = preg_split('/[\s,.;:()·|\/—–\-+&]+/u', $s, -1, PREG_SPLIT_NO_EMPTY);

        return array_diff($words, self::ALLOWED) !== [] && (bool) preg_match('/[A-Za-z]{2,}/', implode(' ', array_diff($words, self::ALLOWED)));
    }
}
