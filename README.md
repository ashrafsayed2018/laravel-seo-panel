# Laravel SEO Panel

A Rank Math style SEO panel for your own Livewire article editor.

- Focus keyword per article and per language
- Up to 4 secondary keywords, checked without changing the score
- Live score out of 100 while typing, calculated in the browser
- Google preview for mobile and desktop
- Arabic-aware matching: أ/ا, ة/ه, ى/ي, tashkeel, Arabic numerals, "ال" and "بال"
- Sections with explanations; a click on a problem goes to its place in the form or in TinyMCE
- Separate readability score, link suggestions and a social sharing preview
- Optional: SEO title, canonical, noindex and nofollow per page, head tags, schema, and 301 redirects when a slug changes
- Optional admin screens: dashboard, bulk editor, missing pages (404) and pages without internal links
- Optional: AI suggestions and Google Search Console numbers
- Warning when another page already targets the same keyword
- Arabic and English interface

Requires PHP 8.2+, Laravel 11 to 13 and Livewire 3.5+ or 4. No Tailwind, Filament or build step needed.
It does not work in WordPress, or in forms that don't use Livewire.

The score is a writing checklist, not a ranking guarantee.

## Install

Add the repository to the app's `composer.json`:

```json
"repositories": [
    { "type": "vcs", "url": "https://github.com/ashrafsayed2018/laravel-seo-panel" }
]
```

Without GitHub, copy the package into the app and use this entry instead:

```json
{ "type": "path", "url": "packages/laravel-seo-panel", "options": { "symlink": false } }
```

Then run (for the path version, use `ashraf/laravel-seo-panel:@dev`):

```bash
composer require ashraf/laravel-seo-panel:^1.0
php artisan vendor:publish --tag=seo-panel-config
php artisan migrate
```

This creates the tables `seo_focus_keywords`, `seo_meta`, `seo_redirects`, `seo_scores`, `seo_not_found`, `seo_search_stats` and `seo_settings`. Your own tables are not changed.

## Set up

**1. Model**

```php
use Ashraf\SeoPanel\Concerns\HasFocusKeywords;

class Article extends Model
{
    use HasFocusKeywords;
}
```

**2. Livewire create and edit components**

```php
use Ashraf\SeoPanel\Livewire\WithSeoPanel;

class Edit extends Component
{
    use WithSeoPanel;

    public function mount(Article $article)
    {
        $this->loadFocusKeywords($article); // edit page only
    }

    public function save()
    {
        // ... validate and save the article first
        $this->saveFocusKeywords($article);
    }
}
```

**3. View**, inside the component's form:

```blade
<x-seo-panel locale="ar" />
<x-seo-panel locale="en" />
```

**4. Duplicate check**, in `config/seo-panel.php`:

```php
'sources' => [
    [
        'model' => App\Models\Article::class,
        'title' => '{locale}_title',
        'slug' => '{locale}_slug',
        'where' => ['is_published' => true],
        'url' => ['ar' => '/ar/blog/{slug}', 'en' => '/blog/{slug}'],
    ],
    [
        'model' => App\Models\Service::class,
        'title' => '{locale}_title',
        'slug' => '{locale}_slug',
        'where' => ['is_active' => true],
        'match' => 'exact',
        'url' => ['ar' => '/ar/services/{slug}', 'en' => '/services/{slug}'],
        'label' => 'service',
    ],
],
```

Every model listed here needs a `title` column. Leave `sources` empty to turn the check off.

## Primary and secondary keywords

Use one primary keyword per article and, if they fit naturally, a few close variations as secondary keywords. A different service or topic needs its own article.

In code:

```php
$article->setFocusKeyword('en', 'washing machine repair kuwait', ['washing machine technician']);
$article->focusKeyword('en');
$article->secondaryKeywords('en');
```

Set `max_secondary` in `config/seo-panel.php` to change the limit, or to `0` to hide the field.

## Page settings, head tags and redirects (optional)

These are off by default. Turn them on in this order.

**1. Model**

```php
use Ashraf\SeoPanel\Concerns\HasFocusKeywords;
use Ashraf\SeoPanel\Concerns\HasSeoMeta;

class Article extends Model
{
    use HasFocusKeywords, HasSeoMeta;
}
```

**2. Source**, in `config/seo-panel.php`. Add these to the model's entry:

