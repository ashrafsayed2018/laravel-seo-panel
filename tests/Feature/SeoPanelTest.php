<?php

namespace Ashraf\SeoPanel\Tests\Feature;

use Ashraf\SeoPanel\Concerns\HasFocusKeywords;
use Ashraf\SeoPanel\Livewire\WithSeoPanel;
use Ashraf\SeoPanel\Models\FocusKeyword;
use Ashraf\SeoPanel\SeoPanelServiceProvider;
use Ashraf\SeoPanel\Support\ConflictFinder;
use Ashraf\SeoPanel\Support\KeywordNormalizer;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Livewire\Component;
use Livewire\Livewire;
use Livewire\LivewireServiceProvider;
use Orchestra\Testbench\TestCase;

class SeoPanelTest extends TestCase
{
    use RefreshDatabase;

    protected function getPackageProviders($app): array
    {
        return [LivewireServiceProvider::class, SeoPanelServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('app.key', 'base64:'.base64_encode(str_repeat('a', 32)));
        $app['config']->set('seo-panel.sources', [
            ['model' => Post::class, 'title' => '{locale}_title', 'slug' => '{locale}_slug', 'where' => ['is_published' => true], 'url' => ['ar' => '/ar/blog/{slug}', 'en' => '/blog/{slug}']],
            ['model' => Service::class, 'title' => 'title', 'slug' => 'slug', 'match' => 'exact', 'url' => '/{locale}/s/{slug}', 'label' => 'service'],
        ]);
    }

    protected function setUp(): void
    {
        parent::setUp();
        Schema::create('posts', function (Blueprint $t) {
            $t->id();
            $t->string('ar_title')->nullable();
            $t->string('en_title')->nullable();
            $t->string('ar_slug')->nullable();
            $t->string('en_slug')->nullable();
            $t->boolean('is_published')->default(true);
        });
        Schema::create('services', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->json('title');
            $t->json('slug');
            $t->softDeletes();
        });
    }

    public function test_php_and_js_share_the_same_normalization(): void
    {
        foreach (json_decode(file_get_contents(__DIR__.'/../fixtures/keyword-normalization.json')) as [$input, $key]) {
            $this->assertSame($key, KeywordNormalizer::key($input));
        }
    }

    public function test_php_and_js_give_the_same_score(): void
    {
        foreach (json_decode(file_get_contents(__DIR__.'/../fixtures/score-cases.json'), true) as $case) {
            $this->assertSame($case['score'], \Ashraf\SeoPanel\Support\SeoScore::analyze($case['input'])['score'], $case['name']);
        }
    }

    public function test_low_score_blocks_the_save_on_the_server_and_shows_why(): void
    {
        $good = json_decode(file_get_contents(__DIR__.'/../fixtures/score-cases.json'), true)[0]['input'];

        Livewire::test(Publisher::class)
            ->set('ar_title', $good['title'])->set('ar_slug', $good['slug'])
            ->set('ar_meta_description', $good['description'])->set('ar_content', '<p>قصير</p>')
            ->set('focusKeywords.ar', $good['keyword'])
            ->call('save')
            ->assertHasErrors('seoScore.ar')->assertSet('saved', false)
            ->assertSee('data-seo-score-error="ar"', false)
            // A complete page passes, and the message goes away
            ->set('ar_content', $good['html'])
            ->call('save')
            ->assertHasNoErrors()->assertSet('saved', true)
            ->assertDontSee('data-seo-score-error', false);
    }

    public function test_keywords_are_saved_updated_cleared_and_deleted_with_the_model(): void
    {
        $post = Post::create(['ar_title' => 'x']);
        $post->setFocusKeyword('ar', ' صيانة الغسالات بالكويت ');
        $post->setFocusKeyword('ar', 'صيانة الثلاجات بالكويت');
        $this->assertSame('صيانة الثلاجات بالكويت', $post->focusKeyword('ar'));
        $this->assertSame(1, FocusKeyword::count());
        $post->setFocusKeyword('ar', '');
        $this->assertSame(0, FocusKeyword::count());
        $post->setFocusKeyword('en', 'fridge repair');
        $post->delete();
        $this->assertSame(0, FocusKeyword::count());
    }

    public function test_soft_deleted_uuid_models_keep_keywords_until_force_deleted(): void
    {
        $service = Service::create(['id' => '0193f1aa-0000-7000-8000-000000000001', 'title' => '{}', 'slug' => '{}']);
        $service->setFocusKeyword('ar', 'كلمة');
        $service->delete();
        $this->assertSame(1, FocusKeyword::count());
        $service->forceDelete();
        $this->assertSame(0, FocusKeyword::count());
    }

