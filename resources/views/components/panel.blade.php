@props(['locale' => config('seo-panel.locales.0'), 'fields' => [], 'path' => null])

@if(\Ashraf\SeoPanel\SeoPanel::enabled())
@php
    $rtl = in_array($locale, ['ar', 'fa', 'ur', 'he'], true);
    $dir = $rtl ? 'rtl' : 'ltr';
    // The form can name its own properties
    $form = app('livewire')->current();
    $fields += $form && method_exists($form, 'seoPanelFields') ? $form->seoPanelFields() : [];
    $options = [
        'lang' => $locale,
        'rtl' => $rtl,
        'host' => parse_url(config('app.url'), PHP_URL_HOST) ?: request()->getHost(),
        'path' => $path ?? config("seo-panel.preview_path.{$locale}", ''),
        'fields' => array_map(fn ($field) => str_replace('{locale}', $locale, $field), array_filter($fields + config('seo-panel.fields'))),
        'labels' => \Illuminate\Support\Arr::except(__('seo-panel::panel'), ['screens', 'names']),
        'ruleset' => (int) config('seo-panel.ruleset', 1),
        'imageBase' => rtrim(\Ashraf\SeoPanel\Support\Html::imageUrl('x'), 'x'),
        'slugFixed' => $form && method_exists($form, 'seoPanelSlugFixed') ? $form->seoPanelSlugFixed($locale) : false,
        'hasMeta' => (bool) config('seo-panel.meta'),
        'maxSynonyms' => (int) config('seo-panel.max_synonyms', 4),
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
        <div x-show="keyword.trim()" style="display: none">
            @if(config('seo-panel.max_synonyms', 4) > 0)
                <label for="seo-panel-synonyms-{{ $locale }}" class="seo-panel__label">{{ __('seo-panel::panel.synonyms') }}</label>
                <input type="text" id="seo-panel-synonyms-{{ $locale }}" class="seo-panel__input" x-model="synonymText" dir="{{ $dir }}" maxlength="500"
                       autocomplete="off" placeholder="{{ __('seo-panel::panel.synonyms_placeholder') }}">
                <p class="seo-panel__note">{{ __('seo-panel::panel.synonyms_note', ['max' => config('seo-panel.max_synonyms', 4)]) }}</p>
            @endif
            <label class="seo-panel__check"><input type="checkbox" id="seo-panel-important-{{ $locale }}" x-model="important"> {{ __('seo-panel::panel.important', ['months' => config('seo-panel.stale_after_months', 6)]) }}</label>
        </div>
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
        @if(config('seo-panel.ai.enabled'))
            <div class="seo-panel__buttons">
                @foreach(['title', 'description'] as $field)
                    <button type="button" class="seo-panel__button" data-suggest="{{ $field }}" x-on:click="suggest('{{ $field }}')" :disabled="ideas.busy">{{ __('seo-panel::panel.ai_'.$field) }}</button>
                @endforeach
            </div>
            <div data-ideas role="status">
                <p class="seo-panel__note" x-show="ideas.busy" style="display: none">{{ __('seo-panel::panel.ai_busy') }}</p>
                <p class="seo-panel__alert" x-show="ideas.error" x-text="ideas.error" style="display: none"></p>
                <template x-for="idea in ideas.list" :key="idea">
                    <button type="button" class="seo-panel__idea" dir="{{ $dir }}" x-on:click="useIdea(idea)"><span x-text="idea"></span> <small dir="ltr" x-text="[...idea].length"></small></button>
                </template>
                <p class="seo-panel__note" x-show="ideas.list.length" style="display: none">{{ __('seo-panel::panel.ai_note') }}</p>
            </div>
        @endif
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
            <label class="seo-panel__check"><input type="checkbox" id="seo-panel-nofollow-{{ $locale }}" x-model="meta.nofollow"> {{ __('seo-panel::panel.nofollow') }}</label>
        </details>

        <details class="seo-panel__block seo-panel__more" data-social>
            <summary>{{ __('seo-panel::panel.social') }}</summary>
            <div class="seo-panel__card" dir="{{ $dir }}">
                <template x-if="socialImage && !imageFailed"><img :src="socialImage" alt="" x-on:error="imageFailed = true"></template>
                <div x-show="!socialImage || imageFailed" class="seo-panel__noimage">{{ __('seo-panel::panel.social_no_image') }}</div>
                <div class="seo-panel__cardtext"><small dir="ltr">{{ $options['host'] }}</small><strong x-text="socialTitle"></strong><span x-text="socialDescription"></span></div>
            </div>
            @foreach(['og_title' => 255, 'og_description' => 500, 'og_image' => 2048] as $name => $length)
                <label for="seo-panel-{{ $name }}-{{ $locale }}" class="seo-panel__label">{{ __("seo-panel::panel.{$name}") }}</label>
                <input type="text" id="seo-panel-{{ $name }}-{{ $locale }}" class="seo-panel__input" x-model.debounce.300ms="meta.{{ $name }}" maxlength="{{ $length }}" dir="{{ $name === 'og_image' ? 'ltr' : $dir }}" autocomplete="off">
            @endforeach
            <p class="seo-panel__note">{{ __('seo-panel::panel.social_note') }}</p>
        </details>
    @endif

    <div class="seo-panel__block">
        <template x-for="section in sections" :key="section.id">
            {{-- Opens once when there is something to fix, then stays as the writer leaves it --}}
            <details class="seo-panel__more seo-panel__section" :data-section="section.id" x-init="$el.open = section.open > 0">
                <summary>
                    <span x-text="labels.sections[section.id]"></span>
                    <span class="seo-panel__badge" x-show="section.score !== null" dir="ltr" x-text="section.score + ' / 100'"></span>
                    <span class="seo-panel__badge" x-show="section.score === null && section.open" :class="'is-ok'" x-text="labels.to_fix.replace(':n', section.open)"></span>
                    <span class="seo-panel__badge is-good" x-show="section.score === null && !section.open" aria-hidden="true">✓</span>
                </summary>
                <ul class="seo-panel__checks">
                    <template x-for="check in section.checks" :key="check.id">
                        <li :data-check="check.id" :data-status="check.status" :data-tip="check.tip ? '' : null">
                            <span class="seo-panel__icon" :class="'is-' + (check.tip && check.status !== 'good' ? 'tip' : check.status)" aria-hidden="true" x-text="check.tip && check.status !== 'good' ? 'i' : { good: '✓', ok: '!', bad: '×' }[check.status]"></span>
                            <div>
                                <span class="seo-panel__sr" x-text="(check.tip ? labels.tip : labels.status[check.status]) + ': '"></span>
                                <template x-if="check.status !== 'good'"><button type="button" class="seo-panel__goto" x-on:click="locate(check)" x-text="message(check)" :title="labels.go_to"></button></template>
                                <template x-if="check.status === 'good'"><span x-text="message(check)"></span></template>
                                <p class="seo-panel__note" x-show="help === check.base" :id="'seo-panel-help-{{ $locale }}-' + check.base" x-text="labels.help[check.base]"></p>
                            </div>
                            <button type="button" class="seo-panel__help" x-show="labels.help[check.base]" x-on:click="help = help === check.base ? null : check.base" :aria-expanded="(help === check.base).toString()" :aria-controls="'seo-panel-help-{{ $locale }}-' + check.base" :aria-label="labels.why + ': ' + message(check)">?</button>
                        </li>
                    </template>
                </ul>
            </details>
        </template>
    </div>
    <p class="seo-panel__alert" x-show="notice" x-text="notice" role="status" style="display: none"></p>

    <div class="seo-panel__block">
        <button type="button" class="seo-panel__button" data-find-links x-on:click="findLinks()" :disabled="links.busy">{{ __('seo-panel::panel.find_links') }}</button>
        <p class="seo-panel__note" x-show="links.list && !links.list.length" role="status" style="display: none">{{ __('seo-panel::panel.no_links') }}</p>
        <ul class="seo-panel__secondary">
            <template x-for="page in links.list ?? []" :key="page.url">
                <li data-link>
                    <div><strong dir="{{ $dir }}" x-text="page.text"></strong><small><a :href="page.url" target="_blank" rel="noopener" dir="{{ $dir }}" x-text="page.title"></a></small></div>
                    <button type="button" class="seo-panel__button" x-on:click="insertLink(page)" :aria-label="labels.add_link + ': ' + page.text">{{ __('seo-panel::panel.add_link') }}</button>
                </li>
            </template>
        </ul>
    </div>
</section>
{{-- Outside the wire:ignore section so Livewire can show and clear it --}}
@if(isset($errors) && $errors->has('seoScore.'.$locale))
    <p class="seo-panel__error" role="alert" dir="{{ $dir }}" data-seo-score-error="{{ $locale }}">{{ $errors->first('seoScore.'.$locale) }}</p>
@endif
@endif
