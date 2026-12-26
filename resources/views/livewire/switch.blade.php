<div>
    @if($allowed)
        <div class="seo-screen">
            @include('seo-panel::partials.screen-style')
            <div class="seo-screen__switch">
                <div>
                    <strong id="seo-panel-switch-{{ $this->getId() }}">{{ __('seo-panel::panel.title') }}</strong>
                    <small>{{ __('seo-panel::panel.screens.'.($on ? 'switch_on' : 'switch_off')) }}</small>
                </div>
                <button type="button" role="switch" aria-checked="{{ $on ? 'true' : 'false' }}" aria-labelledby="seo-panel-switch-{{ $this->getId() }}"
                        wire:click="switchTo({{ $on ? 'false' : 'true' }})" wire:loading.attr="disabled"
                        @if($on) wire:confirm="{{ __('seo-panel::panel.screens.switch_confirm') }}" @endif>
                    <span aria-hidden="true"></span>
                </button>
                <span role="status">{{ __('seo-panel::panel.screens.'.($on ? 'on' : 'off')) }}</span>
            </div>
        </div>
    @endif
</div>
