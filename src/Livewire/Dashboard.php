<?php

namespace Ashraf\SeoPanel\Livewire;

use Ashraf\SeoPanel\Support\SiteReport;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Livewire\Component;

/** <livewire:seo-panel.dashboard /> */
class Dashboard extends Component
{
    use AuthorizesSeoPanel, PagesThroughLists;

    /** all, below, no_keyword, unscored, noindex, important or stale */
    public string $show = 'all';

    /** A check id */
    public string $issue = '';

    private ?Collection $report = null;

    public function summary(): array
    {
        $pages = $this->pages();
        $required = $this->required();

        return [
            'pages' => $pages->count(),
            'average' => (int) round($pages->whereNotNull('score')->avg('score') ?? 0),
            'below' => $pages->filter(fn ($page) => $this->matches($page, 'below', $required))->count(),
            'no_keyword' => $pages->filter(fn ($page) => $this->matches($page, 'no_keyword', $required))->count(),
            'unscored' => $pages->filter(fn ($page) => $this->matches($page, 'unscored', $required))->count(),
            'noindex' => $pages->filter(fn ($page) => $this->matches($page, 'noindex', $required))->count(),
            'important' => $pages->where('important', true)->count(),
            'stale' => $pages->where('stale', true)->count(),
            'issues' => $pages->flatMap(fn ($page) => $page['issues'])->countBy()->sortDesc()->all(),
        ];
    }

    public function render(): View
    {
        $required = $this->required();
        $rows = $this->pages()
            ->filter(fn ($page) => $this->matches($page, $this->show, $required))
            ->when($this->issue !== '', fn ($pages) => $pages->filter(fn ($page) => in_array($this->issue, $page['issues'], true)))
            ->when(trim($this->search) !== '', fn ($pages) => $pages->filter(fn ($page) => Str::contains($page['title'].' '.$page['keyword'], trim($this->search), true)))
            // Lowest scores first, then pages that were never scored
            ->sortBy(fn ($page) => $page['score'] ?? 101)
            ->values();

        return view('seo-panel::livewire.dashboard', [
            'summary' => $this->summary(),
            'rows' => $this->paged($rows),
            'hasStats' => $this->pages()->contains(fn ($page) => $page['impressions'] !== null),
            'good' => (int) config('seo-panel.score_good', 90),
        ]);
    }

    private function pages(): Collection
    {
        return $this->report ??= SiteReport::pages($this->locale());
    }

    private function required(): int
    {
        return (int) config('seo-panel.score_required', 90);
    }

    private function matches(array $page, string $show, int $required): bool
    {
        return match ($show) {
            'below' => $page['score'] !== null && $page['score'] < $required,
            'no_keyword' => $page['keyword'] === null,
            'unscored' => $page['score'] === null,
            'noindex', 'important', 'stale' => $page[$show],
            default => true,
        };
    }
}
