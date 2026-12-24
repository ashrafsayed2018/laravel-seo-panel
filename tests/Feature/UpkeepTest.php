<?php

namespace Ashraf\SeoPanel\Tests\Feature;

use Ashraf\SeoPanel\Events\RedirectRequested;
use Ashraf\SeoPanel\Events\SeoPageDeleted;
use Ashraf\SeoPanel\Livewire\Dashboard;
use Ashraf\SeoPanel\Livewire\NotFoundLog;
use Ashraf\SeoPanel\Livewire\Redirects;
use Ashraf\SeoPanel\Models\SeoNotFound;
use Ashraf\SeoPanel\Models\SeoRedirect;
use Ashraf\SeoPanel\Tests\Support\Editor;
use Ashraf\SeoPanel\Tests\Support\SoftPage;
use Ashraf\SeoPanel\Tests\Support\StampedPage;
use Ashraf\SeoPanel\Tests\TestCase;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;

/** Deleted pages, the redirect screen and important pages that were not updated. */
class UpkeepTest extends TestCase
{
    private function allow(): void
    {
        $this->signIn();
        Gate::define('seo-panel', fn ($user) => true);
    }

    public function test_deleting_a_public_page_announces_every_address(): void
    {
        Event::fake([SeoPageDeleted::class]);
        $this->page(['is_published' => false])->delete();
        Event::assertNotDispatched(SeoPageDeleted::class);

        $this->page(['en_title' => 'Old offer', 'en_slug' => 'old', 'ar_title' => '', 'ar_slug' => null])->delete();
        Event::assertDispatchedTimes(SeoPageDeleted::class, 1);
        Event::assertDispatched(fn (SeoPageDeleted $e) => [$e->locale, $e->path, $e->title] === ['en', '/p/old', 'Old offer']);
    }

    public function test_a_deleted_page_waits_for_a_redirect_in_the_404_screen(): void
    {
        $this->page(['en_slug' => 'ignored'])->delete();
        $this->assertSame(0, SeoNotFound::count(), 'nobody uses the screen');

        $this->allow();
        config(['seo-panel.redirects' => true]);
        foreach (range(1, 3) as $i) {
            SeoNotFound::record('/busy');
        }
        $this->page(['en_title' => 'Old offer', 'en_slug' => 'old', 'ar_slug' => null])->delete();
        $row = SeoNotFound::where('path', '/p/old')->sole();
        $this->assertSame([0, 'Old offer'], [$row->hits, $row->title]);

        $test = Livewire::test(NotFoundLog::class)->assertSeeInOrder(['/p/old', '/busy'])->assertSee('Old offer');
        $test->set("targets.{$row->id}", '/p/new')->call('redirectTo', $row->id)->assertHasNoErrors();
        $this->get('/p/old')->assertRedirect('http://localhost/p/new');
    }

    public function test_apps_with_their_own_redirects_get_deleted_pages_too(): void
    {
        Event::listen(RedirectRequested::class, fn () => null);
        $this->page(['en_slug' => 'old', 'ar_slug' => null])->delete();
        $this->assertSame(['/p/old'], SeoNotFound::pluck('path')->all());
    }

    public function test_a_page_that_comes_back_leaves_the_list(): void
    {
        config(['seo-panel.redirects' => true]);
        Schema::table('test_pages', fn (Blueprint $t) => $t->softDeletes());
        config(['seo-panel.sources.0.model' => SoftPage::class]);
        $page = SoftPage::create(['en_title' => 'A', 'en_slug' => 'a']);
        $page->delete();
        $this->assertSame(1, SeoNotFound::count());
        $page->restore();
        $this->assertSame(0, SeoNotFound::count());

        // Deleting it for good after the trash does not list it twice
        $page->delete();
        $page->forceDelete();
        $this->assertSame(1, SeoNotFound::count());
        SoftPage::create(['en_title' => 'B', 'en_slug' => 'a']);
        $this->assertSame(0, SeoNotFound::count());
    }

    public function test_deleted_pages_are_not_pushed_out_by_a_full_log(): void
    {
        config(['seo-panel.redirects' => true, 'seo-panel.not_found.enabled' => true, 'seo-panel.not_found.max' => 2]);
        $this->page(['en_slug' => 'old', 'ar_slug' => null])->delete();
        foreach (['/x1', '/x2', '/x3'] as $path) {
            $this->get($path);
        }
        $this->assertSame(['/p/old', '/x3'], SeoNotFound::orderBy('path')->pluck('path')->all());
        $this->get('/p/old');
        $this->assertSame(1, SeoNotFound::where('path', '/p/old')->value('hits'));
    }

