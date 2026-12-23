<?php

namespace Ashraf\SeoPanel\Concerns;

use Ashraf\SeoPanel\Models\SeoMeta;
use Ashraf\SeoPanel\Models\SeoRedirect;
use Ashraf\SeoPanel\Support\SlugChange;
use Ashraf\SeoPanel\Support\Source;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/** SEO title, canonical and noindex per language, and 301 redirects when a slug changes. */
trait HasSeoMeta
{
    public static function bootHasSeoMeta(): void
    {
        static::created(fn (self $model) => $model->syncSeoRedirects());
        static::updated(function (self $model) {
            $model->syncSeoRedirects();
            if (! SlugChange::hasKeywordTrait($model)) {
                SlugChange::announce($model);
            }
        });

        static::deleted(function (self $model) {
            if (method_exists($model, 'isForceDeleting') && ! $model->isForceDeleting()) {
                return;
            }

            $model->seoMeta()->delete();

            if (config('seo-panel.redirects') && $source = Source::for($model)) {
                foreach (config('seo-panel.locales', []) as $locale) {
                    if ($path = $source->path($locale, $source->value($model->getRawOriginal(), 'slug', $locale))) {
                        SeoRedirect::removeTo($path);
                    }
                }
            }
        });
    }

    public function seoMeta(): MorphMany
    {
        return $this->morphMany(SeoMeta::class, 'model');
    }

    public function seoMetaFor(string $locale): ?SeoMeta
    {
        return $this->relationLoaded('seoMeta')
            ? $this->getRelation('seoMeta')->firstWhere('locale', $locale)
            : $this->seoMeta()->where('locale', $locale)->first();
    }

    /** @param  array<string, mixed>  $values  keys of SeoMeta::DEFAULTS. Missing keys are emptied, invalid addresses are not saved. */
    public function setSeoMeta(string $locale, array $values): void
    {
        $text = fn (string $key, int $max) => is_string($values[$key] ?? null) && ($value = trim(mb_substr($values[$key], 0, $max))) !== '' ? $value : null;
        $canonical = $text('canonical', 3000);
        $image = $text('og_image', 3000);
        $row = [
            'title' => $text('title', 255),
            'canonical' => $canonical !== null && self::isSeoUrl($canonical) ? $canonical : null,
            'noindex' => filter_var($values['noindex'] ?? false, FILTER_VALIDATE_BOOL),
            'nofollow' => filter_var($values['nofollow'] ?? false, FILTER_VALIDATE_BOOL),
            'og_title' => $text('og_title', 255),
            'og_description' => $text('og_description', 500),
            'og_image' => $image !== null && self::isSeoImage($image) ? $image : null,
        ];

        $this->unsetRelation('seoMeta');

        if (! array_filter($row)) {
            $this->seoMeta()->where('locale', $locale)->delete();

            return;
        }

        $this->seoMeta()->updateOrCreate(['locale' => $locale], $row);
    }

    /** filter_var() rejects addresses with Arabic letters. */
    private static function isSeoUrl(string $url): bool
    {
        return strlen($url) <= 2048
            && preg_match('/^https?:\/\/[^\s<>"\']+$/iu', $url) === 1
            && filled(parse_url($url, PHP_URL_HOST));
    }

    /** A full address, a path from the site root, or a file on the image disk. */
    private static function isSeoImage(string $image): bool
    {
        return self::isSeoUrl($image) || (strlen($image) <= 2048 && preg_match('/^(?!\/\/)[^\s:<>"\'\\\\]+$/u', $image) === 1);
    }

    private function syncSeoRedirects(): void
    {
        if (! config('seo-panel.redirects') || ! $source = Source::for($this)) {
            return;
        }

        $before = $this->getRawOriginal(); // empty while creating
        $now = $this->getAttributes();

        foreach (config('seo-panel.locales', []) as $locale) {
            $newPath = $source->path($locale, $source->value($now, 'slug', $locale));
            $oldPath = $source->path($locale, $source->value($before, 'slug', $locale));

            if ($newPath === null || $newPath === $oldPath) {
                continue;
            }

            // A draft's old address was never public, so nothing needs to be redirected
            $oldPath !== null && $source->isPublic($before)
                ? SeoRedirect::point($oldPath, $newPath)
                : SeoRedirect::release($newPath);
        }
    }
}
