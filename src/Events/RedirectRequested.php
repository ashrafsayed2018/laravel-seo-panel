<?php

namespace Ashraf\SeoPanel\Events;

/** Someone chose a new address for a missing page in the 404 screen. Paths are decoded and start with a slash. */
class RedirectRequested
{
    public function __construct(public readonly string $from, public readonly string $to) {}
}