```php
'description' => '{locale}_meta_description',
'content' => '{locale}_content',   // used when the description is empty
'image' => 'image',
'type' => 'article',
```

**3. Head tags.** In your public layout, **delete** the existing title, description, robots, canonical, hreflang, Open Graph and Twitter tags. Printing them twice causes problems. Then add:

```blade
<head>
    <x-seo-head :model="$seoModel ?? null" :title="$seoTitle ?? null" :description="$seoDescription ?? null" />
</head>
```

From a full-page Livewire component:

```php
return view('livewire.article')->layoutData(['seoModel' => $this->article]);
```

Pages without a model can pass `title`, `description`, `canonical`, `noindex`, `image`, `type` and `alternates`:

```blade
<x-seo-head title="Contact us" :alternates="['ar' => url('/ar/contact'), 'en' => url('/contact')]" />
```

Anything you pass wins over the model, including the SEO title saved in the panel. For articles, pass only the model.

**4. Switch on** what you need:

```php
'meta' => true,       // SEO title, canonical and noindex fields in the panel
'redirects' => true,  // 301 when a slug changes
```

Turn on `meta` only after step 3, otherwise the fields are saved but have no effect.

Good to know:

- Redirects run only when a page is missing (404 or 410), so existing pages always win.
- Slug changes are noticed when the model is saved. `Article::where(...)->update([...])` skips model events, so it creates no redirect.
- Changing the slug of an unpublished article creates no redirect.
- If the app already has its own redirects, leave `redirects` off and use the event below.

## Your own redirects

When the address of a public page changes, the package sends an event. Create the redirect in your own table, for example in `AppServiceProvider::boot()`:

```php
use Ashraf\SeoPanel\Events\SeoSlugChanged;

Event::listen(function (SeoSlugChanged $event) {
    Redirect::point($event->oldPath, $event->newPath, 'slug changed');
});
```

Paths are decoded, e.g. `/ar/blog/تصليح-غسالات`. The event needs only `HasFocusKeywords` and an entry in `sources`.

## Rulesets: scoring the new checks

| Ruleset | Scored |
|---|---|
| `1` (default) | The 13 original checks. The newer ones are tips. |
| `2` | Also subheading order, long sections, link texts, keyword in alt text and repeated phrases. |

Links to other sites and prices are always tips. Readability has its own score in both.

Before you switch, see which published pages would fall below `score_required`:

```bash
php artisan seo-panel:rescore --ruleset=2 --dry-run
```

Then set `'ruleset' => 2` and run `php artisan seo-panel:rescore`.

## Admin screens (optional)

The screens are Livewire components for your own admin pages. Everyone gets a 403 until you define who may use them:

```php
Gate::define('seo-panel', fn (User $user) => $user->hasRole('admin'));
```

```blade
<livewire:seo-panel.dashboard />
<livewire:seo-panel.bulk-editor />
<livewire:seo-panel.not-found />
<livewire:seo-panel.orphans />
<livewire:seo-panel.redirects />
```

- Run `php artisan seo-panel:rescore` once, and schedule it daily: `Schedule::command('seo-panel:rescore')->dailyAt('03:10')`. Pages saved with the panel are scored right away.
- Add `'edit' => '/admin/articles/{id}/edit'` to a source to link the dashboard to your edit page. `content` is needed for the orphan report.
- The bulk editor refuses a change that takes a published page below `score_required`. Turn that off with `bulk_enforces_score`.
- The 404 log needs `'not_found' => ['enabled' => true, ...]`. Its "Redirect" button uses `redirects`, or sends `RedirectRequested` (`from`, `to`) to your listener.
- The orphan report counts links inside contents only, not menus or lists.

## Schema and sitemap (optional)

```blade
<x-seo-schema :model="$article" :types="['faq', 'howto', 'service']" />
```

- `faq`: subheadings below a "Frequently asked questions" or "الأسئلة الشائعة" heading, with the text under each.
- `howto`: the first numbered list below a "How to", "Steps", "كيف", "خطوات" or "طريقة" heading.
- `service` and `business`: use `business` in the config, and print nothing until it has a name.

Keep the Article and Breadcrumb schema you already print. Valid schema does not promise a special result in Google, which shows few or no FAQ and HowTo results.

In your sitemap:

```blade
@foreach($articles as $article)
    @if(\Ashraf\SeoPanel\Support\Sitemap::includes($article, 'ar'))
        <url><loc>...</loc><x-seo-sitemap-images :model="$article" locale="ar" /></url>
    @endif
@endforeach
```

