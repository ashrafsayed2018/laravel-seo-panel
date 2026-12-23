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

            $rows = $model->newQuery()
                ->where($source['where'] ?? [])
                ->toBase()
                ->get(array_values(array_unique(array_filter([$id, $title, $slug]))));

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
