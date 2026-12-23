<?php

namespace Ashraf\SeoPanel\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/** Permanent (301) redirects between paths of this site. */
class SeoRedirect extends Model
{
    protected $table = 'seo_redirects';

    protected $fillable = ['from_hash', 'from_path', 'to_path'];

    protected static function booted(): void
    {
        static::saving(function (self $redirect) {
            $redirect->from_hash = hash('sha256', $redirect->from_path);
            $redirect->to_hash = hash('sha256', $redirect->to_path);
        });
    }

    /** Decoded, with a leading slash and no trailing slash. */
    public static function normalize(string $path): string
    {
        return '/'.trim(rawurldecode($path), '/');
    }

    public static function target(string $path): ?string
    {
        return static::where('from_hash', hash('sha256', self::normalize($path)))->value('to_path');
    }

    /** Adds a redirect without creating chains or loops. $to must be the final, live path. */
    public static function point(string $from, string $to): void
    {
        [$from, $to] = [self::normalize($from), self::normalize($to)];

        if ($from === $to) {
            return;
        }

        DB::transaction(function () use ($from, $to) {
            self::release($to);

            // Older redirects that ended at $from now go straight to $to
            static::where('to_hash', hash('sha256', $from))->get()->each->update(['to_path' => $to]);

            static::updateOrCreate(['from_hash' => hash('sha256', $from)], ['from_path' => $from, 'to_path' => $to]);
        });
    }

    /** A live page must never redirect away. */
    public static function release(string $path): void
    {
        static::where('from_hash', hash('sha256', self::normalize($path)))->delete();
    }

    /** After a page is deleted, old addresses should be "not found", not redirect to it. */
    public static function removeTo(string $path): void
    {
        static::where('to_hash', hash('sha256', self::normalize($path)))->delete();
    }
}
