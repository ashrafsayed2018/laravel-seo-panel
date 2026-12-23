<?php

namespace Ashraf\SeoPanel\Livewire;

use Ashraf\SeoPanel\Support\LinkGraph;
use Ashraf\SeoPanel\Support\Source;
use Illuminate\Contracts\View\View;
use Livewire\Component;

/** <livewire:seo-panel.orphans /> */
class OrphanPages extends Component
{
    use AuthorizesSeoPanel, PagesThroughLists;

    public function render(): View
    {
        $rows = collect(LinkGraph::orphans())->where('locale', $this->locale())->values();

        return view('seo-panel::livewire.orphans', ['total' => $rows->count(), 'rows' => $this->paged($rows)]);
    }
}
