<?php

namespace Ashraf\SeoPanel\Concerns;

use Ashraf\SeoPanel\Models\FocusKeyword;
use Ashraf\SeoPanel\Models\SeoScoreRecord;
use Ashraf\SeoPanel\SeoPanel;
use Ashraf\SeoPanel\Support\ConflictFinder;
use Ashraf\SeoPanel\Support\KeywordNormalizer;
use Ashraf\SeoPanel\Support\PageRemoval;
use Ashraf\SeoPanel\Support\SeoScore;
use Ashraf\SeoPanel\Support\SlugChange;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/** Add to every model that has an SEO panel. */
trait HasFocusKeywords
{
    public static function bootHasFocusKeywords(): void
    {
        static::updated(fn (self $model) => SlugChange::announce($model));
        static::saved(function (self $model) {
            ConflictFinder::forgetRows();
            PageRemoval::takeBack($model);
        });

        static::deleted(function (self $model) {
            ConflictFinder::forgetRows();
            PageRemoval::announce($model);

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

    /** Marked by the writer, so the dashboard can say when it was not updated for long. */
    public function isImportantPage(string $locale): bool
    {
        return (bool) $this->focusKeywords()->where('locale', $locale)->first()?->important;
    }

    /**
     * An empty keyword removes the record, including everything saved with it.
     *
     * @param  array<mixed>|null  $secondary  null keeps the saved secondary keywords
     * @param  array<mixed>|null  $synonyms  other words for the same thing. null keeps the saved ones
     * @param  bool|null  $important  null keeps the saved value
     */
    public function setFocusKeyword(string $locale, ?string $keyword, ?array $secondary = null, ?array $synonyms = null, ?bool $important = null): void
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

        if ($important !== null) {
            $values['important'] = $important;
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
            $input = SeoScore::input($this, $locale);
            $this->storeSeoScore($locale, SeoScore::analyze($input), (int) config('seo-panel.ruleset', 1), $input);
        }
    }

    /**
     * @param  array  $result  from SeoScore::analyze()
     * @param  array|null  $input  from SeoScore::input(), to notice when the texts change
     */
    public function storeSeoScore(string $locale, array $result, int $ruleset, ?array $input = null): void
    {
        $record = $this->seoScores()->firstOrNew(['locale' => $locale]);
        $hash = $input ? md5($input['title']."\n".$input['description']."\n".$input['html']) : $record->content_hash;

        if ($hash !== $record->content_hash) {
            // updated_at also moves with view counters, so it is only a start for pages never scored before
            $record->content_changed_at = $record->content_hash === null ? ($this->usesTimestamps() ? $this->getAttributes()[$this->getUpdatedAtColumn()] ?? null : null) ?? now() : now();
            $record->content_hash = $hash;
        }

        $record->fill([
            'score' => $result['score'],
            'readability' => $result['readability']['score'],
            'ruleset' => $ruleset,
            'issues' => array_column(array_filter($result['checks'], fn ($check) => $check['status'] !== 'good'), 'id'),
        ])->save();
    }

    /**
     * Languages whose saved score is too low to publish. Empty when all are high enough,
     * or while the panel is switched off.
     *
     * @param  list<string>|null  $locales  defaults to every language in the config
     * @return array<string, int> locale => score
     */
    public function lowSeoScores(?int $min = null, ?array $locales = null): array
    {
        if (! SeoPanel::enabled()) {
            return [];
        }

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
