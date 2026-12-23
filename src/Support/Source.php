<?php

namespace Ashraf\SeoPanel\Support;

use Ashraf\SeoPanel\Models\SeoRedirect;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** One entry of seo-panel.sources: how to read titles, slugs and addresses of a model. */
class Source
{
    public function __construct(public readonly array $config) {}

    public static function for(Model $model): ?self
    {
        foreach (config('seo-panel.sources', []) as $config) {
            if ($model instanceof $config['model']) {
                return new self($config);
            }
        }

        return null;
    }

    public function column(string $field, string $locale): ?string
    {
        return isset($this->config[$field]) ? str_replace('{locale}', $locale, $this->config[$field]) : null;
    }

    /** Public pages. */
    public function query(): Builder
    {
        return $this->config['model']::query()->where($this->config['where'] ?? []);
    }

    /** @param  array<string, mixed>  $attributes  raw database values */
    public function value(array $attributes, string $field, string $locale): string
    {
        $column = $this->column($field, $locale);

        return $column === null ? '' : self::localized($attributes[$column] ?? '', $locale);
    }

    /** Sets one language of a field. Does not save. */
    public function write(Model $model, string $field, string $locale, string $value): void
    {
        $column = $this->column($field, $locale);

        // spatie/laravel-translatable keeps the other languages in the same column
        method_exists($model, 'isTranslatableAttribute') && $model->isTranslatableAttribute($column)
            ? $model->setTranslation($column, $locale, $value)
            : $model->setAttribute($column, $value);
    }

    /** Whether the raw values meet the 'where' conditions, so the page is public. */
    public function isPublic(array $attributes): bool
    {
        foreach ($this->config['where'] ?? [] as $column => $value) {
            // Only simple column => value conditions can be checked without a query
            if (is_string($column) && array_key_exists($column, $attributes) && $attributes[$column] != $value) {
                return false;
            }
        }

        return true;
    }

    public function url(string $locale, string $slug): ?string
    {
        $pattern = $this->config['url'] ?? null;
        $pattern = is_array($pattern) ? ($pattern[$locale] ?? null) : $pattern;

        return $pattern && $slug !== '' ? url(str_replace(['{locale}', '{slug}'], [$locale, rawurlencode($slug)], $pattern)) : null;
    }

    /** Address without the domain or the app's base folder, as redirects store it. */
    public function path(string $locale, string $slug): ?string
    {
        $url = $this->url($locale, $slug);

        if ($url === null) {
            return null;
        }

        $path = (string) parse_url($url, PHP_URL_PATH);
        $base = rtrim((string) parse_url(url('/'), PHP_URL_PATH), '/');

        return $base !== '' && str_starts_with($path, $base.'/') ? substr($path, strlen($base)) : $path;
    }

    /**
     * Every path a link to this page can have. Many sites also open an Arabic article
     * at the address without /ar, so such a link counts too.
     *
     * @return list<string>
     */
    public function linkPaths(string $slug): array
    {
        $paths = array_map(fn ($locale) => $this->path($locale, $slug), config('seo-panel.locales', []));

        return array_values(array_unique(array_map(SeoRedirect::normalize(...), array_filter($paths))));
    }

    /** Plain column, or the JSON written by spatie/laravel-translatable. */
    public static function localized(mixed $value, string $locale): string
    {
        $value = (string) $value;

        if (str_starts_with($value, '{') && is_array($json = json_decode($value, true))) {
            return (string) ($json[$locale] ?? '');
        }

        return $value;
    }
}
