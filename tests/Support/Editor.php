<?php

namespace Ashraf\SeoPanel\Tests\Support;

use Ashraf\SeoPanel\Livewire\WithSeoPanel;
use Livewire\Component;

class Editor extends Component
{
    use WithSeoPanel;

    public string $ar_title = '';

    public string $en_title = '';

    public string $ar_slug = '';

    public string $en_slug = '';

    public string $ar_meta_description = '';

    public string $en_meta_description = '';

    public string $ar_content = '';

    public string $en_content = '';

    public string $image = '';

    public ?int $pageId = null;

    public function mount(?Page $page = null): void
    {
        if ($page?->exists) {
            $this->fill(array_map(strval(...), $page->only(array_diff(array_keys($page->getAttributes()), ['id', 'is_published']))));
            $this->pageId = $page->id;
            $this->loadFocusKeywords($page);
        }
    }

    public function render(): string
    {
        return '<div><x-seo-panel locale="en" /></div>';
    }
}
