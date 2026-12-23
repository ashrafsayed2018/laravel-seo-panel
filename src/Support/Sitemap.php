<?php

namespace Ashraf\SeoPanel\Support;

use Illuminate\Database\Eloquent\Model;

/** For the sitemap your app already has. Eager load "seoMeta" when you check many pages. */
class Sitemap
{
    /** False for drafts, missing translations, noindex pages and copies of another page. */
    public static function includes(Model $model, ?string $locale = null): bool
    {
        $locale ??= app()->getLocale();
        $source = Source::for($model);

        if ($source) {
            $values = $model->getAttributes();
            if (! $source->isPublic($values) || $source->value($values, 'title', $locale) === '') {
                return false;
            }
        }

        $meta = method_exists($model, 'seoMetaFor') ? $model->seoMetaFor($locale) : null;

        if (! $meta) {
            return true;
        }

        return ! $meta->noindex
            && (! $meta->canonical || Html::sameUrl($meta->canonical, (string) $source?->url($locale, $source->value($model->getAttributes(), 'slug', $locale))));
    }

    /** Main image and content images as full addresses. @return list<string> */
    public static function images(Model $model, ?string $locale = null): array
    {
        $locale ??= app()->getLocale();
        if (! $source = Source::for($model)) {
            return [];
        }

        $urls = [Html::imageUrl($source->value($model->getAttributes(), 'image', $locale))];
        preg_match_all('/<img\b[^>]*>/i', $source->value($model->getAttributes(), 'content', $locale), $tags);
        foreach ($tags[0] as $tag) {
            $src = trim(Html::attr($tag, 'src'));
            $urls[] = match (true) {
                (bool) preg_match('/^https?:\/\//i', $src) => $src,
                str_starts_with($src, '/') && ! str_starts_with($src, '//') => url($src),
                default => null, // data: images and paths that depend on the page address
            };
        }

        return array_slice(array_values(array_unique(array_filter($urls))), 0, 1000);
    }
}
