{{-- Checkout appearance of a connected Channel: the preview stage, one tile per coin in two groups, one note for the selection, the collapsed text settings and the actions. Every control is a real form field, so saving works without the script; admin-appearance.js keeps the preview, the note and the summary live. --}}
@push('scripts')
    <script type="application/json" id="tlypay-bg-appearance-config">{!! \TlyPay\Bagisto\Assets::json($page['appearance']['script']) !!}</script>
    <script>{!! \TlyPay\Bagisto\Assets::text('admin-appearance.js') !!}</script>
@endpush
<form id="tlypay-bg-appearance-form" class="tlypay-bg-appearance__body" method="post" action="{{ $page['urls']['icons'] }}">
    @csrf
    <input type="hidden" name="channel" value="{{ $page['channel'] }}">
    <div class="tlypay-bg-appearance__stage">
        <span class="tlypay-bg-appearance__stage-label">{{ __('tlypay_bg::app.admin.appearance.preview') }}</span>
        <span class="tlypay-bg-appearance__stage-hint">{{ __('tlypay_bg::app.admin.appearance.preview-hint') }}</span>
        <div class="tlypay-bg-appearance__stage-inner">
            <iframe id="tlypay-bg-preview-frame" name="tlypay-bg-preview-frame" class="tlypay-bg-preview__frame" title="{{ __('tlypay_bg::app.admin.appearance.preview-title') }}" sandbox="allow-same-origin" scrolling="no" hidden></iframe>
            <div id="tlypay-bg-preview-fallback" class="tlypay-bg-preview__fallback">
                <span class="tlypay-bg-preview__row">
                    <span class="tlypay-bg-preview__title">{{ $page['appearance']['row']['title'] }}</span>
                    <span class="tlypay-bg-preview__icons">
                        @foreach ($page['appearance']['row']['icons'] as $icon)
                            <img src="{{ $icon['src'] }}" alt="{{ $icon['alt'] }}" width="24" height="24">
                        @endforeach
                    </span>
                </span>
                <span class="tlypay-bg-preview__names"@if (! $page['appearance']['names']) hidden @endif>{{ $page['appearance']['names_text'] }}</span>
            </div>
        </div>
    </div>
    <div class="tlypay-bg-appearance__controls">
        <fieldset class="tlypay-bg-appearance__picker">
            <legend class="tlypay-bg-sr">{{ __('tlypay_bg::app.admin.appearance.icons') }}</legend>
            @foreach ($page['appearance']['groups'] as $name => $group)
                <div class="tlypay-bg-appearance__group" role="group" aria-labelledby="tlypay-bg-appearance-group-{{ $name }}">
                    <p class="tlypay-bg-appearance__group-title" id="tlypay-bg-appearance-group-{{ $name }}"><span class="tlypay-bg-appearance__dot tlypay-bg-appearance__dot--{{ $name }}" aria-hidden="true"></span>{{ $group['title'] }}</p>
                    <div class="tlypay-bg-appearance__coins">
                        @foreach ($group['options'] as $option)
                            <label class="tlypay-bg-coin"@if ($option['hint'] !== '') title="{{ $option['hint'] }}"@endif>
                                <input type="checkbox" class="tlypay-bg-coin__input" name="checkout_icons[]" value="{{ $option['mark'] }}" data-label="{{ $option['label'] }}" data-order="{{ $option['order'] }}" data-accepted="{{ $option['accepted'] ? '1' : '0' }}" data-saved="{{ $option['checked'] ? '1' : '0' }}"@if ($option['checked']) checked @endif @if (! $page['can_manage']) disabled @endif>
                                <span class="tlypay-bg-coin__tile">
                                    <span class="tlypay-bg-coin__check" aria-hidden="true"><svg viewBox="0 0 12 12" fill="none" stroke="#fff" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M2.6 6.3 5 8.6l4.5-5"/></svg></span>
                                    <img class="tlypay-bg-coin__icon" src="{{ $option['src'] }}" alt="" width="26" height="26">
                                    <span class="tlypay-bg-coin__name">{{ $option['label'] }}</span>
                                </span>
                            </label>
                        @endforeach
                    </div>
                </div>
            @endforeach
        </fieldset>
        <div class="tlypay-bg-appearance__notes" aria-live="polite">
            <p class="tlypay-bg-appearance__note tlypay-bg-appearance__note--warn" id="tlypay-bg-appearance-warn"@if ($page['appearance']['note'] === null) hidden @endif>
                <svg viewBox="0 0 16 16" fill="currentColor" aria-hidden="true"><path d="M8 1.2 15 14H1L8 1.2Zm-.8 4.6v4h1.6v-4H7.2Zm0 5.4v1.6h1.6v-1.6H7.2Z"/></svg>
                <span>
                    <span id="tlypay-bg-appearance-warn-text">@if ($page['appearance']['note'] !== null){{ $page['appearance']['note'][0] }}<b>{{ $page['appearance']['note']['coins'] }}</b>{{ $page['appearance']['note'][1] }}@endif</span>
                    @if ($page['console_url'] !== '')
                        <a class="tlypay-bg-appearance__enable" href="{{ $page['console_url'] }}" target="_blank" rel="noopener noreferrer">{{ __('tlypay_bg::app.admin.appearance.enable') }}</a>
                    @endif
                </span>
            </p>
            <p class="tlypay-bg-appearance__note tlypay-bg-appearance__note--quiet" id="tlypay-bg-appearance-none"@if (! $page['appearance']['none']) hidden @endif>
                <svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true"><circle cx="8" cy="8" r="6.2"/><path d="M8 7.2v4M8 4.8v.6"/></svg>
                <span>{{ __('tlypay_bg::app.admin.appearance.none') }}</span>
            </p>
        </div>
        <details class="tlypay-bg-appearance__text">
            <summary>
                <svg class="tlypay-bg-appearance__chevron" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m6 3.5 4.5 4.5L6 12.5"/></svg>
                <span class="tlypay-bg-appearance__text-label">{{ __('tlypay_bg::app.admin.appearance.customize') }}</span>
                <span class="tlypay-bg-appearance__values"><span id="tlypay-bg-appearance-values-title">{{ $page['appearance']['row']['title'] }}</span><span class="tlypay-bg-appearance__values-names" id="tlypay-bg-appearance-values-names">{{ $page['appearance']['names_summary'] }}</span></span>
            </summary>
            <div class="tlypay-bg-appearance__text-body">
                <div class="tlypay-bg-appearance__field" role="group" aria-labelledby="tlypay-bg-appearance-title-label">
                    <span class="tlypay-bg-appearance__field-label" id="tlypay-bg-appearance-title-label">{{ __('tlypay_bg::app.admin.appearance.title') }}</span>
                    <div class="tlypay-bg-appearance__field-row">
                        <span class="tlypay-bg-appearance__title-value" id="tlypay-bg-appearance-title">{{ $page['appearance']['row']['title'] }}</span>
                        <a class="tlypay-bg-appearance__title-link" id="tlypay-bg-appearance-title-link" href="{{ $page['appearance']['title_url'] }}">{{ __('tlypay_bg::app.admin.appearance.title-edit') }}</a>
                    </div>
                    <small>{{ __('tlypay_bg::app.admin.appearance.title-hint', ['max' => \TlyPay\Bagisto\Checkout\CheckoutView::TITLE_MAX_LENGTH]) }}</small>
                </div>
                <label class="tlypay-bg-appearance__switch">
                    <input type="checkbox" class="tlypay-bg-appearance__switch-input" id="tlypay-bg-appearance-names" name="checkout_coin_names" value="1" role="switch" aria-describedby="tlypay-bg-appearance-names-example" data-saved="{{ $page['appearance']['names'] ? '1' : '0' }}"@if ($page['appearance']['names']) checked @endif @if (! $page['can_manage']) disabled @endif>
                    <span class="tlypay-bg-appearance__switch-track" aria-hidden="true"></span>
                    <span>
                        {{ __('tlypay_bg::app.admin.appearance.names') }}
                        <small id="tlypay-bg-appearance-names-example">{{ $page['appearance']['names_example'] }}</small>
                    </span>
                </label>
            </div>
        </details>
        @if ($page['can_manage'])
            <div class="tlypay-bg-appearance__actions">
                <span class="tlypay-bg-appearance__save">
                    <button type="submit" class="primary-button" id="tlypay-bg-appearance-save">{{ __('tlypay_bg::app.admin.appearance.save') }}</button>
                    <span class="tlypay-bg-appearance__status" id="tlypay-bg-appearance-status" role="status"></span>
                </span>
                <button type="submit" class="tlypay-bg-appearance__sync" id="tlypay-bg-appearance-sync" form="tlypay-bg-appearance-sync-form" title="{{ __('tlypay_bg::app.admin.appearance.sync-hint') }}">
                    <svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M13.5 8a5.5 5.5 0 1 1-1.6-3.9"/><path d="M13.5 2.5v3h-3"/></svg>
                    <span class="tlypay-bg-appearance__sync-label">{{ __('tlypay_bg::app.admin.appearance.sync') }}</span>
                </button>
            </div>
        @endif
    </div>
</form>
{{-- Their own forms: forms cannot nest. Sync is submitted by the button of the actions row; the preview form is posted into the frame by the script, with the CSRF token. --}}
@if ($page['can_manage'])
    <form id="tlypay-bg-appearance-sync-form" method="post" action="{{ $page['urls']['icons_sync'] }}">
        @csrf
        <input type="hidden" name="channel" value="{{ $page['channel'] }}">
    </form>
@endif
<form id="tlypay-bg-preview-form" method="post" action="{{ $page['urls']['preview'] }}" target="tlypay-bg-preview-frame" hidden>
    @csrf
    <input type="hidden" name="channel" value="{{ $page['channel'] }}">
    <input type="hidden" name="marks" value="">
    <input type="hidden" name="names" value="0">
</form>
