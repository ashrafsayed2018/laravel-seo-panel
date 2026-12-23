@if(count(config('seo-panel.locales')) > 1)
    <select wire:model.live="locale" aria-label="{{ __('seo-panel::panel.screens.language') }}">
        @foreach(config('seo-panel.locales') as $code)<option value="{{ $code }}">{{ __("seo-panel::panel.languages.{$code}") }}</option>@endforeach
    </select>
@endif