    public function test_conflicts_cover_keywords_translatable_json_and_titles(): void
    {
        $current = Post::create(['ar_title' => 'صيانة غسالات الكويت']);
        $rival = Post::create(['ar_title' => 'منافس', 'ar_slug' => 'منافس']);
        $rival->setFocusKeyword('ar', 'صيانه الغسالات في الكويت');
        Post::create(['ar_title' => 'أسعار صيانة الغسالات بالكويت']);
        Post::create(['ar_title' => 'صيانة غسالات الكويت', 'is_published' => false]);
        Service::create(['id' => '0193f1aa-0000-7000-8000-000000000002', 'title' => json_encode(['ar' => 'صيانة غسالات بالكويت', 'en' => 'Washers']), 'slug' => json_encode(['ar' => 'غسالات', 'en' => 'washers'])]);

        $found = ConflictFinder::find('ar', 'صيانة غسالات الكويت', $current->getMorphClass(), $current->id);

        $this->assertSame(['keyword', 'service', 'title'], array_column($found, 'type'));
        $this->assertSame('صيانة غسالات بالكويت', $found[1]['title']);
        $this->assertStringContainsString('/ar/blog/'.rawurlencode('منافس'), $found[0]['url']);
        $this->assertSame([], ConflictFinder::find('ar', ' '));
        $this->assertSame([], ConflictFinder::find('xx', 'كلمة'));
    }

    public function test_livewire_component_renders_loads_and_saves(): void
    {
        $post = Post::create(['ar_title' => 'عنوان']);
        $post->setFocusKeyword('ar', 'كلمة');

        Livewire::test(Editor::class, ['post' => $post])
            ->assertSee('seo-panel-ar', false)->assertSee('seo-panel-en', false)
            ->assertSet('focusKeywords', ['ar' => 'كلمة', 'en' => ''])->assertSet('secondaryKeywords', ['ar' => [], 'en' => []])
            ->set('secondaryKeywords.en', ['dryer technician', 'Dryer-Repair', '', 'dryer technician'])
            ->set('focusKeywords.en', 'dryer repair')->set('focusKeywords.ar', '')
            ->call('save');

        $this->assertSame('dryer repair', $post->focusKeyword('en'));
        // The primary keyword's own variant, empty values and repeats are dropped
        $this->assertSame(['dryer technician'], $post->secondaryKeywords('en'));
        $this->assertNull($post->focusKeyword('ar'));
    }

    public function test_secondary_keywords_are_limited_kept_and_removed_with_the_primary(): void
    {
        $post = Post::create(['ar_title' => 'x']);
        $post->setFocusKeyword('en', 'main', ['a1', 'b1', 'c1', 'd1', 'e1', ['bad']]);
        $this->assertSame(['a1', 'b1', 'c1', 'd1'], $post->secondaryKeywords('en'));
        $post->setFocusKeyword('en', 'new main');
        $this->assertSame(['a1', 'b1', 'c1', 'd1'], $post->secondaryKeywords('en'));
        $post->setFocusKeyword('en', 'new main', []);
        $this->assertSame([], $post->secondaryKeywords('en'));
        $post->setFocusKeyword('en', '', ['a1']);
        $this->assertSame(0, FocusKeyword::count());
    }

    public function test_secondary_conflicts_find_the_page_that_owns_the_keyword(): void
    {
        $current = Post::create(['ar_title' => 'الحالي']);
        $current->setFocusKeyword('ar', 'فني غسالات');
        Post::create(['ar_title' => 'مالك الكلمة', 'ar_slug' => 'مالك'])->setFocusKeyword('ar', 'أسعار الغسالات بالكويت');
        Post::create(['ar_title' => 'مسودة', 'is_published' => false])->setFocusKeyword('ar', 'ضمان القطع');
        $service = Service::create(['id' => '0193f1aa-0000-7000-8000-000000000003', 'title' => json_encode(['ar' => 'خدمة']), 'slug' => json_encode(['ar' => 'خدمة'])]);
        $service->setFocusKeyword('ar', 'صيانة غسالات');

        $found = ConflictFinder::primaryOwners('ar', ['اسعار غسالات في الكويت', 'ضمان القطع', 'فني الغسالات', 'صيانة الغسالات'], $current->getMorphClass(), $current->id);

        $this->assertSame(['اسعار غسالات في الكويت', 'صيانة الغسالات'], array_keys($found));
        $this->assertSame('مالك الكلمة', $found['اسعار غسالات في الكويت']['title']);
        $this->assertSame([], ConflictFinder::primaryOwners('xx', ['a']));
    }

