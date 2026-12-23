<?php

namespace Ashraf\SeoPanel;

use Illuminate\Support\Facades\Blade;
use Illuminate\Support\ServiceProvider;

class SeoPanelServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/seo-panel.php', 'seo-panel');
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
        $this->loadTranslationsFrom(__DIR__.'/../resources/lang', 'seo-panel');
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'seo-panel');

        // <x-seo-panel locale="ar" />
        Blade::component('seo-panel::components.panel', 'seo-panel');

        if ($this->app->runningInConsole()) {
            $this->publishes([__DIR__.'/../config/seo-panel.php' => config_path('seo-panel.php')], 'seo-panel-config');
            $this->publishes([__DIR__.'/../resources/lang' => $this->app->langPath('vendor/seo-panel')], 'seo-panel-lang');
            $this->publishes([__DIR__.'/../resources/views' => resource_path('views/vendor/seo-panel')], 'seo-panel-views');
        }
    }
}
