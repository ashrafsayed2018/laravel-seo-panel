@props(['model', 'locale' => config('seo-panel.locales.0'), 'fields' => []])

@php
    // Same checks as the panel, read from the saved model instead of the Livewire form
    $fields = array_map(fn ($field) => str_replace('{locale}', $locale, $field), $fields + config('seo-panel.fields'));
    $keyword = (string) ($model->relationLoaded('focusKeywords')
        ? $model->focusKeywords->firstWhere('locale', $locale)?->keyword
        : $model->focusKeyword($locale));
    // Without a keyword the panel still scores the other checks, so the list does too
    $input = [
        'keyword' => $keyword,
        'title' => (string) data_get($model, $fields['title']),
        'slug' => (string) data_get($model, $fields['slug']),
        'description' => (string) data_get($model, $fields['description']),
        'html' => (string) data_get($model, $fields['content']),
        'host' => parse_url(config('app.url'), PHP_URL_HOST) ?: request()->getHost(),
        'conflicts' => $keyword !== '' ? \Ashraf\SeoPanel\Support\ConflictFinder::find($locale, $keyword, $model->getMorphClass(), $model->getKey()) : [],
    ];
    $language = count(config('seo-panel.locales')) > 1 ? strtoupper($locale) : null;
    $hint = $keyword !== ''
        ? __('seo-panel::panel.score_label').': '.$keyword
        : __('seo-panel::panel.score_no_keyword');
@endphp

@include('seo-panel::partials.assets')

{{-- The key changes with the content, so Livewire replaces the badge and it is scored again --}}
<span wire:key="seo-score-{{ $locale }}-{{ $model->getKey() }}-{{ md5(json_encode($input)) }}"
      x-data="ashrafSeoScore(@js($input), {{ (int) config('seo-panel.score_good', 90) }})" class="seo-score" :class="'is-' + tone" data-seo-score="{{ $locale }}"
      @if($keyword === '') data-no-keyword @endif dir="ltr" title="{{ $hint }}">
    @if($language)<span class="seo-score__lang">{{ $language }}</span>@endif
    <span x-text="score === null ? '…' : score + '%'">…</span>
    @if($keyword === '')<span class="seo-score__flag" aria-hidden="true">!</span>@endif
</span>
