<?php

namespace Ashraf\SeoPanel\Tests\Feature;

use Ashraf\SeoPanel\Livewire\WithSeoPanel;
use Ashraf\SeoPanel\Support\SeoScore;
use Ashraf\SeoPanel\Tests\Support\Page;
use Ashraf\SeoPanel\Tests\TestCase;
use Livewire\Component;
use Livewire\Livewire;

/** A live address should not change just for a keyword, so it must not cost points either. */
class FixedSlugTest extends TestCase
{
    /** Perfect, except that the address is only the name of an area. */
    private function area(array $values = []): Page
    {
        Page::query()->get()->each->delete(); // two pages with one keyword compete, which costs points too

        return $this->goodPage($values + ['en_slug' => 'kuwait-city'])->fresh();
    }

    private function tips(Page $page): array
    {
        return array_column(SeoScore::analyze(SeoScore::input($page, 'en'))['tips'], 'status', 'id');
    }

    public function test_a_published_address_without_the_keyword_is_a_tip(): void
    {
        $page = $this->area();
        $this->assertSame(100, $page->seoScore('en'));
        $this->assertSame('ok', $this->tips($page)['kw_slug_fixed']);
        $this->assertSame([], $page->lowSeoScores(95, ['en']));

        config(['seo-panel.ruleset' => 2]);
        $this->assertSame(100, $page->seoScore('en'));
    }

    public function test_an_address_with_the_keyword_stays_a_normal_check(): void
    {
        $result = SeoScore::analyze(SeoScore::input($this->goodPage()->fresh(), 'en'));
        $this->assertSame('good', array_column($result['checks'], 'status', 'id')['kw_slug']);
        $this->assertArrayNotHasKey('kw_slug_fixed', array_column($result['tips'], 'status', 'id'));
    }

    public function test_drafts_and_addresses_chosen_in_this_save_still_lose_points(): void
    {
        $this->assertSame(90, $this->area(['is_published' => false])->seoScore('en'));
        Page::query()->get()->each->delete();
        $this->assertSame(90, $this->goodPage(['en_slug' => 'new-page'])->seoScore('en'), 'created in this request');

        $published = $this->area(['is_published' => false, 'en_slug' => 'draft']);
        $published->update(['is_published' => true]);
        $this->assertSame(90, $published->seoScore('en'), 'published in this save');

        $renamed = $this->area(['en_slug' => 'dryer-repair-kuwait']);
        $renamed->update(['en_slug' => 'other']);
        $this->assertSame(90, $renamed->seoScore('en'), 'renamed in this save');
    }

    public function test_list_conditions_count_too(): void
    {
        config(['seo-panel.sources.0.where' => [['is_published', '=', true], ['image', '!=', null]]]);
        $this->assertSame(90, $this->area()->seoScore('en'));
        $this->assertSame(100, $this->area(['image' => 'a.webp', 'en_slug' => 'hawalli'])->seoScore('en'));
    }

    public function test_a_source_can_say_that_its_addresses_are_names(): void
    {
        config(['seo-panel.sources.0.slug_fixed' => true]);
        $this->assertSame(100, $this->area(['is_published' => false])->seoScore('en'));
    }

    public function test_the_form_agrees_until_the_address_is_edited(): void
    {
        $page = $this->area();
        $form = Livewire::test(FixedSlugForm::class, ['id' => $page->id]);
        $this->assertSame(100, $form->instance()->seoScore('en'));
        $this->assertStringContainsString('kuwait-city', json_encode($form->instance()->seoPanelSlugFixed('en')));
        $form->call('save')->assertHasNoErrors();

        $form->set('en_slug', 'something-else')->call('save')->assertHasErrors('seoScore.en');

        $draft = $this->area(['is_published' => false, 'en_slug' => 'draft']);
        $this->assertSame(90, Livewire::test(FixedSlugForm::class, ['id' => $draft->id])->instance()->seoScore('en'));
        $this->assertFalse(Livewire::test(FixedSlugForm::class)->instance()->seoPanelSlugFixed('en'));
    }

    public function test_the_panel_gets_the_live_address(): void
    {
        $page = $this->area();
        $html = html_entity_decode(Livewire::test(FixedSlugForm::class, ['id' => $page->id])->html());
        $this->assertMatchesRegularExpression('/slugFixed.{1,20}kuwait-city/', $html);
    }

    public function test_texts_exist(): void
    {
        foreach (['ar', 'en'] as $locale) {
            $this->assertIsString(trans('seo-panel::panel.checks.kw_slug_fixed', [], $locale)['ok']);
        }
    }
}

class FixedSlugForm extends Component
{
    use WithSeoPanel;

    public $en_title, $en_slug, $en_meta_description, $en_content;

    public function mount($id = null): void
    {
        if ($page = Page::find($id)) {
            $this->fill($page->only('en_title', 'en_slug', 'en_meta_description', 'en_content'));
            $this->loadFocusKeywords($page);
        }
    }

    public function save(): void
    {
        $this->validateSeoScore(95, ['en']);
    }

    public function render(): string
    {
        return '<div><x-seo-panel locale="en" /></div>';
    }
}
