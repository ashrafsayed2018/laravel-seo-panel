<?php

namespace Ashraf\SeoPanel\Concerns;

use Ashraf\SeoPanel\Models\FocusKeyword;
use Ashraf\SeoPanel\Support\KeywordNormalizer;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/** Add to every model that has an SEO panel. */
trait HasFocusKeywords
{
    public static function bootHasFocusKeywords(): void
    {
        static::deleted(function (self $model) {
            // Soft-deleted models keep their keywords in case they are restored
            if (! method_exists($model, 'isForceDeleting') || $model->isForceDeleting()) {
                $model->focusKeywords()->delete();
            }
        });
    }

    public function focusKeywords(): MorphMany
    {
        return $this->morphMany(FocusKeyword::class, 'model');
    }

    public function focusKeyword(string $locale): ?string
    {
        return $this->focusKeywords()->where('locale', $locale)->value('keyword');
    }

    public function setFocusKeyword(string $locale, ?string $keyword): void
    {
        $keyword = trim(mb_substr((string) $keyword, 0, 120));

        if (KeywordNormalizer::key($keyword) === '') {
            $this->focusKeywords()->where('locale', $locale)->delete();

            return;
        }

        $this->focusKeywords()->updateOrCreate(['locale' => $locale], ['keyword' => $keyword]);
    }
}
