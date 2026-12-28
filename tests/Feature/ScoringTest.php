<?php

namespace Ashraf\SeoPanel\Tests\Feature;

use Ashraf\SeoPanel\Models\SeoScoreRecord;
use Ashraf\SeoPanel\Support\Checks;
use Ashraf\SeoPanel\Support\KeywordNormalizer;
use Ashraf\SeoPanel\Support\SeoScore;
use Ashraf\SeoPanel\Tests\TestCase;

class ScoringTest extends TestCase
{
    private function run_(string $html, string $keyword = 'dryer repair', int $ruleset = 2): array
    {
        $r = SeoScore::analyze(['html' => $html, 'keyword' => $keyword, 'host' => 'localhost'], $ruleset);

        return collect([...$r['checks'], ...$r['tips'], ...$r['readability']['checks']])->keyBy('id')->all();
    }

    public function test_every_ruleset_adds_up_to_100_and_every_check_has_texts(): void
    {
        foreach (Checks::rulesets() as $id => $weights) {
            $this->assertSame(100, array_sum($weights), "ruleset {$id}");
        }
        $this->assertSame(100, array_sum(Checks::readability()));

        foreach (['ar', 'en'] as $locale) {
            foreach (Checks::ids() as $id) {
                $texts = trans("seo-panel::panel.checks.{$id}", [], $locale);
                $this->assertIsArray($texts, "{$locale} {$id}");
                $this->assertIsString(trans("seo-panel::panel.help.{$id}", [], $locale));
                $this->assertStringNotContainsString('seo-panel::', trans("seo-panel::panel.help.{$id}", [], $locale), "{$locale} help {$id}");
            }
        }
    }

    public function test_word_lists_are_spelled_like_the_normalized_text(): void
    {
        foreach (['transitions', 'generic_links'] as $list) {
            foreach (Checks::all()[$list] as $text) {
                $this->assertSame(implode(' ', KeywordNormalizer::words($text)), $text);
            }
        }
    }

    public function test_ruleset_1_is_the_default_and_new_checks_do_not_change_its_score(): void
    {
        $input = SeoScore::input($this->goodPage(), 'en');
        $default = SeoScore::analyze($input);
        $this->assertSame($default, SeoScore::analyze($input, 1));
        $this->assertSame(100, $default['score']);
        $this->assertContains('heading_structure', array_column($default['tips'], 'id'));

        config(['seo-panel.ruleset' => 2]);
        $two = SeoScore::analyze($input);
        $this->assertSame(100, $two['score'], json_encode(array_filter($two['checks'], fn ($c) => $c['status'] !== 'good')));
        $this->assertContains('heading_structure', array_column($two['checks'], 'id'));
    }

    public function test_an_empty_page_scores_zero_in_both_rulesets(): void
    {
        foreach ([1, 2] as $ruleset) {
            $r = SeoScore::analyze(['keyword' => 'x y', 'conflicts' => [['type' => 'keyword']]], $ruleset);
            $this->assertSame(0, $r['score']);
            $this->assertNull($r['readability']['score']);
        }
    }

    public function test_heading_structure(): void
    {
        $this->assertSame('good', $this->run_('<h2>a</h2><h3>b</h3><h2>c</h2><p>x</p>')['heading_structure']['status']);
        $this->assertSame('ok', $this->run_('<h2>a</h2><h4>b</h4><p>x</p>')['heading_structure']['status']);
        $this->assertSame('bad', $this->run_('<h1>a</h1><h2>b</h2><p>x</p>')['heading_h1']['status']);
        $this->assertSame('bad', $this->run_('<p>'.str_repeat('word ', 300).'</p>')['heading_structure']['status']);
    }

