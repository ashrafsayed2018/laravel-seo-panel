<?php

namespace Ashraf\SeoPanel\Tests\Feature;

use Ashraf\SeoPanel\Concerns\HasFocusKeywords;
use Ashraf\SeoPanel\Concerns\HasSeoMeta;
use Ashraf\SeoPanel\Livewire\WithSeoPanel;
use Ashraf\SeoPanel\Models\SeoMeta;
use Ashraf\SeoPanel\Models\SeoRedirect;
use Ashraf\SeoPanel\SeoPanelServiceProvider;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Livewire\Component;
use Livewire\Livewire;
use Livewire\LivewireServiceProvider;
use Orchestra\Testbench\TestCase;

class SeoMetaTest extends TestCase
{
    use RefreshDatabase;

    protected function getPackageProviders($app): array
    {
        return [LivewireServiceProvider::class, SeoPanelServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('app.key', 'base64:'.base64_encode(str_repeat('a', 32)));
        $app['config']->set('app.name', 'Brand');
        $app['config']->set('app.locale', 'en');
        $app['config']->set('seo-panel.meta', true);
        $app['config']->set('seo-panel.redirects', true);
        $app['config']->set('seo-panel.sources', [[
            'model' => Article::class, 'title' => '{locale}_title', 'slug' => '{locale}_slug', 'description' => '{locale}_desc', 'content' => 'content',
            'image' => 'image', 'type' => 'article', 'where' => ['is_published' => true], 'url' => ['ar' => '/ar/tb/{slug}', 'en' => '/tb/{slug}'],
        ]]);
    }

    protected function setUp(): void
    {
        parent::setUp();
        Schema::create('posts', function (Blueprint $t) {
            $t->id();
            foreach (['ar_title', 'en_title', 'ar_slug', 'en_slug', 'ar_desc', 'en_desc', 'content', 'image'] as $column) {
                $t->string($column)->nullable();
            }
            $t->boolean('is_published')->default(true);
        });
        foreach (['en' => 'tb/{slug}', 'ar' => 'ar/tb/{slug}'] as $locale => $uri) {
            Route::get($uri, fn (string $slug) => Article::where($locale.'_slug', $slug)->first()?->en_title ?? abort($slug === 'gone' ? 410 : 404));
        }
    }

    private function article(array $extra = []): Article
    {
        return Article::create($extra + ['en_title' => 'AC "repair" & <care>', 'ar_title' => 'تصليح تكييف', 'en_slug' => 'ac-repair', 'ar_slug' => 'تصليح-تكييف', 'en_desc' => 'Fast repair', 'image' => 'a.webp']);
    }

    private function renderHead(array $data = [], string $attributes = ':model="$model"'): string
    {
        return Blade::render("<x-seo-head {$attributes} />", $data);
    }

    public function test_head_prints_escaped_tags_and_both_languages(): void
    {
        $article = $this->article();
        $en = $this->renderHead(['model' => $article]);
        $arUrl = url('/ar/tb/'.rawurlencode('تصليح-تكييف'));

        $this->assertStringContainsString('<title>AC &quot;repair&quot; &amp; &lt;care&gt;</title>', $en);
        $this->assertStringContainsString('<meta name="description" content="Fast repair">', $en);
        $this->assertStringContainsString('<link rel="canonical" href="'.url('/tb/ac-repair').'">', $en);
        $this->assertStringContainsString('hreflang="en" href="'.url('/tb/ac-repair').'"', $en);
        $this->assertStringContainsString('hreflang="ar" href="'.$arUrl.'"', $en);
        $this->assertStringContainsString('hreflang="x-default" href="'.$arUrl.'"', $en);
        $this->assertStringContainsString('content="index, follow', $en);
        $this->assertStringContainsString('/storage/a.webp', $en);
        $this->assertSame(1, substr_count($en, 'rel="canonical"'));

        app()->setLocale('ar');
        $ar = $this->renderHead(['model' => $article]);
        $this->assertStringContainsString('<title>تصليح تكييف</title>', $ar);
        $this->assertStringContainsString('<link rel="canonical" href="'.$arUrl.'">', $ar);
        $this->assertStringContainsString('content="ar_KW"', $ar);
    }

    public function test_seo_title_wins_and_suffix_is_only_added_to_plain_titles(): void
    {
        config(['seo-panel.head.title_suffix' => ['en' => ' | Brand']]);
        $article = $this->article(['en_title' => 'Plain']);
        $this->assertStringContainsString('<title>Plain | Brand</title>', $this->renderHead(['model' => $article]));
        $article->setSeoMeta('en', ['title' => 'Custom']);
        $this->assertStringContainsString('<title>Custom</title>', $this->renderHead(['model' => $article]));
    }

    public function test_noindex_and_foreign_canonical_drop_hreflang(): void
    {
        $article = $this->article();
        $article->setSeoMeta('en', ['noindex' => true]);
        $html = $this->renderHead(['model' => $article]);
        $this->assertStringContainsString('content="noindex, follow"', $html);
        $this->assertStringNotContainsString('hreflang', $html);

        // The other language must not point to the hidden page
        app()->setLocale('ar');
        $this->assertStringNotContainsString('hreflang', $this->renderHead(['model' => $article]));

        app()->setLocale('en');
        $article->setSeoMeta('en', ['canonical' => 'https://other.test/أصل']);
        $html = $this->renderHead(['model' => $article]);
        $this->assertStringContainsString('href="https://other.test/أصل"', $html);
        $this->assertStringNotContainsString('hreflang', $html);
    }

    public function test_canonical_to_itself_keeps_hreflang_even_when_written_decoded(): void
    {
        $article = $this->article();
        $article->setSeoMeta('ar', ['canonical' => url('/ar/tb').'/تصليح-تكييف']);
        app()->setLocale('ar');
        $this->assertStringContainsString('canonical', $this->renderHead(['model' => $article]));
    }

    public function test_missing_translation_has_no_hreflang_and_description_falls_back_to_content(): void
    {
        $article = $this->article(['ar_title' => null, 'ar_slug' => null, 'en_desc' => null, 'content' => '<p>One&nbsp;d&eacute;cor</p><p>Two</p>']);
        $html = $this->renderHead(['model' => $article]);
        $this->assertStringNotContainsString('hreflang', $html);
        $this->assertStringContainsString('content="One décor Two"', $html);
    }

    public function test_pages_without_a_model(): void
    {
        $html = $this->renderHead([], 'title="Contact" description="Call us" :noindex="true"');
        $this->assertStringContainsString('<title>Contact</title>', $html);
        $this->assertStringContainsString('noindex', $html);
        $this->assertStringContainsString('<title>Brand</title>', $this->renderHead([], ''));
        $html = $this->renderHead(['alt' => ['ar' => 'https://x.test/ar', 'en' => 'https://x.test']], 'title="Home" :alternates="$alt"');
        $this->assertStringContainsString('hreflang="ar" href="https://x.test/ar"', $html);
    }

    public function test_unsafe_canonicals_are_not_saved(): void
    {
        $article = $this->article();
        foreach (['javascript:alert(1)', '/relative', 'https://', 'https://a.test/"><script>', 'ftp://a.test'] as $bad) {
            $article->setSeoMeta('en', ['canonical' => $bad]);
            $this->assertSame(0, SeoMeta::count(), $bad);
        }
    }

    public function test_changed_slug_redirects_permanently_without_chains(): void
    {
        $article = $this->article();
        $article->update(['en_slug' => 'second', 'ar_slug' => 'ثاني']);
        $article->update(['en_slug' => 'third']);

        $this->get('/tb/ac-repair?utm=1')->assertStatus(301)->assertRedirect(url('/tb/third').'?utm=1');
        $this->get('/tb/second')->assertStatus(301)->assertRedirect(url('/tb/third'));
        $this->get('/ar/tb/'.rawurlencode('تصليح-تكييف'))->assertStatus(301)->assertRedirect(url('/ar/tb/'.rawurlencode('ثاني')));
        $this->get('/tb/third')->assertOk();
        $this->get('/tb/never-existed')->assertNotFound();
        $this->post('/tb/second')->assertStatus(405);

        // Changing back must not loop
        $article->update(['en_slug' => 'ac-repair']);
        $this->get('/tb/ac-repair')->assertOk();
        $this->get('/tb/third')->assertRedirect(url('/tb/ac-repair'));
    }

    public function test_410_pages_redirect_and_similar_arabic_letters_stay_separate(): void
    {
        $this->article(['en_slug' => 'gone'])->update(['en_slug' => 'moved']);
        $this->get('/tb/gone')->assertStatus(301);

        $this->article(['en_slug' => 'z', 'ar_slug' => 'أجهزة'])->update(['ar_slug' => 'اجهزة']);
        $this->get('/ar/tb/'.rawurlencode('أجهزة'))->assertRedirect(url('/ar/tb/'.rawurlencode('اجهزة')));
        $this->get('/ar/tb/'.rawurlencode('اجهزة'))->assertOk();
    }

    public function test_new_page_on_an_old_address_wins(): void
    {
        $this->article()->update(['en_slug' => 'moved']);
        $this->article(['ar_slug' => 'آخر']);
        $this->get('/tb/ac-repair')->assertOk();
        $this->assertNull(SeoRedirect::target('/tb/ac-repair'));
    }

    public function test_drafts_deleted_pages_and_disabled_setting_create_no_redirects(): void
    {
        $this->article(['is_published' => false])->update(['en_slug' => 'draft-2']);
        $this->assertSame(0, SeoRedirect::count());

        $article = $this->article(['en_slug' => 'p']);
        $article->update(['en_slug' => 'q']);
        $article->setSeoMeta('en', ['title' => 'x']);
        $article->delete();
        $this->assertSame(0, SeoRedirect::count());
        $this->assertSame(0, SeoMeta::count());
        $this->get('/tb/p')->assertNotFound();

        config(['seo-panel.redirects' => false]);
        $this->article(['en_slug' => 'm'])->update(['en_slug' => 'n']);
        $this->assertSame(0, SeoRedirect::count());
    }

    public function test_server_score_and_list_badge_use_the_seo_title(): void
    {
        $title = 'Washing machine repair in Kuwait at your home today';
        $article = $this->article(['en_title' => 'Short']);
        $article->setFocusKeyword('en', 'washing machine repair');
        $component = Livewire::test(MetaEditor::class, ['article' => $article])->set('en_title', 'Short');
        $before = $component->instance()->seoScore('en');
        $component->set('seoMeta.en', ['title' => $title, 'canonical' => '', 'noindex' => false]);
        // Title contains the keyword (15), at the start (5), with a good length (5)
        $this->assertSame($before + 25, $component->instance()->seoScore('en'));

        $article->setSeoMeta('en', ['title' => $title]);
        $this->assertStringContainsString('Washing machine repair in Kuwait', Blade::render('<x-seo-score :model="$model" locale="en" />', ['model' => $article]));
    }

    public function test_saved_score_matches_the_form_and_reports_low_languages(): void
    {
        config(['seo-panel.fields.description' => '{locale}_desc', 'seo-panel.fields.content' => 'content']);
        $article = $this->article(['en_title' => 'Washing machine repair in Kuwait at your home today', 'content' => '<p>Washing machine repair</p>']);
        $article->setFocusKeyword('en', 'washing machine repair');
        $score = $article->seoScore('en');
        $this->assertGreaterThan(40, $score);
        $this->assertSame($score, $article->load('focusKeywords')->seoScore('en'));
        $this->assertSame(['en' => $score], $article->lowSeoScores($score + 1, ['en']));
        $this->assertSame([], $article->lowSeoScores($score, ['en']));
        $this->assertSame(['ar', 'en'], array_keys($article->lowSeoScores()));
    }

    public function test_panel_saves_settings_and_hidden_fields_never_erase_them(): void
    {
        $article = $this->article();
        Livewire::test(MetaEditor::class, ['article' => $article])
            ->assertSee('seo-panel-noindex-ar', false)
            ->assertSet('seoMeta.en', ['title' => '', 'canonical' => '', 'noindex' => false])
            ->set('seoMeta.en', ['title' => 'Custom', 'canonical' => '', 'noindex' => true])
            ->call('save');
        $this->assertTrue($article->seoMetaFor('en')->noindex);
        $this->assertSame(1, SeoMeta::count());

        config(['seo-panel.meta' => false]);
        Livewire::test(MetaEditor::class, ['article' => $article])->assertDontSee('seo-panel-noindex-ar', false)->call('save');
        $this->assertSame('Custom', $article->seoMetaFor('en')->title);
    }
}

class Article extends Model
{
    use HasFocusKeywords, HasSeoMeta;

    protected $table = 'posts';

    public $timestamps = false;

    protected $guarded = [];
}

class MetaEditor extends Component
{
    use WithSeoPanel;

    public Article $article;

    public $en_title, $en_slug, $en_meta_description, $en_content;

    public function mount(): void
    {
        $this->loadFocusKeywords($this->article);
    }

    public function save(): void
    {
        $this->saveFocusKeywords($this->article);
    }

    public function render(): string
    {
        return '<div><x-seo-panel locale="ar" /><x-seo-panel locale="en" /></div>';
    }
}
