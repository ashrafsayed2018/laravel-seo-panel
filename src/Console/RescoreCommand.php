<?php

namespace Ashraf\SeoPanel\Console;

use Ashraf\SeoPanel\Support\Checks;
use Ashraf\SeoPanel\Support\SeoScore;
use Ashraf\SeoPanel\Support\Source;
use Illuminate\Console\Command;

class RescoreCommand extends Command
{
    protected $signature = 'seo-panel:rescore
        {--ruleset= : Try another ruleset without saving. Defaults to seo-panel.ruleset}
        {--dry-run : Only report, save nothing}';

    protected $description = 'Score every page again and report published pages that would fall below the required score';

    public function handle(): int
    {
        $current = (int) config('seo-panel.ruleset', 1);
        $ruleset = (int) ($this->option('ruleset') ?? $current);

        if (! isset(Checks::rulesets()[$ruleset], Checks::rulesets()[$current])) {
            $this->error('Unknown ruleset. Available: '.implode(', ', array_keys(Checks::rulesets())));

            return self::FAILURE;
        }

        // Scores of a ruleset that is not in use would be wrong in lists, so trying one saves nothing
        $save = ! $this->option('dry-run') && $ruleset === $current;
        $required = (int) config('seo-panel.score_required', 90);
        $pages = 0;
        $drops = [];

        foreach (config('seo-panel.sources', []) as $config) {
            $source = new Source($config);
            $class = $config['model'];

            if (! method_exists($class, 'storeSeoScores')) {
                continue;
            }

            $with = array_filter(['focusKeywords', 'seoMeta'], fn ($relation) => method_exists($class, $relation));

            $class::query()->with([...$with, ...($config['with'] ?? [])])->chunkById(100, function ($models) use ($source, $current, $ruleset, $required, $save, &$pages, &$drops) {
                foreach ($models as $model) {
                    $pages++;
                    $public = $source->isPublic($model->getAttributes());

                    foreach (config('seo-panel.locales', []) as $locale) {
                        $input = SeoScore::input($model, $locale);
                        $new = SeoScore::analyze($input, $ruleset);
                        $before = $ruleset === $current ? $new : SeoScore::analyze($input, $current);

                        if ($public && $before['score'] >= $required && $new['score'] < $required) {
                            $drops[$model::class.$model->getKey()][] = [$source->value($model->getAttributes(), 'title', $locale), $locale, $before['score'], $new['score']];
                        }

                        if ($save) {
                            $model->storeSeoScore($locale, $new, $ruleset, $input);
                        }
                    }
                }
            });
        }

        $this->info("Scored {$pages} pages with ruleset {$ruleset}.".($save ? '' : ' Nothing was saved.'));

        if ($ruleset !== $current) {
            $count = count($drops);
            $this->line($count.' published '.($count === 1 ? 'page' : 'pages')." would fall below {$required}.");
            foreach (array_merge([], ...array_values($drops)) as [$title, $locale, $before, $after]) {
                $this->line("  {$title} ({$locale}): {$before} -> {$after}");
            }
        }

        return self::SUCCESS;
    }
}
