@props(['locale' => config('seo-panel.locales.0'), 'fields' => [], 'path' => null])

@php
    $rtl = in_array($locale, ['ar', 'fa', 'ur', 'he'], true);
    $dir = $rtl ? 'rtl' : 'ltr';
    $options = [
        'lang' => $locale,
        'rtl' => $rtl,
        'host' => parse_url(config('app.url'), PHP_URL_HOST) ?: request()->getHost(),
        'path' => $path ?? config("seo-panel.preview_path.{$locale}", ''),
        'fields' => array_map(fn ($field) => str_replace('{locale}', $locale, $field), $fields + config('seo-panel.fields')),
        'labels' => __('seo-panel::panel'),
    ];
@endphp

<section wire:ignore x-data="ashrafSeoPanel(@js($options))" id="seo-panel-{{ $locale }}" class="seo-panel">
    {{-- Inlined so no app needs a build step or published assets --}}
    @once
        <style>{!! \Ashraf\SeoPanel\SeoPanel::asset('resources/css/seo-panel.css') !!}</style>
        <script>{!! \Ashraf\SeoPanel\SeoPanel::asset('dist/seo-panel.js') !!}</script>
    @endonce

    <div class="seo-panel__row">
        <h4 class="seo-panel__title">
            {{ __('seo-panel::panel.title') }}
            @if(count(config('seo-panel.locales')) > 1)<span>({{ __('seo-panel::panel.languages.'.$locale) }})</span>@endif
        </h4>
        <div class="seo-panel__score" :class="'is-' + tone" dir="ltr" role="status"><span data-score x-text="score"></span> / 100</div>
    </div>
    <p class="seo-panel__note">{{ __('seo-panel::panel.score_note') }}</p>

    <div class="seo-panel__block">
        <label for="seo-panel-keyword-{{ $locale }}" class="seo-panel__label">{{ __('seo-panel::panel.focus_keyword') }}</label>
        <input type="text" id="seo-panel-keyword-{{ $locale }}" class="seo-panel__input" x-model="keyword" maxlength="120" dir="{{ $dir }}"
               autocomplete="off" placeholder="{{ __('seo-panel::panel.focus_placeholder_'.($locale === 'ar' ? 'ar' : 'en')) }}">
        <p x-show="!keyword.trim()" class="seo-panel__note">{{ __('seo-panel::panel.no_keyword') }}</p>
    </div>

    <div x-show="conflicts.length" data-conflicts style="display: none" class="seo-panel__conflicts">
        <strong>{{ __('seo-panel::panel.conflicts_title') }}</strong>
        <ul>
            <template x-for="(page, i) in conflicts" :key="i">
                <li>
                    <a :href="page.url" target="_blank" rel="noopener" dir="{{ $dir }}" x-text="page.title"></a>
                    <small x-text="'(' + (labels.conflict_types[page.type] ?? page.type) + ')'"></small>
                </li>
            </template>
        </ul>
        <p class="seo-panel__note">{{ __('seo-panel::panel.conflicts_tip') }}</p>
    </div>

    <div class="seo-panel__block">
        <div class="seo-panel__row">
            <span>{{ __('seo-panel::panel.preview') }}</span>
            <div class="seo-panel__devices">
                @foreach(['mobile', 'desktop'] as $device)
                    <button type="button" data-device="{{ $device }}" x-on:click="device = '{{ $device }}'" :aria-pressed="(device === '{{ $device }}').toString()">{{ __('seo-panel::panel.'.$device) }}</button>
                @endforeach
            </div>
        </div>
        <div data-preview dir="{{ $dir }}" class="seo-panel__preview" :style="{ maxWidth: device === 'mobile' ? '380px' : '640px' }">
            <div class="seo-panel__url" dir="ltr" :style="{ textAlign: rtl ? 'right' : 'left' }" x-text="previewUrl"></div>
            <div class="seo-panel__link" x-text="previewTitle"></div>
            <div class="seo-panel__desc" x-text="previewDescription"></div>
        </div>
    </div>

    <ul class="seo-panel__checks seo-panel__block">
        <template x-for="check in checks" :key="check.id">
            <li :data-check="check.id" :data-status="check.status">
                <span class="seo-panel__icon" :class="'is-' + check.status" aria-hidden="true" x-text="{ good: '✓', ok: '!', bad: '×' }[check.status]"></span>
                <span><span class="seo-panel__sr" x-text="labels.status[check.status] + ': '"></span><span x-text="message(check)"></span></span>
            </li>
        </template>
    </ul>
</section>
