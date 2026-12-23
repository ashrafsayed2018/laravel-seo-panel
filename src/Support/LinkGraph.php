<?php

namespace Ashraf\SeoPanel\Support;

use Ashraf\SeoPanel\Models\SeoMeta;
use Illuminate\Database\Eloquent\Model;

/** Links between the contents of your pages. Menus, lists and footers are not part of it. */
class LinkGraph
{
    /** Internal links as decoded paths. @return list<string> */
    public static function paths(string $html): array
    {
        $host = parse_url((string) config('app.url'), PHP_URL_HOST) ?: request()->getHost();
        preg_match_all('/<a\b[^>]*>/i', $html, $tags);
        $paths = array_map(fn ($tag) => Html::internalPath(trim(Html::attr($tag, 'href')), $host), $tags[0]);

        return array_values(array_unique(array_filter($paths, fn ($path) => $path !== null)));
    }

    /**
     * Public, indexable pages that no other page links to in its content.
     *
     * @return list<array{model: class-string, id: int|string, locale: string, title: string, url: string}>
     */
    public static function orphans(): array
    {
        $locales = config('seo-panel.locales', []);
        $pages = $linked = [];

        foreach (config('seo-panel.sources', []) as $config) {
            $source = new Source($config);
            $model = new $config['model'];
            $type = $model->getMorphClass();
            $hidden = SeoMeta::where('model_type', $type)
                ->where(fn ($query) => $query->where('noindex', true)->orWhereNotNull('canonical'))
                ->get(['model_id', 'locale'])->mapWithKeys(fn ($row) => [$row->model_id.'|'.$row->locale => true]);

            // One page at a time: contents can be large
            $rows = $source->buildsUrl() ? $source->query()->lazyById(200) : $source->query()->toBase()->orderBy($model->getKeyName())->cursor();
            foreach ($rows as $record) {
                $row = $record instanceof Model ? $record->getAttributes() : (array) $record;
                $id = $row[$model->getKeyName()];

                foreach ($locales as $locale) {
                    foreach (self::paths($source->value($row, 'content', $locale)) as $path) {
                        $linked[$path]["{$type}|{$id}"] = true;
                    }

                    $url = $record instanceof Model ? $record->seoUrl($locale) : $source->url($locale, $source->value($row, 'slug', $locale));
                    $title = $source->value($row, 'title', $locale);
                    if ($url !== null && $title !== '' && ! isset($hidden["{$id}|{$locale}"])) {
                        $pages[] = [
                            'paths' => $source->linkPaths($source->value($row, 'slug', $locale), $url), 'from' => "{$type}|{$id}",
                            'model' => $config['model'], 'id' => $id, 'locale' => $locale, 'title' => $title, 'url' => $url,
                        ];
                    }
                }
            }
        }

        // A link from the page itself does not count
        $orphans = array_filter($pages, fn ($page) => ! array_diff_key(array_merge(...array_map(fn ($path) => $linked[$path] ?? [], $page['paths'])), [$page['from'] => true]));

        return array_values(array_map(fn ($page) => array_diff_key($page, ['paths' => 0, 'from' => 0]), $orphans));
    }
}
