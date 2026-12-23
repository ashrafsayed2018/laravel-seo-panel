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
            /** @var Model $model */
            $model = new $source['model'];
            $type = $model->getMorphClass();
            $id = $model->getKeyName();
            $title = str_replace('{locale}', $locale, $source['title']);
            $slug = isset($source['slug']) ? str_replace('{locale}', $locale, $source['slug']) : null;

            $sameKeyword = FocusKeyword::query()
                ->where(['model_type' => $type, 'locale' => $locale, 'keyword_key' => $key])
                ->pluck('model_id')
                ->flip();

            $rows = self::rows($model, $source['where'] ?? [], array_values(array_unique(array_filter([$id, $title, $slug]))));

            foreach ($rows as $row) {
                if ($type === $exceptType && (string) $row->{$id} === (string) $exceptId) {
                    continue;
                }

                $text = self::localized($row->{$title}, $locale);
                $match = match (true) {
                    $sameKeyword->has((string) $row->{$id}) => 'keyword',
                    KeywordNormalizer::key($text) === $key,
                    ($source['match'] ?? 'contains') === 'contains' && KeywordNormalizer::contains($text, $key) => $source['label'] ?? 'title',
                    default => null,
                };

                if ($match) {
                    $found[] = [
                        'type' => $match,
                        'title' => $text,
                        'url' => self::url($source, $locale, $slug ? self::localized($row->{$slug}, $locale) : ''),
                    ];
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
            /** @var Model $model */
            $model = new $source['model'];
            $type = $model->getMorphClass();
            $id = $model->getKeyName();
            $title = str_replace('{locale}', $locale, $source['title']);
            $slug = isset($source['slug']) ? str_replace('{locale}', $locale, $source['slug']) : null;

            $used = FocusKeyword::query()
                ->where(['model_type' => $type, 'locale' => $locale])
                ->whereIn('keyword_key', array_values($keys))
                ->when($type === $exceptType, fn ($query) => $query->where('model_id', '!=', (string) $exceptId))
                ->pluck('keyword_key', 'model_id');

            if ($used->isEmpty()) {
                continue;
            }

            $rows = $model->newQuery()
                ->whereKey($used->keys()->all())
                ->where($source['where'] ?? [])
                ->toBase()
                ->get(array_values(array_unique(array_filter([$id, $title, $slug]))));

            foreach ($rows as $row) {
                $owners[$used[$row->{$id}]] ??= [
                    'title' => self::localized($row->{$title}, $locale),
                    'url' => self::url($source, $locale, $slug ? self::localized($row->{$slug}, $locale) : ''),
                ];
            }
        }

        return array_filter(array_map(fn ($key) => $owners[$key] ?? null, $keys));
    }

    /**
     * A list of articles checks every row against the same tables, so each table is read
     * once per request. The cache is a scoped binding: cleared between requests and jobs.
     */
    private static function rows(Model $model, array $where, array $columns): \Illuminate\Support\Collection
    {
        $cache = app('seo-panel.rows');
        $key = md5(serialize([$model::class, $where, $columns]));

        return $cache[$key] ??= $model->newQuery()->where($where)->toBase()->get($columns);
    }

    /** Plain column, or the JSON written by spatie/laravel-translatable. */
    private static function localized(mixed $value, string $locale): string
    {
        $value = (string) $value;

        if (str_starts_with($value, '{') && is_array($json = json_decode($value, true))) {
            return (string) ($json[$locale] ?? '');
        }

        return $value;
    }

    private static function url(array $source, string $locale, string $slug): ?string
    {
        $pattern = $source['url'] ?? null;
        $pattern = is_array($pattern) ? ($pattern[$locale] ?? null) : $pattern;

        return $pattern && $slug !== '' ? url(str_replace(['{locale}', '{slug}'], [$locale, rawurlencode($slug)], $pattern)) : null;
    }
}