Add `xmlns:image="http://www.google.com/schemas/sitemap-image/1.1"` to `<urlset>`, and load the articles with `->with('seoMeta')`.

## AI suggestions (optional)

```dotenv
SEO_PANEL_AI=true
SEO_PANEL_AI_KEY=...
```

Uses the Claude API, which is paid per request. The title, description and first 6,000 characters of the article are sent to it. To use another service, bind your own `Ashraf\SeoPanel\Contracts\WritingAssistant`.

## Search Console numbers (optional)

1. In Google Cloud, enable the Search Console API, create a service account and download its JSON key.
2. In Search Console, add the service account's e-mail address as a user of the property.
3. Keep the file outside the public folder and out of Git, then set:

```dotenv
SEO_PANEL_GSC_SITE=sc-domain:example.com
SEO_PANEL_GSC_CREDENTIALS=/home/me/keys/search-console.json
```

4. Run `php artisan seo-panel:search-console`, and schedule it daily.

## TinyMCE and other editors

TinyMCE by default rewrites links relative to the edit page, so `/ar/blog/x` can become `../../../blog/x`, another address on the public page. Set `convert_urls: false` in `tinymce.init()`.

"Go to the problem" and "Add link" work with TinyMCE. For another editor, listen to the event and move the cursor yourself:

```js
document.addEventListener('seo-panel:locate', (event) => {
    // event.detail: check, target, property, locale
    event.preventDefault()
})
```

## Upgrade from an earlier 1.x version

```bash
composer update ashraf/laravel-seo-panel
php artisan migrate
```

No code changes are needed. If you published the package's views, publish them again.

## Score in a list of articles

Show the same score next to each title, for example in the admin list:

```blade
{{ $article->title }}
<x-seo-score :model="$article" locale="ar" />
<x-seo-score :model="$article" locale="en" />
```

The score is calculated in the browser by the same code as the panel, from the saved title, slug, meta description and content, so the list and the editor always agree. Pages without a focus keyword are scored on the other checks, like in the panel, and marked with `!`.

Eager load the keywords to avoid one query per row: `Article::with('focusKeywords')`. The `fields` config names the model's attributes here, so it must match both your component properties and your columns, or pass `:fields` to the badge.

## Require a minimum score

Stop a page from being saved until its score is high enough. The score is calculated again on the server, so the rule cannot be skipped from the browser:

```php
public function save()
{
    $this->validate();

    if ($this->is_published) {           // drafts can be saved at any score
        $this->validateSeoScore();       // every language, at least score_required (90)
    }

    // ... save
}
```

If a list has its own publish button, check the saved article there too, or the rule can be skipped:

```php
if (! $article->is_published && $low = $article->lowSeoScores()) {
    // $low = ['ar' => 72]: show a message and stop
    return;
}
```

`validateSeoScore(80, ['ar'])` sets another minimum or checks only some languages. When the score is too low, the save stops and a message appears under that language's panel.

## Turn the panel on and off

Put this on a settings page of your admin:

```blade
<livewire:seo-panel.switch />
```

Only users with the role `admin` see the button, and the server refuses everyone else. It uses `$user->hasRole('admin')`, or a plain `role` column when the user model has no `hasRole()`. Change the role with `switch_role` in the config. The `seo-panel` gate does not open this button.

| | While it is off |
|---|---|
| Panel in the forms, score badge in lists | Hidden |
| `validateSeoScore()`, `lowSeoScores()`, score rule of the bulk editor | Paused: pages can be published with any score |
| AI suggestions | Refused |
| Keywords, synonyms, SEO titles, scores | Kept |
| Head tags, noindex, schema, redirects, 404 log, admin screens | Not affected |

The choice is stored in the table `seo_settings`. In your own code, use `\Ashraf\SeoPanel\SeoPanel::enabled()`.

## Word forms and synonyms

Singular and plural of a word count as the same word, in Arabic and English. Regular endings are handled by rules; irregular plurals such as كرسي / كراسي come from the list `word_forms` in `resources/checks.json`. The rules are simple on purpose, so a rare word can be missed.

Synonyms are for other words with the same meaning, e.g. صيانة غسالات for تصليح غسالات. Use secondary keywords for related but different searches.

## Deleted pages and important pages

