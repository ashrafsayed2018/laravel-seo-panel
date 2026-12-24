<?php

namespace Ashraf\SeoPanel\Support;

use Ashraf\SeoPanel\Events\RedirectRequested;
use Ashraf\SeoPanel\Events\SeoPageDeleted;
use Ashraf\SeoPanel\Models\SeoNotFound;
use Ashraf\SeoPanel\Models\SeoRedirect;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Event;

/** Lists the addresses of deleted pages, so someone can redirect them. */
class PageRemoval
{
    public static function announce(Model $model): void
    {
        foreach (self::publicPaths($model) as $locale => [$path, $title]) {
            event(new SeoPageDeleted($model, $locale, $path, $title));

            // Only when the 404 screen can do something with it
            if (config('seo-panel.redirects') || config('seo-panel.not_found.enabled') || Event::hasListeners(RedirectRequested::class)) {
                SeoNotFound::recordDeleted($path, $title);
            }
        }
    }

    /** A page was restored, or a new one uses the address. */
    public static function takeBack(Model $model): void
    {
        $hashes = array_map(fn ($page) => hash('sha256', $page[0]), array_values(self::publicPaths($model)));

        if ($hashes) {
            SeoNotFound::whereIn('path_hash', $hashes)->whereNotNull('title')->delete();
        }
    }

    /** @return array<string, array{0: string, 1: string}> locale => path, title */
    private static function publicPaths(Model $model): array
    {
        $source = Source::for($model);

        if (! $source || ! $source->isPublic($model->getAttributes())) {
            return [];
        }

        $paths = [];
        foreach (config('seo-panel.locales', []) as $locale) {
            $title = $source->value($model->getAttributes(), 'title', $locale);
            $path = $title !== '' ? Source::pathOf($source->urlOf($model, $locale)) : null;
            if ($path !== null) {
                $paths[$locale] = [SeoRedirect::normalize($path), $title];
            }
        }

        return $paths;
    }
}
