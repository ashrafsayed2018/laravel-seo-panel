<?php

namespace Ashraf\SeoPanel\Support;

use Ashraf\SeoPanel\Concerns\HasFocusKeywords;
use Ashraf\SeoPanel\Events\SeoSlugChanged;
use Ashraf\SeoPanel\Models\SeoRedirect;
use Illuminate\Database\Eloquent\Model;

/** Compares a model's addresses before and after a save. */
class SlugChange
{
    /**
     * Call inside the "updated" event, before the original values are replaced.
     *
     * @return list<array{0: string, 1: string, 2: string}> locale, old path, new path
     */
    public static function publicChanges(Model $model): array
    {
        $before = $model->getRawOriginal();

        if (! ($source = Source::for($model)) || ! $source->isPublic($before)) {
            return [];
        }

        $changes = [];

        foreach (config('seo-panel.locales', []) as $locale) {
            $old = $source->path($locale, $source->value($before, 'slug', $locale));
            $new = $source->path($locale, $source->value($model->getAttributes(), 'slug', $locale));

            if ($old !== null && $new !== null && $old !== $new) {
                $changes[] = [$locale, SeoRedirect::normalize($old), SeoRedirect::normalize($new)];
            }
        }

        return $changes;
    }

    public static function announce(Model $model): void
    {
        foreach (self::publicChanges($model) as [$locale, $old, $new]) {
            event(new SeoSlugChanged($model, $locale, $old, $new));
        }
    }

    /** Models with both traits must not announce twice. */
    public static function hasKeywordTrait(Model $model): bool
    {
        return in_array(HasFocusKeywords::class, class_uses_recursive($model), true);
    }
}