When a public page is deleted, its addresses appear in `<livewire:seo-panel.not-found />`, where you can redirect them. This needs `redirects`, `not_found.enabled`, or a listener for `RedirectRequested`. The event `SeoPageDeleted` (`model`, `locale`, `path`, `title`) is always sent. Deleting with the query builder sends nothing.

`<livewire:seo-panel.redirects />` manages the package's own redirects. Apps with their own redirect table do not need it.

Writers can mark a page as important. The dashboard then shows when its text has not changed for `stale_after_months`. Run `seo-panel:rescore` daily, so changes made outside the panel are noticed.

## URLs without the keyword

A published URL should stay as it is, so a missing keyword in it is a tip and costs no points. Drafts, new pages and a URL edited in the form still need the keyword. The page counts as published when it meets the `where` conditions of its `sources` entry.

For tables whose URL is only a name (areas, brands), add `'slug_fixed' => true` to the entry. Then drafts of that table do not lose points either.

## Many tables with different columns

To add the panel to a whole app, by hand or with an AI assistant, follow [docs/add-to-app.md](docs/add-to-app.md).

Run this in the app:

```bash
php artisan seo-panel:scan
```

It looks at every model in `app/Models`, prints ready `sources` entries with that table's own columns, and lists what is still missing. Check the entries and copy them into `config/seo-panel.php`. For example:

```php
[
    'model' => App\Models\ServiceLocationPage::class,
    'title' => 'title',                                 // plain, JSON, 'ar_title' or 'title_ar' columns
    'seo_title' => 'meta_title',                        // your own SEO title, used when it is filled
    'description' => 'meta_description',
    'content' => ['intro', 'unique_local_content'],     // several columns are read as one text
    'where' => ['status' => 'active'],
    'with' => ['service', 'location'],
],
```

Then, for each table:

1. Add `use HasFocusKeywords;` to the model.
2. If the address comes from other tables, add this to the model:

```php
public function seoUrl(string $locale): ?string
{
    return $this->service && $this->location ? route('service-locations.show', [...]) : null;
}
```

3. Add the panel to its create and edit forms, as in "Set up". Without a panel nobody can enter a focus keyword, and the score stays low.
4. Run `php artisan seo-panel:rescore`.

Give the trait only to tables with a public page that should appear in Google. Galleries, reviews, users and noindex pages do not need it.

Renamed addresses send `SeoSlugChanged` only for models that use `url`, not for models with `seoUrl()`.

If all your forms extend one base class, add the panel there once:

```php
public function seoPanelFields(): array
{
    return [
        'title' => 'data.title.{locale}',
        'content' => ['data.intro.{locale}', 'data.content.{locale}'],
    ];
}
```

An editor without `wire:model` needs a marker, so that a click on a problem can find it: `<textarea data-seo-field="data.content.ar">`.

## Different field names

The panel reads your Livewire properties. The defaults are `ar_title`, `ar_slug`, `ar_meta_description` and `ar_content` (and `en_...`). Change them in `fields`:

| Your component | `fields` value |
|---|---|
| `$ar_title`, `$en_title` | `'title' => '{locale}_title'` |
| `$title['ar']`, `$title['en']` | `'title' => 'title.{locale}'` |
| `$title` (one language) | `'title' => 'title'` and `'locales' => ['ar']` |

Or for one page only:

```blade
<x-seo-panel locale="ar" :fields="['content' => 'body_ar']" path="ar/services" />
```

In `sources`, JSON columns from `spatie/laravel-translatable` are read automatically: use `'title' => 'title'`.

A rich text editor must update its Livewire property while typing (for example with `@entangle`), otherwise the content checks only refresh when the property does.

## Customize

```bash
php artisan vendor:publish --tag=seo-panel-lang    # texts
php artisan vendor:publish --tag=seo-panel-views   # markup
```

## Develop

```bash
composer install && composer test
npm install && npm test && npm run build   # after changing resources/js
```

`src/Support/KeywordNormalizer.php` and `resources/js/normalize.js` must stay identical in behaviour. Both are tested against `tests/fixtures/keyword-normalization.json`.

The same goes for `src/Support/SeoScore.php` and `analyze()` in `resources/js/analyze.js`. Weights, limits and word lists are shared in `resources/checks.json`; how a check is measured is written in both. `ScoringTest` compares the two on 300 random pages (needs Node.js).
