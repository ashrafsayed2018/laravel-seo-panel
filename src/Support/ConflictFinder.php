<?php

namespace Ashraf\SeoPanel\Support;

use Ashraf\SeoPanel\Models\FocusKeyword;
use Illuminate\Database\Eloquent\Model;

class ConflictFinder
{
    /**
     * Pages already competing for a keyword, strongest first.
     *
     * @return list<array{type: string, title: string, url: ?string}>
     */
    public static function find(string $locale, ?string $keyword, ?string $exceptType = null, string|int|null $exceptId = null, int $limit = 5): array
    {
        $key = KeywordNormalizer::key(mb_substr((string) $keyword, 0, 120));

        if ($key === '' || ! in_array($locale, config('seo-panel.locales', []), true)) {
            return [];
        }

        $found = [];

        foreach (config('seo-panel.sources', []) as $source) {
            $page = new Source($source);
            /** @var Model $model */
            $model = new $source['model'];
            $type = $model->getMorphClass();

            $sameKeyword = FocusKeyword::query()
                ->where(['model_type' => $type, 'locale' => $locale, 'keyword_key' => $key])
                ->pluck('model_id')
                ->flip();

            foreach (self::rows($page, $locale) as $id => $row) {
                if ($type === $exceptType && (string) $id === (string) $exceptId) {
                    continue;
                }

                $match = match (true) {
                    $sameKeyword->has((string) $id) => 'keyword',
                    KeywordNormalizer::key($row['title']) === $key,
                    ($source['match'] ?? 'contains') === 'contains' && KeywordNormalizer::contains($row['title'], $key) => $source['label'] ?? 'title',
                    default => null,
                };

                if ($match) {
                    $found[] = ['type' => $match, 'title' => $row['title'], 'url' => $row['url']];
                }
            }
        }

        $order = ['keyword' => 0, 'service' => 1];
        usort($found, fn ($a, $b) => ($order[$a['type']] ?? 2) <=> ($order[$b['type']] ?? 2));

        return array_slice($found, 0, $limit);
    }

    /**
     * Pages that already use one of these keywords as their primary keyword.
     *
     * @param  array<mixed>  $keywords
     * @return array<string, array{title: string, url: ?string}> keyword => page
     */
    public static function primaryOwners(string $locale, array $keywords, ?string $exceptType = null, string|int|null $exceptId = null): array
    {
        if (! in_array($locale, config('seo-panel.locales', []), true)) {
            return [];
        }

        $keys = [];
        foreach (array_slice($keywords, 0, (int) config('seo-panel.max_secondary', 4)) as $keyword) {
            if (is_string($keyword) && ($key = KeywordNormalizer::key(mb_substr($keyword, 0, 120))) !== '') {
                $keys[$keyword] = $key;
            }
        }

        if (! $keys) {
            return [];
        }

        $owners = [];

        foreach (config('seo-panel.sources', []) as $source) {
            $page = new Source($source);
            /** @var Model $model */
            $model = new $source['model'];
            $type = $model->getMorphClass();

            $used = FocusKeyword::query()
                ->where(['model_type' => $type, 'locale' => $locale])
                ->whereIn('keyword_key', array_values($keys))
                ->when($type === $exceptType, fn ($query) => $query->where('model_id', '!=', (string) $exceptId))
                ->pluck('keyword_key', 'model_id');

            if ($used->isEmpty()) {
                continue;
            }

            foreach (array_intersect_key(self::rows($page, $locale), $used->all()) as $id => $row) {
                $owners[$used[$id]] ??= ['title' => $row['title'], 'url' => $row['url']];
            }
        }

        return array_filter(array_map(fn ($key) => $owners[$key] ?? null, $keys));
    }

    /**
     * Titles and slugs of a source's public pages.
     *
     * A list of articles checks every row against the same tables, so each table is read
     * once per request. The cache is a scoped binding: cleared between requests and jobs.
     *
     * @return array<int|string, array{title: string, slug: string, url: ?string}> model id => row
     */
    public static function rows(Source $source, string $locale): array
    {
        $cache = app('seo-panel.rows');
        $key = md5(serialize([$source->config, $locale]));

        return $cache[$key] ??= (function () use ($source, $locale) {
            $id = (new $source->config['model'])->getKeyName();

            // Models that build their own address need all their columns and relations
            $rows = $source->buildsUrl()
                ? $source->query()->get()->toBase()
                : $source->query()->toBase()->get(array_values(array_unique([$id, ...$source->columns('title', $locale), ...$source->columns('slug', $locale)])));

            return $rows->mapWithKeys(function ($row) use ($source, $locale, $id) {
                $values = $row instanceof Model ? $row->getAttributes() : (array) $row;
                $slug = $source->value($values, 'slug', $locale);

                return [$values[$id] => [
                    'title' => $source->value($values, 'title', $locale),
                    'slug' => $slug,
                    'url' => $row instanceof Model ? $row->seoUrl($locale) : $source->url($locale, $slug),
                ]];
            })->all();
        })();
    }

    /** After a page is saved or deleted in this request. */
    public static function forgetRows(): void
    {
        app('seo-panel.rows')->exchangeArray([]);
    }
}
