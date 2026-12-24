<?php

namespace Ashraf\SeoPanel\Tests\Feature;

use Ashraf\SeoPanel\Support\Checks;
use Ashraf\SeoPanel\Support\KeywordNormalizer;
use Ashraf\SeoPanel\Support\SeoScore;
use Ashraf\SeoPanel\Tests\Support\Editor;
use Ashraf\SeoPanel\Tests\TestCase;
use Illuminate\Support\Facades\Blade;
use Livewire\Livewire;

class WordFormsTest extends TestCase
{
    private function checks(array $input): array
    {
        $r = SeoScore::analyze($input + ['host' => 'localhost'], 2);

        return collect([...$r['checks'], ...$r['tips']])->keyBy('id')->all();
    }

    public function test_singular_and_plural_are_the_same_word(): void
    {
        $forms = json_decode(file_get_contents(__DIR__.'/../fixtures/word-forms.json'), true);
        foreach ($forms['same'] as [$a, $b]) {
            $this->assertSame(KeywordNormalizer::forms(KeywordNormalizer::tokens($a)), KeywordNormalizer::forms(KeywordNormalizer::tokens($b)), "{$a} = {$b}");
        }
        foreach ($forms['different'] as [$a, $b]) {
            $this->assertNotSame(KeywordNormalizer::forms(KeywordNormalizer::tokens($a)), KeywordNormalizer::forms(KeywordNormalizer::tokens($b)), "{$a} != {$b}");
        }
    }

    public function test_the_list_of_irregular_words_is_normalized_and_has_no_word_twice(): void
    {
        $all = array_merge(...Checks::all()['word_forms']);
        $this->assertSame($all, array_values(array_unique($all)));
        foreach ($all as $word) {
            $this->assertSame([$word], KeywordNormalizer::tokens($word));
        }
    }

    public function test_other_forms_of_the_keyword_count_in_every_place(): void
    {
        $c = $this->checks([
            'keyword' => 'تصليح غسالة', 'title' => 'تصليح الغسالات بالكويت', 'slug' => 'تصليح-غسالات', 'description' => 'تصليح غسالات في البيت',
            'html' => '<p>تصليح الغسالات عندنا.</p><h2>تصليح غسالات</h2><img alt="تصليح غسالات">',
        ]);
        foreach (['kw_title', 'kw_title_start', 'kw_description', 'kw_slug', 'kw_intro', 'kw_heading', 'kw_usage', 'kw_alt'] as $id) {
            $this->assertSame('good', $c[$id]['status'], $id);
        }
    }

    public function test_other_forms_never_count_as_stuffing(): void
    {
        $this->assertArrayHasKey('kw_usage', $this->checks(['keyword' => 'غسالة', 'html' => '<p>'.str_repeat('غسالات جديدة ', 10).'</p>']));
        $this->assertArrayHasKey('kw_stuffing', $this->checks(['keyword' => 'غسالة', 'html' => '<p>'.str_repeat('غسالة جديدة ', 10).'</p>']));
    }

    public function test_synonyms_count_in_texts_but_the_title_and_url_need_the_keyword(): void
    {
        $input = [
            'keyword' => 'تصليح غسالات', 'title' => 'صيانة غسالات', 'slug' => 'صيانة-غسالات', 'description' => 'صيانة الغسالات',
            'html' => '<p>صيانة غسالات.</p><h2>صيانة غسالات</h2><p>x صيانة غسالة</p><img alt="صيانة غسالات">',
        ];
        $without = $this->checks($input);
        $with = $this->checks($input + ['synonyms' => ['صيانة غسالات', '', '  ']]);
        foreach (['kw_description', 'kw_intro', 'kw_heading', 'kw_usage', 'kw_alt'] as $id) {
            $this->assertNotSame('good', $without[$id]['status'], $id);
            $this->assertSame('good', $with[$id]['status'], $id);
        }
        $this->assertSame([$without['kw_title'], $without['kw_slug']], [$with['kw_title'], $with['kw_slug']]);
        $this->assertSame(3, $with['kw_usage']['n']);
    }

    public function test_a_word_is_counted_once_when_synonyms_overlap(): void
    {
        $c = $this->checks(['keyword' => 'dryer repair', 'synonyms' => ['dryer repair kuwait', 'repair kuwait'], 'html' => '<p>We do dryer repair kuwait.</p>']);
        $this->assertSame(1, $c['kw_usage']['n']);
    }

    public function test_synonyms_do_not_help_without_a_keyword(): void
    {
        $this->assertArrayNotHasKey('kw_intro', $this->checks(['keyword' => '', 'synonyms' => ['a b'], 'html' => '<p>a b</p>']));
    }

    public function test_synonyms_are_saved_with_the_keyword(): void
    {
        $page = $this->page();
        $page->setFocusKeyword('en', 'dryer repair', ['x'], ['dryer service', 'Dryer Service', 'dryer repair', '', ['bad'], 'a1', 'a2', 'a3', 'a4']);
        $this->assertSame(['dryer service', 'a1', 'a2', 'a3'], $page->keywordSynonyms('en'));
        $page->setFocusKeyword('en', 'dryer repair kuwait');
        $this->assertSame([['x'], ['dryer service', 'a1', 'a2', 'a3']], [$page->secondaryKeywords('en'), $page->keywordSynonyms('en')]);
        $this->assertSame(['dryer service', 'a1', 'a2', 'a3'], SeoScore::input($page, 'en')['synonyms']);
        $this->assertSame(['dryer service', 'a1', 'a2', 'a3'], SeoScore::input($page->fresh('focusKeywords'), 'en')['synonyms']);
        $this->assertStringContainsString('dryer service', Blade::render('<x-seo-score :model="$page" locale="en" />', compact('page')));
    }

    public function test_the_form_loads_scores_and_saves_synonyms(): void
    {
        $page = $this->page(['en_content' => '<p>Dryer service here.</p>']);
        $page->setFocusKeyword('en', 'dryer repair', null, ['dryer service']);
        $test = Livewire::test(Editor::class, ['page' => $page])->assertSet('keywordSynonyms.en', ['dryer service'])->assertSet('keywordSynonyms.ar', []);
        $with = $test->instance()->seoScore('en');
        $this->assertGreaterThan($test->set('keywordSynonyms.en', [])->instance()->seoScore('en'), $with);
        $test->set('keywordSynonyms.en', 'hostile')->instance()->seoScore('en');
        $test->set('keywordSynonyms.en', ['other words'])->instance()->saveFocusKeywords($page);
        $this->assertSame(['other words'], $page->keywordSynonyms('en'));
    }
}
