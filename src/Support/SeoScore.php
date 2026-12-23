<?php

namespace Ashraf\SeoPanel\Support;

use Illuminate\Database\Eloquent\Model;

/**
 * The panel's score, calculated on the server so a rule like "90% to publish" cannot be skipped.
 *
 * Keep in sync with analyze() in resources/js/analyze.js. Weights, limits and word lists are
 * shared (resources/checks.json), and ScoringTest compares the two on random pages.
 */
class SeoScore
{
    private const HEADING = '/<h[1-6]\b[^>]*>[\s\S]*?<\/h[1-6]>/i';

    private const BLOCK = '/<\/?(?:p|div|li|ul|ol|dl|dt|dd|table|tr|td|th|blockquote|figure|figcaption|section|article|pre|hr|br)\b[^>]*>/i';

    /** What JavaScript calls white space */
    private const SPACE = '[\s\x{00A0}\x{1680}\x{2000}-\x{200A}\x{2028}\x{2029}\x{202F}\x{205F}\x{3000}\x{FEFF}]+';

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
     * checks: scored in this ruleset. tips: never change the score. readability: a separate score.
     *
     * @param  array{keyword?: ?string, title?: ?string, slug?: ?string, description?: ?string, html?: ?string, host?: ?string, conflicts?: array}  $input
     * @param  int|null  $ruleset  defaults to seo-panel.ruleset
     * @return array{score: int, checks: list<array{id: string, status: string, n: int|string}>, tips: list<array{id: string, status: string, n: int|string}>, readability: array{score: ?int, checks: list<array{id: string, status: string, n: int}>}}
     */
    public static function analyze(array $input, ?int $ruleset = null): array
    {
        $weights = Checks::weights($ruleset ?? (int) config('seo-panel.ruleset', 1));
        $title = self::trim(mb_scrub((string) ($input['title'] ?? ''), 'UTF-8'));
        $description = self::trim(mb_scrub((string) ($input['description'] ?? ''), 'UTF-8'));
        $html = mb_scrub((string) ($input['html'] ?? ''), 'UTF-8');
        $host = (string) ($input['host'] ?? '');
        $conflicts = $input['conflicts'] ?? [];

        $kw = KeywordNormalizer::tokens($input['keyword'] ?? '');
        $text = self::toText($html);
        $words = self::countWords($text);
        $checks = $tips = [];
        $score = 0.0;

        // value: 1 = good, 0.5 = ok, 0 = bad
        $add = function (string $id, float $value, int|string $n = '', array $extra = []) use ($weights, &$score, &$checks, &$tips) {
            $check = ['id' => $id, 'status' => self::status($value), 'n' => $n] + $extra;
            $weight = $weights[Checks::base($id)] ?? null;
            if ($weight === null) {
                $tips[] = $check;

                return;
            }
            $score += $weight * $value;
            $checks[] = $check;
        };
        $phraseValue = function (string $value) use ($kw): float {
            $tokens = KeywordNormalizer::tokens($value);
            if (self::findPhrase($tokens, $kw)['count'] > 0) {
                return 1;
            }

            return $kw && ! array_diff($kw, $tokens) ? 0.5 : 0;
        };
        $best = fn (array $values): float => max([0, ...array_map($phraseValue, $values)]);

        preg_match_all('/<img\b[^>]*>/i', $html, $images);
        $alts = array_map(fn ($tag) => self::trim(self::attr($tag, 'alt')), $images[0]);

        if ($kw) {
            $body = KeywordNormalizer::tokens($text);
            $inTitle = self::findPhrase(KeywordNormalizer::tokens($title), $kw);
            $count = self::findPhrase($body, $kw)['count'];
            $density = $body ? ($count * count($kw) * 100) / count($body) : 0;
            preg_match_all('/<h[2-4]\b[^>]*>([\s\S]*?)<\/h[2-4]>/i', $html, $headings);

            $add('kw_title', $phraseValue($title));
            $add('kw_title_start', $inTitle['first'] < 0 ? 0 : ($inTitle['first'] <= 2 ? 1 : 0.5));
            $add('kw_description', $phraseValue($description));
            $add('kw_slug', $phraseValue(str_replace('-', ' ', (string) ($input['slug'] ?? ''))));
            $add('kw_intro', $phraseValue(implode(' ', array_slice(self::spaces($text), 0, Checks::limit('intro_words')))));
            $add('kw_heading', $best(array_map(self::toText(...), $headings[1])));
            // Long phrases weigh more words, so allow at least 3 uses before calling it stuffing
            $stuffed = $count > 3 && $density > 4;
            $add($stuffed ? 'kw_stuffing' : 'kw_usage', $stuffed || ! $count ? 0 : ($count >= 2 ? 1 : 0.5), $count);
            $strong = (bool) array_filter($conflicts, fn ($c) => ($c['type'] ?? null) !== 'title');
            $add('kw_unique', $strong ? 0 : ($conflicts ? 0.5 : 1), count($conflicts));
        }

        $add('title_length', self::between(mb_strlen($title), 'title_length'), mb_strlen($title));
        $add('description_length', self::between(mb_strlen($description), 'description_length'), mb_strlen($description));
        $add('content_length', self::atLeast($words, 'content_length'), $words);

        preg_match_all('/<a\b[^>]*>/i', $html, $anchors);
        $anchors = array_map(fn ($tag) => self::attr($tag, 'href'), $anchors[0]);
        $links = count(array_filter($anchors, fn ($href) => self::isInternal($href, $host)));
        $add('internal_links', self::atLeast($links, 'internal_links'), $links);

        $missing = count(array_filter($alts, fn ($alt) => $alt === ''));
        $add($alts ? 'image_alt' : 'images', ! $alts ? 0 : ($missing ? 0.5 : 1), $missing);

        // Below: checks added in ruleset 2, tips in ruleset 1
        preg_match_all('/<h([1-6])\b/i', $html, $levels);
        $levels = array_map(intval(...), $levels[1]);
        if (in_array(1, $levels, true)) {
            $add('heading_h1', 0);
        } else {
            $skipped = false;
            foreach ($levels as $i => $level) {
                $skipped = $skipped || $level > ($levels[$i - 1] ?? 1) + 1;
            }
            $none = ! $words || (! $levels && $words >= Checks::limit('headings_needed_from'));
            $add('heading_structure', $none ? 0 : ($skipped ? 0.5 : 1));
        }

        $section = max(array_map(fn ($part) => self::countWords(self::toText($part)), preg_split(self::HEADING, $html)));
        $add('section_length', $words ? self::atMost($section, 'section_length') : 0, $section);

        if ($kw) {
            $add('kw_alt', $best($alts));
        }

        preg_match_all('/<a\b([^>]*)>([\s\S]*?)<\/a>/i', $html, $matches, PREG_SET_ORDER);
        $vague = count(array_filter($matches, function ($m) {
            $label = implode(' ', KeywordNormalizer::words(self::toText($m[2])));

            return preg_match('/\shref\s*=/i', $m[1])
                && ($label !== '' ? in_array($label, Checks::all()['generic_links'], true) : ! preg_match('/<img\b/i', $m[2]));
        }));
        $add('link_text', ! $words ? 0 : ($vague ? ($vague === 1 ? 0.5 : 0) : 1), $vague);

        $external = count(array_filter($anchors, fn ($href) => preg_match('/^(https?:)?\/\//i', $href) && ! self::isInternal($href, $host)));
        $add('external_links', $external ? 1 : 0.5, $external);
        $add('price_info', self::hasPrice($text) ? 1 : 0.5);

        $sentences = self::sentences($html);
        $repeated = self::mostRepeated($sentences, $kw);
        $add('repetition', ! $words || $repeated['n'] >= Checks::limit('repetition')['bad'] ? 0 : ($repeated['n'] ? 0.5 : 1), $repeated['n'], ['text' => $repeated['text']]);

        return ['score' => self::round($score), 'checks' => $checks, 'tips' => $tips, 'readability' => self::readability($html, $sentences, $words)];
    }

