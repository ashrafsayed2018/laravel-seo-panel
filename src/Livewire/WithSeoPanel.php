<?php

namespace Ashraf\SeoPanel\Livewire;

use Ashraf\SeoPanel\Contracts\WritingAssistant;
use Ashraf\SeoPanel\Models\SeoMeta;
use Ashraf\SeoPanel\SeoPanel;
use Ashraf\SeoPanel\Support\Checks;
use Ashraf\SeoPanel\Support\ConflictFinder;
use Ashraf\SeoPanel\Support\Html;
use Ashraf\SeoPanel\Support\KeywordNormalizer;
use Ashraf\SeoPanel\Support\LinkSuggester;
use Ashraf\SeoPanel\Support\SeoScore;
use Ashraf\SeoPanel\Support\Source;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;

/** Add to the Livewire create / edit components that show <x-seo-panel />. */
trait WithSeoPanel
{
    /** @var array<string, string> locale => keyword */
    public array $focusKeywords = [];

    /** @var array<string, list<string>> locale => keywords */
    public array $secondaryKeywords = [];

    /** @var array<string, list<string>> locale => other words for the focus keyword */
    public array $keywordSynonyms = [];

    /** @var array<string, bool> locale => remind the team when it was not updated for long */
    public array $importantPages = [];

    /** @var array<string, array<string, string|bool>> locale => SeoMeta::DEFAULTS */
    public array $seoMeta = [];

    #[Locked]
    public ?string $seoPanelType = null;

    #[Locked]
    public string|int|null $seoPanelId = null;

    /**
     * Override this when the form's property names differ from seo-panel.fields. The panel and
     * the server both use it. Only name what differs, e.g. ['content' => ['intro.{locale}', 'body.{locale}']].
     *
     * @return array<string, string|list<string>>
     */
    public function seoPanelFields(): array
    {
        return [];
    }

    /** Livewire runs this after mount(). Every language needs a key, so JavaScript gets objects, not lists. */
    public function mountWithSeoPanel(): void
    {
        $locales = config('seo-panel.locales', []);
        $this->focusKeywords += array_fill_keys($locales, '');
        $this->secondaryKeywords += array_fill_keys($locales, []);
        $this->keywordSynonyms += array_fill_keys($locales, []);
        $this->importantPages += array_fill_keys($locales, false);
        $this->seoMeta += array_fill_keys($locales, SeoMeta::DEFAULTS);
    }

    /** Edit pages: call in mount(). */
    public function loadFocusKeywords(Model $model): void
    {
        $rows = $model->focusKeywords()->get();
        $this->focusKeywords = $rows->pluck('keyword', 'locale')->all();
        $this->secondaryKeywords = $rows->mapWithKeys(fn ($row) => [$row->locale => $row->secondary ?? []])->all();
        $this->keywordSynonyms = $rows->mapWithKeys(fn ($row) => [$row->locale => $row->synonyms ?? []])->all();
        $this->importantPages = $rows->pluck('important', 'locale')->all();
        $this->seoPanelType = $model->getMorphClass();
        if ($this->editsSeoMeta($model)) {
            $this->seoMeta = $model->seoMeta()->get()->mapWithKeys(fn ($row) => [$row->locale => $row->toForm()])->all();
        }
        $this->seoPanelId = $model->getKey();
    }

    /** Create and edit pages: call after the model is saved. */
    public function saveFocusKeywords(Model $model): void
    {
        foreach (config('seo-panel.locales', []) as $locale) {
            $keyword = $this->focusKeywords[$locale] ?? null;
            $secondary = $this->secondaryKeywords[$locale] ?? [];
            $model->setFocusKeyword($locale, is_string($keyword) ? $keyword : null, is_array($secondary) ? $secondary : [], $this->synonymsOf($locale), filter_var($this->importantPages[$locale] ?? false, FILTER_VALIDATE_BOOL));

            if ($this->editsSeoMeta($model)) {
                $meta = $this->seoMeta[$locale] ?? [];
                $model->setSeoMeta($locale, is_array($meta) ? $meta : []);
            }
        }

        $model->storeSeoScores();
    }

