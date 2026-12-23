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
        $stats = SeoSearchStat::get(['path_hash', 'clicks', 'impressions', 'position', 'queries'])->keyBy('path_hash');

        foreach (config('seo-panel.sources', []) as $config) {
            $source = new Source($config);
            $where = ['model_type' => (new $config['model'])->getMorphClass(), 'locale' => $locale];
            $scores = SeoScoreRecord::where($where)->where('ruleset', (int) config('seo-panel.ruleset', 1))->get()->keyBy('model_id');
            $keywords = FocusKeyword::where($where)->pluck('keyword', 'model_id');
            $hidden = SeoMeta::where($where)->where('noindex', true)->pluck('noindex', 'model_id');

            foreach (ConflictFinder::rows($source, $locale) as $id => $row) {
                if ($row['title'] === '') {
                    continue; // not translated
                }

                $path = $source->path($locale, $row['slug']);
                $stat = $path !== null ? $stats->get(hash('sha256', SeoRedirect::normalize($path))) : null;
                $score = $scores->get($id);

                $pages->push([
                    'key' => $where['model_type'].'|'.$id,
                    'title' => $row['title'],
                    'url' => $source->url($locale, $row['slug']),
                    'edit' => isset($config['edit']) ? url(str_replace('{id}', rawurlencode((string) $id), $config['edit'])) : null,
                    'keyword' => $keywords[$id] ?? null,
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
