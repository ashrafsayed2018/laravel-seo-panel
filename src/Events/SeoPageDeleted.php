<?php

namespace Ashraf\SeoPanel\Events;

use Illuminate\Database\Eloquent\Model;

/** A public page was deleted, or moved to the trash. Sent once per language. The path is decoded. */
class SeoPageDeleted
{
    public function __construct(
        public readonly Model $model,
        public readonly string $locale,
        public readonly string $path,
        public readonly string $title,
    ) {}
}
