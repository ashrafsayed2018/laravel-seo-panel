# Technical Requirements: Laravel SEO Panel

| | |
|---|---|
| Package | `ashraf/laravel-seo-panel` |
| Version | 1.4.0 |
| Namespace | `Ashraf\SeoPanel` |
| License | MIT |
| Date | 2026-12-23 |

## 1. Purpose

Add a Rank Math style SEO panel to the Livewire article editors of any Laravel app. The panel helps a writer check an article before publishing. It does not guarantee rankings. The public pages change only if the app turns on the optional features in section 4.6.

**In scope:** focus keyword, secondary keywords, live score, Google preview, Arabic-aware matching, duplicate keyword warning.

**Optional, off by default:** page settings (SEO title, canonical, noindex, nofollow, social sharing), head tags, schema, redirects after a slug change, 404 log, admin screens, AI suggestions and Search Console numbers.

**Out of scope:** building a sitemap, writing whole articles with AI, daily rank tracking, WordPress, and forms that do not use Livewire.

## 2. System requirements

| Requirement | Version |
|---|---|
| PHP | 8.2 or later, with `mbstring` |
| Laravel | 11, 12 or 13 |
| Livewire | 3.5 or later, or 4 |
| Alpine.js | The copy included with Livewire |
| Database | Any database supported by Laravel migrations |
| Browser | A current version of Chrome, Edge, Firefox or Safari |

Not required: Tailwind CSS, Filament, Node.js or a build step. Node.js 20+ is needed only to change the package's JavaScript.

If the app sends a Content Security Policy, it must allow inline scripts and styles on the editor pages.

### Test status

| Environment | Status |
|---|---|
| Laravel 12 + Livewire 3.7, PHP 8.3, SQLite | Tested, including in Chromium |
| Laravel 12 + Livewire 4.4, PHP 8.3, SQLite | Tested, including in Chromium |
| Laravel 12 + Livewire 3.7, PHP 8.3, MariaDB | Tested, including in Chromium |
| Laravel 11 and 13 | Allowed by `composer.json`, not tested |
| MySQL | Not tested |
| Firefox and Safari | Not tested |
| Installation with `composer require` | Not tested |
| AI suggestions and Search Console | Tested with fake responses only, not with a real account |

## 3. What the host app must provide

1. An Eloquent model for the content, using the `HasFocusKeywords` trait. Integer, UUID and ULID keys are supported.
2. Livewire create and edit components using the `WithSeoPanel` trait.
3. Livewire properties for the title, slug, meta description and content.
4. A text editor that updates its Livewire property while the writer types, for example with `@entangle`.
5. Authorization on the create and edit pages. The package adds no routes and no access rules of its own. It adds one global middleware, which does nothing unless a page is missing and `redirects` or `not_found` is on.
6. For the admin screens: routes of its own and a `seo-panel` gate. Without the gate every screen answers 403.

## 4. Functional requirements

### 4.1 Focus keyword

- **FR-1** Store one focus keyword per model and per language, up to 120 characters.
- **FR-2** The keyword is optional. An empty keyword deletes the stored record.
- **FR-3** Load the saved keyword when the edit page opens.
- **FR-4** Delete the keywords when the model is permanently deleted. Keep them when it is soft-deleted.

#### Secondary keywords

- **FR-21** Store up to 4 secondary keywords per model and language. The limit is `max_secondary`.
- **FR-22** Show the field once a primary keyword exists. Add a keyword with Enter, a comma (`,` or `،`) or by leaving the field.
- **FR-23** Reject spelling variants of the primary keyword and of keywords already in the list.
- **FR-24** Show for each keyword whether it is in a subheading, in the content, split up, or missing.
- **FR-25** Warn when another page uses it as its primary keyword, with a link to that page.
- **FR-26** Secondary keywords never change the score.
- **FR-27** Clearing the primary keyword and saving also removes the secondary keywords.

### 4.2 Live score

- **FR-5** Calculate a score from 0 to 100 in the browser, without a server request.
- **FR-6** Update about 150 ms after the last change to the keyword, title, slug, description or content.
- **FR-7** Give each check a status: good (full points), could improve (half points) or missing (0 points).
- **FR-8** List missing checks first, then those that could improve, then good ones.
- **FR-9** Without a keyword, run only the general checks. The maximum score is then 32.
- **FR-10** Color the score green from `score_good` (90 by default) and red below it. The panel and the list badge use the same rule.

