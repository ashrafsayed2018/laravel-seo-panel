@php($t = fn (string $key, array $with = []) => __("seo-panel::panel.screens.{$key}", $with))
<div class="seo-screen">
    @include('seo-panel::partials.screen-style')
    <div class="seo-screen__bar">
        <h2>{{ $t('orphans') }} ({{ number_format($total) }})</h2>
        @include('seo-panel::partials.locales')
    </div>
    <p class="seo-screen__note">{{ $t('orphans_note') }}</p>
    <ul>
        @forelse($rows as $row)
            <li wire:key="orphan-{{ class_basename($row['model']) }}-{{ $row['id'] }}"><a href="{{ $row['url'] }}" target="_blank" rel="noopener" dir="auto">{{ $row['title'] }}</a></li>
        @empty
            <li>{{ $t('nothing') }}</li>
        @endforelse
    </ul>
    @include('seo-panel::partials.pages')
</div>
