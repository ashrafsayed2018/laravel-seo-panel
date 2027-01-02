# Add the SEO panel to an app

Steps for a developer or an AI coding assistant working inside a Laravel app. Do them in order. Stop and ask the owner where it says so.

## 1. Check first

- The app needs PHP 8.2+, Laravel 11 to 13, and Livewire 3.5+ or 4. If the admin forms use something else (Filament, Inertia, plain controllers, Next.js, WordPress), stop: the panel does not work there.
- Run `git status`. If there are uncommitted changes, or the branch is behind its remote, stop and ask.
- Create a new branch. Never work on the branch that deploys the site.
- Search the app for its own focus keywords, SEO audit, redirects, 404 log and head tags. Do not build a second one. If the app already has keywords and an audit, ask the owner whether the panel is wanted at all.

## 2. Install

Add the repository to `composer.json` (see the README), then:

```bash
composer require ashraf/laravel-seo-panel:^1.8
php artisan vendor:publish --tag=seo-panel-config
php artisan migrate
```

The package adds only new tables that start with `seo_`. An existing `seo_redirects` table is left alone (from 1.8.2): keep `redirects` off there. If the app already has a table with one of the other names, stop and ask before migrating.

## 3. Find the tables

```bash
php artisan seo-panel:scan
```

Run it with a database that has real content, so it can see which status means "published". Then for every entry:

- Compare each column with the public page: `content` must list the columns the visitor reads.
- Compare `where` with the public controller or scope. A draft must never count as public.
- Compare `url` with the route and open one real page of each language.
- Leave out tables whose pages are `noindex` or have no page of their own: galleries, reviews, contacts, settings, users.

Copy the checked entries into `sources` in `config/seo-panel.php`, and add `edit`, e.g. `'/admin/pillars/{id}/edit'`.

## 4. Models

Add `use \Ashraf\SeoPanel\Concerns\HasFocusKeywords;` to each model in `sources`.

If the address comes from other tables (service x area), add `public function seoUrl(string $locale): ?string` to the model and `'with' => ['service', 'location']` to its entry. Return `null` when a part is missing.

## 5. Forms

For the create and edit form of each model:

1. `use \Ashraf\SeoPanel\Livewire\WithSeoPanel;`
2. At the end of `mount()`, for an existing record: `$this->loadFocusKeywords($record);`
3. In `save()`, after the record and its relations are saved and before the redirect: `$this->saveFocusKeywords($record);`
4. Name the form's **own properties**, which often differ from the columns:

```php
public function seoPanelFields(): array
{
    return [
        'title' => 'title_{locale}',
        'slug' => 'slug_{locale}',
        'seo_title' => 'meta_title_{locale}',        // leave out what the form does not have
        'description' => 'meta_desc_{locale}',
        'content' => ['intro_{locale}', 'content_{locale}'],
    ];
}
```

5. In the view, inside the form and above the save button: `<x-seo-panel locale="ar" />` and `<x-seo-panel locale="en" />`. With language tabs, put each panel in its tab.
6. An editor without `wire:model` needs `data-seo-field="content_ar"` on its textarea.

When all forms extend one base class, do this once there, and only for models in `sources`.

A property set only by JavaScript must reach Livewire while the writer types (`$wire.set('content_ar', html, false)`), or the content checks stay old.

If a form keeps changes as a draft copy, call `saveFocusKeywords()` where the draft is applied to the live record.

Put `<livewire:seo-panel.switch />` on the admin's settings page. Only users with the role `admin` see it. If the app uses another role name, set `switch_role`.

## 6. TinyMCE

Set `convert_urls: false` in `tinymce.init()`. Otherwise a link to `/ar/blog/x` can be saved as `../../../blog/x`.

## 7. Leave these off unless the owner asks

`meta`, `redirects`, `not_found`, `ai`, `ruleset` 2, `<x-seo-head />`, and the 90% publish rule (`validateSeoScore()`). With the publish rule on, no existing page without a focus keyword can be saved as published.

## 8. Test before finishing

- `php artisan seo-panel:rescore` ends without an error.
- Open the create and edit form of **every** model in `sources`, in both languages: the panel shows, the score changes while typing in each text field, and a saved keyword is still there after reopening.
- Save a page without touching it: no column of the record changed.
- The app's own tests give the same result as before.

Then show the owner the list of changed files and what was tested. Do not merge or push to the live branch without a clear yes. After deployment, run `php artisan migrate --force` and `php artisan seo-panel:rescore` on the server.
