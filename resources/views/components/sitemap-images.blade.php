@props(['model', 'locale' => null])
@foreach(\Ashraf\SeoPanel\Support\Sitemap::images($model, $locale) as $url)
<image:image><image:loc>{{ $url }}</image:loc></image:image>
@endforeach
