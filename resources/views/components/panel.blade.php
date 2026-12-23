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
        'hasMeta' => (bool) config('seo-panel.meta'),
        'max' => (int) config('seo-panel.max_secondary', 4),
        'good' => (int) config('seo-panel.score_good', 90),
    ];
@endphp

<section wire:ignore x-data="ashrafSeoPanel(@js($options))" id="seo-panel-{{ $locale }}" class="seo-panel">
    @include('seo-panel::partials.assets')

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

    @if(config('seo-panel.max_secondary', 4) > 0)
        <div class="seo-panel__block" x-show="keyword.trim() || secondary.length" style="display: none">
            <label for="seo-panel-secondary-{{ $locale }}" class="seo-panel__label">
                {{ __('seo-panel::panel.secondary') }} <span class="seo-panel__count" dir="ltr" x-text="secondary.length + ' / ' + max"></span>
            </label>
            <input type="text" id="seo-panel-secondary-{{ $locale }}" class="seo-panel__input" x-model="draft" dir="{{ $dir }}" autocomplete="off" enterkeyhint="done"
                   placeholder="{{ __('seo-panel::panel.secondary_placeholder') }}" x-show="secondary.length < max"
                   x-on:keydown.enter.prevent="addSecondary()" x-on:input="/[,،]/.test(draft) && addSecondary()" x-on:blur="addSecondary()">
            <ul class="seo-panel__secondary">
                <template x-for="check in secondaryChecks" :key="check.keyword">
                    <li data-secondary :data-status="secondaryTone(check)" :data-id="check.id">
                        <span class="seo-panel__icon" :class="'is-' + secondaryTone(check)" aria-hidden="true" x-text="{ good: '✓', ok: '!', bad: '×' }[secondaryTone(check)]"></span>
                        <div>
                            <strong dir="{{ $dir }}" x-text="check.keyword"></strong>
                            <span class="seo-panel__sr" x-text="labels.status[secondaryTone(check)] + ': '"></span><small x-text="labels.secondary_checks[check.id]"></small>
                            <template x-if="owners[check.keyword]">
                                <small class="seo-panel__owner">{{ __('seo-panel::panel.secondary_owner') }} <a :href="owners[check.keyword].url" target="_blank" rel="noopener" dir="{{ $dir }}" x-text="owners[check.keyword].title"></a></small>
                            </template>
                        </div>
                        <button type="button" class="seo-panel__remove" x-on:click="removeSecondary(check.keyword)" :aria-label="labels.remove + ': ' + check.keyword">×</button>
                    </li>
                </template>
            </ul>
            <p class="seo-panel__note">{{ __('seo-panel::panel.secondary_note') }}</p>
        </div>
    @endif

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

    @if(config('seo-panel.meta'))
        <details class="seo-panel__block seo-panel__more" x-init="$el.open = meta.noindex || meta.canonical !== '' || meta.title !== ''">
            <summary>{{ __('seo-panel::panel.settings') }}</summary>
            <label for="seo-panel-title-{{ $locale }}" class="seo-panel__label">{{ __('seo-panel::panel.seo_title') }}</label>
            <input type="text" id="seo-panel-title-{{ $locale }}" class="seo-panel__input" x-model="meta.title" maxlength="255" dir="{{ $dir }}" autocomplete="off" :placeholder="plainTitle">
            <p class="seo-panel__note">{{ __('seo-panel::panel.seo_title_note') }}</p>

            <label for="seo-panel-canonical-{{ $locale }}" class="seo-panel__label">{{ __('seo-panel::panel.canonical') }}</label>
            <input type="text" inputmode="url" id="seo-panel-canonical-{{ $locale }}" class="seo-panel__input" x-model="meta.canonical" maxlength="2048" dir="ltr" autocomplete="off"
                   placeholder="https://" :aria-invalid="badCanonical.toString()">
            <p class="seo-panel__note" x-show="!badCanonical">{{ __('seo-panel::panel.canonical_note') }}</p>
            <p class="seo-panel__alert" x-show="badCanonical" role="alert" style="display: none">{{ __('seo-panel::panel.canonical_error') }}</p>

            <label class="seo-panel__check"><input type="checkbox" id="seo-panel-noindex-{{ $locale }}" x-model="meta.noindex"> {{ __('seo-panel::panel.noindex') }}</label>
            <p class="seo-panel__alert" x-show="meta.noindex" role="alert" style="display: none">{{ __('seo-panel::panel.noindex_warning') }}</p>
        </details>
    @endif

    <ul class="seo-panel__checks seo-panel__block">
        <template x-for="check in checks" :key="check.id">
            <li :data-check="check.id" :data-status="check.status">
                <span class="seo-panel__icon" :class="'is-' + check.status" aria-hidden="true" x-text="{ good: '✓', ok: '!', bad: '×' }[check.status]"></span>
                <span><span class="seo-panel__sr" x-text="labels.status[check.status] + ': '"></span><span x-text="message(check)"></span></span>
            </li>
        </template>
    </ul>
</section>
{{-- Outside the wire:ignore section so Livewire can show and clear it --}}
@if(isset($errors) && $errors->has('seoScore.'.$locale))
    <p class="seo-panel__error" role="alert" dir="{{ $dir }}" data-seo-score-error="{{ $locale }}">{{ $errors->first('seoScore.'.$locale) }}</p>
@endif
