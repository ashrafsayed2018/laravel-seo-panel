<?php

namespace Ashraf\SeoPanel\Tests\Feature;

use Ashraf\SeoPanel\Livewire\BulkEditor;
use Ashraf\SeoPanel\Livewire\Dashboard;
use Ashraf\SeoPanel\Support\ConflictFinder;
use Ashraf\SeoPanel\Support\LinkGraph;
use Ashraf\SeoPanel\Support\LinkSuggester;
use Ashraf\SeoPanel\Support\SeoScore;
use Ashraf\SeoPanel\Support\Sitemap;
use Ashraf\SeoPanel\Tests\Support\Editor;
use Ashraf\SeoPanel\Tests\Support\Models\Zone;
use Ashraf\SeoPanel\Tests\Support\Models\ZoneService;
use Ashraf\SeoPanel\Tests\TestCase;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;

/** Tables with other column names. */
class AnyTableTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Schema::create('zones', function (Blueprint $t) {
            $t->id();
            foreach (['name', 'slug', 'seo_title', 'summary', 'intro', 'details', 'main_content'] as $column) {
                $t->text("{$column}_ar")->nullable();
                $t->text("{$column}_en")->nullable();
            }
            $t->boolean('is_active')->default(true);
        });
        Schema::create('zone_services', function (Blueprint $t) {
            $t->id();
            $t->foreignId('zone_id');
            $t->json('title');
            $t->json('body')->nullable();
            $t->string('status')->default('published');
        });
        Schema::create('reviews', function (Blueprint $t) {
            $t->id();
            $t->string('author');
            $t->text('text');
        });
        config(['seo-panel.locales' => ['ar', 'en'], 'seo-panel.sources' => [
            ['model' => Zone::class, 'title' => 'name_{locale}', 'slug' => 'slug_{locale}', 'seo_title' => 'seo_title_{locale}', 'description' => 'summary_{locale}',
                'content' => ['intro_{locale}', 'details_{locale}'], 'where' => ['is_active' => true], 'url' => '/{locale}/zones/{slug}'],
            ['model' => ZoneService::class, 'title' => 'title', 'content' => 'body', 'where' => ['status' => 'published'], 'with' => ['zone']],
        ]]);
    }

    private function zone(array $values = []): Zone
    {
        return Zone::create($values + ['name_en' => 'Salmiya', 'slug_en' => 'salmiya', 'name_ar' => 'السالمية', 'slug_ar' => 'السالمية']);
    }

    public function test_each_table_is_scored_with_its_own_columns(): void
    {
        $zone = $this->zone(['seo_title_en' => 'Dryer repair Salmiya', 'summary_en' => 'Text', 'intro_en' => '<p>one two</p>', 'details_en' => '<p>three</p>']);
        $input = SeoScore::input($zone, 'en');
        $this->assertSame(['Dryer repair Salmiya', 'salmiya', 'Text'], [$input['title'], $input['slug'], $input['description']]);
        $this->assertSame(3, collect(SeoScore::analyze($input)['checks'])->firstWhere('id', 'content_length')['n']);
        $this->assertSame('السالمية', SeoScore::input($zone, 'ar')['title'], 'the name when there is no SEO title');

        $service = ZoneService::create(['zone_id' => $zone->id, 'title' => ['ar' => 'نشافات', 'en' => 'Dryers'], 'body' => ['en' => '<p>a b</p>']]);
        app()->setLocale('ar'); // the language of the admin must not matter
        $this->assertSame(['Dryers', '<p>a b</p>', ''], [SeoScore::input($service, 'en')['title'], SeoScore::input($service, 'en')['html'], SeoScore::input($service, 'ar')['html']]);

        $this->artisan('seo-panel:rescore')->expectsOutputToContain('Scored 2 pages')->assertSuccessful();
    }

    public function test_head_uses_the_tables_own_seo_title_unless_the_panel_has_one(): void
    {
        $zone = $this->zone(['seo_title_en' => 'Own SEO title']);
        $this->assertStringContainsString('<title>Own SEO title</title>', Blade::render('<x-seo-head :model="$zone" />', compact('zone')));
        $zone->setSeoMeta('en', ['title' => 'Panel title']);
        $this->assertStringContainsString('<title>Panel title</title>', Blade::render('<x-seo-head :model="$zone" />', compact('zone')));
    }

    public function test_a_model_can_build_its_own_address(): void
    {
        $zone = $this->zone();
        foreach (range(1, 5) as $i) {
            ZoneService::create(['zone_id' => $zone->id, 'title' => ['en' => "Dryer help {$i}"], 'body' => ['en' => '<a href="/en/zones/salmiya">x</a>']]);
        }
        ZoneService::create(['zone_id' => $zone->id, 'title' => ['en' => 'Hidden'], 'status' => 'draft']);
        $service = ZoneService::first();
        $service->setFocusKeyword('en', 'dryer help salmiya');
        $url = 'http://localhost/en/zones/salmiya/dryers';

        DB::enableQueryLog();
        $this->assertSame($url, ConflictFinder::find('en', 'dryer help salmiya')[0]['url']);
        $this->assertLessThan(8, count(DB::getQueryLog()), 'relations are loaded together');
        $this->assertSame($url, LinkSuggester::suggest('en', '<p>Ask for dryer help salmiya now.</p>')[0]['url']);
        $this->assertNotContains($url, array_column(LinkSuggester::suggest('en', '<p>dryer help salmiya <a href="/en/zones/salmiya/dryers">x</a></p>'), 'url'));
        $this->assertStringContainsString('rel="canonical" href="'.$url.'"', Blade::render('<x-seo-head :model="$service" />', compact('service')));
        $this->assertSame(['Dryer help 1', 'Dryer help 2', 'Dryer help 3', 'Dryer help 4', 'Dryer help 5'], array_column(array_filter(LinkGraph::orphans(), fn ($o) => $o['locale'] === 'en'), 'title'));
        $this->assertTrue(Sitemap::includes($service, 'en'));
    }

    public function test_screens_work_for_every_table(): void
    {
        $this->signIn();
        Gate::define('seo-panel', fn ($user) => true);
        $zone = $this->zone(['summary_en' => 'old']);
        ZoneService::create(['zone_id' => $zone->id, 'title' => ['en' => 'Dryers']]);
        Livewire::test(Dashboard::class)->set('locale', 'en')->assertSee('Salmiya')->assertSee('Dryers');
        Livewire::test(BulkEditor::class)->set('locale', 'en')->set('search', 'Salm')->assertSee('Salmiya')
            ->set("rows.{$zone->id}.description", 'new')->call('save', $zone->id)
            ->set('search', '')->set('source', 1)->assertSee('Dryers');
        $this->assertSame('new', $zone->fresh()->summary_en);
    }

    public function test_a_form_can_name_its_own_properties(): void
    {
        $form = new class extends Editor
        {
            public array $zone = ['name' => ['en' => 'Dryer repair Salmiya'], 'intro' => ['en' => '<p>one</p>'], 'details' => ['en' => '<p>two three</p>']];

            public function seoPanelFields(): array
            {
                return ['title' => 'zone.name.{locale}', 'content' => ['zone.intro.{locale}', 'zone.details.{locale}']];
            }
        };
        Livewire::component('zone-form', $form::class);
        $test = Livewire::test('zone-form')->set('focusKeywords.en', 'dryer repair salmiya');
        $test->assertSee('zone.name.en', false)->assertSee('zone.details.en', false);
        // 20 points for the title: the server reads the same properties as the panel
        $this->assertGreaterThanOrEqual(20, $test->instance()->seoScore('en'));
    }

    public function test_scan_writes_settings_for_the_tables_it_finds(): void
    {
        config(['seo-panel.sources' => []]);
        $this->assertSame(0, Artisan::call('seo-panel:scan', ['--path' => __DIR__.'/../Support/Models', '--namespace' => 'Ashraf\SeoPanel\Tests\Support\Models']));
        $out = Artisan::output();

        foreach (["'title' => 'name_{locale}'", "'slug' => 'slug_{locale}'", "'seo_title' => 'seo_title_{locale}'", "'content' => ['intro_{locale}', 'main_content_{locale}', 'details_{locale}']", "'where' => ['is_active' => true]",
            "'title' => 'title'", "'content' => 'body'", "'where' => ['status' => 'published']", 'seoUrl'] as $text) {
            $this->assertStringContainsString($text, $out);
        }
        $this->assertMatchesRegularExpression('/Skipped.*Review/s', $out);

        // The printed settings are valid PHP and really work
        preg_match("/'sources' => (\[.*\n\]),/s", $out, $m);
        config(['seo-panel.sources' => eval("return {$m[1]};")]);
        $this->zone(['summary_en' => 'x']);
        $this->artisan('seo-panel:rescore')->assertSuccessful();
    }

    public function test_scan_warns_when_it_cannot_tell_drafts_from_public_pages(): void
    {
        config(['seo-panel.sources' => []]);
        Schema::table('zone_services', fn (Blueprint $t) => $t->string('status')->default('draft')->change());
        $scan = function () {
            Artisan::call('seo-panel:scan', ['--path' => __DIR__.'/../Support/Models', '--namespace' => 'Ashraf\SeoPanel\Tests\Support\Models']);

            return Artisan::output();
        };
        $this->assertMatchesRegularExpression("/ZoneService: .*add 'where'/", $scan());

        ZoneService::create(['zone_id' => 1, 'title' => ['en' => 'x'], 'status' => 'published']);
        $this->assertDoesNotMatchRegularExpression("/ZoneService: .*add 'where'/", $scan());
    }

    public function test_scan_leaves_out_tables_that_are_already_set_up(): void
    {
        Artisan::call('seo-panel:scan', ['--path' => __DIR__.'/../Support/Models', '--namespace' => 'Ashraf\SeoPanel\Tests\Support\Models']);
        $this->assertStringContainsString('Already set up: Zone, ZoneService', Artisan::output());
    }
}
