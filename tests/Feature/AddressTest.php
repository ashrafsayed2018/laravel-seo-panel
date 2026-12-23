<?php

namespace Ashraf\SeoPanel\Tests\Feature;

use Ashraf\SeoPanel\Events\SeoSlugChanged;
use Ashraf\SeoPanel\Models\SeoNotFound;
use Ashraf\SeoPanel\Models\SeoRedirect;
use Ashraf\SeoPanel\Tests\Support\KeywordOnlyPage;
use Ashraf\SeoPanel\Tests\TestCase;
use Illuminate\Support\Facades\Event;

class AddressTest extends TestCase
{
    public function test_a_changed_public_slug_sends_one_event_with_plain_paths(): void
    {
        $page = $this->page(['en_slug' => 'old', 'ar_slug' => 'رابط قديم']);
        Event::fake([SeoSlugChanged::class]);

        $page->update(['en_title' => 'Only the title']);
        Event::assertNotDispatched(SeoSlugChanged::class);

        $page->update(['ar_slug' => 'رابط-جديد']);
        Event::assertDispatchedTimes(SeoSlugChanged::class, 1);
        Event::assertDispatched(fn (SeoSlugChanged $e) => $e->model->is($page) && $e->locale === 'ar'
            && $e->oldPath === '/ar/p/رابط قديم' && $e->newPath === '/ar/p/رابط-جديد');
        $this->assertSame(0, SeoRedirect::count(), 'own redirects are off');
    }

    public function test_the_event_needs_only_the_keyword_trait(): void
    {
        config(['seo-panel.sources.0.model' => KeywordOnlyPage::class]);
        $page = KeywordOnlyPage::create(['en_title' => 'A', 'en_slug' => 'old']);
        Event::fake([SeoSlugChanged::class]);
        $page->update(['en_slug' => 'new']);
        Event::assertDispatchedTimes(SeoSlugChanged::class, 1);
    }

    public function test_drafts_new_and_emptied_slugs_send_no_event(): void
    {
        Event::fake([SeoSlugChanged::class]);
        $draft = $this->page(['is_published' => false, 'en_slug' => 'old']);
        $draft->update(['en_slug' => 'new', 'is_published' => true]);
        $draft->update(['en_slug' => null]);
        Event::assertNotDispatched(SeoSlugChanged::class);
    }

    public function test_missing_pages_are_counted_only_when_enabled(): void
    {
        $this->get('/missing')->assertNotFound();
        $this->assertSame(0, SeoNotFound::count());

        config(['seo-panel.not_found.enabled' => true]);
        $this->get('/missing?secret=1', ['referer' => 'https://google.com/search?q=private'])->assertNotFound();
        $this->get('/missing/')->assertNotFound();
        $this->post('/missing');
        $this->get('/ar/p/'.rawurlencode('غسالات'))->assertNotFound();

        $row = SeoNotFound::where('path', '/missing')->sole();
        $this->assertSame(2, $row->hits);
        $this->assertSame('https://google.com/search', $row->referer);
        $this->assertSame(1, SeoNotFound::where('path', '/ar/p/غسالات')->count());
    }

    public function test_ignored_paths_and_redirected_pages_are_not_logged(): void
    {
        config(['seo-panel.not_found.enabled' => true, 'seo-panel.redirects' => true]);
        SeoRedirect::point('/old', '/new');
        $this->get('/old')->assertRedirect('http://localhost/new');
        foreach (['/wp-login.php', '/wp-content/x', '/.env', '/build/app.js.map', '/%FF%FE'] as $path) {
            $this->get($path);
        }
        $this->assertSame([], SeoNotFound::pluck('path')->all());
    }

    public function test_the_log_is_limited_and_keeps_the_most_visited(): void
    {
        config(['seo-panel.not_found.enabled' => true, 'seo-panel.not_found.max' => 2]);
        foreach (['/a1', '/a1', '/a2', '/a3'] as $path) {
            $this->get($path);
        }
        $this->assertSame(['/a1', '/a3'], SeoNotFound::orderBy('path')->pluck('path')->all());
    }
}
