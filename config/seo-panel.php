<?php

return [

    // Content languages. A single-language site can use ['ar'] or ['en'].
    'locales' => ['ar', 'en'],

    // Secondary keywords allowed per article and language. 0 hides the field.
    'max_secondary' => 4,

    // Score colour in the panel and in <x-seo-score>: green from this score upwards, red below it
    'score_good' => 90,

    // Minimum score for validateSeoScore() in your save() method, checked on the server
    'score_required' => 90,

    /*
     | Livewire properties the panel reads. {locale} becomes ar / en.
     | Arrays work too: 'title' => 'title.{locale}'. Single language: 'title' => 'title'.
     */
    'fields' => [
        'title' => '{locale}_title',
        'slug' => '{locale}_slug',
        'description' => '{locale}_meta_description',
        'content' => '{locale}_content',
    ],

    // Path shown in the Google preview, before the slug
    'preview_path' => [
        'ar' => 'ar/blog',
        'en' => 'blog',
    ],

    /*
     | Pages checked for duplicate keywords.
     |
     | title / slug : database columns. {locale} is optional. JSON columns from
     |                spatie/laravel-translatable are read automatically.
     | where        : only pages matching this can compete (e.g. published ones).
     | match        : 'contains' also warns when the title merely contains the keyword,
     |                'exact' only when the title is the keyword.
     | url          : one pattern, or one per language.
     | label        : 'title' or 'service' (texts in the language files).
     */
    'sources' => [
        // [
        //     'model' => App\Models\Article::class,
        //     'title' => '{locale}_title',
        //     'slug' => '{locale}_slug',
        //     'where' => ['is_published' => true],
        //     'match' => 'contains',
        //     'url' => ['ar' => '/ar/blog/{slug}', 'en' => '/blog/{slug}'],
        //     'label' => 'title',
        // ],
    ],

];
