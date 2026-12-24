<?php

namespace Ashraf\SeoPanel\Tests\Feature;

use Ashraf\SeoPanel\Events\RedirectRequested;
use Ashraf\SeoPanel\Livewire\BulkEditor;
use Ashraf\SeoPanel\Livewire\Dashboard;
use Ashraf\SeoPanel\Livewire\NotFoundLog;
use Ashraf\SeoPanel\Livewire\OrphanPages;
use Ashraf\SeoPanel\Models\SeoNotFound;
use Ashraf\SeoPanel\Models\SeoRedirect;
use Ashraf\SeoPanel\Models\SeoSearchStat;
use Ashraf\SeoPanel\Tests\TestCase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;

class ScreensTest extends TestCase
{
    private function allow(): void
    {
        $this->signIn();
        Gate::define('seo-panel', fn ($user) => true);
    }

    public function test_every_screen_is_closed_until_the_app_allows_it(): void
    {
        $screens = ['dashboard', 'bulk-editor', 'not-found', 'orphans', 'redirects'];
        $this->signIn();
        foreach ($screens as $screen) {
            Livewire::test("seo-panel.{$screen}")->assertForbidden();
        }

        $allowed = true;
        Gate::define('seo-panel', function ($user) use (&$allowed) {
            return $allowed;
        });
        foreach ($screens as $screen) {
            $allowed = true;
            $test = Livewire::test("seo-panel.{$screen}")->assertOk();
            $allowed = false;
            $test->call('$refresh')->assertForbidden();
        }
    }

    public function test_dashboard_counts_filters_and_sorts(): void
    {
        $this->allow();
        config(['seo-panel.locales' => ['en'], 'seo-panel.sources.0.edit' => '/admin/pages/{id}']);
        $good = $this->goodPage();
        $good->storeSeoScores();
        $bad = $this->page(['en_title' => 'Weak page']);
        $bad->storeSeoScores();
        $this->page(['en_title' => 'Never scored']);
        $this->page(['en_title' => 'Draft page', 'is_published' => false])->storeSeoScores();
        SeoSearchStat::create(['path_hash' => hash('sha256', '/p/'.$bad->en_slug), 'path' => '/p/'.$bad->en_slug, 'clicks' => 7, 'impressions' => 1234, 'position' => 8.4, 'queries' => [['query' => 'weak <query>', 'clicks' => 7, 'impressions' => 1, 'position' => 1]]]);

        $test = Livewire::test(Dashboard::class)
            ->assertSee('Weak page')->assertSee('Never scored')->assertDontSee('Draft page')
            ->assertSee('/admin/pages/'.$bad->id, false)->assertSee('1,234')->assertSee('weak &lt;query&gt;', false);
        $this->assertSame(['pages' => 3, 'below' => 1, 'no_keyword' => 2, 'unscored' => 1, 'noindex' => 0], array_intersect_key($test->instance()->summary(), array_flip(['pages', 'below', 'no_keyword', 'unscored', 'noindex'])));

        $test->set('show', 'below')->assertSee('Weak page')->assertDontSee($good->en_title)->assertDontSee('Never scored')
            ->set('show', 'all')->set('issue', 'images')->assertSee('Weak page')->assertDontSee($good->en_title)
            ->set('issue', '')->set('search', 'never')->assertSee('Never scored')->assertDontSee('Weak page');
        Livewire::test(Dashboard::class)->set('show', 'nonsense')->set('issue', 'nonsense')->set('locale', 'xx')->set('page', -5)->assertOk();
    }

    public function test_dashboard_pages_through_long_lists(): void
    {
        $this->allow();
        config(['seo-panel.locales' => ['en']]);
        foreach (range(10, 40) as $i) {
            $this->page(['en_title' => "Entry {$i}"]);
        }
        Livewire::test(Dashboard::class)->assertSee('Entry 10')->assertDontSee('Entry 40')
            ->call('goTo', 2)->assertSee('Entry 40')->assertDontSee('Entry 10')
            ->set('search', 'Entry 1')->assertSet('page', 1)->assertSee('Entry 10');
    }

    public function test_bulk_editor_saves_only_the_row_and_language_asked_for(): void
    {
        $this->allow();
        $a = $this->page(['en_title' => 'First', 'en_meta_description' => 'old']);
        $b = $this->page(['en_title' => 'Second', 'en_meta_description' => 'keep', 'is_published' => false]);
        $a->setFocusKeyword('en', 'one', ['two']);
        $a->setSeoMeta('en', ['canonical' => 'https://x.test/a', 'og_title' => 'Share']);

        Livewire::test(BulkEditor::class)->set('locale', 'en')
            ->assertSee('First')->assertSee('Second')
            ->assertSet("rows.{$a->id}.keyword", 'one')->assertSet("rows.{$a->id}.description", 'old')
            ->set("rows.{$a->id}", ['keyword' => 'new keyword', 'title' => 'SEO title', 'description' => 'new text', 'noindex' => true])
            ->set("rows.{$b->id}.description", 'not saved')
            ->call('save', $a->id)->assertHasNoErrors();

        $a->refresh();
        $this->assertSame(['new keyword', ['two'], 'new text'], [$a->focusKeyword('en'), $a->secondaryKeywords('en'), $a->en_meta_description]);
        $meta = $a->seoMetaFor('en');
        $this->assertSame(['SEO title', true, 'https://x.test/a', 'Share'], [$meta->title, $meta->noindex, $meta->canonical, $meta->og_title]);
        $this->assertSame('keep', $b->fresh()->en_meta_description);
        $this->assertSame(1, $a->seoScores()->where('locale', 'en')->count());
        $this->assertNull($a->focusKeyword('ar'));
    }

