@php($t = fn (string $key, array $with = []) => __("seo-panel::panel.screens.{$key}", $with))
<div class="seo-screen">
    @include('seo-panel::partials.screen-style')
    <div class="seo-screen__bar">
        <h2>{{ $t('bulk') }}</h2>
        @if(count($sources) > 1)
            <select wire:model.live="source" aria-label="{{ $t('page') }}">
                @foreach($sources as $i => $name)<option value="{{ $i }}">{{ $name }}</option>@endforeach
            </select>
        @endif
        @include('seo-panel::partials.locales')
        <input type="search" wire:model.live.debounce.300ms="search" placeholder="{{ $t('search') }}" aria-label="{{ $t('search') }}">
    </div>
    <p class="seo-screen__note">{{ $t('bulk_note') }}</p>

    @forelse($pages as $id => $page)
        <form wire:key="bulk-{{ $source }}-{{ $locale }}-{{ $id }}" wire:submit="save(@js($id))" class="seo-screen__row">
            <div class="seo-screen__head">
                <a href="{{ $page['url'] }}" target="_blank" rel="noopener" dir="auto">{{ $page['title'] !== '' ? $page['title'] : '#'.$id }}</a>
                @unless($page['public'])<small>{{ $t('draft') }}</small>@endunless
                @isset($saved[$id])<span class="seo-score {{ $saved[$id] >= $good ? 'is-good' : 'is-bad' }}" dir="ltr">{{ $saved[$id] }}%</span><small role="status">{{ $t('saved') }}</small>@endisset
            </div>
            <label>{{ __('seo-panel::panel.focus_keyword') }}<input type="text" wire:model="rows.{{ $id }}.keyword" maxlength="120" dir="auto"></label>
            @if($hasMeta)<label>{{ __('seo-panel::panel.seo_title') }}<input type="text" wire:model="rows.{{ $id }}.title" maxlength="255" dir="auto"></label>@endif
            @if($hasDescription)<label>{{ $t('description') }}<textarea wire:model="rows.{{ $id }}.description" rows="2" dir="auto"></textarea></label>@endif
            <div class="seo-screen__actions">
                @if($hasMeta)<label><input type="checkbox" wire:model="rows.{{ $id }}.noindex"> noindex</label>@endif
                <button type="submit" wire:loading.attr="disabled">{{ $t('save') }}</button>
            </div>
            @error("rows.{$id}")<p class="is-error" role="alert">{{ $message }}</p>@enderror
        </form>
    @empty
        <p>{{ $t('nothing') }}</p>
    @endforelse
    @include('seo-panel::partials.pages')
</div>