| Check | Points | Good | Could improve |
|---|---:|---|---|
| Keyword in title | 15 | Full phrase | All words, not together |
| Keyword near title start | 5 | At most 2 words before it | Later in the title |
| Keyword in meta description | 10 | Full phrase | All words, not together |
| Keyword in slug | 10 | Full phrase | All words, not together |
| Keyword in first 100 words | 10 | Full phrase | All words, not together |
| Keyword in an H2, H3 or H4 | 8 | Full phrase | All words, not together |
| Keyword use in content | 5 | 2 or more times | Once |
| Keyword is unique | 5 | No competing page | Only in other titles |
| Title length | 5 | 50 to 65 characters | 30 to 70 |
| Meta description length | 7 | 110 to 160 characters | 70 to 180 |
| Content length | 8 | 600 words or more | 300 to 599 |
| Internal links | 7 | 2 or more | 1 |
| Images and alt text | 5 | All images have alt text | Some alt text is missing |
| **Total** | **100** | | |

These are the points of ruleset 1, the default. Ruleset 2 also scores subheading order, long sections, keyword in alt text, link texts and repeated phrases. `resources/checks.json` holds the points and limits of both.

Keyword use gets 0 points as over-repetition when the phrase appears more than 3 times **and** its words make up more than 4% of the content.

A link is internal when it is relative, or when its host matches `APP_URL` with or without `www`. Phone, email and `#` links do not count.

### 4.3 Google preview

- **FR-11** Show the URL path, title and description as a search result.
- **FR-12** Offer mobile and desktop views.
- **FR-13** Shorten the title by its pixel width: 580 px on desktop, 640 px across two lines on mobile.
- **FR-14** Shorten the description at about 158 characters on desktop and 120 on mobile.
- **FR-15** Use right-to-left layout for Arabic, Persian, Urdu and Hebrew.

The preview is an estimate. Google may show a different title or description.

### 4.4 Arabic-aware matching

- **FR-16** Compare text after normalization, using the same rules in PHP and JavaScript.

| Rule | Example |
|---|---|
| Unify alef forms | أ إ آ ٱ → ا |
| Unify final letters | ة → ه, ى → ي |
| Unify hamza carriers | ؤ → و, ئ → ي |
| Remove tashkeel and tatweel | غسّالات → غسالات |
| Convert Arabic numerals | ٢٤ → 24 |
| Remove "ال" and its joined forms | الغسالات, بالغسالات, للغسالات → غسالات |
| Ignore common short words | في، من، على، عن، إلى / the, in, of, for |
| Ignore case and punctuation | Washing-Machine → washing machine |

"ال" is removed only when at least 3 letters remain, so short words such as "والد" stay unchanged.

Word order matters. Singular and plural forms, and synonyms, are treated as different words.

### 4.5 Duplicate keyword warning

- **FR-17** Search the models listed in `seo-panel.sources` about 500 ms after the keyword changes.
- **FR-18** Report three kinds of conflict: same focus keyword, matching service page, and keyword in another title.
- **FR-19** Exclude the article being edited, and pages that do not match the source's `where` conditions.
- **FR-20** Show up to 5 results with links, strongest first. The warning does not block saving.

### 4.6 Page settings, head tags and redirects (optional)

- **FR-28** With `meta` on, let the writer set an SEO title, canonical URL and noindex per language. The score and preview use the SEO title when there is one.
- **FR-29** Accept only full `http` or `https` canonical URLs. Show an error for others and do not save them.
- **FR-30** Warn the writer when noindex is on.
- **FR-31** When `meta` is off, never overwrite saved page settings.
- **FR-32** `<x-seo-head />` prints title, description, robots, canonical, hreflang, `x-default`, Open Graph and Twitter card tags, with all values escaped.
- **FR-33** Print hreflang only when at least two languages have a public address. Leave it out for noindex pages and pages with a canonical to another address, in both languages.
- **FR-34** With `redirects` on, save a 301 from the old address to the new one when the slug of a public page changes, for each language.
- **FR-35** Redirect only `GET` and `HEAD` requests that end in 404 or 410. Keep the query string.
- **FR-36** Create no redirect chains or loops. A page that takes over an old address wins, and deleting a page removes the redirects to it.

### 4.7 Newer checks and panel controls

- **FR-37** In ruleset 1 the newer checks are tips and never change the score. Changing the ruleset is the app's decision.
- **FR-38** `seo-panel:rescore --ruleset=2` lists published pages that would fall below `score_required`, and saves nothing.
- **FR-39** JavaScript and PHP give the same result for the same page in both rulesets.
- **FR-40** Readability has its own score. It is empty below 50 words.

