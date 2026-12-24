<?php

namespace Ashraf\SeoPanel\Console;

use Ashraf\SeoPanel\Concerns\HasFocusKeywords;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Symfony\Component\Finder\Finder;

/** Reads the models and their tables, and prints the settings. Changes nothing. */
class ScanCommand extends Command
{
    protected $signature = 'seo-panel:scan
        {--path= : Folder of the models. Defaults to app/Models}
        {--namespace=App\Models : Namespace of that folder}';

    protected $description = 'Find the tables that have public pages and print their seo-panel.sources settings';

    private const TITLE = ['title', 'name'];

    private const SEO_TITLE = ['meta_title', 'seo_title'];

    private const DESCRIPTION = ['meta_description', 'seo_description', 'summary', 'excerpt'];

    private const CONTENT = ['intro', 'main_content', 'content', 'body', 'details', 'unique_local_content', 'local_problem', 'local_solution'];

    private const IMAGE = ['featured_image', 'cover_image', 'image', 'image_url', 'cover'];

    public function handle(): int
    {
        $path = $this->option('path') ?: app_path('Models');
        if (! is_dir($path)) {
            $this->error("Folder not found: {$path}");

            return self::FAILURE;
        }

        $known = array_map(fn ($config) => ltrim($config['model'], '\\'), config('seo-panel.sources', []));
        $entries = $notes = $skipped = $ready = [];

        foreach (Finder::create()->files()->name('*.php')->in($path)->sortByName() as $file) {
            $class = trim($this->option('namespace'), '\\').'\\'.str_replace(['/', '.php'], ['\\', ''], $file->getRelativePathname());
            if (! class_exists($class) || ! is_subclass_of($class, Model::class) || (new \ReflectionClass($class))->isAbstract()) {
                continue;
            }
            if (in_array($class, $known, true)) {
                $ready[] = class_basename($class);

                continue;
            }

            $model = new $class;
            $schema = $model->getConnection()->getSchemaBuilder();
            $columns = $schema->hasTable($model->getTable()) ? $schema->getColumnListing($model->getTable()) : [];
            $entry = $this->entry($model, $columns);

            if ($entry === null) {
                $skipped[] = class_basename($class);

                continue;
            }

            $entries[$class] = $entry;
            $todo = [];
            if (! in_array(HasFocusKeywords::class, class_uses_recursive($class), true)) {
                $todo[] = 'add the trait HasFocusKeywords';
            }
            if (! isset($entry['url']) && ! method_exists($class, 'seoUrl')) {
                $method = "add public function seoUrl(string \$locale): ?string to the model";
                $joins = count(preg_grep('/_id$/', $columns)) > 1;
                $todo[] = match (true) {
                    ! isset($entry['slug']) => $method.', because the table has no slug',
                    $joins => "add 'url' with {slug}, or, when the address comes from two other tables, {$method}",
                    default => "add 'url', e.g. '/{locale}/".Str::plural(Str::kebab(class_basename($class)))."/{slug}'",
                };
            }
            if (method_exists($class, 'seoUrl') && ! isset($entry['with'])) {
                $todo[] = "seoUrl() builds the address: add 'with' => ['relation'] if it reads other tables";
            }
            if (! isset($entry['where']) && array_intersect(['status', 'published_at'], $columns)) {
                $todo[] = "add 'where', e.g. ['status' => 'published'], or drafts count as public pages";
            }
            if ($todo) {
                $notes[] = '  '.class_basename($class).': '.implode('; ', $todo);
            }
        }

        if ($entries) {
            $this->line("'sources' => [");
            foreach ($entries as $class => $entry) {
                $this->line("    [\n        'model' => \\{$class}::class,");
                foreach ($entry as $key => $value) {
                    $this->line("        '{$key}' => ".$this->php($value).',');
                }
                $this->line('    ],');
            }
            $this->line("],\n");
        }

        $this->line($entries ? 'Copy the entries into sources in config/seo-panel.php and check them.' : 'No new tables with pages found.');
        if ($notes) {
            $this->line("Still to do:\n".implode("\n", $notes));
        }
        if ($ready) {
            $this->line('Already set up: '.implode(', ', $ready));
        }
        if ($skipped) {
            $this->line('Skipped, no page of their own: '.implode(', ', $skipped));
        }

        return self::SUCCESS;
    }

