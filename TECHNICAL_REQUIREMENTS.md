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

**Optional, off by default:** SEO title, canonical and noindex per page, head tags, and redirects after a slug change.

**Out of scope:** sitemaps, schema markup, rank tracking, AI writing, WordPress, and forms that do not use Livewire.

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
| Laravel 12 + Livewire 4.4, PHP 8.3, MariaDB 10.11 | Tested in Chromium |
| Laravel 11 and 13 | Allowed by `composer.json`, not tested |
| MySQL | Not tested |
| Firefox and Safari | Not tested |
| Installation with `composer require` | Not tested |

## 3. What the host app must provide

1. An Eloquent model for the content, using the `HasFocusKeywords` trait. Integer, UUID and ULID keys are supported.
2. Livewire create and edit components using the `WithSeoPanel` trait.
3. Livewire properties for the title, slug, meta description and content.
4. A text editor that updates its Livewire property while the writer types, for example with `@entangle`.
5. Authorization on the create and edit pages. The package adds no routes and no access rules of its own. It adds one global middleware, which does nothing unless redirects are on and a page is missing.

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

## 5. Data model

The package creates three tables and does not change the app's tables.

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
| `created_at`, `updated_at` | timestamp | |

Indexes:
- Unique: `model_type`, `model_id`, `locale`
- Index: `keyword_key`, `locale`

### `seo_meta`

`model_type`, `model_id`, `locale`, `title` (255), `canonical` (text), `noindex` (boolean) and timestamps. Unique on model and `locale`. A row exists only when something is set.

### `seo_redirects`

`from_path`, `to_path` and their SHA-256 hashes `from_hash` (unique) and `to_hash` (index), and timestamps. Lookups use the hashes, because some database collations treat similar Arabic letters as equal.

There are no foreign keys, because the first two tables are polymorphic. Deleting rows with a direct database query skips the cleanup in FR-4.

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
| `$model->setSeoMeta($locale, $values)` | Save `title`, `canonical` and `noindex` |
| `<x-seo-head :model="$article" />` | Head tags for the public layout |
| `WithSeoPanel` | Trait for the Livewire component |
| `loadFocusKeywords($model)` | Call in `mount()` on the edit page |
| `saveFocusKeywords($model)` | Call after the model is saved |
| `<x-seo-panel locale="ar" />` | The panel. Optional: `:fields`, `path` |

`WithSeoPanel` adds the public properties `focusKeywords`, `secondaryKeywords`, `seoMeta`, `seoPanelType` and `seoPanelId`, and the methods `keywordConflicts`, `secondaryConflicts` and `mountWithSeoPanel`. The host component must not use these names for anything else.

## 7. Configuration

File: `config/seo-panel.php`

| Key | Purpose |
|---|---|
| `locales` | Content languages, for example `['ar', 'en']` |
| `max_secondary` | Secondary keywords allowed. `0` hides the field |
| `fields` | Livewire property names. `{locale}` is replaced with the language |
| `preview_path` | URL path shown before the slug, per language |
| `sources` | Content models for the duplicate check, head tags and redirects |
| `score_good`, `score_required` | Green limit, and the minimum for `validateSeoScore()`. Both 90 by default |
| `meta` | Show the page settings. Default `false` |
| `redirects` | Redirect after slug changes. Default `false` |
| `head` | Site name, title suffix, default image and language settings |

Each source supports `model`, `title`, `slug`, `where`, `match` (`contains` or `exact`), `url`, `label`, `description`, `content`, `image` and `type`. JSON columns from `spatie/laravel-translatable` are read automatically.

Publish tags: `seo-panel-config`, `seo-panel-lang`, `seo-panel-views`.

## 8. Non-functional requirements

**Performance**
- Scoring runs in the browser and sends no request.
- The CSS and JavaScript total about 11.5 KB before compression and are included once per page.
- Each duplicate search reads the key, title and slug of every row that matches the source's conditions. This suits sites with hundreds or a few thousand pages. Larger sites need an indexed search.

**Security**
- `seoPanelType` and `seoPanelId` are locked, so the browser cannot change them.
- Titles and keywords are shown as text, not HTML.
- `keywordConflicts` and `secondaryConflicts` return the titles and URLs of matching pages to anyone who can open the editor. Use `where` to leave out private content.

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
database/migrations/                 The three package tables
dist/seo-panel.js                    Compiled script used by the panel
resources/css/seo-panel.css          Styles
resources/js/                        Script source: normalize, analyze, panel
resources/lang/{ar,en}/panel.php     Texts
resources/views/components/          Panel markup
src/Concerns/HasFocusKeywords.php    Model trait
src/Concerns/HasSeoMeta.php          Page settings and redirects trait
src/Http/Middleware/                 Redirects for missing pages
src/Livewire/WithSeoPanel.php        Livewire trait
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

- Bulk updates with the query builder skip model events, so they create no redirects.
- The package does not build a sitemap, so the app must leave out noindex pages itself.
- Analysis reads the content field only. Text added by page templates or other fields is not counted.
- The length and repetition limits are writing guidelines, not Google rules.
- Existing articles have no focus keyword until someone adds one. Until then, they are matched by title only.
