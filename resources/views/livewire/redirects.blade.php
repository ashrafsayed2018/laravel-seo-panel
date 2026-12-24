@php($t = fn (string $key, array $with = []) => __("seo-panel::panel.screens.{$key}", $with))
<div class="seo-screen">
    @include('seo-panel::partials.screen-style')
    <div class="seo-screen__bar">
        <h2>{{ $t('redirects') }} ({{ number_format($total) }})</h2>
        <input type="search" wire:model.live.debounce.300ms="search" placeholder="{{ $t('search_address') }}" aria-label="{{ $t('search_address') }}">
        <button type="button" wire:click="export">{{ $t('export') }}</button>
    </div>

    @if(config('seo-panel.redirects'))
        <form wire:submit="add" class="seo-screen__row">
            <label>{{ $t('old_address') }}<input type="text" wire:model="from" dir="ltr" placeholder="/blog/old"></label>
            <label>{{ $t('new_address') }}<input type="text" wire:model="to" dir="ltr" placeholder="/blog/new"></label>
            <div class="seo-screen__actions"><button type="submit">{{ $t('add') }}</button></div>
            @error('from')<p class="is-error" role="alert">{{ $message }}</p>@enderror
        </form>
        <details class="seo-screen__row" wire:ignore.self>
            <summary>{{ $t('import') }}</summary>
            <form wire:submit="import">
                <label>{{ $t('import_note') }}<textarea wire:model="csv" rows="6" dir="ltr" placeholder="/blog/old,/blog/new"></textarea></label>
                <div class="seo-screen__actions"><button type="submit">{{ $t('import') }}</button></div>
                @error('csv')<p class="is-error" role="alert">{{ $message }}</p>@enderror
                @if($imported !== null)<p role="status">{{ $t('imported', ['n' => $imported]) }} @if($skipped)<span class="is-error">{{ $t('skipped', ['lines' => implode(', ', array_slice($skipped, 0, 20))]) }}</span>@endif</p>@endif
            </form>
        </details>
    @else
        <p class="is-error">{{ $t('redirects_off') }} <code dir="ltr">seo-panel.redirects</code></p>
    @endif

    <div class="seo-screen__scroll">
        <table class="is-compact">
            <thead><tr><th scope="col">{{ $t('old_address') }}</th><th scope="col">{{ $t('new_address') }}</th><th></th></tr></thead>
            <tbody>
                @forelse($rows as $row)
                    <tr wire:key="redirect-{{ $row->id }}">
                        <td><bdi dir="ltr">{{ $row->from_path }}</bdi></td>
                        <td><bdi dir="ltr">{{ $row->to_path }}</bdi></td>
                        <td><button type="button" wire:click="remove({{ $row->id }})" wire:confirm="{{ $t('remove_confirm') }}" aria-label="{{ $t('ignore') }}: {{ $row->from_path }}">{{ $t('ignore') }}</button></td>
                    </tr>
                @empty
                    <tr><td colspan="3">{{ $t('nothing') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @include('seo-panel::partials.pages')
</div>