    /** The browser can send anything. @return list<string> */
    private function synonymsOf(string $locale): array
    {
        $list = $this->keywordSynonyms[$locale] ?? [];

        return is_array($list) ? KeywordNormalizer::uniqueList($list, is_string($this->focusKeywords[$locale] ?? null) ? $this->focusKeywords[$locale] : '', (int) config('seo-panel.max_synonyms', 4)) : [];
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

    /** Pages of the site this text could link to. */
    public function linkSuggestions(string $locale): array
    {
        return LinkSuggester::suggest($locale, $this->seoPanelInput($locale)['html'], $this->seoPanelType, $this->seoPanelId);
    }

    /**
     * Ideas for the writer to choose from. Never changes the form.
     *
     * @return array{suggestions: list<string>, error: ?string}
     */
    public function suggestWithAi(string $locale, string $field): array
    {
        $fail = fn (string $key) => ['suggestions' => [], 'error' => __("seo-panel::panel.ai_errors.{$key}")];
        $limit = ['title' => 'title_length', 'description' => 'description_length'][$field] ?? null;

        if (! SeoPanel::enabled() || ! config('seo-panel.ai.enabled') || $limit === null || ! in_array($locale, config('seo-panel.locales', []), true)) {
            return $fail('unavailable');
        }

        $input = $this->seoPanelInput($locale);

        if (trim($input['keyword']) === '') {
            return $fail('no_keyword');
        }

        $allowed = RateLimiter::attempt('seo-panel-ai:'.(auth()->id() ?? request()->ip()), max(1, (int) config('seo-panel.ai.per_minute', 10)), fn () => true);

        if (! $allowed) {
            return $fail('too_many');
        }

        [$min, $max] = Checks::limit($limit)['good'];

        try {
            $lines = app(WritingAssistant::class)->suggest($field, [
                'locale' => $locale,
                'keyword' => $input['keyword'],
                'title' => $input['title'],
                'description' => $input['description'],
                'text' => mb_substr(Html::line($input['html']), 0, 6000),
                'min' => $min,
                'max' => $max,
            ]);
        } catch (\Throwable $e) {
            report($e);

            return $fail('failed');
        }

        // Lists and quotes some models add in spite of the instructions
        $clean = array_map(fn ($line) => preg_replace(['/^\s*(?:[-*•]|[0-9٠-٩]{1,2}[.)])\s+/u', '/^[\s"“”«»]+|[\s"“”«»]+$/u'], '', mb_scrub((string) $line, 'UTF-8')), $lines);
        $clean = array_slice(array_values(array_unique(array_filter($clean, fn ($line) => $line !== '' && mb_strlen($line) <= 300))), 0, 3);

        return $clean ? ['suggestions' => $clean, 'error' => null] : $fail('failed');
    }

    /**
     * The live address (slug) of the page being edited. While the form still has it, a missing
     * keyword costs no points. true: whatever the form has. false: a new page or a draft.
     */
    public function seoPanelSlugFixed(string $locale): bool|string
    {
        $class = $this->seoPanelType === null ? null : (Relation::getMorphedModel($this->seoPanelType) ?? $this->seoPanelType);
        $model = $class && $this->seoPanelId !== null && class_exists($class) ? $class::query()->find($this->seoPanelId) : null;
        $source = $model ? Source::for($model) : null;

        if (! $source?->slugFixed($model, $locale)) {
            return false;
        }

        return ($source->config['slug_fixed'] ?? false) ?: $source->value($model->getAttributes(), 'slug', $locale);
    }

    /** What SeoScore::analyze() needs, from the form as it is now. */
    private function seoPanelInput(string $locale): array
    {
        $fields = $this->seoPanelFields() + config('seo-panel.fields');
        $read = fn (string $field) => SeoScore::readFields($this, $fields[$field] ?? null, $locale);
        $keyword = is_string($this->focusKeywords[$locale] ?? null) ? $this->focusKeywords[$locale] : '';
        // Like the panel: Google sees the SEO title when there is one
        $seoTitle = config('seo-panel.meta') && is_string($this->seoMeta[$locale]['title'] ?? null) ? trim($this->seoMeta[$locale]['title']) : '';
        $seoTitle = $seoTitle !== '' ? $seoTitle : trim($read('seo_title'));

        return [
            'keyword' => $keyword,
            'synonyms' => $this->synonymsOf($locale),
            'title' => $seoTitle !== '' ? $seoTitle : $read('title'),
            'slug' => $read('slug'),
            'slug_fixed' => $this->seoPanelSlugFixed($locale),
            'description' => $read('description'),
            'html' => $read('content'),
            'host' => parse_url(config('app.url'), PHP_URL_HOST) ?: request()->getHost(),
            'conflicts' => trim($keyword) !== '' ? ConflictFinder::find($locale, $keyword, $this->seoPanelType, $this->seoPanelId) : [],
        ];
    }

    /** The panel's score for the form as it is now, calculated on the server. */
    public function seoScore(string $locale): int
    {
        return SeoScore::analyze($this->seoPanelInput($locale))['score'];
    }

    /**
     * Stops the save with a message under each panel whose score is too low.
     * Call it after validate(), for example only when the page is being published.
     *
     * @param  list<string>|null  $locales  defaults to every language in the config
     */
    public function validateSeoScore(?int $min = null, ?array $locales = null): void
    {
        // Nobody can improve a score they cannot see
        if (! SeoPanel::enabled()) {
            return;
        }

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