| Newer check | Good | Could improve |
|---|---|---|
| Subheadings | In order, no H1 in the content | A level is skipped |
| Longest section | Up to 300 words | Up to 400 |
| Keyword in alt text | Full phrase | All words, not together |
| Link texts | None vague or empty | One |
| Repeated 5-word phrase | Fewer than 3 times | 3 times |
| Link to another site, price | Found (always a tip) | Not found |
| Sentences over 25 words | Up to 25% | Up to 40% |
| Longest paragraph | Up to 150 words | Up to 200 |
| Sentences with linking words | 20% or more | 10% or more |

- **FR-41** A click on a problem selects the place in TinyMCE or focuses the field. Other editors can handle the `seo-panel:locate` event.
- **FR-42** Link suggestions leave out the page itself, linked pages, unpublished pages, headings and text that is already a link.
- **FR-43** AI suggestions never change the form by themselves, are limited per user and minute, and send nothing while `ai.enabled` is off.

### 4.8 Site and admin tools

- **FR-44** Send `SeoSlugChanged` once per language when the slug of a public page changes, also when `redirects` is off.
- **FR-45** `<x-seo-schema>` uses only text found on the page or in the config.
- **FR-46** The 404 log stores the path without its query, counts repeated visits, and keeps at most `not_found.max` rows.
- **FR-47** Every request of an admin screen checks the `seo-panel` gate.
- **FR-48** The bulk editor saves one page at a time, and undoes a change that takes a published page below `score_required`.
- **FR-49** A failed Search Console run keeps the earlier numbers.

### 4.9 Many tables

- **FR-50** Read every source with its own columns: `ar_title`, `title_ar`, plain or JSON. `content` can name several.
- **FR-51** Use the table's own SEO title when it is filled. A title set in the panel wins over it.
- **FR-52** A model's `seoUrl($locale)` replaces the `url` pattern everywhere. Its relations are loaded together.
- **FR-53** `seo-panel:scan` prints settings and changes no file and no data. It leaves out tables without a page.

### 4.10 Words, redirects and upkeep

- **FR-54** Compare the focus keyword by word form. Count keyword stuffing and find duplicates with the exact words only, so word forms never lower a score.
- **FR-55** Synonyms count everywhere except in the title and the URL. Words shared by two phrases are counted once.
- **FR-56** The redirect screen accepts only addresses of this site, makes no chains or loops, and takes at most 2,000 pasted lines. Lines it cannot use stay in the box.
- **FR-57** A deleted public page is listed once per language until it is redirected, removed, restored, or its address is used again. A full 404 log removes ordinary rows first.
- **FR-58** A page is stale when it is marked important and its title, description and content are unchanged for `stale_after_months`. View counters and other columns do not count as a change.

### 4.11 Switch

- **FR-59** Only a user with the role in `switch_role` sees the switch. Every press checks the role again on the server.
- **FR-60** While it is off, hide the panel and the badge, and pause every rule that depends on the score. Keep saved values, and change nothing on the public site.
- **FR-61** The panel is on until someone switches it off, also before the migration has run.

## 5. Data model

The package creates seven tables and does not change the app's tables.

### `seo_focus_keywords`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint | Primary key |
| `model_type` | string(191) | Morph class |
| `model_id` | string(36) | Integer, UUID or ULID |
| `locale` | string(10) | `ar`, `en`, ... |
| `keyword` | string(120) | As typed |
| `keyword_key` | string(120) | Normalized copy used for matching |
| `secondary` | json, nullable | List of secondary keywords |
| `synonyms` | json, nullable | Other words for the keyword |
| `important` | boolean | Marked by the writer |
| `created_at`, `updated_at` | timestamp | |

Indexes:
- Unique: `model_type`, `model_id`, `locale`
- Index: `keyword_key`, `locale`

### `seo_meta`

`model_type`, `model_id`, `locale`, `title` (255), `canonical` (text), `noindex`, `nofollow` (boolean), `og_title` (255), `og_description`, `og_image` (text) and timestamps. Unique on model and `locale`. A row exists only when something is set.

### `seo_redirects`

`from_path`, `to_path` and their SHA-256 hashes `from_hash` (unique) and `to_hash` (index), and timestamps. Lookups use the hashes, because some database collations treat similar Arabic letters as equal.

### `seo_scores`

