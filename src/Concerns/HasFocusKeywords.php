<?php

namespace Ashraf\SeoPanel\Concerns;

use Ashraf\SeoPanel\Models\FocusKeyword;
use Ashraf\SeoPanel\Models\SeoScoreRecord;
use Ashraf\SeoPanel\Support\ConflictFinder;
use Ashraf\SeoPanel\Support\KeywordNormalizer;
use Ashraf\SeoPanel\Support\SeoScore;
use Ashraf\SeoPanel\Support\SlugChange;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/** Add to every model that has an SEO panel. */
trait HasFocusKeywords
{
    public static function bootHasFocusKeywords(): void
    {
        static::updated(fn (self $model) => SlugChange::announce($model));
        static::saved(fn () => ConflictFinder::forgetRows());

        static::deleted(function (self $model) {
            ConflictFinder::forgetRows();

            // Soft-deleted models keep their keywords in case they are restored
            if (! method_exists($model, 'isForceDeleting') || $model->isForceDeleting()) {
                $model->focusKeywords()->delete();
                $model->seoScores()->delete();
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

    /** @return list<string> */
    public function keywordSynonyms(string $locale): array
    {
        return $this->focusKeywords()->where('locale', $locale)->first()?->synonyms ?? [];
    }

    /**
     * An empty keyword removes the record, including everything saved with it.
     *
     * @param  array<mixed>|null  $secondary  null keeps the saved secondary keywords
     * @param  array<mixed>|null  $synonyms  other words for the same thing. null keeps the saved ones
     */
    public function setFocusKeyword(string $locale, ?string $keyword, ?array $secondary = null, ?array $synonyms = null): void
    {
        $keyword = trim(mb_substr((string) $keyword, 0, 120));
        $this->unsetRelation('focusKeywords');

        if (KeywordNormalizer::key($keyword) === '') {
            $this->focusKeywords()->where('locale', $locale)->delete();

            return;
        }

        $values = ['keyword' => $keyword];

        if ($secondary !== null) {
            $values['secondary'] = KeywordNormalizer::uniqueList($secondary, $keyword, (int) config('seo-panel.max_secondary', 4)) ?: null;
        }

        if ($synonyms !== null) {
            $values['synonyms'] = KeywordNormalizer::uniqueList($synonyms, $keyword, (int) config('seo-panel.max_synonyms', 4)) ?: null;
        }

        $this->focusKeywords()->updateOrCreate(['locale' => $locale], $values);
    }

    /** The saved page's score, calculated on the server. */
    public function seoScore(string $locale): int
    {
        return SeoScore::analyze(SeoScore::input($this, $locale))['score'];
    }

    public function seoScores(): MorphMany
    {
        return $this->morphMany(SeoScoreRecord::class, 'model');
    }

    /** Calculates and saves the score of every language. The Livewire trait calls this after a save. */
    public function storeSeoScores(): void
    {
        foreach (config('seo-panel.locales', []) as $locale) {
            $this->storeSeoScore($locale, SeoScore::analyze(SeoScore::input($this, $locale)), (int) config('seo-panel.ruleset', 1));
        }
    }

    /** @param  array  $result  from SeoScore::analyze() */
    public function storeSeoScore(string $locale, array $result, int $ruleset): void
    {
        $this->seoScores()->updateOrCreate(['locale' => $locale], [
            'score' => $result['score'],
            'readability' => $result['readability']['score'],
            'ruleset' => $ruleset,
            'issues' => array_column(array_filter($result['checks'], fn ($check) => $check['status'] !== 'good'), 'id'),
        ]);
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