    public function test_inlined_script_cannot_break_out_of_its_tag(): void
    {
        $this->assertStringNotContainsStringIgnoringCase('</script', \Ashraf\SeoPanel\SeoPanel::asset('dist/seo-panel.js'));
    }

    public function test_score_badge_sends_the_saved_page_and_its_conflicts_to_the_browser(): void
    {
        $post = Post::create(['ar_title' => 'صيانة غسالات الكويت', 'ar_slug' => 'صيانة-غسالات']);
        $post->setFocusKeyword('ar', 'صيانة غسالات');
        Post::create(['ar_title' => 'أسعار صيانة غسالات']);
        $blank = Post::create(['ar_title' => 'بدون كلمة']);

        $html = Blade::render('<x-seo-score :model="$post" locale="ar" /><x-seo-score :model="$blank" locale="ar" />', compact('post', 'blank'));

        // Some Laravel versions write Arabic as \u0628 inside scripts, others as letters
        $html = preg_replace_callback('/\\\\{1,2}u([0-9a-f]{4})/i', fn ($m) => mb_chr(hexdec($m[1])), $html);

        // Like the panel, a page without a keyword is still scored on the other checks
        $this->assertSame(2, substr_count($html, 'ashrafSeoScore('));
        $this->assertSame(1, substr_count($html, 'data-no-keyword'));
        $this->assertStringContainsString('بدون كلمة', $html);
        $this->assertStringContainsString('AR', $html);
        // Everything analyze() needs, including the competing article
        $this->assertStringContainsString('صيانة-غسالات', $html);
        $this->assertStringContainsString('أسعار صيانة غسالات', $html);
        // Assets are shared with the panel and output once
        $page = Blade::render('<x-seo-score :model="$post" locale="ar" /><x-seo-score :model="$blank" locale="ar" /><x-seo-panel locale="ar" />', compact('post', 'blank'));
        $this->assertSame(1, substr_count($page, '<script>'));
    }

    public function test_score_badge_uses_eager_loaded_keywords(): void
    {
        $post = Post::create(['ar_title' => 'x']);
        $post->setFocusKeyword('ar', 'غسالات');
        $post = Post::with('focusKeywords')->find($post->id);

        DB::enableQueryLog();
        Blade::render('<x-seo-score :model="$post" locale="ar" />', compact('post'));

        $this->assertEmpty(array_filter(DB::getQueryLog(), fn ($q) => str_contains($q['query'], 'seo_focus_keywords') && str_contains($q['query'], '"model_id" = ?')));
    }

    public function test_conflict_rows_are_read_once_per_request(): void
    {
        Post::create(['ar_title' => 'صيانة غسالات']);
        Service::create(['id' => '0193f1aa-0000-7000-8000-000000000009', 'title' => json_encode(['ar' => 'خدمة']), 'slug' => json_encode(['ar' => 'خدمة'])]);

        DB::enableQueryLog();
        foreach (['غسالات', 'ثلاجات', 'مكيفات'] as $keyword) {
            ConflictFinder::find('ar', $keyword);
        }
        $reads = fn () => count(array_filter(DB::getQueryLog(), fn ($q) => preg_match('/from ["`](posts|services)["`]/', $q['query'])));

        $this->assertSame(2, $reads());

        // A new request (or queue job) reads fresh rows
        $this->app->forgetScopedInstances();
        ConflictFinder::find('ar', 'غسالات');
        $this->assertSame(4, $reads());
    }
}

class Post extends Model
{
    use HasFocusKeywords;

    public $timestamps = false;

    protected $guarded = [];
}

class Service extends Model
{
    use HasFocusKeywords, SoftDeletes;

    public $timestamps = false;

    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = [];
}

class Editor extends Component
{
    use WithSeoPanel;

    public Post $post;

    public function mount(): void
    {
        $this->loadFocusKeywords($this->post);
    }

    public function save(): void
    {
        $this->saveFocusKeywords($this->post);
    }

    public function render(): string
    {
        return '<div><x-seo-panel locale="ar" /><x-seo-panel locale="en" /></div>';
    }
}

class Publisher extends Component
{
    use WithSeoPanel;

    public string $ar_title = '';

    public string $ar_slug = '';

    public string $ar_meta_description = '';

    public string $ar_content = '';

    public bool $saved = false;

    public function save(): void
    {
        $this->validateSeoScore(90, ['ar']);
        $this->saved = true;
    }

    public function render(): string
    {
        return '<div><x-seo-panel locale="ar" /></div>';
    }
}
