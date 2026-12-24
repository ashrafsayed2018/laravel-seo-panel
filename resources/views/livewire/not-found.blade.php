@php($t = fn (string $key, array $with = []) => __("seo-panel::panel.screens.{$key}", $with))
<div class="seo-screen">
    @include('seo-panel::partials.screen-style')
    <div class="seo-screen__bar">
        <h2>{{ $t('not_found') }} ({{ number_format($total) }})</h2>
        @if($total)<button type="button" wire:click="clear" wire:confirm="{{ $t('clear_confirm') }}">{{ $t('clear') }}</button>@endif
    </div>
    @unless(config('seo-panel.not_found.enabled'))<p class="is-error">{{ $t('log_off') }} <code dir="ltr">seo-panel.not_found.enabled</code></p>@endunless
    <p class="seo-screen__note">{{ $t('not_found_note') }}</p>

    @forelse($rows as $row)
        <form wire:key="missing-{{ $row->id }}" wire:submit="redirectTo({{ $row->id }})" class="seo-screen__row">
            <div class="seo-screen__head">
                <strong dir="ltr">{{ $row->path }}</strong>
                @if($row->title)<small class="is-bad" dir="auto">{{ $t('deleted_page') }} {{ $row->title }}</small>@endif
                <small>{{ $t('hits', ['n' => number_format($row->hits)]) }} · {{ $row->last_seen_at?->diffForHumans() }}</small>
                @if($row->referer)<small dir="ltr">{{ $t('from') }} {{ $row->referer }}</small>@endif
            </div>
            <label>{{ $t('target') }}<input type="text" wire:model="targets.{{ $row->id }}" dir="ltr" placeholder="/blog/..."></label>
            <div class="seo-screen__actions">
                <button type="submit">{{ $t('redirect') }}</button>
                <button type="button" wire:click="remove({{ $row->id }})">{{ $t('ignore') }}</button>
            </div>
            @error("targets.{$row->id}")<p class="is-error" role="alert">{{ $message }}</p>@enderror
        </form>
    @empty
        <p>{{ $t('nothing') }}</p>
    @endforelse
</div>
