<?php

namespace Ashraf\SeoPanel\Tests\Feature;

use Ashraf\SeoPanel\Support\LinkGraph;
use Ashraf\SeoPanel\Support\LinkSuggester;
use Ashraf\SeoPanel\Tests\TestCase;

class LinksTest extends TestCase
{
    public function test_it_suggests_pages_whose_keyword_is_in_the_text(): void
    {
        $washer = $this->page(['ar_title' => 'غسالات', 'ar_slug' => 'washers']);
        $washer->setFocusKeyword('ar', 'تصليح غسالات');
        $dryer = $this->page(['ar_title' => 'صيانة النشافات', 'ar_slug' => 'dryers']);
        $this->page(['ar_title' => 'صيانة نشافات قديمة', 'is_published' => false])->setFocusKeyword('ar', 'صيانة نشافات');
        $self = $this->page(['ar_title' => 'x']);
        $self->setFocusKeyword('ar', 'خدمة منزلية');

        $html = '<h2>تصليح الغسالات</h2><p>نقدم خدمة منزلية و<b>تصليح</b> الغسّالات بالكويت، صيانه   نشافات.</p>';
        $found = LinkSuggester::suggest('ar', $html, $self->getMorphClass(), $self->id);

        $this->assertSame([
            ['title' => 'غسالات', 'url' => $this->url('/ar/p/washers'), 'text' => 'تصليح الغسّالات'],
            ['title' => 'صيانة النشافات', 'url' => $this->url('/ar/p/dryers'), 'text' => 'صيانه نشافات'],
        ], $found);
        $this->assertNotNull($dryer);
    }

    private function url(string $path): string
    {
        return 'http://localhost'.$path;
    }

    public function test_linked_pages_and_text_inside_links_are_left_out(): void
    {
        $this->page(['en_title' => 'Dryer repair', 'en_slug' => 'dryer repair']);
        foreach ([
            '<p>Dryer repair here. <a href="/p/dryer%20repair?x=1#y">see</a></p>',
            '<p>Dryer repair here. <a href="http://www.localhost/p/dryer repair/">see</a></p>',
            '<p><a href="/other">Dryer repair</a></p>', '<h2>Dryer repair</h2>', '',
        ] as $html) {
            $this->assertSame([], LinkSuggester::suggest('en', $html), $html);
        }
        $this->assertCount(1, LinkSuggester::suggest('en', '<p>Dryer repair <a href="/p/dryer">x</a></p>'));
    }

    public function test_links_rewritten_by_tinymce_are_understood(): void
    {
        $this->page(['en_title' => 'Dryer repair', 'en_slug' => 'dryer']);
        $this->assertSame(['/p/dryer', '/x'], LinkGraph::paths('<a href="../../../p/dryer">a</a> <a href="../x#top">b</a> <a href="page">c</a>'));
        $this->assertSame([], LinkSuggester::suggest('en', '<p>Dryer repair. <a href="../../../p/dryer">see</a></p>'));
    }

    public function test_the_title_is_used_when_the_keyword_is_not_in_the_text(): void
    {
        $this->page(['en_title' => 'Oven cleaning tips'])->setFocusKeyword('en', 'clean an oven');
        $this->assertSame('oven cleaning tips', LinkSuggester::suggest('en', '<p>Read our oven cleaning tips.</p>')[0]['text']);
    }

    public function test_the_number_of_suggestions_is_limited_and_longer_keywords_come_first(): void
    {
        foreach (['alpha one', 'beta two', 'gamma three', 'delta four', 'epsilon five', 'zeta six', 'zeta six plus seven'] as $title) {
            $this->page(['en_title' => $title]);
        }
        $found = LinkSuggester::suggest('en', '<p>alpha one, beta two, gamma three, delta four, epsilon five, zeta six plus seven.</p>');
        $this->assertCount(5, $found);
        $this->assertSame('zeta six plus seven', $found[0]['title']);
    }

    public function test_orphans_are_public_pages_no_other_page_links_to(): void
    {
        $a = $this->page(['en_slug' => 'a', 'ar_slug' => 'ا', 'en_content' => '<a href="/p/a">self</a><a href="http://localhost/p/b">b</a>']);
        $b = $this->page(['en_slug' => 'b', 'ar_slug' => 'ب', 'ar_content' => '<a href="/ar/p/'.rawurlencode('ا').'">a</a>']);
        $this->page(['en_slug' => 'c', 'ar_title' => '', 'is_published' => false, 'en_content' => '<a href="/p/a">draft</a>']);

        $orphans = LinkGraph::orphans();
        $this->assertSame([[$a->id, 'en', 'http://localhost/p/a'], [$b->id, 'ar', 'http://localhost/ar/p/'.rawurlencode('ب')]],
            array_map(fn ($o) => [$o['id'], $o['locale'], $o['url']], $orphans));
    }

    public function test_noindex_pages_are_not_reported_as_orphans(): void
    {
        config(['seo-panel.locales' => ['en']]);
        $this->page()->setSeoMeta('en', ['noindex' => true]);
        $this->assertSame([], LinkGraph::orphans());
    }
}