`model_type`, `model_id`, `locale`, `score`, `readability`, `ruleset`, `issues` (json), `content_hash`, `content_changed_at` and timestamps. Unique on model and `locale`. The dashboard ignores rows of another ruleset.

### `seo_not_found`

`path_hash` (unique), `path`, `hits`, `referer` (without its query), `last_seen_at` and `title` (only for deleted pages).

### `seo_search_stats`

`path_hash` (unique), `path`, `clicks`, `impressions`, `position`, `queries` (json) and timestamps. Replaced by every import.

### `seo_settings`

`name` (primary key), `value` and timestamps. Holds `panel`: `on` or `off`.

There are no foreign keys, because some tables are polymorphic. Deleting rows with a direct database query skips the cleanup in FR-4.

## 6. Public API

| Item | Use |
|---|---|
| `<x-seo-score :model="$article" locale="ar" />` | Score badge for lists |
| `seoScore($locale)` | The form's score, calculated on the server |
| `validateSeoScore($min, $locales)` | Stop a save when the score is too low |
| `$model->seoScore($locale)`, `$model->lowSeoScores($min, $locales)` | Check a saved page, for example before publishing from a list |
| `HasFocusKeywords` | Trait for the content model |
| `$model->focusKeyword($locale)` | Read a saved keyword |
| `$model->secondaryKeywords($locale)` | Read the saved secondary keywords |
| `$model->setFocusKeyword($locale, $keyword, $secondary)` | Save or clear keywords. Leave out `$secondary` to keep the saved list |
| `HasSeoMeta` | Trait for page settings and redirects |
| `$model->seoMetaFor($locale)` | Read the saved page settings |
| `$model->setSeoMeta($locale, $values)` | Save the page settings. Keys you leave out are emptied |
| `<x-seo-head :model="$article" />` | Head tags for the public layout |
| `<x-seo-schema :model="$article" :types="['faq']" />` | Structured data |
| `<x-seo-sitemap-images>`, `Sitemap::includes()`, `Sitemap::images()` | Parts for the app's sitemap |
| `$model->storeSeoScores()` | Calculate and store the scores |
| `<livewire:seo-panel.dashboard />`, `bulk-editor`, `not-found`, `orphans`, `redirects` | Admin screens |
| `<livewire:seo-panel.switch />`, `SeoPanel::enabled()` | Turn the panel on and off, and read the state |
| `SeoSlugChanged`, `SeoPageDeleted`, `RedirectRequested` | Events for the app's own redirects |
| `seo-panel:scan`, `seo-panel:rescore`, `seo-panel:search-console` | Commands |
| `seoUrl($locale)` on a model, `seoPanelFields()` on a form | Optional methods the app can add |
| `Contracts\WritingAssistant`, `Contracts\SearchConsole` | Bind your own class to use another service |
| `WithSeoPanel` | Trait for the Livewire component |
| `loadFocusKeywords($model)` | Call in `mount()` on the edit page |
| `saveFocusKeywords($model)` | Call after the model is saved |
| `<x-seo-panel locale="ar" />` | The panel. Optional: `:fields`, `path` |

`WithSeoPanel` adds the public properties `focusKeywords`, `secondaryKeywords`, `seoMeta`, `seoPanelType` and `seoPanelId`, and the methods `keywordConflicts`, `secondaryConflicts`, `seoPanelFields`, `linkSuggestions`, `suggestWithAi`, `seoScore`, `validateSeoScore` and `mountWithSeoPanel`. The host component must not use these names for anything else.

## 7. Configuration

File: `config/seo-panel.php`

| Key | Purpose |
|---|---|
| `locales` | Content languages, for example `['ar', 'en']` |
| `max_secondary` | Secondary keywords allowed. `0` hides the field |
| `max_synonyms` | Synonyms allowed. `0` hides the field |
| `stale_after_months` | When an important page counts as not updated. Default 6 |
| `fields` | Livewire property names. `{locale}` is replaced with the language |
| `preview_path` | URL path shown before the slug, per language |
| `sources` | Content models for the duplicate check, head tags and redirects |
| `score_good`, `score_required` | Green limit, and the minimum for `validateSeoScore()`. Both 90 by default |
| `meta` | Show the page settings. Default `false` |
| `switch_role` | Role that can turn the panel on and off. Default `admin` |
| `ruleset` | `1` (default) or `2` |
| `bulk_enforces_score` | Protect published pages in the bulk editor. Default `true` |
| `not_found`, `business`, `ai`, `search_console` | Settings of the optional tools |
| `redirects` | Redirect after slug changes. Default `false` |
| `head` | Site name, title suffix, default image and language settings |

