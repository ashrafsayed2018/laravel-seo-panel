<?php

namespace Ashraf\SeoPanel\Events;

use Illuminate\Database\Eloquent\Model;

/**
 * The address of a public page changed. Listen to it to create a redirect in your own table.
 * Paths are decoded, start with a slash and have no domain, e.g. "/ar/blog/تصليح-غسالات".
 */
class SeoSlugChanged
{
    public function __construct(
        public readonly Model $model,
        public readonly string $locale,
        public readonly string $oldPath,
        public readonly string $newPath,
    ) {}
}