    public function test_bulk_editor_does_not_let_a_published_page_fall_below_the_required_score(): void
    {
        $this->allow();
        config(['seo-panel.locales' => ['en']]);
        $page = $this->goodPage();
        $draft = $this->goodPage(['is_published' => false]);
        $test = Livewire::test(BulkEditor::class);
        $test->set("rows.{$page->id}.description", 'short')->call('save', $page->id)->assertHasErrors("rows.{$page->id}");
        $this->assertSame(self::goodValues()['en_meta_description'], $page->fresh()->en_meta_description);
        $test->set("rows.{$draft->id}.description", 'short')->call('save', $draft->id)->assertHasNoErrors("rows.{$draft->id}");
        $this->assertSame('short', $draft->fresh()->en_meta_description);

        config(['seo-panel.bulk_enforces_score' => false]);
        $test->call('save', $page->id)->assertHasNoErrors("rows.{$page->id}");
        $this->assertSame('short', $page->fresh()->en_meta_description);
    }

    public function test_bulk_editor_ignores_unknown_pages_and_hostile_values(): void
    {
        $this->allow();
        $page = $this->page(['en_meta_description' => 'old']);
        Livewire::test(BulkEditor::class)->set('locale', 'en')->call('save', 999)->assertOk()
            ->set("rows.{$page->id}", ['keyword' => ['x'], 'description' => ['y'], 'title' => null, 'is_published' => false])->call('save', $page->id)->assertOk()
            ->set('source', 99)->assertOk();
        $this->assertTrue($page->fresh()->is_published);
        $this->assertSame('old', $page->fresh()->en_meta_description);
    }

    public function test_missing_page_becomes_a_redirect(): void
    {
        $this->allow();
        SeoNotFound::record('/old-page');
        $row = SeoNotFound::sole();
        $test = Livewire::test(NotFoundLog::class)->assertSee('/old-page');

        $test->set("targets.{$row->id}", '/new')->call('redirectTo', $row->id)->assertHasErrors("targets.{$row->id}"); // nobody handles redirects
        $this->assertSame(1, SeoNotFound::count());

        config(['seo-panel.redirects' => true]);
        foreach (['', 'https://evil.test/x', '//evil.test', 'javascript:alert(1)', '/old-page/', '/old-page?x=1'] as $bad) {
            $test->set("targets.{$row->id}", $bad)->call('redirectTo', $row->id)->assertHasErrors("targets.{$row->id}");
        }
        $test->set("targets.{$row->id}", 'http://localhost/ar/'.rawurlencode('جديد'))->call('redirectTo', $row->id)->assertHasNoErrors();
        $this->assertSame('/ar/جديد', SeoRedirect::target('/old-page'));
        $this->assertSame(0, SeoNotFound::count());
    }

    public function test_an_app_with_its_own_redirects_gets_an_event(): void
    {
        $this->allow();
        SeoNotFound::record('/old-page');
        $id = SeoNotFound::sole()->id;
        $got = null;
        Event::listen(RedirectRequested::class, function (RedirectRequested $e) use (&$got) {
            $got = [$e->from, $e->to];
        });
        Livewire::test(NotFoundLog::class)->set("targets.{$id}", '/new')->call('redirectTo', $id)->assertHasNoErrors();
        $this->assertSame(['/old-page', '/new'], $got);
        $this->assertSame([0, 0], [SeoRedirect::count(), SeoNotFound::count()]);
    }

    public function test_missing_pages_can_be_removed(): void
    {
        $this->allow();
        foreach (['/a1', '/a2', '/a3'] as $path) {
            SeoNotFound::record($path);
        }
        Livewire::test(NotFoundLog::class)->call('remove', SeoNotFound::first()->id)->assertDontSee('/a1')->call('clear')->assertDontSee('/a2');
        $this->assertSame(0, SeoNotFound::count());
    }

    public function test_orphan_screen_lists_pages(): void
    {
        $this->allow();
        $this->page(['en_title' => 'Lonely page', 'ar_title' => '']);
        Livewire::test(OrphanPages::class)->assertSee('Lonely page')->set('locale', 'ar')->assertDontSee('Lonely page');
    }
}
