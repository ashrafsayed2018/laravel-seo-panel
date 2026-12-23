<?php

namespace Ashraf\SeoPanel\Support;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/** Values printed by <x-seo-head />. Anything passed to the component wins over the model. */
class HeadTags
{
    public string $title;

    public string $description;

    public string $canonical;

    public bool $noindex;

    public string $robots;

    public string $ogTitle;

    public string $ogDescription;

    public ?string $image;

    public string $type;

    /** @var array<string, string> locale => url */
    public array $alternates = [];

    public ?string $defaultUrl = null;

    public string $siteName;

    public string $locale;

    public function __construct(
        ?Model $model = null,
        ?string $title = null,
        ?string $description = null,
        ?string $canonical = null,
        ?bool $noindex = null,
        ?string $image = null,
        ?string $type = null,
        ?array $alternates = null,
    ) {
        $this->locale = app()->getLocale();
        $source = $model ? Source::for($model) : null;
        $values = $model?->getAttributes() ?? [];
        $rows = $model && method_exists($model, 'seoMeta')
            ? ($model->relationLoaded('seoMeta') ? $model->getRelation('seoMeta') : $model->seoMeta()->get())->keyBy('locale')
            : collect();
        $meta = $rows->get($this->locale);
        $read = fn (string $field, ?string $locale = null) => $source ? $source->value($values, $field, $locale ?? $this->locale) : '';

        $this->siteName = $this->setting('site_name') ?: (string) config('app.name');
        $suffix = $this->setting('title_suffix');
        $plain = $title ?: $read('title');
        $seoTitle = $meta?->title ?: $read('seo_title');
        $this->title = $title === null && $seoTitle !== '' ? $seoTitle : ($plain !== '' ? $plain.$suffix : $this->siteName);
        $this->description = self::excerpt($description ?: ($read('description') ?: $read('content')));
        $this->noindex = $noindex ?? (bool) $meta?->noindex;
        $this->image = Html::imageUrl($image ?: ($meta?->og_image ?: ($read('image') ?: (string) $this->setting('default_image'))));
        $this->robots = match (true) {
            $this->noindex => 'noindex, '.($meta?->nofollow ? 'nofollow' : 'follow'),
            default => 'index, '.($meta?->nofollow ? 'nofollow' : 'follow').', max-image-preview:large',
        };
        $this->ogTitle = $title === null && $meta?->og_title ? $meta->og_title : $this->title;
        $this->ogDescription = $description === null && $meta?->og_description ? $meta->og_description : $this->description;
        $this->type = $type ?: ($source->config['type'] ?? 'website');

        $own = ($source ? $source->urlOf($model, $this->locale) : null) ?? self::currentUrl();
        $this->canonical = $canonical ?: ($meta?->canonical ?: $own);

        // A hidden page, or one that hands its value to another page, must not claim translations
        if ($this->noindex || ! Html::sameUrl($this->canonical, $own)) {
            return;
        }

        if ($alternates === null && $source) {
            $alternates = [];
            foreach (config('seo-panel.locales', []) as $locale) {
                $row = $rows->get($locale);
                $url = $read('title', $locale) !== '' ? $source->urlOf($model, $locale) : null;
                if ($url && ! $row?->noindex && ! $row?->canonical) {
                    $alternates[$locale] = $url;
                }
            }
        }

        if (count($alternates ?? []) > 1) {
            $this->alternates = $alternates;
            $this->defaultUrl = $alternates[config('seo-panel.head.x_default') ?: config('seo-panel.locales.0')] ?? null;
        }
    }

    public function ogLocale(): string
    {
        return config("seo-panel.head.og_locales.{$this->locale}", $this->locale);
    }

    /** A setting may be one text or one per language. */
    private function setting(string $key): ?string
    {
        $value = config("seo-panel.head.{$key}");

        return is_array($value) ? ($value[$this->locale] ?? null) : $value;
    }

    /** Without tracking parameters, but keeping page 2, 3... of a list. */
    private static function currentUrl(): string
    {
        $page = (int) request()->query('page', 1);

        return url()->current().($page > 1 ? '?page='.$page : '');
    }

    private static function excerpt(string $html): string
    {
        $text = html_entity_decode(strip_tags((string) preg_replace('/<[^>]+>/', ' $0', $html)), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return Str::limit(trim((string) preg_replace('/[\s\x{00A0}]+/u', ' ', $text)), 160, '...');
    }
}
