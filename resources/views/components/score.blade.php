@props(['model', 'locale' => config('seo-panel.locales.0'), 'fields' => []])

@php
    // Same checks as the panel, read from the saved model instead of the Livewire form
    $fields = array_map(fn ($field) => str_replace('{locale}', $locale, $field), $fields + config('seo-panel.fields'));
    $keyword = $model->relationLoaded('focusKeywords')
        ? $model->focusKeywords->firstWhere('locale', $locale)?->keyword
        : $model->focusKeyword($locale);
    $input = $keyword ? [
        'keyword' => $keyword,
        'title' => (string) data_get($model, $fields['title']),
        'slug' => (string) data_get($model, $fields['slug']),
        'description' => (string) data_get($model, $fields['description']),
        'html' => (string) data_get($model, $fields['content']),
        'host' => parse_url(config('app.url'), PHP_URL_HOST) ?: request()->getHost(),
        'conflicts' => \Ashraf\SeoPanel\Support\ConflictFinder::find($locale, $keyword, $model->getMorphClass(), $model->getKey()),
    ] : null;
    $language = count(config('seo-panel.locales')) > 1 ? strtoupper($locale) : null;
@endphp

@include('seo-panel::partials.assets')

@if($input)
    {{-- The key changes with the content, so Livewire replaces the badge and it is scored again --}}
    <span wire:key="seo-score-{{ $locale }}-{{ $model->getKey() }}-{{ md5(json_encode($input)) }}"
          x-data="ashrafSeoScore(@js($input))" class="seo-score" :class="'is-' + tone" data-seo-score="{{ $locale }}"
          dir="ltr" title="{{ __('seo-panel::panel.score_label') }}: {{ $keyword }}">
        @if($language)<span class="seo-score__lang">{{ $language }}</span>@endif
        <span x-text="score === null ? '…' : score + '%'">…</span>
    </span>
@else
    <span class="seo-score is-none" data-seo-score="{{ $locale }}" dir="ltr" title="{{ __('seo-panel::panel.score_no_keyword') }}">
        @if($language)<span class="seo-score__lang">{{ $language }}</span>@endif
        <span>–</span>
    </span>
@endif
