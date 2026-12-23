@if($lastPage > 1)
    <nav class="seo-screen__bar" aria-label="{{ __('seo-panel::panel.screens.pages') }}">
        <button type="button" wire:click="goTo({{ $page - 1 }})" @disabled($page <= 1)>{{ __('seo-panel::panel.screens.previous') }}</button>
        <span dir="ltr">{{ $page }} / {{ $lastPage }}</span>
        <button type="button" wire:click="goTo({{ $page + 1 }})" @disabled($page >= $lastPage)>{{ __('seo-panel::panel.screens.next') }}</button>
    </nav>
@endif