    private static function readability(string $html, array $sentences, int $words): array
    {
        if (! $sentences) {
            return ['score' => null, 'checks' => []];
        }

        $percent = fn (int $n): int => self::round($n * 100 / count($sentences));
        $long = $percent(count(array_filter($sentences, fn ($s) => self::countWords($s) > Checks::limit('sentence_words'))));
        preg_match_all('/<p\b[^>]*>([\s\S]*?)<\/p>/i', $html, $paragraphs);
        $paragraph = max([0, ...array_map(fn ($p) => self::countWords(self::toText($p)), $paragraphs[1])]);
        $linked = $percent(count(array_filter($sentences, self::isTransition(...))));

        $score = 0.0;
        $checks = [];
        foreach ([
            ['sentence_length', self::atMost($long, 'sentence_length'), $long],
            ['paragraph_length', self::atMost($paragraph, 'paragraph_length'), $paragraph],
            ['transition_words', self::atLeast($linked, 'transition_words'), $linked],
        ] as [$id, $value, $n]) {
            $score += Checks::readability()[$id] * $value;
            $checks[] = ['id' => $id, 'status' => self::status($value), 'n' => $n];
        }

        // A few words say nothing about how a page reads
        return ['score' => $words >= Checks::limit('readability_from') ? self::round($score) : null, 'checks' => $checks];
    }

