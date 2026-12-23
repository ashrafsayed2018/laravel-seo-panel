<?php

namespace Ashraf\SeoPanel;

class SeoPanel
{
    /** Contents of a file shipped with the package. */
    public static function asset(string $path): string
    {
        return file_get_contents(dirname(__DIR__).'/'.$path);
    }
}
