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

    #[Locked]
    public ?string $seoPanelType = null;

    #[Locked]
    public string|int|null $seoPanelId = null;

    /** Edit pages: call in mount(). */
    public function loadFocusKeywords(Model $model): void
    {
        $this->focusKeywords = $model->focusKeywords()->pluck('keyword', 'locale')->all();
        $this->seoPanelType = $model->getMorphClass();
        $this->seoPanelId = $model->getKey();
    }

    /** Create and edit pages: call after the model is saved. */
    public function saveFocusKeywords(Model $model): void
    {
        foreach (config('seo-panel.locales', []) as $locale) {
            $keyword = $this->focusKeywords[$locale] ?? null;
            $model->setFocusKeyword($locale, is_string($keyword) ? $keyword : null);
        }
    }

    /** Called by the panel while the writer types. */
    public function keywordConflicts(string $locale, ?string $keyword): array
    {
        return ConflictFinder::find($locale, $keyword, $this->seoPanelType, $this->seoPanelId);
    }
}
