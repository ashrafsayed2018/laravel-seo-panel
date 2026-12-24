@php($t = fn (string $key, array $with = []) => __("seo-panel::panel.screens.{$key}", $with))
<div class="seo-screen">
    @include('seo-panel::partials.screen-style')
    <div class="seo-screen__bar">
        <h2>{{ $t('dashboard') }}</h2>
        @include('seo-panel::partials.locales')
        <input type="search" wire:model.live.debounce.300ms="search" placeholder="{{ $t('search') }}" aria-label="{{ $t('search') }}">
    </div>

    <div class="seo-screen__cards">
        <button type="button" wire:click="$set('show', 'all')" aria-pressed="{{ $show === 'all' ? 'true' : 'false' }}"><strong>{{ number_format($summary['pages']) }}</strong> {{ $t('show.all') }}</button>
        @foreach(['below', 'no_keyword', 'unscored', 'noindex', 'important', 'stale'] as $filter)
            <button type="button" wire:key="filter-{{ $filter }}" wire:click="$set('show', '{{ $filter }}')" aria-pressed="{{ $show === $filter ? 'true' : 'false' }}"><strong>{{ number_format($summary[$filter]) }}</strong> {{ $t("show.{$filter}", ['min' => config('seo-panel.score_required', 90), 'months' => config('seo-panel.stale_after_months', 6)]) }}</button>
        @endforeach
        <div><strong>{{ $summary['average'] }}</strong> {{ $t('average') }}</div>
    </div>
    @if($summary['unscored'])<p class="seo-screen__note">{{ $t('unscored_note') }} <code dir="ltr">php artisan seo-panel:rescore</code></p>@endif

    @if($summary['issues'])
        <label class="seo-screen__field">{{ $t('issue') }}
            <select wire:model.live="issue">
                <option value="">{{ $t('any_issue') }}</option>
                @foreach($summary['issues'] as $id => $count)
                    <option value="{{ $id }}">{{ __("seo-panel::panel.names.{$id}") }} ({{ $count }})</option>
                @endforeach
            </select>
        </label>
    @endif

    <div class="seo-screen__scroll">
        <table>
            <thead><tr>
                <th scope="col">{{ $t('page') }}</th><th scope="col">{{ $t('score') }}</th><th scope="col">{{ $t('readability') }}</th><th scope="col">{{ $t('issues') }}</th>
                @if($hasStats)<th scope="col">{{ $t('clicks') }}</th><th scope="col">{{ $t('impressions') }}</th><th scope="col">{{ $t('position') }}</th>@endif
            </tr></thead>
            <tbody>
                @forelse($rows as $row)
                    <tr wire:key="{{ $row['key'] }}">
                        <td>
                            <a href="{{ $row['edit'] ?? $row['url'] }}" dir="auto">{{ $row['title'] }}</a>
                            <small dir="auto">{{ $row['keyword'] ?? $t('show.no_keyword') }}</small>
                            @if($row['important'])<small class="{{ $row['stale'] ? 'is-bad' : '' }}">★ {{ $t('important_page') }}@if($row['changed_at']) · {{ $t('text_changed') }} {{ $row['changed_at']->diffForHumans() }}@endif</small>@endif
                            @if($row['noindex'])<small class="is-bad">noindex</small>@endif
                            @if($row['queries'])<small dir="auto">{{ $t('queries') }}: {{ implode(app()->getLocale() === 'ar' ? '، ' : ', ', array_column($row['queries'], 'query')) }}</small>@endif
                        </td>
                        <td>@if($row['score'] !== null)<span class="seo-score {{ $row['score'] >= $good ? 'is-good' : 'is-bad' }}" dir="ltr">{{ $row['score'] }}%</span>@else<span aria-label="{{ $t('show.unscored') }}">–</span>@endif</td>
                        <td><bdi dir="ltr">{{ $row['readability'] !== null ? $row['readability'].'%' : '–' }}</bdi></td>
                        <td>{{ count($row['issues']) }}</td>
                        @if($hasStats)<td>{{ $row['clicks'] !== null ? number_format($row['clicks']) : '–' }}</td><td>{{ $row['impressions'] !== null ? number_format($row['impressions']) : '–' }}</td><td>{{ $row['position'] ?? '–' }}</td>@endif
                    </tr>
                @empty
                    <tr><td colspan="7">{{ $t('nothing') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @include('seo-panel::partials.pages')
</div>