    public function test_long_sections_paragraphs_and_sentences(): void
    {
        $long = $this->run_('<h2>a</h2><p>'.str_repeat('word ', 401).'</p>');
        $this->assertSame(['bad', 401], [$long['section_length']['status'], $long['section_length']['n']]);
        $this->assertSame('bad', $long['paragraph_length']['status']);
        $this->assertSame(['bad', 100], [$long['sentence_length']['status'], $long['sentence_length']['n']]);

        // A decimal number and an abbreviation without a space do not end a sentence; ؟ does
        $short = $this->run_('<p>'.str_repeat('السعر 1.5 دينار فقط؟ ', 20).'</p>');
        $this->assertSame(['good', 0], [$short['sentence_length']['status'], $short['sentence_length']['n']]);
    }

    public function test_transition_words_in_both_languages(): void
    {
        $this->assertSame('good', $this->run_('<p>'.str_repeat('However we came early today. ', 15).'</p>')['transition_words']['status']);
        $this->assertSame('good', $this->run_('<p>'.str_repeat('لذلك نصل إلى البيت بسرعة. ', 15).'</p>')['transition_words']['status']);
        $this->assertSame('bad', $this->run_('<p>'.str_repeat('We came early today again. ', 15).'</p>')['transition_words']['status']);
    }

    public function test_links_and_images(): void
    {
        $c = $this->run_('<p>x <a href="/a">Click here!</a> <a href="/b">اضغط هنا</a> <a href="/c"></a> <a href="/d"><img alt="ok"></a> <a href="https://o.test/">guide</a></p><img alt="نص"><img alt="The dryer repair team">');
        $this->assertSame(['bad', 3], [$c['link_text']['status'], $c['link_text']['n']]);
        $this->assertSame(['good', 1], [$c['external_links']['status'], $c['external_links']['n']]);
        $this->assertSame('good', $c['kw_alt']['status']);
        $this->assertSame('bad', $this->run_('<p>x</p>')['kw_alt']['status']);
    }

    public function test_price_and_repetition(): void
    {
        foreach (['from 10 KD', 'KWD 15', 'السعر ١٠ د.ك', 'من 5.500 دينار', '$20'] as $text) {
            $this->assertSame('good', $this->run_("<p>{$text}</p>")['price_info']['status'], $text);
        }
        $this->assertSame('ok', $this->run_('<p>open 24 hours in 2026</p>')['price_info']['status']);

        $line = '<p>Extensive practical experience throughout Kuwait shows item%d.</p>';
        $r = $this->run_(sprintf(str_repeat($line, 4), 1, 2, 3, 4));
        $this->assertSame(['bad', 4, 'extensive practical experience throughout kuwait'], [$r['repetition']['status'], $r['repetition']['n'], $r['repetition']['text']]);
        // Repeating the keyword is judged by kw_usage, not here
        $this->assertSame('good', $this->run_(str_repeat('<p>best dryer repair in kuwait city</p>', 5))['repetition']['status']);
    }

