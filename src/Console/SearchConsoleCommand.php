<?php

namespace Ashraf\SeoPanel\Console;

use Ashraf\SeoPanel\Contracts\SearchConsole;
use Ashraf\SeoPanel\Models\SeoSearchStat;
use Ashraf\SeoPanel\Support\Html;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class SearchConsoleCommand extends Command
{
    protected $signature = 'seo-panel:search-console {--days=28 : Number of days to add up}';

    protected $description = 'Save clicks, impressions and positions from Google Search Console';

    public function handle(SearchConsole $console): int
    {
        if (blank(config('seo-panel.search_console.site')) || blank(config('seo-panel.search_console.credentials'))) {
            $this->error('Set seo-panel.search_console.site and credentials first.');

            return self::FAILURE;
        }

        // Google finishes a day's numbers two to three days later
        $end = now()->subDays(3);
        $start = $end->copy()->subDays(max(1, (int) $this->option('days')) - 1);
        $host = parse_url((string) config('app.url'), PHP_URL_HOST) ?: '';
        $pages = [];

        try {
            foreach ($console->rows($start->toDateString(), $end->toDateString(), ['page']) as $row) {
                if (($path = Html::internalPath($row['keys'][0], $host)) === null) {
                    continue;
                }
                // The same page can be listed with www, http or tracking parameters
                $page = $pages[$path] ?? ['clicks' => 0, 'impressions' => 0, 'weight' => 0.0, 'queries' => []];
                $page['clicks'] += (int) $row['clicks'];
                $page['impressions'] += (int) $row['impressions'];
                $page['weight'] += $row['position'] * $row['impressions'];
                $pages[$path] = $page;
            }

            foreach ($console->rows($start->toDateString(), $end->toDateString(), ['page', 'query']) as $row) {
                $path = Html::internalPath($row['keys'][0], $host);
                if ($path !== null && isset($pages[$path])) {
                    $pages[$path]['queries'][] = ['query' => $row['keys'][1], 'clicks' => (int) $row['clicks'], 'impressions' => (int) $row['impressions'], 'position' => round($row['position'], 1)];
                }
            }
        } catch (\Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        DB::transaction(function () use ($pages) {
            SeoSearchStat::query()->delete();
            foreach ($pages as $path => $page) {
                usort($page['queries'], fn ($a, $b) => [$b['clicks'], $b['impressions']] <=> [$a['clicks'], $a['impressions']]);
                SeoSearchStat::create([
                    'path_hash' => hash('sha256', $path),
                    'path' => $path,
                    'clicks' => $page['clicks'],
                    'impressions' => $page['impressions'],
                    'position' => $page['impressions'] ? round($page['weight'] / $page['impressions'], 1) : 0,
                    'queries' => array_slice($page['queries'], 0, 5),
                ]);
            }
        });

        $this->info('Saved '.count($pages).' pages, '.$start->toDateString().' to '.$end->toDateString().'.');

        return self::SUCCESS;
    }
}
