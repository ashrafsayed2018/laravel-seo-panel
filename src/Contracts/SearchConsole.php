<?php

namespace Ashraf\SeoPanel\Contracts;

interface SearchConsole
{
    /**
     * @param  list<string>  $dimensions  e.g. ['page'] or ['page', 'query']
     * @return iterable<array{keys: list<string>, clicks: int|float, impressions: int|float, position: float}>
     */
    public function rows(string $startDate, string $endDate, array $dimensions): iterable;
}
