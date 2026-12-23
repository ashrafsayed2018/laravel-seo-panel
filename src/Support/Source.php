<?php

namespace Ashraf\SeoPanel\Support;

use Ashraf\SeoPanel\Models\SeoRedirect;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;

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

    /** The columns of a field. Only 'content' and similar texts should name more than one. @return list<string> */
    public function columns(string $field, string $locale): array
    {
        return array_map(fn ($column) => str_replace('{locale}', $locale, $column), array_values(array_filter((array) ($this->config[$field] ?? []))));
    }

    public function column(string $field, string $locale): ?string
    {
        return $this->columns($field, $locale)[0] ?? null;
    }

    /** Public pages. */
    public function query(): Builder
    {
        return $this->config['model']::query()->where($this->config['where'] ?? [])->with($this->config['with'] ?? []);
    }

    /** @param  array<string, mixed>  $attributes  raw database values */
    public function value(array $attributes, string $field, string $locale): string
    {
        $texts = array_map(fn ($column) => self::localized($attributes[$column] ?? '', $locale), $this->columns($field, $locale));

        return implode("\n", array_filter($texts, fn ($text) => $text !== ''));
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

    /** Models can build their own address with seoUrl(string $locale): ?string, e.g. from two related slugs. */
    public function buildsUrl(): bool
    {
        return method_exists($this->config['model'], 'seoUrl');
    }

    public function urlOf(Model $model, string $locale): ?string
    {
        return $this->buildsUrl() ? $model->seoUrl($locale) : $this->url($locale, $this->value($model->getAttributes(), 'slug', $locale));
    }

    /** Address without the domain or the app's base folder, as redirects store it. */
    public function path(string $locale, string $slug): ?string
    {
        return self::pathOf($this->url($locale, $slug));
    }

    public static function pathOf(?string $url): ?string
    {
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
    public function linkPaths(string $slug, ?string $url = null): array
    {
        $paths = $this->buildsUrl() ? [self::pathOf($url)] : array_map(fn ($locale) => $this->path($locale, $slug), config('seo-panel.locales', []));

        return array_values(array_unique(array_map(SeoRedirect::normalize(...), array_filter($paths))));
    }

    /** Plain column, or the JSON written by spatie/laravel-translatable. */
    public static function localized(mixed $value, string $locale): string
    {
        $value = (string) $value;

        if (str_starts_with($value, '{') && is_array($json = json_decode($value, true))) {
            $value = $json[$locale] ?? '';

            // e.g. a list of questions and answers
            return is_array($value) ? implode("\n", array_filter(Arr::flatten($value), is_string(...))) : (string) $value;
        }

        return $value;
    }
}
