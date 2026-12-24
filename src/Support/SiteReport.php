<?php

namespace Ashraf\SeoPanel\Support;

use Ashraf\SeoPanel\Models\FocusKeyword;
use Ashraf\SeoPanel\Models\SeoMeta;
use Ashraf\SeoPanel\Models\SeoRedirect;
use Ashraf\SeoPanel\Models\SeoScoreRecord;
use Ashraf\SeoPanel\Models\SeoSearchStat;
use Illuminate\Support\Collection;

/** Saved scores, settings and search numbers of every public page. */
class SiteReport
{
    /** @return Collection<int, array<string, mixed>> */
    public static function pages(string $locale): Collection
    {
        $pages = collect();
        $old = now()->subMonths(max(1, (int) config('seo-panel.stale_after_months', 6)));
        $stats = SeoSearchStat::get(['path_hash', 'clicks', 'impressions', 'position', 'queries'])->keyBy('path_hash');

        foreach (config('seo-panel.sources', []) as $config) {
            $source = new Source($config);
            $where = ['model_type' => (new $config['model'])->getMorphClass(), 'locale' => $locale];
            $scores = SeoScoreRecord::where($where)->where('ruleset', (int) config('seo-panel.ruleset', 1))->get()->keyBy('model_id');
            $keywords = FocusKeyword::where($where)->get()->keyBy('model_id');
            $hidden = SeoMeta::where($where)->where('noindex', true)->pluck('noindex', 'model_id');

            foreach (ConflictFinder::rows($source, $locale) as $id => $row) {
                if ($row['title'] === '') {
                    continue; // not translated
                }

                $path = Source::pathOf($row['url']);
                $stat = $path !== null ? $stats->get(hash('sha256', SeoRedirect::normalize($path))) : null;
                $score = $scores->get($id);

                $pages->push([
                    'key' => $where['model_type'].'|'.$id,
                    'title' => $row['title'],
                    'url' => $row['url'],
                    'edit' => isset($config['edit']) ? url(str_replace('{id}', rawurlencode((string) $id), $config['edit'])) : null,
                    'keyword' => $keywords->get($id)?->keyword,
                    'important' => $important = (bool) $keywords->get($id)?->important,
                    'changed_at' => $changed = $score?->content_changed_at,
                    'stale' => $important && $changed && $changed->lt($old),
                    'score' => $score?->score,
                    'readability' => $score?->readability,
                    'issues' => $score->issues ?? [],
                    'noindex' => isset($hidden[$id]),
                    'clicks' => $stat?->clicks,
                    'impressions' => $stat?->impressions,
                    'position' => $stat?->position,
                    'queries' => $stat->queries ?? [],
                ]);
            }
        }

        return $pages;
    }
}
