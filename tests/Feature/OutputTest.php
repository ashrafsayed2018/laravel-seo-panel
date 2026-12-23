<?php

namespace Ashraf\SeoPanel\Tests\Feature;

use Ashraf\SeoPanel\Support\Sitemap;
use Ashraf\SeoPanel\Tests\TestCase;
use Illuminate\Support\Facades\Blade;

/** What the public site prints: head tags, schema and sitemap parts. */
class OutputTest extends TestCase
{
    private function headOf($page): string
    {
        return Blade::render('<x-seo-head :model="$page" />', ['page' => $page->fresh()]);
    }

    private function schema($page, array $types): array
    {
        $html = Blade::render('<x-seo-schema :model="$page" :types="$types" />', compact('page', 'types'));
        $this->assertLessThanOrEqual(1, substr_count($html, '</script>'), 'content must not close the script tag');

        return preg_match('/<script type="application\/ld\+json">(.*)<\/script>/s', $html, $m) ? json_decode($m[1], true, flags: JSON_THROW_ON_ERROR)['@graph'] : [];
    }

    public function test_social_texts_and_image_win_for_sharing_only(): void
    {
        $page = $this->page(['en_title' => 'Plain', 'en_meta_description' => 'Search text', 'image' => 'a.webp']);
        $page->setSeoMeta('en', ['og_title' => 'Share "me"', 'og_description' => 'Social text', 'og_image' => '/img/share.jpg']);
        $head = $this->headOf($page);

        $this->assertStringContainsString('<title>Plain</title>', $head);
        $this->assertStringContainsString('name="description" content="Search text"', $head);
        $this->assertStringContainsString('property="og:title" content="Share &quot;me&quot;"', $head);
        $this->assertStringContainsString('property="og:description" content="Social text"', $head);
        $this->assertStringContainsString('property="og:image" content="http://localhost/img/share.jpg"', $head);

        $page->setSeoMeta('en', []);
        $this->assertSame(0, $page->seoMeta()->count());
        $this->assertStringContainsString('/storage/a.webp"', $this->headOf($page));
    }

    public function test_robots_combinations(): void
    {
        $page = $this->page();
        foreach ([
            [false, false, 'index, follow, max-image-preview:large'], [false, true, 'index, nofollow, max-image-preview:large'],
            [true, false, 'noindex, follow'], [true, true, 'noindex, nofollow'],
        ] as [$noindex, $nofollow, $robots]) {
            $page->setSeoMeta('en', compact('noindex', 'nofollow'));
            $this->assertStringContainsString('name="robots" content="'.$robots.'"', $this->headOf($page));
        }
    }

    public function test_unsafe_share_images_are_not_saved(): void
    {
        $page = $this->page();
        foreach (['javascript:alert(1)', 'data:image/png;base64,x', '//evil.test/x.png', 'ftp://x/y.png', '/a"b.png'] as $image) {
            $page->setSeoMeta('en', ['title' => 'T', 'og_image' => $image]);
            $this->assertNull($page->seoMetaFor('en')->og_image, $image);
        }
        foreach (['https://cdn.test/صورة.png', '/img/x.png', 'articles/x.webp'] as $image) {
            $page->setSeoMeta('en', ['og_image' => $image]);
            $this->assertSame($image, $page->seoMetaFor('en')->og_image);
        }
    }

    public function test_faq_schema_reads_only_the_faq_section(): void
    {
        $page = $this->page(['en_content' => '<h2>Why us?</h2><p>Not a FAQ.</p><h2>Frequently Asked Questions</h2><h3>How much?</h3><p>From 10&nbsp;KD &amp; up.</p><ul><li>A</li><li>B</li></ul><h3>Empty?</h3><h3>Do you <b>deliver</b>?</h3><p>Yes</p><h2>Contact</h2><h3>Where?</h3><p>Hawally</p>']);
        $graph = $this->schema($page, ['faq']);
        $this->assertSame('FAQPage', $graph[0]['@type']);
        $this->assertSame([['How much?', 'From 10 KD & up. A B'], ['Do you deliver?', 'Yes']],
            array_map(fn ($q) => [$q['name'], $q['acceptedAnswer']['text']], $graph[0]['mainEntity']));

        app()->setLocale('ar');
        $page->update(['ar_content' => '<h2>الأسئلة الشائعة عن الصيانة</h2><h3>كم السعر؟</h3><p>من 10 دينار</p>']);
        $this->assertSame('كم السعر؟', $this->schema($page, ['faq'])[0]['mainEntity'][0]['name']);
        $this->assertSame([], $this->schema($this->page(['ar_content' => '<h2>x</h2><h3>كم؟</h3><p>y</p>']), ['faq']));
    }

