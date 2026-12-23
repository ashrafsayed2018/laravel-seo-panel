<?php

namespace Ashraf\SeoPanel\Tests;

use Ashraf\SeoPanel\SeoPanelServiceProvider;
use Ashraf\SeoPanel\Tests\Support\Page;
use Ashraf\SeoPanel\Tests\Support\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Livewire\LivewireServiceProvider;

/** Two-language pages at /p/{slug} and /ar/p/{slug}. */
abstract class TestCase extends \Orchestra\Testbench\TestCase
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
        $app['config']->set('app.url', 'http://localhost');
        $app['config']->set('seo-panel', require __DIR__.'/../config/seo-panel.php');
        $app['config']->set('seo-panel.meta', true);
        $app['config']->set('seo-panel.fields.image', 'image');
        $app['config']->set('seo-panel.sources', [[
            'model' => Page::class, 'title' => '{locale}_title', 'slug' => '{locale}_slug',
            'description' => '{locale}_meta_description', 'content' => '{locale}_content', 'image' => 'image', 'type' => 'article',
            'where' => ['is_published' => true], 'url' => ['ar' => '/ar/p/{slug}', 'en' => '/p/{slug}'],
        ]]);
    }

    protected function setUp(): void
    {
        parent::setUp();
        Schema::create('test_pages', function (Blueprint $t) {
            $t->id();
            foreach (['ar', 'en'] as $l) {
                $t->string("{$l}_title")->nullable();
                $t->string("{$l}_slug")->nullable();
                $t->text("{$l}_meta_description")->nullable();
                $t->longText("{$l}_content")->nullable();
            }
            $t->string('image')->nullable();
            $t->boolean('is_published')->default(true);
        });
    }

    protected function page(array $values = []): Page
    {
        static $n = 0;
        $n++;

        return Page::create($values + ['en_title' => "Page {$n}", 'ar_title' => "صفحة {$n}", 'en_slug' => "page-{$n}", 'ar_slug' => "صفحة-{$n}"]);
    }

    /** Everything ruleset 1 and 2 ask for, in English. */
    protected function goodPage(array $values = []): Page
    {
        $page = $this->page($values + self::goodValues());
        $page->setFocusKeyword('en', 'dryer repair kuwait');

        return $page;
    }

    public static function goodValues(): array
    {
        $section = '';
        foreach (range(1, 4) as $s) {
            $section .= "<h3>Part {$s}</h3>";
            foreach (range(1, 4) as $p) {
                $section .= '<p>'.implode(' ', array_map(fn ($i) => "word{$s}x{$p}x{$i}".($i % 10 ? '' : '. However'), range(1, 40))).'.</p>';
            }
        }

        return [
            'en_title' => 'Dryer repair Kuwait with a same day home visit service',
            'en_slug' => 'dryer-repair-kuwait',
            'en_meta_description' => 'Dryer repair Kuwait with clear prices before we start, a same day visit to your home, and a warranty on every spare part.',
            'en_content' => '<p>Dryer repair Kuwait starts from 10 KD.</p><h2>Dryer repair Kuwait prices</h2>'.$section
                .'<p><a href="/services/dryers">dryer services</a> <a href="/p/parts">spare parts</a> <a href="https://maker.test/manual">maker manual</a></p>'
                .'<img src="/a.webp" alt="Dryer repair Kuwait technician">',
        ];
    }

    protected function signIn(): User
    {
        $user = (new User)->forceFill(['id' => 1, 'name' => 'A', 'email' => 'a@a.test']);
        $this->actingAs($user);

        return $user;
    }
}
