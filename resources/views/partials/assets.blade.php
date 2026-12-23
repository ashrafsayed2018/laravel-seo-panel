{{-- Inlined so no app needs a build step or published assets. Shared by every component, so it is output once per page. --}}
@once
    <style>{!! \Ashraf\SeoPanel\SeoPanel::asset('resources/css/seo-panel.css') !!}</style>
    <script>{!! \Ashraf\SeoPanel\SeoPanel::asset('dist/seo-panel.js') !!}</script>
@endonce
