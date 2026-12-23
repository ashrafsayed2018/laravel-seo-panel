{{-- Sent once with the page. Later updates skip it, and wire:ignore keeps what is there. --}}
<div wire:ignore>@unless(request()->hasHeader('X-Livewire'))<style>{!! \Ashraf\SeoPanel\SeoPanel::asset('resources/css/seo-panel.css') !!}</style>@endunless</div>
