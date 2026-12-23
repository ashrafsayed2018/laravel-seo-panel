<?php

namespace Ashraf\SeoPanel\Support;

use Ashraf\SeoPanel\Models\FocusKeyword;

/** Finds words in an article that could link to another page of the site. */
class LinkSuggester
{
    /**
     * Public pages whose focus keyword or title is in the text and not linked yet.
     *
     * @return list<array{title: string, url: string, text: string}> text: the words to turn into a link
     */
    public static function suggest(string $locale, ?string $html, ?string $exceptType = null, string|int|null $exceptId = null, int $limit = 5): array
    {
        $html = (string) $html;

        if (! in_array($locale, config('seo-panel.locales', []), true) || trim($html) === '') {
            return [];
        }

        $linked = array_flip(LinkGraph::paths($html));
        $sentences = array_map(self::words(...), Html::sentences(preg_replace('/<a\b[^>]*>[\s\S]*?<\/a>/i', '<br>', $html)));
        $found = [];

        foreach (config('seo-panel.sources', []) as $config) {
            $source = new Source($config);
            $type = (new $config['model'])->getMorphClass();
            $keywords = FocusKeyword::where(['model_type' => $type, 'locale' => $locale])->pluck('keyword', 'model_id');

            foreach (ConflictFinder::rows($source, $locale) as $id => $row) {
                $url = $source->url($locale, $row['slug']);
                if ($url === null || $row['title'] === '' || ($type === $exceptType && (string) $id === (string) $exceptId)
                    || isset($linked[(string) Html::internalPath($url, (string) parse_url($url, PHP_URL_HOST))])) {
                    continue;
                }

                foreach (array_filter([KeywordNormalizer::tokens($keywords[$id] ?? ''), KeywordNormalizer::tokens($row['title'])]) as $phrase) {
                    foreach ($sentences as $words) {
                        if (($text = self::find($words, $phrase)) !== null) {
                            $found[] = ['title' => $row['title'], 'url' => $url, 'text' => $text, 'size' => count($phrase)];
                            continue 3;
                        }
                    }
                }
            }
        }

        // Longer keywords are more specific
        usort($found, fn ($a, $b) => $b['size'] <=> $a['size']);

        return array_map(fn ($page) => array_diff_key($page, ['size' => 0]), array_slice($found, 0, $limit));
    }

    /** @return array{0: string, 1: list<array{0: string, 1: int, 2: int}>} sentence, [token, start, end] */
    private static function words(string $sentence): array
    {
        preg_match_all('/[\p{L}\p{N}\p{M}\x{0640}]+/u', $sentence, $matches, PREG_OFFSET_CAPTURE);
        $words = [];
        foreach ($matches[0] as [$word, $start]) {
            if ($token = KeywordNormalizer::tokens($word)) {
                $words[] = [$token[0], $start, $start + strlen($word)];
            }
        }

        return [$sentence, $words];
    }

    private static function find(array $sentence, array $phrase): ?string
    {
        [$text, $words] = $sentence;
        $tokens = array_column($words, 0);
        $n = count($phrase);
        for ($i = 0; $i <= count($tokens) - $n; $i++) {
            if (array_slice($tokens, $i, $n) === $phrase) {
                return substr($text, $words[$i][1], $words[$i + $n - 1][2] - $words[$i][1]);
            }
        }

        return null;
    }
}
