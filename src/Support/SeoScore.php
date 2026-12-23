<?php

namespace Ashraf\SeoPanel\Support;

use Illuminate\Database\Eloquent\Model;

/**
 * The panel's score, calculated on the server so a rule like "90% to publish" cannot be skipped.
 *
 * Keep in sync with analyze() in resources/js/analyze.js.
 * Both are tested against tests/fixtures/score-cases.json.
 */
class SeoScore
{
    /**
     * What analyze() needs, read from a saved model.
     *
     * @param  array<string, string>  $fields  overrides for seo-panel.fields
     */
    public static function input(Model $model, string $locale, array $fields = []): array
    {
        $fields = array_map(fn ($field) => str_replace('{locale}', $locale, $field), $fields + config('seo-panel.fields'));
        $keyword = (string) ($model->relationLoaded('focusKeywords')
            ? $model->getRelation('focusKeywords')->firstWhere('locale', $locale)?->keyword
            : $model->focusKeyword($locale));
        // Google sees the SEO title when there is one
        $seoTitle = config('seo-panel.meta') && method_exists($model, 'seoMetaFor') ? (string) $model->seoMetaFor($locale)?->title : '';

        return [
            'keyword' => $keyword,
            'title' => $seoTitle !== '' ? $seoTitle : (string) data_get($model, $fields['title']),
            'slug' => (string) data_get($model, $fields['slug']),
            'description' => (string) data_get($model, $fields['description']),
            'html' => (string) data_get($model, $fields['content']),
            'host' => parse_url(config('app.url'), PHP_URL_HOST) ?: request()->getHost(),
            'conflicts' => $keyword !== '' ? ConflictFinder::find($locale, $keyword, $model->getMorphClass(), $model->getKey()) : [],
        ];
    }

    /**
     * @param  array{keyword?: ?string, title?: ?string, slug?: ?string, description?: ?string, html?: ?string, host?: ?string, conflicts?: array}  $input
     * @return array{score: int, checks: list<array{id: string, status: string, n: int|string}>}
     */
    public static function analyze(array $input): array
    {
        $title = trim((string) ($input['title'] ?? ''));
        $description = trim((string) ($input['description'] ?? ''));
        $html = (string) ($input['html'] ?? '');
        $host = (string) ($input['host'] ?? '');
        $conflicts = $input['conflicts'] ?? [];

        $kw = KeywordNormalizer::tokens($input['keyword'] ?? '');
        $text = self::toText($html);
        $words = count(array_filter(self::splitSpace($text), fn ($w) => preg_match('/[\p{L}\p{N}]/u', $w)));
        $body = KeywordNormalizer::tokens($text);
        $checks = [];
        $score = 0.0;

        // value: 1 = good, 0.5 = ok, 0 = bad
        $add = function (string $id, int $max, float $value, int|string $n = '') use (&$score, &$checks) {
            $score += $max * $value;
            $checks[] = ['id' => $id, 'status' => $value == 1 ? 'good' : ($value > 0 ? 'ok' : 'bad'), 'n' => $n];
        };
        $phraseValue = function (string $value) use ($kw): float {
            $tokens = KeywordNormalizer::tokens($value);
            if (self::findPhrase($tokens, $kw)['count'] > 0) {
                return 1;
            }

            return $kw && ! array_diff($kw, $tokens) ? 0.5 : 0;
        };

        if ($kw) {
            $inTitle = self::findPhrase(KeywordNormalizer::tokens($title), $kw);
            $count = self::findPhrase($body, $kw)['count'];
            $density = $body ? ($count * count($kw) * 100) / count($body) : 0;
            preg_match_all('/<h[2-4]\b[^>]*>([\s\S]*?)<\/h[2-4]>/i', $html, $headings);

            $add('kw_title', 15, $phraseValue($title));
            $add('kw_title_start', 5, $inTitle['first'] < 0 ? 0 : ($inTitle['first'] <= 2 ? 1 : 0.5));
            $add('kw_description', 10, $phraseValue($description));
            $add('kw_slug', 10, $phraseValue(str_replace('-', ' ', (string) ($input['slug'] ?? ''))));
            $add('kw_intro', 10, $phraseValue(implode(' ', array_slice(self::splitSpace(trim($text)), 0, 100))));
            $add('kw_heading', 8, max([0, ...array_map(fn ($h) => $phraseValue(self::toText($h)), $headings[1])]));
            // Long phrases weigh more words, so allow at least 3 uses before calling it stuffing
            $stuffed = $count > 3 && $density > 4;
            $add('kw_usage', 5, $stuffed || ! $count ? 0 : ($count >= 2 ? 1 : 0.5), $count);
            if ($stuffed) {
                $checks[array_key_last($checks)]['id'] = 'kw_stuffing';
            }
            $strong = (bool) array_filter($conflicts, fn ($c) => ($c['type'] ?? null) !== 'title');
            $add('kw_unique', 5, $strong ? 0 : ($conflicts ? 0.5 : 1), count($conflicts));
        }

        $tl = mb_strlen($title);
        $add('title_length', 5, $tl >= 50 && $tl <= 65 ? 1 : ($tl >= 30 && $tl <= 70 ? 0.5 : 0), $tl);
        $dl = mb_strlen($description);
        $add('description_length', 7, $dl >= 110 && $dl <= 160 ? 1 : ($dl >= 70 && $dl <= 180 ? 0.5 : 0), $dl);
        $add('content_length', 8, $words >= 600 ? 1 : ($words >= 300 ? 0.5 : 0), $words);

        preg_match_all('/<a\b[^>]*>/i', $html, $anchors);
        $links = count(array_filter($anchors[0], fn ($tag) => self::isInternal(self::attr($tag, 'href'), $host)));
        $add('internal_links', 7, $links >= 2 ? 1 : ($links ? 0.5 : 0), $links);

        preg_match_all('/<img\b[^>]*>/i', $html, $images);
        $missing = count(array_filter($images[0], fn ($tag) => trim(self::attr($tag, 'alt')) === ''));
        $total = count($images[0]);
        $add($total ? 'image_alt' : 'images', 5, ! $total ? 0 : ($missing ? 0.5 : 1), $total ? $missing : 0);

        // JS Math.round: halves go up
        return ['score' => (int) floor($score + 0.5), 'checks' => $checks];
    }

