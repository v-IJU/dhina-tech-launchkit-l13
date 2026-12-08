<?php

namespace Tests\Feature;

use App\Core\Localization\AdminLocales;
use App\Core\Settings\SettingsRepository;
use App\Models\User;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/** Admin panel languages: each user picks theirs; texts come from lang/xx.json. */
class AdminLanguagesTest extends TestCase
{
    private function enable(string ...$codes): void
    {
        app(SettingsRepository::class)->set(['admin_locales' => implode(',', $codes)]);
    }

    public function test_only_english_by_default(): void
    {
        $this->assertSame(['en'], AdminLocales::enabled());
        $this->assertFalse(AdminLocales::isMultilingual());
        $this->assertSame('en', AdminLocales::for(User::factory()->make(['locale' => 'de'])));
    }

    public function test_the_admin_panel_follows_the_users_language(): void
    {
        $this->enable('de');
        app('translator')->addLines(['*.Dashboard' => 'Übersicht', '*.Home' => 'Startseite'], 'de', '*');
        $admin = $this->superAdmin();
        $admin->update(['locale' => 'de']);

        $this->actingAs($admin)->get($this->admin(''))->assertOk()
            ->assertSee('<html lang="de"', false)
            ->assertSee('Übersicht')
            ->assertSee('Startseite');

        // another user, no choice: the admin default (English)
        $this->actingAs($this->superAdmin())->get($this->admin(''))->assertOk()->assertSee('<html lang="en"', false);
    }

    public function test_a_language_that_is_not_enabled_falls_back(): void
    {
        $admin = $this->superAdmin();
        $admin->update(['locale' => 'de']);   // chosen earlier, since switched off

        $this->actingAs($admin)->get($this->admin(''))->assertOk()->assertSee('<html lang="en"', false);
    }

    public function test_users_pick_their_language_in_my_profile(): void
    {
        $this->enable('de', 'ar');
        $admin = $this->superAdmin();
        $base = ['first_name' => 'Ada', 'last_name' => 'Admin', 'email' => $admin->email];

        $this->actingAs($admin)->get($this->admin('profile'))->assertOk()->assertSee('name="locale"', false);
        $this->put($this->admin('profile'), $base + ['locale' => 'de'])->assertSessionHasNoErrors();
        $this->assertSame('de', $admin->fresh()->locale);
        $this->assertSame('de', $admin->fresh()->preferredLocale());   // emails go out in German

        $this->put($this->admin('profile'), $base + ['locale' => 'fr'])->assertSessionHasErrors('locale');   // not enabled
    }

    public function test_right_to_left_languages_flip_the_layout(): void
    {
        $this->enable('ar');
        $admin = $this->superAdmin();
        $admin->update(['locale' => 'ar']);

        $this->actingAs($admin)->get($this->admin(''))->assertOk()->assertSee('dir="rtl"', false);
    }

    public function test_labels_that_match_a_language_file_name_still_render(): void
    {
        // After `php artisan lang:publish`, __('auth') returns the whole lang/en/auth.php array.
        app('translator')->addLines(['auth.failed' => 'These credentials do not match our records.'], 'en');
        $this->assertIsArray(__('auth'));
        $this->assertSame('auth', trans_text('auth'));
        $this->assertNull(trans_text(null));

        // Activity log named "auth" (sign-ins) appears as a filter option: the page used to crash here.
        activity('auth')->log('Signed in');
        $this->actingAs($this->superAdmin())->get($this->admin('activity'))->assertOk();

        $html = Blade::render('<x-admin.form.select name="x" label="auth" :options="[\'a\' => \'auth\']" />');
        $this->assertStringContainsString('>auth<', preg_replace('/\s+/', '', $html));
    }

    public function test_lang_missing_lists_and_writes_untranslated_texts(): void
    {
        $file = lang_path('zz.json');
        File::delete($file);
        try {
            $this->artisan('lang:missing zz')->assertSuccessful();
            $this->assertFileDoesNotExist($file);

            $this->artisan('lang:missing zz --write')->assertSuccessful();
            $lines = json_decode((string) file_get_contents($file), true);
            $this->assertArrayHasKey('Dashboard', $lines);          // menu label from module.json
            $this->assertArrayHasKey('Nothing here yet.', $lines);  // component default
            $this->assertSame('Dashboard', $lines['Dashboard']);    // English until translated

            $lines['Dashboard'] = 'Translated';
            file_put_contents($file, json_encode($lines));
            $this->artisan('lang:missing zz --write')->assertSuccessful();
            $this->assertSame('Translated', json_decode((string) file_get_contents($file), true)['Dashboard']);   // never overwritten
        } finally {
            File::delete($file);
        }
    }
}
