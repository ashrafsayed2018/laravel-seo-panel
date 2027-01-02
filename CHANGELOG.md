# Changelog

## 1.8.2 - 2027-01-02

- Fixed: `php artisan migrate` stopped half-way in an app that already has its own `seo_redirects` table. That table is now left alone, also on rollback. Keep `redirects` off in such an app. Nothing changes for apps that already use the package.

## 1.8.1 - 2026-12-28

Run `php artisan seo-panel:rescore` after updating. No score goes down. No migration needed.

- A published page whose URL does not contain the keyword no longer loses points. The panel shows a tip instead, because a published URL should not be changed for a keyword. Drafts, new pages and a URL that was edited in the form are checked as before.
- `'slug_fixed' => true` in a `sources` entry does the same for drafts of that table. Use it when the URL is a name, such as an area.

## 1.8.0 - 2026-12-26

Run `php artisan migrate` after updating.

- `<livewire:seo-panel.switch />`: a button that turns the panel on and off for everyone. Only users with the `admin` role see it and can use it (`switch_role`).
- Off hides the panel and the score badge, and pauses the publish rule, the bulk editor's score rule and AI suggestions. Saved keywords, SEO settings, head tags and redirects are not affected.
- `SeoPanel::enabled()` tells your own code whether the panel is on.

## 1.7.1 - 2026-12-24

Same code as 1.7.0, whose tag pointed at an older commit.

## 1.7.0 - 2026-12-24

Run `php artisan migrate`, then `php artisan seo-panel:rescore`. No score goes down.

- Word forms: غسالة and غسالات, كرسي and كراسي, repair and repairing now count as the same word. The "used too often" check and the duplicate check still compare the exact keyword.
- Synonyms: up to 4 other words for the focus keyword (`max_synonyms`). They count in the description, introduction, subheadings, content and alt texts. The title and URL still need the keyword itself.
- `<livewire:seo-panel.redirects />`: list, search, add and remove redirects, paste many at once, and download them as CSV. For apps that use the package's `redirects`.
- Deleted pages appear first in the 404 screen with their title, ready to redirect. Also sent as the event `SeoPageDeleted`. They leave the list when the page is restored.
- "Important page" checkbox. The dashboard lists important pages whose title, description and text did not change for 6 months (`stale_after_months`).
- Fixed: the readability column of the dashboard was not under its heading in Arabic.

## 1.6.0 - 2026-12-24

For apps with many kinds of pages: services, areas, pillars, clusters, tags, service x area pages.

- Added `php artisan seo-panel:scan`. It finds the tables that have pages, reads their column names, and prints the `sources` settings and what is still missing. It changes nothing.
- Each entry in `sources` is scored with its own columns. Before, every table had to use the names in `fields`.
- `content` can be a list of columns, e.g. `['intro', 'content']`.
- `seo_title` names a SEO title column that your table already has.
- Models can build their own address with `seoUrl($locale)`, for example from a service and an area. Use `with` to load the relations.
- Forms can name their own properties with `seoPanelFields()`. The panel and the server both use it.
- `data-seo-field` marks an editor that has no `wire:model`.
- Fixed: `spatie/laravel-translatable` pages were scored in the language of the admin instead of the language asked for.
- Added `docs/add-to-app.md`: the full steps to add the panel to any app.
- No migration needed.

## 1.5.0 - 2026-12-24

Existing scores do not change: the new checks are tips until you choose `'ruleset' => 2`. Run `php artisan migrate` after updating. If you published the package's views, publish them again.

Panel
- Checks are grouped in sections, each with a "?" that explains why it matters. Clicking a problem goes to its field or its place in TinyMCE.
- Ten new checks: order of subheadings, long sections, paragraphs and sentences, linking words, vague link texts, links to other sites, keyword in alt text, price, and repeated phrases.
- Separate readability score.
- "Find pages to link to" suggests pages whose keyword or title is in the text, and adds the link.
- With `meta`: nofollow, and title, description and image for social sharing with a preview.
- Optional AI suggestions for the title and description (`ai`, off by default). Nothing changes until the writer picks one.

Site
- `SeoSlugChanged` event when the address of a public page changes, for apps with their own redirects.
- `<x-seo-schema>`: FAQ, HowTo, Service and LocalBusiness.
- `Sitemap::includes()`, `Sitemap::images()` and `<x-seo-sitemap-images>` for your own sitemap.
- 404 log (`not_found`, off by default).

Admin screens, closed until you define the `seo-panel` gate
- `seo-panel.dashboard`, `seo-panel.bulk-editor`, `seo-panel.not-found` and `seo-panel.orphans`.

Commands
- `seo-panel:rescore` stores every page's score. `--ruleset=2` shows which published pages would fall below `score_required`, without saving.
- `seo-panel:search-console` saves clicks, impressions and positions for the dashboard.

Fixed
- The duplicate check could use old titles after a page was saved in the same request.
- `head.default_image` and images that start with `/` got a wrong `/storage/` address.

## 1.4.0 - 2026-12-23

All new features are off until you turn them on. See "Page settings, head tags and redirects" in the README.

- Added SEO title, canonical and noindex fields per page and language (`meta`).
- Added `<x-seo-head />`, which prints title, description, robots, canonical, hreflang and social tags.
- Added 301 redirects when a slug changes (`redirects`).
- Added `$model->seoScore($locale)` and `$model->lowSeoScores()` to check a saved page, for example before publishing it from a list.
- The SEO title, when there is one, is also used by `<x-seo-score>`, `seoScore()` and `validateSeoScore()`.
- Run `php artisan migrate` after updating.

## 1.3.0 - 2026-12-23

- Added `validateSeoScore()` to stop a save until every language reaches `score_required` (90 by default). The score is calculated again on the server by the new `SeoScore` class, so it cannot be skipped from the browser. The message appears under the panel.
- Added `seoScore($locale)` to read the form's current score in PHP.
- PHP and JavaScript scoring are tested against the same cases (`tests/fixtures/score-cases.json`).
- No migration needed. Nothing changes until you call `validateSeoScore()`.

## 1.2.4 - 2026-12-23

- The editor panel's score uses the same two colours as the list badge: green from `score_good` (90 by default) upwards, red below. Before, it was green from 80, amber from 50.

## 1.2.3 - 2026-12-23

- `<x-seo-score>` uses two colours: green from 90% upwards, red below. Change the limit with the new `score_good` setting. The editor panel keeps its three colours.

## 1.2.2 - 2026-12-23

- `<x-seo-score>` scores pages without a focus keyword too, like the panel does (the keyword checks are skipped), and marks them with `!`. Before, they showed `–`.

## 1.2.1 - 2026-12-23

- `<x-seo-score>` shows the score as a percentage, e.g. `72%`.

## 1.2.0 - 2026-12-23

- Added `<x-seo-score :model="$article" locale="ar" />`: the editor's score next to each title in a list, calculated by the same code. Pages without a focus keyword show `–`.
- The duplicate check reads each source table once per request or queue job, so a list of many articles stays fast.
- No migration needed.

## 1.1.0 - 2026-12-23

- Added up to 4 secondary keywords per article and language, with their own checks and a warning when another page already owns the keyword. They do not change the score.
- Added `secondaryKeywords()` and an optional third argument to `setFocusKeyword()`.
- Added the `max_secondary` setting.
- Run `php artisan migrate` after updating.

## 1.0.0 - 2026-12-23

- First release.