    public function test_redirect_screen_adds_searches_and_removes(): void
    {
        Livewire::test(Redirects::class)->assertForbidden();
        $this->allow();
        Livewire::test(Redirects::class)->assertSee('seo-panel.redirects')->set('from', '/a')->set('to', '/b')->call('add');
        $this->assertSame(0, SeoRedirect::count(), 'switched off');

        config(['seo-panel.redirects' => true]);
        $test = Livewire::test(Redirects::class);
        foreach ([['', '/b'], ['/a', ''], ['/a', '/a/'], ['https://evil.test/a', '/b'], ['/a', 'https://evil.test/b'], ['/a', 'javascript:x'], ['/', '/b'], ['/'.str_repeat('a', 600), '/b']] as [$from, $to]) {
            $test->set('from', $from)->set('to', $to)->call('add')->assertHasErrors('from');
        }
        $test->set('from', 'http://localhost/ar/'.rawurlencode('قديم').'?x=1')->set('to', '/new')->call('add')->assertHasNoErrors()->assertSet('from', '')->assertSee('/ar/قديم');
        $test->set('from', '/new')->set('to', '/newest')->call('add');
        $this->assertSame('/newest', SeoRedirect::target('/ar/قديم'), 'no chains');

        $test->set('search', 'قديم')->assertSee('/ar/قديم')->set('search', '%')->assertDontSee('/ar/قديم')->set('search', '');
        $test->call('remove', SeoRedirect::where('from_path', '/new')->value('id'));
        $this->assertSame(1, SeoRedirect::count());
    }

    public function test_redirects_can_be_pasted_and_downloaded(): void
    {
        $this->allow();
        config(['seo-panel.redirects' => true]);
        $test = Livewire::test(Redirects::class)
            ->set('csv', "from,to\r\n/a,/b\n\"/c,d\",/e\n/bad\n/f\t/g\nhttps://evil.test/x,/y\n\n/h;/i")->call('import');
        $this->assertSame(['/a' => '/b', '/c,d' => '/e', '/f' => '/g', '/h' => '/i'], SeoRedirect::orderBy('from_path')->pluck('to_path', 'from_path')->all());
        $test->assertSet('imported', 4)->assertSet('skipped', [4, 6])->assertSet('csv', "/bad\nhttps://evil.test/x,/y");

        $test->call('export')->assertFileDownloaded('redirects.csv', "from,to\n/a,/b\n\"/c,d\",/e\n/f,/g\n/h,/i\n");
    }

    public function test_a_huge_paste_is_refused(): void
    {
        $this->allow();
        config(['seo-panel.redirects' => true]);
        Livewire::test(Redirects::class)->set('csv', str_repeat("/a,/b\n", 2001))->call('import')->assertHasErrors('csv');
        $this->assertSame(0, SeoRedirect::count());
    }

    public function test_important_is_saved_with_the_keyword(): void
    {
        $page = $this->page();
        Livewire::test(Editor::class, ['page' => $page])->assertSet('importantPages.en', false)
            ->set('focusKeywords.en', 'dryer repair')->set('importantPages.en', true)->instance()->saveFocusKeywords($page);
        $this->assertTrue($page->isImportantPage('en'));
        $page->setFocusKeyword('en', 'other words');
        $this->assertTrue($page->isImportantPage('en'));
        Livewire::test(Editor::class, ['page' => $page])->assertSet('importantPages.en', true);
        $this->assertFalse($page->isImportantPage('ar'));
    }

    public function test_important_pages_become_stale_only_when_the_text_does_not_change(): void
    {
        $this->allow();
        config(['seo-panel.locales' => ['en']]);
        $page = $this->goodPage(['en_title' => 'Old pillar']);
        $page->setFocusKeyword('en', 'dryer repair kuwait', null, null, true);
        $page->storeSeoScores();
        $this->goodPage(['en_title' => 'Normal page'])->storeSeoScores();
        $stale = fn () => Livewire::test(Dashboard::class)->instance()->summary()['stale'];
        $this->assertSame(0, $stale());

        $this->travel(7)->months();
        $page->update(['image' => 'x.webp']); // not the text
        $this->artisan('seo-panel:rescore');
        $this->assertSame(1, $stale());
        Livewire::test(Dashboard::class)->set('show', 'stale')->assertSee('Old pillar')->assertDontSee('Normal page');

        $page->update(['en_content' => $page->en_content.'<p>New price.</p>']);
        $this->artisan('seo-panel:rescore');
        $this->assertSame(0, $stale());
    }

    public function test_the_first_scoring_uses_the_date_the_page_was_last_saved(): void
    {
        $this->allow();
        config(['seo-panel.locales' => ['en']]);
        Schema::table('test_pages', fn (Blueprint $t) => $t->timestamps());
        config(['seo-panel.sources.0.model' => StampedPage::class]);
        $page = StampedPage::create(['en_title' => 'Two years old', 'en_slug' => 'x']);
        StampedPage::query()->toBase()->update(['updated_at' => now()->subYears(2)]);
        $page = $page->fresh();
        $page->setFocusKeyword('en', 'some keyword', null, null, true);
        $page->storeSeoScores();
        $this->assertSame(1, Livewire::test(Dashboard::class)->instance()->summary()['stale']);
    }
}
