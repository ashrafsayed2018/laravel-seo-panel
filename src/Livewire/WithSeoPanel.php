<?php

namespace Ashraf\SeoPanel\Livewire;

use Ashraf\SeoPanel\Support\ConflictFinder;
use Ashraf\SeoPanel\Support\SeoScore;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;

/** Add to the Livewire create / edit components that show <x-seo-panel />. */
trait WithSeoPanel
{
    /** @var array<string, string> locale => keyword */
    public array $focusKeywords = [];

    /** @var array<string, list<string>> locale => keywords */
    public array $secondaryKeywords = [];

    /** @var array<string, array{title: string, canonical: string, noindex: bool}> */
    public array $seoMeta = [];

    #[Locked]
    public ?string $seoPanelType = null;

    #[Locked]
    public string|int|null $seoPanelId = null;

    /** Livewire runs this after mount(). Every language needs a key, so JavaScript gets objects, not lists. */
    public function mountWithSeoPanel(): void
    {
        $locales = config('seo-panel.locales', []);
        $this->focusKeywords += array_fill_keys($locales, '');
        $this->secondaryKeywords += array_fill_keys($locales, []);
        $this->seoMeta += array_fill_keys($locales, ['title' => '', 'canonical' => '', 'noindex' => false]);
    }

    /** Edit pages: call in mount(). */
    public function loadFocusKeywords(Model $model): void
    {
        $rows = $model->focusKeywords()->get();
        $this->focusKeywords = $rows->pluck('keyword', 'locale')->all();
        $this->secondaryKeywords = $rows->mapWithKeys(fn ($row) => [$row->locale => $row->secondary ?? []])->all();
        $this->seoPanelType = $model->getMorphClass();
        if ($this->editsSeoMeta($model)) {
            $this->seoMeta = $model->seoMeta()->get()->mapWithKeys(fn ($row) => [$row->locale => [
                'title' => (string) $row->title,
                'canonical' => (string) $row->canonical,
                'noindex' => $row->noindex,
            ]])->all();
        }
        $this->seoPanelId = $model->getKey();
    }

    /** Create and edit pages: call after the model is saved. */
    public function saveFocusKeywords(Model $model): void
    {
        foreach (config('seo-panel.locales', []) as $locale) {
            $keyword = $this->focusKeywords[$locale] ?? null;
            $secondary = $this->secondaryKeywords[$locale] ?? [];
            $model->setFocusKeyword($locale, is_string($keyword) ? $keyword : null, is_array($secondary) ? $secondary : []);

            if ($this->editsSeoMeta($model)) {
                $meta = $this->seoMeta[$locale] ?? [];
                $model->setSeoMeta($locale, is_array($meta) ? $meta : []);
            }
        }

        $model->storeSeoScores();
    }

    /** When the fields are hidden, saved values must not be overwritten with empty ones. */
    private function editsSeoMeta(Model $model): bool
    {
        return config('seo-panel.meta') && method_exists($model, 'setSeoMeta');
    }

    /** Called by the panel while the writer types. */
    public function keywordConflicts(string $locale, ?string $keyword): array
    {
        return ConflictFinder::find($locale, $keyword, $this->seoPanelType, $this->seoPanelId);
    }

    /** Which secondary keywords are already the primary keyword of another page. */
    public function secondaryConflicts(string $locale, array $keywords): array
    {
        return ConflictFinder::primaryOwners($locale, $keywords, $this->seoPanelType, $this->seoPanelId);
    }

    /** The panel's score for the form as it is now, calculated on the server. */
    public function seoScore(string $locale): int
    {
        $fields = array_map(fn ($field) => str_replace('{locale}', $locale, $field), config('seo-panel.fields'));
        $keyword = (string) ($this->focusKeywords[$locale] ?? '');
        // Like the panel: Google sees the SEO title when there is one
        $seoTitle = config('seo-panel.meta') ? trim((string) ($this->seoMeta[$locale]['title'] ?? '')) : '';

        return SeoScore::analyze([
            'keyword' => $keyword,
            'title' => $seoTitle !== '' ? $seoTitle : (string) data_get($this, $fields['title']),
            'slug' => (string) data_get($this, $fields['slug']),
            'description' => (string) data_get($this, $fields['description']),
            'html' => (string) data_get($this, $fields['content']),
            'host' => parse_url(config('app.url'), PHP_URL_HOST) ?: request()->getHost(),
            'conflicts' => trim($keyword) !== '' ? ConflictFinder::find($locale, $keyword, $this->seoPanelType, $this->seoPanelId) : [],
        ])['score'];
    }

    /**
     * Stops the save with a message under each panel whose score is too low.
     * Call it after validate(), for example only when the page is being published.
     *
     * @param  list<string>|null  $locales  defaults to every language in the config
     */
    public function validateSeoScore(?int $min = null, ?array $locales = null): void
    {
        $min ??= (int) config('seo-panel.score_required', 90);
        $errors = [];

        foreach ($locales ?? config('seo-panel.locales', []) as $locale) {
            if (($score = $this->seoScore($locale)) < $min) {
                $errors["seoScore.{$locale}"] = __('seo-panel::panel.score_required', [
                    'language' => __("seo-panel::panel.languages.{$locale}"),
                    'score' => $score,
                    'min' => $min,
                ]);
            }
        }

        if ($errors) {
            throw ValidationException::withMessages($errors);
        }
    }
}