    /** Sentences outside headings. "1.5" and "د.ك" do not end one, the end of a paragraph does. */
    private static function sentences(string $html): array
    {
        $blocks = explode("\u{0001}", preg_replace([self::HEADING, self::BLOCK], "\u{0001}", self::stripCode($html)));
        $sentences = [];
        foreach ($blocks as $block) {
            $text = implode(' ', self::spaces(self::decode(preg_replace('/<[^>]+>/', ' ', $block))));
            array_push($sentences, ...preg_split('/[.!?؟]+(?= |$)/Du', $text));
        }

        return array_values(array_filter($sentences, fn ($s) => self::countWords($s) > 0));
    }

    private static function hasPrice(string $text): bool
    {
        $text = strtr(mb_strtolower(implode(' ', self::spaces($text)), 'UTF-8'), array_combine(['٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩'], range(0, 9)));
        $currency = implode('|', array_map(fn ($c) => preg_quote($c, '/'), Checks::all()['currencies']));

        return (bool) preg_match("/[0-9] ?(?:{$currency})(?!\\p{L})|(?:^|[^\\p{L}])(?:{$currency}) ?[0-9]/u", $text);
    }

    private static function isTransition(string $sentence): bool
    {
        $text = ' '.implode(' ', KeywordNormalizer::words($sentence)).' ';
        foreach (Checks::all()['transitions'] as $t) {
            if (str_contains($text, " {$t} ") || str_contains($text, " و{$t} ") || str_contains($text, " ف{$t} ")) {
                return true;
            }
        }

        return false;
    }

    /** The phrase repeated most often inside sentences, not counting phrases with the keyword. */
    private static function mostRepeated(array $sentences, array $kw): array
    {
        $size = Checks::limit('repetition_words');
        $found = [];
        foreach ($sentences as $s => $sentence) {
            $list = KeywordNormalizer::words($sentence);
            for ($i = 0; $i <= count($list) - $size; $i++) {
                $text = implode(' ', array_slice($list, $i, $size));
                [$n, $lastS, $lastI] = $found[$text] ?? [0, -1, 0];
                if ($lastS !== $s || $i >= $lastI + $size) {
                    $found[$text] = [$n + 1, $s, $i];
                }
            }
        }

        $best = ['n' => 0, 'text' => ''];
        foreach ($found as $text => [$n]) {
            if ($n >= Checks::limit('repetition')['ok'] && $n > $best['n'] && ! self::findPhrase(KeywordNormalizer::tokens($text), $kw)['count']) {
                $best = ['n' => $n, 'text' => $text];
            }
        }

        return $best;
    }

    private static function between(int $n, string $limit): float
    {
        ['good' => $good, 'ok' => $ok] = Checks::limit($limit);

        return $n >= $good[0] && $n <= $good[1] ? 1 : ($n >= $ok[0] && $n <= $ok[1] ? 0.5 : 0);
    }

    private static function atLeast(int $n, string $limit): float
    {
        return $n >= Checks::limit($limit)['good'] ? 1 : ($n >= Checks::limit($limit)['ok'] ? 0.5 : 0);
    }

    private static function atMost(int $n, string $limit): float
    {
        return $n <= Checks::limit($limit)['good'] ? 1 : ($n <= Checks::limit($limit)['ok'] ? 0.5 : 0);
    }

    private static function status(float $value): string
    {
        return $value == 1 ? 'good' : ($value > 0 ? 'ok' : 'bad');
    }

    /** JS Math.round: halves go up */
    private static function round(float $n): int
    {
        return (int) floor($n + 0.5);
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

    private static function stripCode(string $html): string
    {
        return preg_replace('/<(script|style)[\s\S]*?<\/\1>/i', ' ', $html);
    }

    private static function toText(string $html): string
    {
        return self::decode(preg_replace('/<[^>]+>/', ' ', self::stripCode($html)));
    }

    /** @return list<string> */
    private static function spaces(string $text): array
    {
        return preg_split('/'.self::SPACE.'/u', $text, -1, PREG_SPLIT_NO_EMPTY);
    }

    private static function trim(string $text): string
    {
        return preg_replace('/^'.self::SPACE.'|'.self::SPACE.'$/Du', '', $text);
    }

    private static function countWords(string $text): int
    {
        return count(array_filter(self::spaces($text), fn ($w) => preg_match('/[\p{L}\p{N}]/u', $w)));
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
