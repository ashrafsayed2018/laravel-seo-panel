<?php

namespace Ashraf\SeoPanel;

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

class SeoPanel
{
    /** Contents of a file shipped with the package. */
    public static function asset(string $path): string
    {
        return file_get_contents(dirname(__DIR__).'/'.$path);
    }

    /**
     * Whether the panel, the score badge and the publish rule are on. Saved values and the
     * public site do not depend on it. Read once per request.
     */
    public static function enabled(): bool
    {
        $state = app('seo-panel.state');

        try {
            return $state['enabled'] ??= DB::table('seo_settings')->where('name', 'panel')->value('value') !== 'off';
        } catch (QueryException) {
            // The app was updated, but the migration has not run yet
            return true;
        }
    }

    public static function switchTo(bool $on): void
    {
        DB::table('seo_settings')->upsert(
            [['name' => 'panel', 'value' => $on ? 'on' : 'off', 'created_at' => now(), 'updated_at' => now()]],
            ['name'],
            ['value', 'updated_at'],
        );
        app('seo-panel.state')['enabled'] = $on;
    }
}