    public function test_how_to_schema_needs_a_heading_and_steps(): void
    {
        $page = $this->page(['en_content' => '<ol><li>not</li><li>this</li></ol><h2>How to clean a filter</h2><p>x</p><ol><li>Turn it <b>off</b></li><li>Rinse</li></ol>']);
        $how = $this->schema($page, ['howto'])[0];
        $this->assertSame(['HowTo', 'How to clean a filter', ['Turn it off', 'Rinse']], [$how['@type'], $how['name'], array_column($how['step'], 'text')]);
        $this->assertSame([], $this->schema($this->page(['en_content' => '<h2>How to call</h2><p>x</p><h2>Prices</h2><ol><li>a</li><li>b</li></ol>']), ['howto']));
    }

    public function test_service_schema_uses_the_business_from_the_config(): void
    {
        $page = $this->page(['en_title' => 'Dryer </script><b>repair', 'en_slug' => 's', 'en_meta_description' => 'D']);
        $this->assertSame([], $this->schema($page, ['service']), 'no business, no schema');

        config(['seo-panel.business' => ['type' => 'HomeAndConstructionBusiness', 'name' => ['ar' => 'خدماتك', 'en' => 'Khadamatak'], 'telephone' => '+96512345678', 'area_served' => ['Kuwait'], 'address' => ['addressCountry' => 'KW']]]);
        [$service, $business] = $this->schema($page, ['service']);
        $this->assertSame(['Service', 'Dryer </script><b>repair', 'http://localhost/p/s'], [$service['@type'], $service['name'], $service['url']]);
        $this->assertSame($business['@id'], $service['provider']['@id']);
        $this->assertSame(['HomeAndConstructionBusiness', 'Khadamatak', 'KW'], [$business['@type'], $business['name'], $business['address']['addressCountry']]);
        $this->assertSame('Khadamatak', $this->schema(null, ['business'])[0]['name']);
    }

    public function test_sitemap_leaves_out_hidden_pages_and_lists_images(): void
    {
        $page = $this->page(['en_slug' => 's', 'image' => 'main.webp', 'en_content' => '<img src="/a&amp;b.jpg"><img src="https://cdn.test/c.jpg"><img src="data:image/png;base64,x"><img src="/a&amp;b.jpg"><img alt="x">']);
        $this->assertTrue(Sitemap::includes($page, 'en'));
        $this->assertSame(['http://localhost/storage/main.webp', 'http://localhost/a&b.jpg', 'https://cdn.test/c.jpg'], Sitemap::images($page, 'en'));
        $xml = Blade::render('<x-seo-sitemap-images :model="$page" locale="en" />', compact('page'));
        $this->assertStringContainsString('<image:image><image:loc>http://localhost/a&amp;b.jpg</image:loc></image:image>', $xml);

        $page->setSeoMeta('en', ['noindex' => true]);
        $this->assertFalse(Sitemap::includes($page, 'en'));
        $this->assertTrue(Sitemap::includes($page, 'ar'));
        $page->setSeoMeta('en', ['canonical' => 'http://localhost/p/other']);
        $this->assertFalse(Sitemap::includes($page, 'en'));
        $page->setSeoMeta('en', ['canonical' => 'http://localhost/p/s']);
        $this->assertTrue(Sitemap::includes($page, 'en'));
        $this->assertFalse(Sitemap::includes($this->page(['is_published' => false]), 'en'));
        $this->assertFalse(Sitemap::includes($this->page(['ar_title' => '']), 'ar'), 'no translation');
    }
}