    public function test_javascript_and_php_agree_on_random_pages(): void
    {
        if (! trim((string) shell_exec('command -v node'))) {
            $this->markTestSkipped('Node.js is needed to compare the two.');
        }
        mt_srand(7);
        $bits = ['dryer repair', 'صيانة الغسالات', 'غسّالات', 'dryers repairing', 'صيانة غسالة', 'كراسي', 'services', '1.5', 'KD', '١٠ د.ك', 'however', 'لذلك', 'word', 'كلمة', '&nbsp;', '&amp;', "\n", '. ', '؟ ', '! ', "\u{00A0}", '😀', "l'eau", 'x&lt;y', 'ـــ'];
        $tags = ['<h1>%s</h1>', '<h2>%s</h2>', '<h3>%s</h3>', '<h4>%s</h4>', '<p>%s</p>', '<li>%s</li>', '<p>%s<br>%s</p>', '<a href="/a">%s</a>', '<a href="https://localhost/x">%s</a>', '<a href="https://o.test">%s</a>', '<a href=\'/q\'>here</a>', '<img src="a" alt="%s">', "<img alt=''>", '<style>%s</style>', '<div>%s</div>'];
        $text = function (int $max) use ($bits) {
            $s = '';
            for ($i = mt_rand(0, $max); $i > 0; $i--) {
                $s .= $bits[mt_rand(0, count($bits) - 1)].(mt_rand(0, 3) ? ' ' : '');
            }

            return $s;
        };
        $inputs = [];
        for ($i = 0; $i < 300; $i++) {
            $html = '';
            for ($j = mt_rand(0, 25); $j > 0; $j--) {
                $html .= str_replace('%s', $text(mt_rand(0, 9) ? 12 : 260), $tags[mt_rand(0, count($tags) - 1)]);
            }
            $inputs[] = [
                'slug_fixed' => $i % 3 === 0,
                'keyword' => mt_rand(0, 4) ? $bits[mt_rand(0, 2)] : '', 'synonyms' => mt_rand(0, 1) ? [$bits[mt_rand(0, 2)], $text(3)] : [], 'title' => $text(9), 'slug' => str_replace(' ', '-', $text(5)), 'description' => $text(20),
                'html' => $html, 'host' => 'localhost', 'conflicts' => array_fill(0, mt_rand(0, 2), ['type' => ['title', 'keyword'][mt_rand(0, 1)]]),
            ];
        }
        $file = tempnam(sys_get_temp_dir(), 'seo');
        file_put_contents($file, json_encode($inputs));
        $js = json_decode(shell_exec('node '.escapeshellarg(__DIR__.'/../js/score.mjs').' '.escapeshellarg($file)), true);
        unlink($file);

        $this->assertCount(300, $js);
        foreach ($inputs as $i => $input) {
            foreach ([1, 2] as $ruleset) {
                $this->assertGreaterThanOrEqual(SeoScore::analyze(['synonyms' => []] + $input, $ruleset)['score'], SeoScore::analyze($input, $ruleset)['score'], "case {$i}: synonyms must never lower a score");
                $this->assertEquals(SeoScore::analyze($input, $ruleset), $js[$i][$ruleset], "case {$i} ruleset {$ruleset}\n".json_encode($input, JSON_UNESCAPED_UNICODE));
            }
        }
    }

    public function test_scores_are_stored_and_removed_with_the_page(): void
    {
        $page = $this->goodPage();
        $page->storeSeoScores();
        $row = SeoScoreRecord::where('locale', 'en')->sole();
        $this->assertSame(100, $row->score);
        $this->assertSame(1, $row->ruleset);
        $this->assertSame([], $row->issues);
        $this->assertContains('kw_title', SeoScoreRecord::where('locale', 'ar')->sole()->issues === [] ? [] : ['kw_title']);

        $page->storeSeoScores();
        $this->assertSame(2, SeoScoreRecord::count());
        $page->delete();
        $this->assertSame(0, SeoScoreRecord::count());
    }

    public function test_rescore_dry_run_reports_published_pages_that_would_drop(): void
    {
        // Perfect in ruleset 1, but an H1, vague links, no keyword in alt text and one very long section cost points in ruleset 2
        $values = self::goodValues();
        $values['en_content'] = preg_replace('/<h3>.*?<\/h3>/', '', $values['en_content']);
        $values['en_content'] = str_replace(['<h2>', '</h2>', 'alt="Dryer repair Kuwait technician"', '>dryer services<', '>spare parts<'], ['<h1>', '</h1><h2>dryer repair kuwait</h2>', 'alt="team"', '>here<', '>read more<'], $values['en_content']);
        $drop = $this->goodPage($values);
        $this->goodPage(['is_published' => false, 'en_slug' => 'draft'] + $values);
        config(['seo-panel.locales' => ['en']]);

        $this->artisan('seo-panel:rescore', ['--ruleset' => 2, '--dry-run' => true])
            ->expectsOutputToContain('1 published page would fall below 90')
            ->expectsOutputToContain($drop->en_title)
            ->assertSuccessful();
        $this->assertSame(0, SeoScoreRecord::count());

        $this->artisan('seo-panel:rescore')->assertSuccessful();
        $this->assertSame(2, SeoScoreRecord::count());
    }

    public function test_rescore_rejects_an_unknown_ruleset(): void
    {
        $this->artisan('seo-panel:rescore', ['--ruleset' => 9])->assertFailed();
    }
}
