<?php

namespace Ashraf\SeoPanel;

use Ashraf\SeoPanel\Console\RescoreCommand;
use Ashraf\SeoPanel\Console\SearchConsoleCommand;
use Ashraf\SeoPanel\Contracts\SearchConsole;
use Ashraf\SeoPanel\Contracts\WritingAssistant;
use Ashraf\SeoPanel\Http\Middleware\HandleMissingPages;
use Ashraf\SeoPanel\Services\ClaudeAssistant;
use Ashraf\SeoPanel\Services\GoogleSearchConsole;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\ServiceProvider;

class SeoPanelServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/seo-panel.php', 'seo-panel');

        // Rows read by ConflictFinder, kept for one request or queue job
        $this->app->scoped('seo-panel.rows', fn () => new \ArrayObject);

        $this->app->bindIf(WritingAssistant::class, ClaudeAssistant::class);
        $this->app->bindIf(SearchConsole::class, GoogleSearchConsole::class);
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
        $this->loadTranslationsFrom(__DIR__.'/../resources/lang', 'seo-panel');
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'seo-panel');

        // <x-seo-panel locale="ar" />
        Blade::component('seo-panel::components.panel', 'seo-panel');
        // <x-seo-score :model="$article" locale="ar" />
        Blade::component('seo-panel::components.score', 'seo-score');

        // <x-seo-head :model="$article" />
        Blade::component('seo-panel::components.head', 'seo-head');
        // <x-seo-schema :model="$article" :types="['faq', 'howto', 'service']" />
        Blade::component('seo-panel::components.schema', 'seo-schema');
        // <x-seo-sitemap-images :model="$article" locale="ar" />
        Blade::component('seo-panel::components.sitemap-images', 'seo-sitemap-images');

        // Does nothing unless seo-panel.redirects or seo-panel.not_found.enabled is true
        $kernel = $this->app->make(Kernel::class);
        if (method_exists($kernel, 'pushMiddleware')) {
            $kernel->pushMiddleware(HandleMissingPages::class);
        }

        if ($this->app->runningInConsole()) {
            $this->commands([RescoreCommand::class, SearchConsoleCommand::class]);
            $this->publishes([__DIR__.'/../config/seo-panel.php' => config_path('seo-panel.php')], 'seo-panel-config');
            $this->publishes([__DIR__.'/../resources/lang' => $this->app->langPath('vendor/seo-panel')], 'seo-panel-lang');
            $this->publishes([__DIR__.'/../resources/views' => resource_path('views/vendor/seo-panel')], 'seo-panel-views');
        }
    }
}
