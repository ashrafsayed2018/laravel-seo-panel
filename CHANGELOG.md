# Changelog

## 1.1.0 - 2026-12-23

- Added up to 4 secondary keywords per article and language, with their own checks and a warning when another page already owns the keyword. They do not change the score.
- Added `secondaryKeywords()` and an optional third argument to `setFocusKeyword()`.
- Added the `max_secondary` setting.
- Run `php artisan migrate` after updating.

## 1.0.0 - 2026-12-23

- First release.
