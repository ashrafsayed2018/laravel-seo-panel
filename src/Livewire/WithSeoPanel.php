<?php

namespace Ashraf\SeoPanel\Livewire;

use Ashraf\SeoPanel\Support\ConflictFinder;
use Illuminate\Database\Eloquent\Model;
use Livewire\Attributes\Locked;

/** Add to the Livewire create / edit components that show <x-seo-panel />. */
trait WithSeoPanel
{
    /** @var array<string, string> locale => keyword */
    public array $focusKeywords = [];

    /** @var array<string, list<string>> locale => keywords */
    public array $secondaryKeywords = [];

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
    }

    /** Edit pages: call in mount(). */
    public function loadFocusKeywords(Model $model): void
    {
        $rows = $model->focusKeywords()->get();
        $this->focusKeywords = $rows->pluck('keyword', 'locale')->all();
        $this->secondaryKeywords = $rows->mapWithKeys(fn ($row) => [$row->locale => $row->secondary ?? []])->all();
        $this->seoPanelType = $model->getMorphClass();
        $this->seoPanelId = $model->getKey();
    }

    /** Create and edit pages: call after the model is saved. */
    public function saveFocusKeywords(Model $model): void
    {
        foreach (config('seo-panel.locales', []) as $locale) {
            $keyword = $this->focusKeywords[$locale] ?? null;
            $secondary = $this->secondaryKeywords[$locale] ?? [];
            $model->setFocusKeyword($locale, is_string($keyword) ? $keyword : null, is_array($secondary) ? $secondary : []);
        }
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
}
