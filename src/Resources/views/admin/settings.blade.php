@if ($page['unverified'])
    <div class="tlypay-bg-notice" id="tlypay-bg-unverified">{{ __('tlypay_bg::app.admin.settings.unverified') }}</div>
@elseif ($page['last_feedback'] !== null)
    <div class="tlypay-bg-notice tlypay-bg-notice--{{ $page['last_feedback']['kind'] }}" id="tlypay-bg-last-err">{{ $page['last_feedback']['text'] }}</div>
@endif
@if (! $page['can_manage'])
    <div class="tlypay-bg-notice tlypay-bg-notice--warning">{{ __('tlypay_bg::app.admin.settings.read-only') }}</div>
@endif
@if ($page['retry'] !== '' && $page['can_manage'])
    <form method="post" action="{{ $page['urls']['retry'] }}" id="tlypay-bg-retry">
        @csrf
        <input type="hidden" name="state" value="{{ $page['retry'] }}">
        <p><button type="submit" class="secondary-button">{{ __('tlypay_bg::app.admin.settings.retry') }}</button></p>
    </form>
@endif
<div class="tlypay-bg-panels">
    <section class="tlypay-bg-panel" id="tlypay-bg-setup-guide">
        @if ($page['wallet'])
            <h2 class="tlypay-bg-panel__title">{{ __('tlypay_bg::app.admin.settings.heading-wallet') }}</h2>
            <p>{{ $page['display_name'] }} &mdash; {{ __('tlypay_bg::app.admin.settings.wallet-text') }}@if ($page['console_url'] !== '') <a href="{{ $page['console_url'] }}" target="_blank" rel="noopener noreferrer">{{ __('tlypay_bg::app.admin.open-console') }}</a>@endif</p>
            <p>{{ __('tlypay_bg::app.admin.settings.wallet-recheck') }}</p>
        @elseif ($page['ready'])
            <h2 class="tlypay-bg-panel__title">{{ __('tlypay_bg::app.admin.settings.heading-ready') }}</h2>
            <p>{{ $page['display_name'] }} &mdash; {{ __('tlypay_bg::app.admin.settings.ready-text') }}</p>
        @elseif ($page['attention'])
            <h2 class="tlypay-bg-panel__title">{{ __('tlypay_bg::app.admin.settings.heading-attention') }}</h2>
            <p>{{ __('tlypay_bg::app.admin.settings.attention-text') }}</p>
        @else
            <h2 class="tlypay-bg-panel__title">{{ __('tlypay_bg::app.admin.settings.heading-off') }}</h2>
            <p>{{ __('tlypay_bg::app.admin.settings.off-text') }}</p>
        @endif
        @if (! $page['ready'])
            <ol>
                <li>{{ __('tlypay_bg::app.admin.settings.step-1') }}</li>
                <li>{{ __('tlypay_bg::app.admin.settings.step-2') }}</li>
                <li>{{ __('tlypay_bg::app.admin.settings.step-3') }}</li>
            </ol>
            <p class="tlypay-bg-muted">{{ __('tlypay_bg::app.admin.settings.requirements') }}</p>
        @endif
        <div role="status" aria-live="polite">
            <div id="tlypay-bg-connect-status" class="tlypay-bg-notice" hidden>{{ __('tlypay_bg::app.admin.settings.popup-open') }} <a href="{{ $page['urls']['settings'] }}">{{ __('tlypay_bg::app.admin.settings.refresh') }}</a></div>
        </div>
        @if ($page['can_manage'])
            <form id="tlypay-bg-connect-form" method="post" action="{{ $page['urls']['connect'] }}">
                @csrf
                <input type="hidden" name="channel" value="{{ $page['channel'] }}">
                <input type="hidden" name="popup" value="0">
                <p><button type="submit" class="{{ $page['ready'] ? 'secondary-button' : 'primary-button' }}">{{ $page['configured'] ? __('tlypay_bg::app.admin.settings.reconnect') : __('tlypay_bg::app.admin.settings.connect') }}</button></p>
            </form>
        @endif
    </section>

    <section class="tlypay-bg-panel" id="tlypay-bg-checkout">
        <h2 class="tlypay-bg-panel__title">{{ __('tlypay_bg::app.admin.settings.checkout') }}</h2>
        <p>{{ __('tlypay_bg::app.admin.settings.checkout-text') }}</p>
        <form method="post" action="{{ $page['urls']['mode'] }}">
            @csrf
            <input type="hidden" name="channel" value="{{ $page['channel'] }}">
            <fieldset class="tlypay-bg-choice">
                <legend class="tlypay-bg-sr">{{ __('tlypay_bg::app.admin.settings.checkout-mode') }}</legend>
                @foreach ($page['modes'] as $mode => $option)
                    <label class="tlypay-bg-choice__option">
                        <input type="radio" class="tlypay-bg-choice__input" name="checkout_mode" value="{{ $mode }}"@if ($mode === $page['checkout_mode']) checked @endif @if (! $page['can_manage']) disabled @endif>
                        <span class="tlypay-bg-choice__card">
                            <span class="tlypay-bg-choice__title">{{ $option[0] }}</span>
                            <span class="tlypay-bg-choice__text">{{ $option[1] }}</span>
                            <span class="tlypay-bg-choice__check" aria-hidden="true"></span>
                        </span>
                    </label>
                @endforeach
            </fieldset>
            @if ($page['can_manage'])
                <p><button type="submit" class="secondary-button">{{ __('tlypay_bg::app.admin.settings.save') }}</button></p>
            @endif
        </form>
        <p class="tlypay-bg-muted">{{ __('tlypay_bg::app.admin.settings.enable-hint') }}</p>
    </section>

    <section class="tlypay-bg-panel tlypay-bg-appearance" id="tlypay-bg-appearance">
        <h2 class="tlypay-bg-panel__title">{{ __('tlypay_bg::app.admin.appearance.heading') }}</h2>
        <p class="tlypay-bg-appearance__desc">{{ __('tlypay_bg::app.admin.appearance.text') }}</p>
        @if ($page['appearance']['available'])
            @include('tlypay_bg::admin.appearance')
        @else
            <div class="tlypay-bg-appearance__empty">
                <span class="tlypay-bg-appearance__empty-icons" aria-hidden="true">
                    @foreach ($page['appearance']['empty_icons'] as $src)
                        <img src="{{ $src }}" alt="" width="24" height="24">
                    @endforeach
                </span>
                <span>{{ $page['appearance']['empty_text'] }}</span>
            </div>
        @endif
    </section>

    <details class="tlypay-bg-panel tlypay-bg-advanced" id="tlypay-bg-advanced">
        <summary class="tlypay-bg-advanced__summary">
            <span class="tlypay-bg-panel__title">{{ __('tlypay_bg::app.admin.settings.advanced') }}</span>
            <span class="tlypay-bg-advanced__chevron" aria-hidden="true"></span>
        </summary>
        <p class="tlypay-bg-advanced__note">{{ __('tlypay_bg::app.admin.settings.advanced-note') }}</p>
        <form method="post" action="{{ $page['urls']['site'] }}">
            @csrf
            <input type="hidden" name="channel" value="{{ $page['channel'] }}">
            <fieldset class="tlypay-bg-choice tlypay-bg-choice--sites">
                <legend class="tlypay-bg-sr">{{ __('tlypay_bg::app.admin.settings.site') }}</legend>
                @foreach ($page['sites'] as $site => $option)
                    <label class="tlypay-bg-choice__option">
                        <input type="radio" class="tlypay-bg-choice__input" name="site_mode" value="{{ $site }}"@if ($site === $page['site_mode']) checked @endif @if (! $page['can_manage']) disabled @endif>
                        <span class="tlypay-bg-choice__card">
                            <span class="tlypay-bg-choice__title">{{ $option[0] }}</span>
                            <span class="tlypay-bg-choice__text">{{ $option[1] }}</span>
                            <span class="tlypay-bg-choice__check" aria-hidden="true"></span>
                        </span>
                    </label>
                @endforeach
            </fieldset>
            @if ($page['can_manage'])
                <p><button type="submit" class="secondary-button">{{ __('tlypay_bg::app.admin.settings.save') }}</button></p>
            @endif
        </form>
        @if ($page['configured'] && $page['can_manage'])
            <div class="tlypay-bg-advanced__disconnect" id="tlypay-bg-disconnect">
                <h2 class="tlypay-bg-panel__title">{{ __('tlypay_bg::app.admin.settings.disconnect') }}</h2>
                <p>{{ __('tlypay_bg::app.admin.settings.disconnect-text') }}</p>
                <form method="post" action="{{ $page['urls']['disconnect'] }}">
                    @csrf
                    <input type="hidden" name="channel" value="{{ $page['channel'] }}">
                    <p><label><input type="checkbox" name="confirm" value="1" required> {{ __('tlypay_bg::app.admin.settings.disconnect-confirm') }}</label></p>
                    <p><button type="submit" class="secondary-button">{{ __('tlypay_bg::app.admin.settings.disconnect-button') }}</button></p>
                </form>
            </div>
        @endif
    </details>
</div>
