@props([
    'model' => null, 'title' => null, 'description' => null, 'canonical' => null, 'noindex' => null,
    'image' => null, 'type' => null, 'alternates' => null,
])
@php($seo = new \Ashraf\SeoPanel\Support\HeadTags($model, $title, $description, $canonical, $noindex, $image, $type, $alternates))
<title>{{ $seo->title }}</title>
@if($seo->description !== '')
<meta name="description" content="{{ $seo->description }}">
@endif
<meta name="robots" content="{{ $seo->noindex ? 'noindex, follow' : 'index, follow, max-image-preview:large' }}">
<link rel="canonical" href="{{ $seo->canonical }}">
@foreach($seo->alternates as $lang => $url)
<link rel="alternate" hreflang="{{ $lang }}" href="{{ $url }}">
@endforeach
@if($seo->defaultUrl)
<link rel="alternate" hreflang="x-default" href="{{ $seo->defaultUrl }}">
@endif
<meta property="og:type" content="{{ $seo->type }}">
<meta property="og:site_name" content="{{ $seo->siteName }}">
<meta property="og:locale" content="{{ $seo->ogLocale() }}">
<meta property="og:title" content="{{ $seo->title }}">
@if($seo->description !== '')
<meta property="og:description" content="{{ $seo->description }}">
@endif
<meta property="og:url" content="{{ $seo->canonical }}">
@if($seo->image)
<meta property="og:image" content="{{ $seo->image }}">
@endif
<meta name="twitter:card" content="{{ $seo->image ? 'summary_large_image' : 'summary' }}">
