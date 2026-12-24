<?php

namespace Ashraf\SeoPanel\Support;

/**
 * Makes Arabic/English spelling variants comparable, e.g.
 * "صيانة الغسالات بالكويت" and "صيانه غسالات في الكويت".
 *
 * Keep in sync with resources/js/normalize.js.
 * Both are tested against tests/fixtures/keyword-normalization.json.
 */
class KeywordNormalizer
{
    private const STOP_WORDS = ['في', 'من', 'علي', 'عن', 'الي', 'و', 'the', 'a', 'an', 'in', 'of', 'for', 'to', 'and'];

    /** Every word with unified spelling. @return list<string> */
    public static function words(?string $text): array
    {
        $text = mb_strtolower(mb_scrub((string) $text, 'UTF-8'), 'UTF-8');
        $text = preg_replace('/[\x{0610}-\x{061A}\x{064B}-\x{065F}\x{0670}\x{0640}]/u', '', $text);
        $text = strtr($text, [
            'أ' => 'ا', 'إ' => 'ا', 'آ' => 'ا', 'ٱ' => 'ا', 'ى' => 'ي', 'ة' => 'ه', 'ؤ' => 'و', 'ئ' => 'ي',
            '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
        ]);

        return preg_split('/[^\p{L}\p{N}]+/u', $text, -1, PREG_SPLIT_NO_EMPTY) ?: [];
    }

    /** words() without stop words and articles, to compare keywords. @return list<string> */
    public static function tokens(?string $text): array
    {
        $tokens = [];
        foreach (self::words($text) as $token) {
            if (in_array($token, self::STOP_WORDS, true)) {
                continue;
            }
            // Article "ال", alone or joined to و / ب / ك / ف / ل
            $tokens[] = preg_replace('/^(?:[وبكف]?ال|لل)+(?=\p{L}{3})/u', '', $token);
        }

        return $tokens;
    }

    /**
     * Tokens reduced so that singular and plural, or "repair" and "repairing", are equal. Only
     * for comparing: the result is not always a word. Duplicate keywords are compared without it.
     *
     * @param  list<string>  $tokens
     * @return list<string>
     */
    public static function forms(array $tokens): array
    {
        static $irregular = null;
        $irregular ??= array_merge(...array_map(fn ($group) => array_fill_keys($group, $group[0]), Checks::all()['word_forms']));

        return array_map(function (string $token) use ($irregular) {
            if (isset($irregular[$token])) {
                return $irregular[$token];
            }

            if (! preg_match('/^[a-z]{4,}$/', $token)) {
                return preg_replace('/^([\x{0621}-\x{064A}]{3,})(?:ات|ين|ه|ا)$/u', '$1', $token);
            }

            $token = preg_replace('/(?<![sui])s$/', '', $token);
            $short = preg_replace('/^(?=.*[aeiouy].*(?:ing|ed)$)([a-z]{3,})(?:ing|ed)$/', '$1', $token);
            // running -> run
            $token = $short !== $token ? preg_replace('/([^aeiouylsz])\1$/', '$1', $short) : $token;

            return preg_replace(['/^([a-z]{3,})e$/', '/^([a-z]{3,})y$/'], ['$1', '$1i'], $token);
        }, $tokens);
    }

    public static function key(?string $text): string
    {
        return implode(' ', self::tokens($text));
    }

    /**
     * Trimmed keywords without empty values, spelling variants of each other, or of the primary keyword.
     *
     * @return list<string>
     */
    public static function uniqueList(array $keywords, string $primary, int $max): array
    {
        $seen = [self::key($primary) => true];
        $list = [];

        foreach ($keywords as $keyword) {
            $keyword = is_string($keyword) ? trim(mb_substr($keyword, 0, 120)) : '';
            $key = self::key($keyword);

            if ($key !== '' && ! isset($seen[$key]) && count($list) < $max) {
                $seen[$key] = true;
                $list[] = $keyword;
            }
        }

        return $list;
    }

    public static function contains(?string $text, string $key): bool
    {
        return $key !== '' && str_contains(' '.self::key($text).' ', ' '.$key.' ');
    }
}
