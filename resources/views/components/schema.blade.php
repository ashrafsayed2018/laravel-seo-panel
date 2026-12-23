@props(['model' => null, 'types' => null, 'locale' => null])
@php
    $types ??= ($model ? \Ashraf\SeoPanel\Support\Source::for($model)?->config['schema'] ?? null : null) ?? ['faq'];
    $graph = \Ashraf\SeoPanel\Support\Schema::graph($model, (array) $types, $locale);
@endphp
@if($graph)
<script type="application/ld+json">{!! \Ashraf\SeoPanel\Support\Schema::json($graph) !!}</script>
@endif
