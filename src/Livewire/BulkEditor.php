<?php

namespace Ashraf\SeoPanel\Livewire;

use Ashraf\SeoPanel\Models\SeoMeta;
use Ashraf\SeoPanel\SeoPanel;
use Ashraf\SeoPanel\Support\ScoreTooLow;
use Ashraf\SeoPanel\Support\Source;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Livewire\Component;

/** <livewire:seo-panel.bulk-editor /> */
class BulkEditor extends Component
{
    use AuthorizesSeoPanel, PagesThroughLists;

    private const SIZE = 20;

    /** Position in seo-panel.sources */
    public int $source = 0;

    /** @var array<int|string, array{keyword: string, title: string, description: string, noindex: bool}> model id => values */
    public array $rows = [];

    /** @var array<int|string, int> model id => score after saving */
    public array $saved = [];

    public function mount(): void
    {
        $this->load();
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['source', 'locale', 'search', 'page'], true)) {
            $this->load();
        }
    }

    public function goTo(int $page): void
    {
        $this->page = max(1, $page);
        $this->load();
    }

    public function save(int|string $id): void
    {
        $source = $this->current();
        $model = $source?->config['model']::query()->find($id);
        $values = $this->rows[$id] ?? null;

        if (! $model || ! is_array($values)) {
            return;
        }

        $locale = $this->locale();
        $this->resetErrorBag("rows.{$id}");
        unset($this->saved[$id]);

        try {
            $this->saved[$id] = DB::transaction(function () use ($model, $source, $values, $locale) {
                $before = $model->seoScore($locale);
                $this->write($model, $source, $values, $locale);
                $after = $model->seoScore($locale);
                $required = (int) config('seo-panel.score_required', 90);

                if (SeoPanel::enabled() && config('seo-panel.bulk_enforces_score', true) && $source->isPublic($model->getAttributes()) && $before >= $required && $after < $required) {
                    throw new ScoreTooLow(__('seo-panel::panel.screens.score_drop', ['score' => $after, 'min' => $required]));
                }

                $model->storeSeoScores();

                return $after;
            });
        } catch (ScoreTooLow $e) {
            $this->addError("rows.{$id}", $e->getMessage());
        } catch (\Illuminate\Database\QueryException $e) {
            // e.g. longer than the column
            report($e);
            $this->addError("rows.{$id}", __('seo-panel::panel.screens.save_failed'));
        }
    }

    public function render(): View
    {
        $source = $this->current();
        $ids = array_keys($this->rows);
        $models = $source && $ids ? $source->config['model']::query()->with($source->config['with'] ?? [])->findMany($ids)->keyBy(fn ($model) => $model->getKey()) : collect();

        return view('seo-panel::livewire.bulk-editor', [
            'sources' => collect(config('seo-panel.sources', []))->filter(fn ($config) => method_exists($config['model'], 'setFocusKeyword'))
                ->map(fn ($config) => class_basename($config['model']))->all(),
            'items' => collect($ids)->filter(fn ($id) => isset($models[$id]))->mapWithKeys(fn ($id) => [$id => [
                'title' => $source->value($models[$id]->getAttributes(), 'title', $this->locale()),
                'url' => $source->urlOf($models[$id], $this->locale()),
                'public' => $source->isPublic($models[$id]->getAttributes()),
            ]])->all(),
            'hasMeta' => $source && $this->hasMeta($source),
            'hasDescription' => $source?->column('description', $this->locale()) !== null,
            'good' => (int) config('seo-panel.score_good', 90),
        ]);
    }

    private function current(): ?Source
    {
        $config = config('seo-panel.sources', [])[$this->source] ?? null;

        return $config && method_exists($config['model'], 'setFocusKeyword') ? new Source($config) : null;
    }

    private function hasMeta(Source $source): bool
    {
        return config('seo-panel.meta') && method_exists($source->config['model'], 'setSeoMeta');
    }

    private function load(): void
    {
        $this->rows = $this->saved = [];
        $this->resetErrorBag();

        if (! $source = $this->current()) {
            return;
        }

        $locale = $this->locale();
        $title = $source->column('title', $locale);
        $query = $source->config['model']::query()->with(array_filter(['focusKeywords', $this->hasMeta($source) ? 'seoMeta' : null]))
            ->when(trim($this->search) !== '', fn (Builder $query) => $query->whereRaw(
                $query->getQuery()->getGrammar()->wrap($title)." like ? escape '!'",
                ['%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], trim($this->search)).'%'],
            ));

        $this->lastPage = max(1, (int) ceil((clone $query)->count() / self::SIZE));
        $this->page = min(max(1, $this->page), $this->lastPage);

        foreach ($query->latest($query->getModel()->getQualifiedKeyName())->forPage($this->page, self::SIZE)->get() as $model) {
            $meta = $this->hasMeta($source) ? $model->seoMetaFor($locale) : null;
            $this->rows[$model->getKey()] = [
                'keyword' => (string) $model->focusKeywords->firstWhere('locale', $locale)?->keyword,
                'title' => (string) $meta?->title,
                'description' => $source->value($model->getAttributes(), 'description', $locale),
                'noindex' => (bool) $meta?->noindex,
            ];
        }
    }

    private function write(Model $model, Source $source, array $values, string $locale): void
    {
        if (is_string($values['keyword'] ?? null)) {
            $model->setFocusKeyword($locale, $values['keyword']);
        }

        if ($this->hasMeta($source)) {
            // Keep the settings this screen does not show
            $model->setSeoMeta($locale, [
                'title' => $values['title'] ?? '',
                'noindex' => $values['noindex'] ?? false,
            ] + ($model->seoMetaFor($locale)?->toForm() ?? SeoMeta::DEFAULTS));
        }

        if ($source->column('description', $locale) !== null && is_string($values['description'] ?? null)) {
            $source->write($model, 'description', $locale, trim($values['description']));
            $model->save();
        }
    }
}
