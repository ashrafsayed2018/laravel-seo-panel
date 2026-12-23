# Changelog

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
