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
    /**
     * What analyze() needs, read from a saved model: from the columns of its entry in
     * seo-panel.sources, or from seo-panel.fields for what the entry does not name.
     *
     * @param  array<string, string|list<string>>  $fields  attributes that win over both
     */
    public static function input(Model $model, string $locale, array $fields = []): array
    {
        $source = Source::for($model);
        $read = function (string $field) use ($model, $locale, $fields, $source): string {
            if (! isset($fields[$field]) && $source?->columns($field, $locale)) {
                return $source->value($model->getAttributes(), $field, $locale);
            }

            return self::readFields($model, $fields[$field] ?? config("seo-panel.fields.{$field}"), $locale);
        };
        $row = $model->relationLoaded('focusKeywords')
            ? $model->getRelation('focusKeywords')->firstWhere('locale', $locale)
            : $model->focusKeywords()->where('locale', $locale)->first();
        $keyword = (string) $row?->keyword;
        // Google sees the SEO title when there is one
        $seoTitle = (config('seo-panel.meta') && method_exists($model, 'seoMetaFor') ? (string) $model->seoMetaFor($locale)?->title : '') ?: $read('seo_title');

        return [
            'keyword' => $keyword,
            'synonyms' => $row?->synonyms ?? [],
            'title' => $seoTitle !== '' ? $seoTitle : $read('title'),
            'slug' => $slug = $read('slug'),
            // Looked up only when it matters: the address may need related models
            'slug_fixed' => $keyword !== '' && $source !== null && self::slugValue($slug, $keyword) < 1 && $source->slugFixed($model, $locale),
            'description' => $read('description'),
            'html' => $read('content'),
            'host' => parse_url(config('app.url'), PHP_URL_HOST) ?: request()->getHost(),
            'conflicts' => $keyword !== '' ? ConflictFinder::find($locale, $keyword, $model->getMorphClass(), $model->getKey()) : [],
        ];
    }

    /** 1 = the address contains the keyword, 0.5 = its words are spread, 0 = no */
    private static function slugValue(string $slug, string $keyword): float
    {
        $slug = self::forms(str_replace('-', ' ', $slug));
        $kw = self::forms($keyword);

        return self::findPhrase($slug, $kw)['count'] ? 1 : (! $kw || array_diff($kw, $slug) ? 0 : 0.5);
    }

    /** One or more properties of a model or Livewire component as one text. */
    public static function readFields(object $target, string|array|null $fields, string $locale): string
    {
        $texts = array_map(fn ($field) => data_get($target, str_replace('{locale}', $locale, $field)), array_filter((array) $fields));

        return implode("\n", array_filter($texts, fn ($text) => is_scalar($text) && (string) $text !== ''));
    }

    /**
     * checks: scored in this ruleset. tips: never change the score. readability: a separate score.
     *
     * Other forms of the keyword's words count (غسالة, غسالات). Synonyms count in the texts,
     * but the title and the address need the keyword itself.
     *
     * @param  array{keyword?: ?string, synonyms?: list<string>, title?: ?string, slug?: ?string, slug_fixed?: bool|string, description?: ?string, html?: ?string, host?: ?string, conflicts?: array}  $input
     * @param  int|null  $ruleset  defaults to seo-panel.ruleset
     * @return array{score: int, checks: list<array{id: string, status: string, n: int|string}>, tips: list<array{id: string, status: string, n: int|string}>, readability: array{score: ?int, checks: list<array{id: string, status: string, n: int}>}}
     */
    public static function analyze(array $input, ?int $ruleset = null): array
    {
        $weights = Checks::weights($ruleset ?? (int) config('seo-panel.ruleset', 1));
        $title = Html::trim(mb_scrub((string) ($input['title'] ?? ''), 'UTF-8'));
        $description = Html::trim(mb_scrub((string) ($input['description'] ?? ''), 'UTF-8'));
        $html = mb_scrub((string) ($input['html'] ?? ''), 'UTF-8');
        $host = (string) ($input['host'] ?? '');
        $conflicts = $input['conflicts'] ?? [];

        $exact = KeywordNormalizer::tokens($input['keyword'] ?? '');
        $kw = KeywordNormalizer::forms($exact);
        $synonyms = array_filter(array_map(fn ($synonym) => self::forms(is_string($synonym) ? $synonym : ''), $input['synonyms'] ?? []));
        $phrases = $kw ? [$kw, ...array_values($synonyms)] : [];
        $text = Html::toText($html);
        $words = Html::countWords($text);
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
        $phraseValue = function (string $value, array $phrases): float {
            $tokens = self::forms($value);
            $values = array_map(fn ($phrase) => self::findPhrase($tokens, $phrase)['count'] ? 1 : (array_diff($phrase, $tokens) ? 0 : 0.5), $phrases);

            return max([0, ...$values]);
        };
        $best = fn (array $values): float => max([0, ...array_map(fn ($value) => $phraseValue($value, $phrases), $values)]);

        preg_match_all('/<img\b[^>]*>/i', $html, $images);
        $alts = array_map(fn ($tag) => Html::trim(Html::attr($tag, 'alt')), $images[0]);

        if ($kw) {
            $body = KeywordNormalizer::tokens($text);
            $bodyForms = KeywordNormalizer::forms($body);
            $inTitle = self::findPhrase(self::forms($title), $kw);
            // Only the exact keyword can be used too often
            $repeats = self::findPhrase($body, $exact)['count'];
            $density = $body ? ($repeats * count($exact) * 100) / count($body) : 0;
            $count = max(self::findPhrase($bodyForms, $kw)['count'], self::countAny($bodyForms, $phrases));
            preg_match_all('/<h[2-4]\b[^>]*>([\s\S]*?)<\/h[2-4]>/i', $html, $headings);

            $add('kw_title', $phraseValue($title, [$kw]));
            $add('kw_title_start', $inTitle['first'] < 0 ? 0 : ($inTitle['first'] <= 2 ? 1 : 0.5));
            $add('kw_description', $phraseValue($description, $phrases));
            $slug = (string) ($input['slug'] ?? '');
            $slugValue = self::slugValue($slug, (string) $input['keyword']);
            $fixed = $input['slug_fixed'] ?? false;
            if ($slugValue < 1 && ($fixed === true || ($slug !== '' && $fixed === $slug))) {
                // A live address should stay as it is, so it costs no points
                $score += $weights['kw_slug'] ?? 0;
                $tips[] = ['id' => 'kw_slug_fixed', 'status' => 'ok', 'n' => ''];
            } else {
                $add('kw_slug', $slugValue);
            }
            $add('kw_intro', $phraseValue(implode(' ', array_slice(Html::spaces($text), 0, Checks::limit('intro_words'))), $phrases));
            $add('kw_heading', $best(array_map(Html::toText(...), $headings[1])));
            // Long phrases weigh more words, so allow at least 3 uses before calling it stuffing
            $stuffed = $repeats > 3 && $density > 4;
            $add($stuffed ? 'kw_stuffing' : 'kw_usage', $stuffed || ! $count ? 0 : ($count >= 2 ? 1 : 0.5), $stuffed ? $repeats : $count);
            $strong = (bool) array_filter($conflicts, fn ($c) => ($c['type'] ?? null) !== 'title');
            $add('kw_unique', $strong ? 0 : ($conflicts ? 0.5 : 1), count($conflicts));
        }

        $add('title_length', self::between(mb_strlen($title), 'title_length'), mb_strlen($title));
        $add('description_length', self::between(mb_strlen($description), 'description_length'), mb_strlen($description));
        $add('content_length', self::atLeast($words, 'content_length'), $words);

        preg_match_all('/<a\b[^>]*>/i', $html, $anchors);
        $anchors = array_map(fn ($tag) => Html::attr($tag, 'href'), $anchors[0]);
        $links = count(array_filter($anchors, fn ($href) => Html::isInternal($href, $host)));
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

        $section = max(array_map(fn ($part) => Html::countWords(Html::toText($part)), preg_split(Html::HEADING, $html)));
        $add('section_length', $words ? self::atMost($section, 'section_length') : 0, $section);

        if ($kw) {
            $add('kw_alt', $best($alts));
        }

        preg_match_all('/<a\b([^>]*)>([\s\S]*?)<\/a>/i', $html, $matches, PREG_SET_ORDER);
        $vague = count(array_filter($matches, function ($m) {
            $label = implode(' ', KeywordNormalizer::words(Html::toText($m[2])));

            return preg_match('/\shref\s*=/i', $m[1])
                && ($label !== '' ? in_array($label, Checks::all()['generic_links'], true) : ! preg_match('/<img\b/i', $m[2]));
        }));
        $add('link_text', ! $words ? 0 : ($vague ? ($vague === 1 ? 0.5 : 0) : 1), $vague);

        $external = count(array_filter($anchors, fn ($href) => preg_match('/^(https?:)?\/\//i', $href) && ! Html::isInternal($href, $host)));
        $add('external_links', $external ? 1 : 0.5, $external);
        $add('price_info', self::hasPrice($text) ? 1 : 0.5);

        $sentences = Html::sentences($html);
        $repeated = self::mostRepeated($sentences, $phrases);
        $add('repetition', ! $words || $repeated['n'] >= Checks::limit('repetition')['bad'] ? 0 : ($repeated['n'] ? 0.5 : 1), $repeated['n'], ['text' => $repeated['text']]);

        return ['score' => self::round($score), 'checks' => $checks, 'tips' => $tips, 'readability' => self::readability($html, $sentences, $words)];
    }

    private static function readability(string $html, array $sentences, int $words): array
    {
        if (! $sentences) {
            return ['score' => null, 'checks' => []];
        }

        $percent = fn (int $n): int => self::round($n * 100 / count($sentences));
        $long = $percent(count(array_filter($sentences, fn ($s) => Html::countWords($s) > Checks::limit('sentence_words'))));
        preg_match_all('/<p\b[^>]*>([\s\S]*?)<\/p>/i', $html, $paragraphs);
        $paragraph = max([0, ...array_map(fn ($p) => Html::countWords(Html::toText($p)), $paragraphs[1])]);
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

    private static function hasPrice(string $text): bool
    {
        $text = strtr(mb_strtolower(implode(' ', Html::spaces($text)), 'UTF-8'), array_combine(['٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩'], range(0, 9)));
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
    private static function mostRepeated(array $sentences, array $phrases): array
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
            if ($n >= Checks::limit('repetition')['ok'] && $n > $best['n'] && ! self::countAny(self::forms($text), $phrases)) {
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

    /** @return list<string> */
    private static function forms(string $text): array
    {
        return KeywordNormalizer::forms(KeywordNormalizer::tokens($text));
    }

    /** How many times any of the phrases appears. Words shared by two phrases are counted once. */
    private static function countAny(array $haystack, array $phrases): int
    {
        $count = 0;
        for ($i = 0; $i < count($haystack); $i++) {
            $found = array_filter($phrases, fn ($phrase) => array_slice($haystack, $i, count($phrase)) === $phrase);
            if ($found) {
                $count++;
                $i += max(array_map(count(...), $found)) - 1;
            }
        }

        return $count;
    }
}
