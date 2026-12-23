<?php

namespace Ashraf\SeoPanel\Contracts;

/** Bind your own class to use another AI service. */
interface WritingAssistant
{
    /**
     * @param  'title'|'description'  $field
     * @param  array{locale: string, keyword: string, title: string, description: string, text: string, min: int, max: int}  $context
     * @return list<string> suggestions for the writer to choose from
     */
    public function suggest(string $field, array $context): array;
}