Each source supports `model`, `title`, `slug`, `where`, `match` (`contains` or `exact`), `url`, `label`, `description`, `content`, `image`, `type`, `schema`, `edit`, `seo_title` and `with`. JSON columns from `spatie/laravel-translatable` are read automatically.

Publish tags: `seo-panel-config`, `seo-panel-lang`, `seo-panel-views`.

## 8. Non-functional requirements

**Performance**
- Scoring runs in the browser and sends no request.
- The CSS and JavaScript total about 27 KB before compression and are included once per page.
- Each duplicate search reads the key, title and slug of every row that matches the source's conditions. This suits sites with hundreds or a few thousand pages. Larger sites need an indexed search.

**Security**
- `seoPanelType` and `seoPanelId` are locked, so the browser cannot change them.
- Titles and keywords are shown as text, not HTML.
- The AI key and the Google key file stay on the server and are never sent to the browser.
- `keywordConflicts`, `secondaryConflicts` and `linkSuggestions` return the titles and URLs of matching pages to anyone who can open the editor. Use `where` to leave out private content.

**Accessibility**
- The keyword field has a label, and every control works with the keyboard.
- Each check has a text status as well as a color and icon.

**Compatibility**
- CSS classes start with `seo-panel`, and the Alpine component is named `ashrafSeoPanel`, to avoid clashes with the host app.
- The panel works after `wire:navigate`.
- The interface is available in Arabic and English and follows the app's language.

## 9. Package structure

```text
config/seo-panel.php                 Settings
database/migrations/                 The package tables
dist/seo-panel.js                    Compiled script used by the panel
resources/css/seo-panel.css          Styles
resources/js/                        Script source: normalize, analyze, ui, editor, panel
resources/checks.json                Points, limits and word lists for PHP and JavaScript
resources/lang/{ar,en}/panel.php     Texts
resources/views/components/          Panel markup
src/Concerns/HasFocusKeywords.php    Model trait
src/Concerns/HasSeoMeta.php          Page settings and redirects trait
src/Http/Middleware/                 Redirects and log for missing pages
src/Livewire/                        Livewire trait and the admin screens
src/Console/, src/Events/            Commands and events
src/Contracts/, src/Services/        AI and Search Console
src/Models/                          Keyword, page settings and redirect records
src/Support/ConflictFinder.php       Duplicate search
src/Support/HeadTags.php             Values for the head tags
src/Support/Source.php               Reads titles, slugs and addresses
src/Support/KeywordNormalizer.php    Arabic and English normalization
src/SeoPanelServiceProvider.php      Registration
tests/                               PHP and JavaScript tests
```

## 10. Acceptance criteria

The package is ready to use in an app when:

- [ ] `composer require` and `php artisan migrate` finish without errors.
- [ ] The panel appears on the create and edit pages for every configured language.
- [ ] The score changes while typing in the title, description and content editor.
- [ ] A saved keyword appears again when the article is reopened.
- [ ] Clearing the keyword and saving removes it.
- [ ] "تصليح الغسالات بالكويت" and "تصليح غسالات في الكويت" are reported as duplicates.
- [ ] The article being edited is not reported as its own duplicate.
- [ ] Unpublished articles are not reported.
- [ ] Secondary keywords are saved, reloaded, and do not change the score.
- [ ] With `<x-seo-head />`, each public page has exactly one title, description and canonical tag.
- [ ] Changing a published slug sends the old address to the new one with a 301.
- [ ] A noindex page prints `noindex` and is left out of the app's sitemap.
- [ ] The preview reads right to left for Arabic and fits a phone screen.
- [ ] `composer test` and `npm test` pass.

## 11. Known limits

- Models with `seoUrl()` send no `SeoSlugChanged`, because their old address is not known.
- Bulk updates with the query builder skip model events, so they create no redirects.
- The package does not build a sitemap, so the app must leave out noindex pages itself.
- Stored scores change only when a page is saved with the panel or bulk editor, or by `seo-panel:rescore`. Schedule it daily.
- Link suggestions and the orphan report read titles and contents of all public pages. This suits up to a few thousand pages.
- Analysis reads the content field only. Text added by page templates or other fields is not counted.
- The length and repetition limits are writing guidelines, not Google rules.
- Existing articles have no focus keyword until someone adds one. Until then, they are matched by title only.
