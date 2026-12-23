<?php

namespace Ashraf\SeoPanel\Livewire;

use Illuminate\Support\Collection;

/** Language, search and page number of a screen. */
trait PagesThroughLists
{
    public string $locale = '';

    public string $search = '';

    public int $page = 1;

    public int $lastPage = 1;

    public function mountPagesThroughLists(): void
    {
        $this->locale = $this->locale();
    }

    /** Any filter starts again at page 1. */
    public function updatedPagesThroughLists(string $property): void
    {
        if ($property !== 'page' && ! str_contains($property, '.')) {
            $this->page = 1;
        }
    }

    public function goTo(int $page): void
    {
        $this->page = max(1, $page);
    }

    protected function locale(): string
    {
        $locales = config('seo-panel.locales', []);

        return in_array($this->locale, $locales, true) ? $this->locale : (in_array(app()->getLocale(), $locales, true) ? app()->getLocale() : (string) ($locales[0] ?? 'en'));
    }

    protected function paged(Collection $rows, int $size = 25): Collection
    {
        $this->lastPage = max(1, (int) ceil($rows->count() / $size));
        $this->page = min(max(1, $this->page), $this->lastPage);

        return $rows->forPage($this->page, $size)->values();
    }
}