    /** @return array{count: int, first: int} */
    private static function findPhrase(array $haystack, array $phrase): array
    {
        $count = 0;
        $first = -1;
        $n = count($phrase);
        if (! $n) {
            return compact('count', 'first');
        }
        for ($i = 0; $i <= count($haystack) - $n; $i++) {
            if (array_slice($haystack, $i, $n) === $phrase) {
                if ($first < 0) {
                    $first = $i;
                }
                $count++;
                $i += $n - 1;
            }
        }

        return compact('count', 'first');
    }

    private static function decode(string $text): string
    {
        return html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    private static function toText(string $html): string
    {
        return self::decode(preg_replace(['/<(script|style)[\s\S]*?<\/\1>/i', '/<[^>]+>/'], ' ', $html));
    }

    /** JS split(/\s+/): also splits on no-break and other Unicode spaces */
    private static function splitSpace(string $text): array
    {
        return preg_split('/[\s\x{00A0}\x{1680}\x{2000}-\x{200A}\x{2028}\x{2029}\x{202F}\x{205F}\x{3000}\x{FEFF}]+/u', $text);
    }

    private static function attr(string $tag, string $name): string
    {
        if (! preg_match('/\s'.$name.'\s*=\s*("([^"]*)"|\'([^\']*)\')/i', $tag, $m)) {
            return '';
        }

        return self::decode($m[1][0] === '"' ? $m[2] : ($m[3] ?? ''));
    }

    private static function isInternal(string $href, string $host): bool
    {
        if ($href === '' || preg_match('/^(#|tel:|mailto:|javascript:)/i', $href)) {
            return false;
        }
        if (! preg_match('/^(https?:)?\/\//i', $href)) {
            return true;
        }
        $host = preg_quote(preg_replace('/^www\./', '', $host), '/');

        return (bool) preg_match('/^(https?:)?\/\/(www\.)?'.$host.'(\/|:|\?|#|$)/i', $href);
    }
}
