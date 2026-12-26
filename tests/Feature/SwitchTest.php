<?php

namespace Ashraf\SeoPanel\Tests\Feature;

use Ashraf\SeoPanel\Livewire\PanelSwitch;
use Ashraf\SeoPanel\Models\SeoRedirect;
use Ashraf\SeoPanel\SeoPanel;
use Ashraf\SeoPanel\Tests\Support\Editor;
use Ashraf\SeoPanel\Tests\Support\RoleUser;
use Ashraf\SeoPanel\Tests\Support\User;
use Ashraf\SeoPanel\Tests\TestCase;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

class SwitchTest extends TestCase
{
    private function signInAs(string ...$roles): void
    {
        $user = (new RoleUser)->forceFill(['id' => 1]);
        $user->roles = $roles;
        $this->actingAs($user);
    }

    public function test_an_admin_switches_the_panel_off_and_on_for_everyone(): void
    {
        $this->signInAs('admin');
        $this->assertTrue(SeoPanel::enabled(), 'on until someone switches it off');

        $test = Livewire::test(PanelSwitch::class)->assertSee('role="switch"', false)->assertSee('aria-checked="true"', false);
        $test->call('switchTo', false)->assertSee('aria-checked="false"', false);
        $this->app->forgetScopedInstances(); // the next request
        $this->assertFalse(SeoPanel::enabled());

        $test->call('switchTo', false); // two admins press at the same time
        $this->assertFalse(SeoPanel::enabled());
        $test->call('switchTo', true)->assertSee('aria-checked="true"', false);
        $this->app->forgetScopedInstances();
        $this->assertTrue(SeoPanel::enabled());
        $this->assertSame(1, DB::table('seo_settings')->count());
    }

    public function test_only_the_admin_role_sees_and_uses_it(): void
    {
        // The gate opens the screens, for example for editors. It does not open the switch.
        Gate::define('seo-panel', fn ($user) => true);

        foreach ([['editor'], [], ['Admin']] as $roles) {
            $this->signInAs(...$roles);
            Livewire::test(PanelSwitch::class)->assertOk()->assertDontSee('role="switch"', false)->call('switchTo', false)->assertForbidden();
        }
        $this->signIn(); // a user model without roles
        Livewire::test(PanelSwitch::class)->assertDontSee('role="switch"', false)->call('switchTo', false)->assertForbidden();
        $this->app['auth']->forgetGuards();
        Livewire::test(PanelSwitch::class)->assertDontSee('role="switch"', false)->call('switchTo', false)->assertForbidden();

        $this->assertTrue(SeoPanel::enabled());
        $this->assertSame(0, DB::table('seo_settings')->count());
    }

    public function test_someone_who_loses_the_role_can_no_longer_press_it(): void
    {
        $this->signInAs('admin');
        $test = Livewire::test(PanelSwitch::class);
        $this->signInAs('editor');
        $test->call('switchTo', false)->assertForbidden();
        $this->assertTrue(SeoPanel::enabled());
    }

    public function test_the_role_can_be_another_one_or_a_plain_column(): void
    {
        config(['seo-panel.switch_role' => 'owner']);
        $this->signInAs('admin');
        Livewire::test(PanelSwitch::class)->assertDontSee('role="switch"', false);
        $this->actingAs((new User)->forceFill(['id' => 2, 'role' => 'owner']));
        Livewire::test(PanelSwitch::class)->assertSee('role="switch"', false);

        config(['seo-panel.switch_role' => null]);
        $this->actingAs((new User)->forceFill(['id' => 2, 'role' => null]));
        Livewire::test(PanelSwitch::class)->assertDontSee('role="switch"', false)->call('switchTo', false)->assertForbidden();
    }

    public function test_off_hides_the_panel_and_the_badge_and_pauses_the_publish_rule(): void
    {
        $page = $this->page();
        $editor = Livewire::test(Editor::class, ['page' => $page])->assertSee('id="seo-panel-en"', false);
        $this->assertNotSame([], $page->lowSeoScores());
        try {
            $editor->instance()->validateSeoScore();
            $this->fail('the rule applies while the panel is on');
        } catch (ValidationException) {
        }

        SeoPanel::switchTo(false);
        $editor = Livewire::test(Editor::class, ['page' => $page])->assertOk()->assertDontSee('seo-panel-en', false)->assertDontSee('ashrafSeoPanel', false);
        $editor->instance()->validateSeoScore();
        $this->assertSame([], $page->lowSeoScores());
        $this->assertSame('', trim(Blade::render('<x-seo-score :model="$page" locale="en" />', compact('page'))));

        SeoPanel::switchTo(true);
        Livewire::test(Editor::class, ['page' => $page])->assertSee('id="seo-panel-en"', false);
        $this->assertNotSame([], $page->lowSeoScores());
    }

    public function test_saving_while_it_is_off_keeps_everything_the_writer_entered(): void
    {
        $page = $this->page();
        $page->setFocusKeyword('en', 'dryer repair', ['second'], ['dryer service'], true);
        $page->setSeoMeta('en', ['title' => 'SEO title', 'noindex' => true]);
        SeoPanel::switchTo(false);
        Livewire::test(Editor::class, ['page' => $page])->instance()->saveFocusKeywords($page);

        $this->assertSame(['dryer repair', ['second'], ['dryer service'], true], [$page->focusKeyword('en'), $page->secondaryKeywords('en'), $page->keywordSynonyms('en'), $page->isImportantPage('en')]);
        $this->assertSame(['SEO title', true], [$page->seoMetaFor('en')->title, $page->seoMetaFor('en')->noindex]);
    }

    public function test_the_public_site_does_not_change(): void
    {
        config(['seo-panel.redirects' => true]);
        $page = $this->page();
        $page->setSeoMeta('en', ['title' => 'SEO title', 'noindex' => true]);
        SeoRedirect::point('/old', '/new');
        SeoPanel::switchTo(false);

        $head = Blade::render('<x-seo-head :model="$page" />', ['page' => $page->fresh()]);
        $this->assertStringContainsString('<title>SEO title</title>', $head);
        $this->assertStringContainsString('noindex', $head);
        $this->get('/old')->assertRedirect('http://localhost/new');
    }

    public function test_no_ai_request_is_paid_for_while_it_is_off(): void
    {
        Http::fake();
        config(['seo-panel.ai.enabled' => true, 'seo-panel.ai.key' => 'k']);
        $editor = Livewire::test(Editor::class, ['page' => $this->goodPage()]);
        SeoPanel::switchTo(false);
        $this->assertNotNull($editor->instance()->suggestWithAi('en', 'title')['error']);
        Http::assertNothingSent();
    }

    public function test_the_panel_stays_on_before_the_migration_has_run(): void
    {
        Schema::drop('seo_settings');
        $this->app->forgetScopedInstances();
        $this->assertTrue(SeoPanel::enabled());
        Livewire::test(Editor::class, ['page' => $this->page()])->assertSee('id="seo-panel-en"', false);
    }

    public function test_a_long_list_reads_the_setting_once(): void
    {
        $page = $this->page();
        $this->app->forgetScopedInstances();
        DB::enableQueryLog();
        foreach (range(1, 20) as $i) {
            SeoPanel::enabled();
        }
        $this->assertCount(1, DB::getQueryLog());
        $this->assertNotNull($page);
    }
}