    private function entry(Model $model, array $columns): ?array
    {
        $one = function (array $names) use ($columns): ?string {
            foreach ($names as $name) {
                if ($column = $this->find($name, $columns)) {
                    return $column;
                }
            }

            return null;
        };

        $slug = $one(['slug']);
        $title = $one(self::TITLE);
        $seoTitle = $one(self::SEO_TITLE);
        $content = array_values(array_filter(array_map(fn ($name) => $this->find($name, $columns), self::CONTENT))) ?: array_filter([$one(['description'])]);

        // A name alone (users, settings, reviews) is not a page
        if ($title === null || ($slug === null && $seoTitle === null && ! method_exists($model, 'seoUrl'))) {
            return null;
        }

        return array_filter([
            'title' => $title,
            'slug' => $slug,
            'seo_title' => $seoTitle,
            'description' => $one(self::DESCRIPTION),
            'content' => count($content) === 1 ? $content[0] : $content,
            'image' => $one(self::IMAGE),
            'where' => $this->where($model, $columns),
            'url' => $slug !== null && ! method_exists($model, 'seoUrl') ? $this->url($model) : null,
        ]);
    }

    /** ar_title, title_ar, or one title column (plain or JSON). */
    private function find(string $name, array $columns): ?string
    {
        $locale = config('seo-panel.locales.0', 'ar');

        return match (true) {
            in_array("{$locale}_{$name}", $columns, true) => "{locale}_{$name}",
            in_array("{$name}_{$locale}", $columns, true) => "{$name}_{locale}",
            in_array($name, $columns, true) => $name,
            default => null,
        };
    }

    private function where(Model $model, array $columns): array
    {
        foreach (['is_published', 'is_active', 'published', 'active'] as $column) {
            if (in_array($column, $columns, true)) {
                return [$column => true];
            }
        }

        if (in_array('status', $columns, true)) {
            $used = $model->newQueryWithoutScopes()->toBase()->distinct()->limit(20)->pluck('status')->all();
            $default = collect($model->getConnection()->getSchemaBuilder()->getColumns($model->getTable()))->firstWhere('name', 'status')['default'] ?? '';
            foreach (['published', 'active', 'live'] as $status) {
                if (in_array($status, $used, true) || trim((string) $default, "'\"") === $status) {
                    return ['status' => $status];
                }
            }
        }

        return [];
    }

    /** From a public route such as /blog/{post} or /ar/blog/{slug}. */
    private function url(Model $model): string|array|null
    {
        $names = [Str::snake(class_basename($model)), Str::camel(class_basename($model))];
        $locales = config('seo-panel.locales', []);
        $found = [];

        foreach (Route::getRoutes()->getRoutesByMethod()['GET'] ?? [] as $route) {
            $uri = $route->uri();
            if (! preg_match('#^((?:[^{}]*/)?(?:\{locale\??\}/)?[^{}]*)\{(\w+)(?::\w+)?\??\}$#u', $uri, $m) || preg_match('#(^|/)(admin|api|dashboard|livewire)(/|$)#', $uri)) {
                continue;
            }
            $folder = basename(rtrim($m[1], '/'));
            if (! in_array($m[2], $names, true) && ! ($m[2] === 'slug' && $folder === str_replace('_', '-', $model->getTable()))) {
                continue;
            }
            $pattern = '/'.str_replace('{locale?}', '{locale}', $m[1]).'{slug}';
            $first = explode('/', ltrim($pattern, '/'))[0];
            $found[in_array($first, $locales, true) ? $first : '*'] ??= $pattern;
        }

        if (! $found || str_contains($found['*'] ?? '', '{locale}') || count($locales) < 2) {
            return $found['*'] ?? array_values($found)[0] ?? null;
        }

        // Languages without their own prefix use the plain address
        return count($found) === 1 && isset($found['*']) ? $found['*'] : array_filter(array_combine($locales, array_map(fn ($locale) => $found[$locale] ?? $found['*'] ?? null, $locales)));
    }

    private function php(mixed $value): string
    {
        if (! is_array($value)) {
            return is_bool($value) ? ($value ? 'true' : 'false') : var_export($value, true);
        }

        return '['.implode(', ', array_map(fn ($key, $item) => (is_int($key) ? '' : var_export($key, true).' => ').$this->php($item), array_keys($value), $value)).']';
    }
}
