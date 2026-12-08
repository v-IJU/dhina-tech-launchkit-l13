<?php

namespace Tests\Feature;

use App\Core\Modules\ModuleManager;
use App\Modules\Settings\Support\SettingDefinitions;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/** Website settings (SEO, social, headless, maintenance, website languages) follow the Pages module. */
class SettingsWebsiteTabsTest extends TestCase
{
    private string $pagesJson;

    private string $original;

    protected function setUp(): void
    {
        parent::setUp();
        $this->pagesJson = app_path('Modules/Pages/module.json');
        $this->original = (string) File::get($this->pagesJson);
        $this->beforeApplicationDestroyed(fn () => File::put($this->pagesJson, $this->original));
    }

    public function test_website_settings_show_while_the_website_is_on(): void
    {
        $tabs = SettingDefinitions::tabs();
        foreach (['seo', 'social', 'headless', 'maintenance'] as $tab) {
            $this->assertArrayHasKey($tab, $tabs);
        }
        $this->assertArrayHasKey('website_locales', $tabs['languages']['fields']);
        $this->actingAs($this->superAdmin())->get(route('admin.settings.edit', ['tab' => 'languages']))->assertOk()
            ->assertSee('tab=maintenance', false)->assertSeeText('Also show the website in');
    }

    public function test_website_settings_are_hidden_and_not_validated_without_the_website(): void
    {
        app(ModuleManager::class)->setEnabled('pages', false);

        $tabs = SettingDefinitions::tabs();
        foreach (['seo', 'social', 'headless', 'maintenance'] as $tab) {
            $this->assertArrayNotHasKey($tab, $tabs, "{$tab} should be hidden without the website");
        }
        $this->assertArrayNotHasKey('default_locale', $tabs['languages']['fields']);
        $this->assertArrayNotHasKey('website_locales', $tabs['languages']['fields']);
        $this->assertArrayHasKey('admin_locales', $tabs['languages']['fields']);   // admin languages stay
        $this->assertArrayHasKey('general', $tabs);                                // site name / branding stay

        $this->actingAs($this->superAdmin());
        $this->get(route('admin.settings.edit', ['tab' => 'languages']))->assertOk()
            ->assertSeeText('Admin panel also in')
            ->assertDontSeeText('Also show the website in')
            ->assertDontSee('tab=maintenance', false)
            ->assertDontSee('tab=headless', false);
        $this->put(route('admin.settings.update', 'seo'), [])->assertNotFound();
        // saving the languages tab doesn't ask for the hidden website "Main language"
        $this->put(route('admin.settings.update', 'languages'), ['admin_default_locale' => 'en'])->assertSessionHasNoErrors();
    }
}
