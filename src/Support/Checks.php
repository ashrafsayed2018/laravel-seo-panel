<?php

namespace Ashraf\SeoPanel\Support;

use InvalidArgumentException;

/** resources/checks.json: weights, limits and word lists shared by SeoScore and analyze.js. */
class Checks
{
    private static ?array $rules = null;

    public static function all(): array
    {
        return self::$rules ??= json_decode(file_get_contents(__DIR__.'/../../resources/checks.json'), true, flags: JSON_THROW_ON_ERROR);
    }

    /** @return array<int, array<string, int>> ruleset => check id => points */
    public static function rulesets(): array
    {
        return self::all()['rulesets'];
    }

    /** @return array<string, int> */
    public static function weights(int $ruleset): array
    {
        return self::rulesets()[$ruleset] ?? throw new InvalidArgumentException("Unknown SEO ruleset [{$ruleset}].");
    }

    /** @return array<string, int> */
    public static function readability(): array
    {
        return self::all()['readability'];
    }

    /** Every check, whether it is scored, a tip or about readability. @return list<string> */
    public static function ids(): array
    {
        return array_values(array_unique([...array_merge(...array_values(self::all()['groups'])), ...array_keys(self::readability())]));
    }

    public static function limit(string $id): mixed
    {
        return self::all()['limits'][$id];
    }

    /** A variant such as kw_stuffing belongs to the check kw_usage. */
    public static function base(string $id): string
    {
        return self::all()['variants'][$id] ?? $id;
    }
}
