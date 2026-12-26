<?php

return [

    // Content languages. A single-language site can use ['ar'] or ['en'].
    'locales' => ['ar', 'en'],

    // Secondary keywords allowed per article and language. 0 hides the field.
    'max_secondary' => 4,

    // Other words for the same thing (صيانة غسالات for تصليح غسالات). They count in the texts, not in the title and URL. 0 hides the field.
    'max_synonyms' => 4,

    // The dashboard lists important pages whose texts did not change for this long
    'stale_after_months' => 6,

    // Score colour in the panel and in <x-seo-score>: green from this score upwards, red below it
    'score_good' => 90,

    // Minimum score for validateSeoScore() in your save() method, checked on the server
    'score_required' => 90,

    // The bulk editor refuses a change that takes a published page below score_required
    'bulk_enforces_score' => true,

    // Users with this role see <livewire:seo-panel.switch />, which turns the panel on and off for everyone
    'switch_role' => 'admin',

    /*
     | 1: the 13 original checks. The newer checks are shown as tips and never change the score.
     | 2: also scores headings, long sections, link texts, keyword in alt text and repeated phrases.
     | Run "php artisan seo-panel:rescore --ruleset=2 --dry-run" before changing this: it lists the
     | published pages that would fall below score_required.
     */
    'ruleset' => 1,

    /*
     | Livewire properties the panel reads. {locale} becomes ar / en.
     | Arrays work too: 'title' => 'title.{locale}'. Single language: 'title' => 'title'.
     */
    'fields' => [
        'title' => '{locale}_title',
        'slug' => '{locale}_slug',
        'description' => '{locale}_meta_description',
        'content' => '{locale}_content',
        'seo_title' => null, // e.g. '{locale}_meta_title', when your table already has one
        'image' => null, // e.g. 'image', shown in the social preview
    ],

    // Path shown in the Google preview, before the slug
    'preview_path' => [
        'ar' => 'ar/blog',
        'en' => 'blog',
    ],

    /*
     | Your content models. Used by the duplicate check, <x-seo-head /> and redirects.
     |
     | "php artisan seo-panel:scan" finds your tables and prints these entries.
     | Every table can have its own column names. content can be a list of columns.
     | seo_title    : your own SEO title column, used instead of the title when it is filled.
     | with         : relations to load for models that build their own address with
     |                public function seoUrl(string $locale): ?string
     |
     | title / slug : database columns. {locale} is optional. JSON columns from
     |                spatie/laravel-translatable are read automatically.
     | where        : only pages matching this can compete (e.g. published ones).
     | match        : 'contains' also warns when the title merely contains the keyword,
     |                'exact' only when the title is the keyword.
     | url          : one pattern, or one per language.
     | label        : 'title' or 'service' (texts in the language files).
     | edit         : address of the edit page for the dashboard, e.g. '/admin/articles/{id}/edit'.
     |
     | For <x-seo-head />, the bulk editor, the sitemap helpers and links between pages:
     | description, content, image : columns. content is used when description is empty.
     | type         : Open Graph type, 'website' when missing.
     |
     | Only for <x-seo-schema />:
     | schema       : ['faq', 'howto', 'service'], ['faq'] when missing.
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
        //     'description' => '{locale}_meta_description',
        //     'content' => '{locale}_content',
        //     'image' => 'image',
        //     'type' => 'article',
        // ],
    ],

    // Show SEO title, canonical and noindex in the panel. The model needs the HasSeoMeta trait,
    // and the site must print them with <x-seo-head />, otherwise they have no effect.
    'meta' => false,

    // 301 old addresses after a slug changes. The model needs HasSeoMeta and a 'url' in its source.
    // Keep this off when your app has its own redirects: listen to the SeoSlugChanged event instead.
    'redirects' => false,

    // Counts missing pages (404) for the <livewire:seo-panel.not-found /> screen
    'not_found' => [
        'enabled' => false,
        'max' => 1000, // rows kept; the least visited are removed first
        'ignore' => ['#\.(php|env|git|map|sql|zip|bak|asp|aspx|jsp|cgi)\b#i', '#^/(wp-|\.)#i'],
    ],

    // <x-seo-head /> texts. Each can be one value or one per language: ['ar' => '...', 'en' => '...'].
    'head' => [
        'site_name' => null, // null = APP_NAME
        'title_suffix' => '', // e.g. ' | My brand'. Not added to a custom SEO title.
        'default_image' => null,
        'image_disk' => 'public',
        'og_locales' => ['ar' => 'ar_KW', 'en' => 'en_US'],
        'x_default' => null, // language for other visitors. null = the first of 'locales'
    ],

    /*
     | Your business, for the 'service' and 'business' types of <x-seo-schema />. Nothing is printed
     | without a name. Texts can be one value or one per language: ['ar' => '...', 'en' => '...'].
     */
    'business' => [
        'type' => 'LocalBusiness', // or a schema.org subtype, e.g. HomeAndConstructionBusiness
        'name' => null,
        'telephone' => null,
        'image' => null,
        'price_range' => null,
        'area_served' => null, // e.g. ['Kuwait City', 'Hawally']
        'address' => null, // e.g. ['addressLocality' => 'Hawally', 'addressCountry' => 'KW']
        'opening_hours' => null, // e.g. ['Mo-Su 08:00-22:00']
        'same_as' => null, // profile addresses
    ],

    /*
     | "Suggest with AI" buttons for the title and the description. The title, description and the
     | first part of the article are sent to the service. Nothing is changed until the writer picks
     | a suggestion. Bind Ashraf\SeoPanel\Contracts\WritingAssistant to use another service.
     */
    'ai' => [
        'enabled' => (bool) env('SEO_PANEL_AI', false),
        'key' => env('SEO_PANEL_AI_KEY'), // https://platform.claude.com
        'model' => env('SEO_PANEL_AI_MODEL', 'claude-haiku-5-5'),
        'version' => '2026-10-21',
        'per_minute' => 10, // requests per user
    ],

    /*
     | Google Search numbers for the dashboard: php artisan seo-panel:search-console
     | site        : 'sc-domain:example.com' or 'https://www.example.com/'
     | credentials : path of a service account JSON file, outside the public folder. Add the
     |               account's e-mail address as a user of the property in Search Console.
     */
    'search_console' => [
        'site' => env('SEO_PANEL_GSC_SITE'),
        'credentials' => env('SEO_PANEL_GSC_CREDENTIALS'),
    ],

];
