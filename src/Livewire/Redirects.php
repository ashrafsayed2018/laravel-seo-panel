<?php

namespace Ashraf\SeoPanel\Livewire;

use Ashraf\SeoPanel\Models\SeoRedirect;
use Ashraf\SeoPanel\Support\Html;
use Illuminate\Contracts\View\View;
use Livewire\Component;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** <livewire:seo-panel.redirects /> for apps that use the package's own redirects. */
class Redirects extends Component
{
    use AuthorizesSeoPanel, PagesThroughLists;

    private const MAX_LINES = 2000;

    private const SIZE = 25;

    public string $from = '';

    public string $to = '';

    /** Pasted lines: old address, new address */
    public string $csv = '';

    public ?int $imported = null;

    /** @var list<int> line numbers that were not used */
    public array $skipped = [];

    public function add(): void
    {
        $this->resetErrorBag();

        if (! config('seo-panel.redirects')) {
            return;
        }

        if (! $this->point($this->from, $this->to)) {
            $this->addError('from', __('seo-panel::panel.screens.bad_redirect'));

            return;
        }

        $this->from = $this->to = '';
    }

    public function remove(int $id): void
    {
        SeoRedirect::whereKey($id)->delete();
    }

    public function import(): void
    {
        $this->resetErrorBag();
        $this->imported = null;
        $this->skipped = [];

        if (! config('seo-panel.redirects')) {
            return;
        }

        $lines = preg_split('/\R/', $this->csv);

        if (count($lines) > self::MAX_LINES) {
            $this->addError('csv', __('seo-panel::panel.screens.too_many_lines', ['max' => self::MAX_LINES]));

            return;
        }

        $rest = [];
        $this->imported = 0;
        foreach ($lines as $i => $line) {
            if (trim($line) === '' || ($i === 0 && preg_match('/^\W*from\W+to\W*$/i', $line))) {
                continue;
            }

            // Pasted from a CSV file or straight from a spreadsheet
            $separator = str_contains($line, "\t") ? "\t" : (str_contains($line, ',') ? ',' : ';');
            $cells = str_getcsv($line, $separator, '"', '');

            if (count($cells) >= 2 && $this->point((string) $cells[0], (string) $cells[1])) {
                $this->imported++;
            } else {
                $this->skipped[] = $i + 1;
                $rest[] = $line;
            }
        }

        // What is left can be corrected and sent again
        $this->csv = implode("\n", $rest);
    }

    public function export(): StreamedResponse
    {
        return response()->streamDownload(function () {
            $file = fopen('php://output', 'w');
            fputcsv($file, ['from', 'to'], ',', '"', '');
            foreach (SeoRedirect::orderBy('from_path')->cursor() as $row) {
                fputcsv($file, [$row->from_path, $row->to_path], ',', '"', '');
            }
            fclose($file);
        }, 'redirects.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function render(): View
    {
        $search = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], trim($this->search)).'%';
        $query = SeoRedirect::query()->when(trim($this->search) !== '', fn ($query) => $query
            ->where(fn ($query) => $query->whereRaw("from_path like ? escape '!'", [$search])->orWhereRaw("to_path like ? escape '!'", [$search])));
        $total = (clone $query)->count();
        $this->lastPage = max(1, (int) ceil($total / self::SIZE));
        $this->page = min(max(1, $this->page), $this->lastPage);

        return view('seo-panel::livewire.redirects', ['total' => $total, 'rows' => $query->latest('id')->forPage($this->page, self::SIZE)->get()]);
    }

    private function point(string $from, string $to): bool
    {
        $host = parse_url((string) config('app.url'), PHP_URL_HOST) ?: request()->getHost();
        [$from, $to] = array_map(fn ($address) => ($address = trim($address)) !== '' ? Html::internalPath($address, $host) : null, [$from, $to]);

        // The home page always exists
        if ($from === null || $to === null || $from === $to || $from === '/' || max(mb_strlen($from), mb_strlen($to)) > 500 || ! mb_check_encoding($from.$to, 'UTF-8')) {
            return false;
        }

        SeoRedirect::point($from, $to);

        return true;
    }
}
