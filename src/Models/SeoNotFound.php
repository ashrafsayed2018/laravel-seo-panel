<?php

namespace Ashraf\SeoPanel\Models;

use Illuminate\Database\Eloquent\Model;

/** Addresses visitors asked for that do not exist, with how often. */
class SeoNotFound extends Model
{
    protected $table = 'seo_not_found';

    public $timestamps = false;

    protected $fillable = ['path_hash', 'path', 'hits', 'referer', 'last_seen_at', 'title'];

    protected $attributes = ['hits' => 0];

    protected $casts = ['hits' => 'integer', 'last_seen_at' => 'datetime'];

    public static function record(string $path, ?string $referer = null): void
    {
        $path = SeoRedirect::normalize($path);

        if (! mb_check_encoding($path, 'UTF-8') || mb_strlen($path) > 500 || self::isIgnored($path)) {
            return;
        }

        $hash = hash('sha256', $path);
        $referer = self::cleanReferer($referer);
        $seen = ['last_seen_at' => now()] + ($referer ? ['referer' => $referer] : []);

        if (static::where('path_hash', $hash)->increment('hits', 1, $seen)) {
            return;
        }

        // Someone trying thousands of addresses must not fill the table
        if (static::count() >= max(1, (int) config('seo-panel.not_found.max', 1000))) {
            static::orderByRaw('case when title is null then 0 else 1 end')->orderBy('hits')->orderBy('last_seen_at')->orderBy('id')->first()?->delete();
        }

        static::insertOrIgnore(['path_hash' => $hash, 'path' => $path, 'hits' => 1, 'referer' => $referer] + $seen);
    }

    /** Listed before anyone visits it. A title marks a page that existed. */
    public static function recordDeleted(string $path, string $title): void
    {
        $path = SeoRedirect::normalize($path);

        static::updateOrCreate(['path_hash' => hash('sha256', $path)], ['path' => $path, 'title' => mb_substr($title, 0, 255), 'last_seen_at' => now()]);
    }

    private static function isIgnored(string $path): bool
    {
        foreach (config('seo-panel.not_found.ignore', []) as $pattern) {
            if (preg_match($pattern, $path)) {
                return true;
            }
        }

        return false;
    }

    /** Without the query, which can hold private data. */
    private static function cleanReferer(?string $referer): ?string
    {
        $referer = preg_replace('/[?#].*$/s', '', (string) $referer);

        return preg_match('/^https?:\/\//i', $referer) && mb_check_encoding($referer, 'UTF-8') ? mb_substr($referer, 0, 500) : null;
    }
}
