<?php

namespace Ashraf\SeoPanel\Support;

use Illuminate\Database\Eloquent\Model;

/** Structured data for <x-seo-schema />. Only facts found on the page or in the config are used. */
class Schema
{
    // Written the way KeywordNormalizer::words() spells them
    private const FAQ = '/\bfaqs?\b|frequently asked|(?:ال)?اسيله (?:ال)?(?:شايعه|متكرره)/u';

    private const HOW_TO = '/\bhow to\b|\bsteps\b|كيفيه|(?:^| )كيف |(?:^| )(?:ال)?خطوات(?: |$)|(?:^| )طريقه /u';

    /** @param  list<string>  $types  faq, howto, service, business */
    public static function graph(?Model $model, array $types, ?string $locale = null): array
    {
        $locale ??= app()->getLocale();
        $source = $model ? Source::for($model) : null;
        $read = fn (string $field) => $source ? $source->value($model->getAttributes(), $field, $locale) : '';
        $sections = self::sections($read('content'));
        $graph = [];

        if (in_array('faq', $types, true) && $questions = self::questions($sections)) {
            $graph[] = ['@type' => 'FAQPage', 'mainEntity' => $questions];
        }

        if (in_array('howto', $types, true) && $how = self::howTo($sections)) {
            $graph[] = $how;
        }

        $business = self::business($locale);

        if ($business && in_array('service', $types, true) && $read('title') !== '') {
            $graph[] = array_filter([
                '@type' => 'Service',
                'name' => $read('title'),
                'description' => $read('description'),
                'url' => $source->url($locale, $read('slug')),
                'areaServed' => $business['areaServed'] ?? null,
                'provider' => ['@id' => $business['@id']],
            ]);
        }

        if ($business && array_intersect(['service', 'business'], $types)) {
            $graph[] = $business;
        }

        return $graph;
    }

    public static function json(array $graph): string
    {
        // JSON_HEX_TAG: "</script>" inside a title must not end the script element
        return json_encode(['@context' => 'https://schema.org', '@graph' => $graph], JSON_HEX_TAG | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    }

    /** @return list<array{level: int, title: string, html: string}> */
    private static function sections(string $html): array
    {
        $parts = preg_split('/<h([1-6])\b[^>]*>([\s\S]*?)<\/h\1>/i', $html, -1, PREG_SPLIT_DELIM_CAPTURE);
        $sections = [];
        for ($i = 1; $i + 2 < count($parts); $i += 3) {
            $sections[] = ['level' => (int) $parts[$i], 'title' => Html::line($parts[$i + 1]), 'html' => $parts[$i + 2]];
        }

        return $sections;
    }

    /** Subheadings below a "Frequently asked questions" heading, up to the next heading of its level. */
    private static function questions(array $sections): array
    {
        $level = null;
        $questions = [];
        foreach ($sections as $section) {
            if ($level === null || $section['level'] <= $level) {
                $level = preg_match(self::FAQ, implode(' ', KeywordNormalizer::words($section['title']))) ? $section['level'] : null;

                continue;
            }
            $answer = Html::line($section['html']);
            if ($section['title'] !== '' && $answer !== '') {
                $questions[] = ['@type' => 'Question', 'name' => $section['title'], 'acceptedAnswer' => ['@type' => 'Answer', 'text' => $answer]];
            }
        }

        return $questions;
    }

    /** The first numbered list directly below a "How to..." heading. */
    private static function howTo(array $sections): ?array
    {
        foreach ($sections as $section) {
            if (! preg_match(self::HOW_TO, implode(' ', KeywordNormalizer::words($section['title'])).' ')
                || ! preg_match('/<ol\b[^>]*>([\s\S]*?)<\/ol>/i', $section['html'], $list)) {
                continue;
            }
            preg_match_all('/<li\b[^>]*>([\s\S]*?)<\/li>/i', $list[1], $items);
            $steps = array_values(array_filter(array_map(Html::line(...), $items[1]), fn ($text) => $text !== ''));
            if (count($steps) > 1) {
                return ['@type' => 'HowTo', 'name' => $section['title'], 'step' => array_map(fn ($text) => ['@type' => 'HowToStep', 'text' => $text], $steps)];
            }
        }

        return null;
    }

    private static function business(string $locale): ?array
    {
        $config = array_filter((array) config('seo-panel.business', []));
        // A text can be one value or one per language
        $value = fn (string $key) => is_array($config[$key] ?? null) && isset($config[$key][$locale]) ? $config[$key][$locale] : ($config[$key] ?? null);

        if (! is_string($name = $value('name'))) {
            return null;
        }

        return array_filter([
            '@type' => $config['type'] ?? 'LocalBusiness',
            '@id' => url('/').'#business',
            'name' => $name,
            'url' => $value('url') ?? url('/'),
            'telephone' => $value('telephone'),
            'image' => $value('image'),
            'priceRange' => $value('price_range'),
            'areaServed' => $value('area_served'),
            'address' => is_array($address = $value('address')) ? ['@type' => 'PostalAddress'] + $address : $address,
            'openingHours' => $value('opening_hours'),
            'sameAs' => $value('same_as'),
        ]);
    }
}
