<?php

namespace Ashraf\SeoPanel\Livewire;

use Ashraf\SeoPanel\Events\RedirectRequested;
use Ashraf\SeoPanel\Models\SeoNotFound;
use Ashraf\SeoPanel\Models\SeoRedirect;
use Ashraf\SeoPanel\Support\Html;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Event;
use Livewire\Component;

/** <livewire:seo-panel.not-found /> */
class NotFoundLog extends Component
{
    use AuthorizesSeoPanel;

    /** @var array<int, string> row id => new address */
    public array $targets = [];

    public function redirectTo(int $id): void
    {
        if (! $row = SeoNotFound::find($id)) {
            return;
        }

        $this->resetErrorBag("targets.{$id}");
        $target = is_string($this->targets[$id] ?? null) ? trim($this->targets[$id]) : '';
        $host = parse_url((string) config('app.url'), PHP_URL_HOST) ?: request()->getHost();
        $to = $target !== '' ? Html::internalPath($target, $host) : null;

        if ($to === null || $to === $row->path) {
            $this->addError("targets.{$id}", __('seo-panel::panel.screens.bad_target'));

            return;
        }

        if (! config('seo-panel.redirects') && ! Event::hasListeners(RedirectRequested::class)) {
            $this->addError("targets.{$id}", __('seo-panel::panel.screens.no_redirects'));

            return;
        }

        if (config('seo-panel.redirects')) {
            SeoRedirect::point($row->path, $to);
        }

        event(new RedirectRequested($row->path, $to));
        $row->delete();
        unset($this->targets[$id]);
    }

    public function remove(int $id): void
    {
        SeoNotFound::whereKey($id)->delete();
        unset($this->targets[$id]);
    }

    public function clear(): void
    {
        SeoNotFound::query()->delete();
        $this->targets = [];
    }

    public function render(): View
    {
        return view('seo-panel::livewire.not-found', [
            'rows' => SeoNotFound::orderByRaw('case when title is null then 1 else 0 end')->orderByDesc('hits')->orderByDesc('last_seen_at')->limit(50)->get(),
            'total' => SeoNotFound::count(),
        ]);
    }
}
