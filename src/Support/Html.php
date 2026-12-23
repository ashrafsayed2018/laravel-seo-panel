<?php

namespace Ashraf\SeoPanel\Support;

use Ashraf\SeoPanel\Models\SeoRedirect;
use Illuminate\Support\Facades\Storage;

/** Reads article HTML the same way as resources/js/analyze.js. */
class Html
{
    public const HEADING = '/<h[1-6]\b[^>]*>[\s\S]*?<\/h[1-6]>/i';

    private const BLOCK = '/<\/?(?:p|div|li|ul|ol|dl|dt|dd|table|tr|td|th|blockquote|figure|figcaption|section|article|pre|hr|br)\b[^>]*>/i';

    /** What JavaScript calls white space */
    private const SPACE = '[\s\x{00A0}\x{1680}\x{2000}-\x{200A}\x{2028}\x{2029}\x{202F}\x{205F}\x{3000}\x{FEFF}]+';

    /** Sentences outside headings. "1.5" and "د.ك" do not end one, the end of a paragraph does. */
    public static function sentences(string $html): array
    {
        $blocks = explode("\u{0001}", preg_replace([self::HEADING, self::BLOCK], "\u{0001}", self::stripCode($html)));
        $sentences = [];
        foreach ($blocks as $block) {
            $text = implode(' ', self::spaces(self::decode(preg_replace('/<[^>]+>/', ' ', $block))));
            array_push($sentences, ...preg_split('/[.!?؟]+(?= |$)/Du', $text));
        }

        return array_values(array_filter($sentences, fn ($s) => self::countWords($s) > 0));
    }

    public static function decode(string $text): string
    {
        return html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    public static function stripCode(string $html): string
    {
        return preg_replace('/<(script|style)[\s\S]*?<\/\1>/i', ' ', $html);
    }

    public static function toText(string $html): string
    {
        return self::decode(preg_replace('/<[^>]+>/', ' ', self::stripCode($html)));
    }

    /** @return list<string> */
    public static function spaces(string $text): array
    {
        return preg_split('/'.self::SPACE.'/u', $text, -1, PREG_SPLIT_NO_EMPTY);
    }

    public static function trim(string $text): string
    {
        return preg_replace('/^'.self::SPACE.'|'.self::SPACE.'$/Du', '', $text);
    }

    public static function countWords(string $text): int
    {
        return count(array_filter(self::spaces($text), fn ($w) => preg_match('/[\p{L}\p{N}]/u', $w)));
    }

    public static function attr(string $tag, string $name): string
    {
        if (! preg_match('/\s'.$name.'\s*=\s*("([^"]*)"|\'([^\']*)\')/i', $tag, $m)) {
            return '';
        }

        return self::decode($m[1][0] === '"' ? $m[2] : ($m[3] ?? ''));
    }

    public static function isInternal(string $href, string $host): bool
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

    /** Text on one line. */
    public static function line(string $html): string
    {
        // "<b>word</b>?" must not become "word ?"
        $html = preg_replace('/<\/?(?:a|abbr|b|em|font|i|mark|small|span|strong|sub|sup|u)\b[^>]*>/i', '', $html);

        return implode(' ', self::spaces(self::toText($html)));
    }

    /** A link's path as redirects store it, or null when it leaves the site. */
    public static function internalPath(string $href, string $host): ?string
    {
        // TinyMCE writes links to this site relative to the edit page, e.g. "../../../blog/x"
        $href = preg_replace('/^(?:\.\.\/)+/', '/', $href);

        if (! self::isInternal($href, $host) || (! str_starts_with($href, '/') && ! preg_match('/^https?:/i', $href))) {
            return null;
        }

        $path = (string) parse_url(preg_replace('/[?#].*$/s', '', $href), PHP_URL_PATH);
        $base = rtrim((string) parse_url(url('/'), PHP_URL_PATH), '/');

        return SeoRedirect::normalize($base !== '' && str_starts_with($path, $base.'/') ? substr($path, strlen($base)) : $path);
    }

    /** Arabic addresses can be written encoded or decoded. */
    public static function sameUrl(string $a, string $b): bool
    {
        return rtrim(rawurldecode($a), '/') === rtrim(rawurldecode($b), '/');
    }

    /** Full address of a stored image: a URL, a path from the site root, or a file on the image disk. */
    public static function imageUrl(?string $image): ?string
    {
        return match (true) {
            $image === null || $image === '' => null,
            (bool) preg_match('/^https?:\/\//i', $image) => $image,
            str_starts_with($image, '/') => url($image),
            default => url(Storage::disk(config('seo-panel.head.image_disk', 'public'))->url($image)),
        };
    }
}
