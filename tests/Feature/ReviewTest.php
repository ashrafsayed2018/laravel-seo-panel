<?php

namespace Ashraf\SeoPanel\Tests\Feature;

use Ashraf\SeoPanel\Events\SeoSlugChanged;
use Ashraf\SeoPanel\Livewire\BulkEditor;
use Ashraf\SeoPanel\Livewire\Dashboard;
use Ashraf\SeoPanel\Livewire\NotFoundLog;
use Ashraf\SeoPanel\Models\SeoNotFound;
use Ashraf\SeoPanel\Models\SeoScoreRecord;
use Ashraf\SeoPanel\Support\Html;
use Ashraf\SeoPanel\Support\LinkGraph;
use Ashraf\SeoPanel\Support\LinkSuggester;
use Ashraf\SeoPanel\Support\SeoScore;
use Ashraf\SeoPanel\Tests\Support\Page;
use Ashraf\SeoPanel\Tests\TestCase;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;

/** Problems found in the code review of the whole package. */
class ReviewTest extends TestCase
{
    private function allow(): void
    {
        $this->signIn();
        Gate::define('seo-panel', fn ($user) => true);
    }

    public function test_scores_of_another_ruleset_are_never_mixed_in(): void
    {
        $this->allow();
        config(['seo-panel.locales' => ['en']]);
        $this->goodPage()->storeSeoScores();
        $this->artisan('seo-panel:rescore', ['--ruleset' => 2])->assertSuccessful();
        $this->assertSame(1, SeoScoreRecord::sole()->ruleset, 'trying another ruleset saves nothing');

        config(['seo-panel.ruleset' => 2]);
        $this->assertSame(1, Livewire::test(Dashboard::class)->instance()->summary()['unscored']);
    }

    public function test_very_large_contents_are_still_read(): void
    {
        $html = '<p>Dryer repair <img src="data:image/png;base64,'.str_repeat('QUJD', 700000).'" alt="x"></p><style>'.str_repeat('a{}', 100000).'</style>'.str_repeat('<p>One short sentence. </p>', 4000);
        $start = microtime(true);
        $result = SeoScore::analyze(['keyword' => 'dryer repair', 'html' => $html, 'host' => 'localhost']);
        $this->assertSame(12003 - 1, collect($result['checks'])->firstWhere('id', 'content_length')['n']);
        $this->assertSame([], LinkSuggester::suggest('en', $html));
        $this->assertLessThan(5, microtime(true) - $start);
    }

    public function test_link_suggestions_stay_fast_on_a_big_site(): void
    {
        $rows = [];
        foreach (range(1, 1500) as $i) {
            $rows[] = ['en_title' => "Service number {$i} in area", 'ar_title' => '', 'en_slug' => "s-{$i}", 'en_content' => '<a href="/p/s-'.($i - 1).'">x</a>', 'is_published' => true];
        }
        foreach (array_chunk($rows, 100) as $chunk) {
            Page::insert($chunk);
        }
        $start = microtime(true);
        LinkSuggester::suggest('en', str_repeat('<p>Some words that are about nothing in particular here.</p>', 200));
        $this->assertCount(1, LinkGraph::orphans());
        $this->assertLessThan(3, microtime(true) - $start);
    }

    public function test_a_link_without_the_language_prefix_still_counts(): void
    {
        config(['seo-panel.locales' => ['ar', 'en']]);
        $this->page(['ar_title' => 'تصليح نشافات', 'ar_slug' => 'تصليح-نشافات', 'en_title' => '']);
        $html = '<p>تصليح نشافات <a href="/p/'.rawurlencode('تصليح-نشافات').'">هنا</a></p>';
        $this->assertSame([], LinkSuggester::suggest('ar', $html));
        $this->page(['ar_title' => '', 'en_title' => '', 'ar_content' => $html]);
        $this->assertSame([], LinkGraph::orphans());
    }

    public function test_the_stored_score_uses_the_new_keyword_when_the_old_one_was_loaded(): void
    {
        $page = $this->goodPage()->load('focusKeywords');
        $page->setFocusKeyword('en', 'something else');
        $page->storeSeoScores();
        $this->assertLessThan(60, $page->seoScores()->where('locale', 'en')->value('score'));
    }

