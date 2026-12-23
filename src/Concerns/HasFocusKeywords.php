<?php

namespace Ashraf\SeoPanel\Concerns;

use Ashraf\SeoPanel\Models\FocusKeyword;
use Ashraf\SeoPanel\Support\KeywordNormalizer;
use Ashraf\SeoPanel\Support\SeoScore;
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

    /** @return list<string> */
    public function secondaryKeywords(string $locale): array
    {
        return $this->focusKeywords()->where('locale', $locale)->first()?->secondary ?? [];
    }

    /**
     * An empty keyword removes the record, including its secondary keywords.
     *
     * @param  array<mixed>|null  $secondary  null keeps the saved secondary keywords
     */
    public function setFocusKeyword(string $locale, ?string $keyword, ?array $secondary = null): void
    {
        $keyword = trim(mb_substr((string) $keyword, 0, 120));

        if (KeywordNormalizer::key($keyword) === '') {
            $this->focusKeywords()->where('locale', $locale)->delete();

            return;
        }

        $values = ['keyword' => $keyword];

        if ($secondary !== null) {
            $values['secondary'] = KeywordNormalizer::uniqueList($secondary, $keyword, (int) config('seo-panel.max_secondary', 4)) ?: null;
        }

        $this->focusKeywords()->updateOrCreate(['locale' => $locale], $values);
    }

    /** The saved page's score, calculated on the server. */
    public function seoScore(string $locale): int
    {
        return SeoScore::analyze(SeoScore::input($this, $locale))['score'];
    }

    /**
     * Languages whose saved score is too low to publish. Empty when all are high enough.
     *
     * @param  list<string>|null  $locales  defaults to every language in the config
     * @return array<string, int> locale => score
     */
    public function lowSeoScores(?int $min = null, ?array $locales = null): array
    {
        $min ??= (int) config('seo-panel.score_required', 90);
        $scores = [];

        foreach ($locales ?? config('seo-panel.locales', []) as $locale) {
            if (($score = $this->seoScore($locale)) < $min) {
                $scores[$locale] = $score;
            }
        }

        return $scores;
    }
}