    public function test_search_treats_wildcards_as_text(): void
    {
        $this->allow();
        $this->page(['en_title' => '50% off']);
        $this->page(['en_title' => 'Other']);
        Livewire::test(BulkEditor::class)->set('locale', 'en')->set('search', '%')->assertSee('50% off')->assertDontSee('Other');
    }

    public function test_other_exceptions_in_the_bulk_editor_are_not_shown_to_the_user(): void
    {
        $this->allow();
        $page = $this->page();
        Page::saving(fn () => throw new \DomainException('internal detail'));
        try {
            Livewire::test(BulkEditor::class)->set("rows.{$page->id}.description", 'new')->call('save', $page->id)->assertDontSee('internal detail');
        } catch (\DomainException) {
        } finally {
            Page::flushEventListeners();
            Page::clearBootedModels();
        }
        $this->assertNull($page->fresh()->en_meta_description);
    }

    public function test_a_redirect_from_the_log_that_fails_keeps_the_row(): void
    {
        $this->allow();
        SeoNotFound::record('/old');
        \Illuminate\Support\Facades\Event::listen(\Ashraf\SeoPanel\Events\RedirectRequested::class, fn () => throw new \RuntimeException('db'));
        $id = SeoNotFound::sole()->id;
        try {
            Livewire::test(NotFoundLog::class)->set("targets.{$id}", '/new')->call('redirectTo', $id);
        } catch (\Throwable) {
        }
        $this->assertSame(1, SeoNotFound::count());
    }

    public function test_head_and_badge_work_with_strict_models(): void
    {
        $page = $this->goodPage();
        \Illuminate\Database\Eloquent\Model::shouldBeStrict();
        try {
            foreach (Page::get() as $row) {
                $this->assertStringContainsString('<title>', Blade::render('<x-seo-head :model="$row" /><x-seo-score :model="$row" locale="en" /><x-seo-schema :model="$row" /><x-seo-sitemap-images :model="$row" />', compact('row')));
                $row->storeSeoScores();
            }
            // A list that selected only some columns
            $partial = Page::query()->select(['id', 'en_title', 'en_slug', 'is_published'])->find($page->id);
            Blade::render('<x-seo-head :model="$row" />', ['row' => $partial]);
            $partial->update(['en_slug' => 'other']);
        } finally {
            \Illuminate\Database\Eloquent\Model::shouldBeStrict(false);
        }
        $this->addToAssertionCount(1);
    }

    public function test_a_partly_loaded_model_does_not_invent_address_changes(): void
    {
        $page = $this->page(['en_slug' => 'a']);
        \Illuminate\Support\Facades\Event::fake([SeoSlugChanged::class]);
        $partial = Page::query()->select(['id', 'en_title'])->find($page->id);
        $partial->update(['en_title' => 'New']);
        \Illuminate\Support\Facades\Event::assertNotDispatched(SeoSlugChanged::class);
        $this->assertNotNull($partial);
    }

    public function test_numbers_and_code_in_links_do_not_break_the_reader(): void
    {
        $this->assertSame('/p/a', Html::internalPath('https://localhost:8000/p/a?x#y', 'localhost'));
        $this->assertNull(Html::internalPath('//cdn.test/a', 'localhost'));
        $this->assertSame('/', Html::internalPath('http://localhost', 'localhost'));
        $this->assertNull(Html::internalPath('http:///broken', 'localhost'));
    }

    public function test_the_dashboard_does_not_run_a_query_per_page(): void
    {
        $this->allow();
        foreach (range(1, 30) as $i) {
            $this->page();
        }
        DB::enableQueryLog();
        Livewire::test(Dashboard::class);
        $this->assertLessThan(15, count(DB::getQueryLog()));
        DB::flushQueryLog();
        Livewire::test(BulkEditor::class);
        $this->assertLessThan(15, count(DB::getQueryLog()));
    }

    public function test_every_text_exists_in_both_languages(): void
    {
        $keys = fn (string $locale) => array_keys(\Illuminate\Support\Arr::dot(require __DIR__."/../../resources/lang/{$locale}/panel.php"));
        $this->assertSame([], array_diff($keys('en'), $keys('ar')));
        $this->assertSame([], array_diff($keys('ar'), $keys('en')));
    }
}
