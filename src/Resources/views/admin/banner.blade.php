{{-- Dashboard onboarding banner until a Channel is connected. --}}
@if ($banner !== null)
    <div class="tlypay-bg" v-pre>
        <style>{!! \TlyPay\Bagisto\Assets::text('admin.css') !!}</style>
        <div class="tlypay-bg-banner" id="tlypay-bg-banner">
            <span class="tlypay-bg-mark"><img src="{{ $banner['mark'] }}" alt="" width="48" height="23"></span>
            <div>
                <h2 class="tlypay-bg-title">{{ __('tlypay_bg::app.admin.banner.title') }}</h2>
                <p class="tlypay-bg-subtitle">{{ __('tlypay_bg::app.admin.banner.text') }}</p>
                <div class="tlypay-bg-banner__actions">
                    <a class="primary-button" href="{{ $banner['settings_url'] }}">{{ __('tlypay_bg::app.admin.banner.connect') }}</a>
                    <a href="{{ $banner['settings_url'] }}#tlypay-bg-setup-guide">{{ __('tlypay_bg::app.admin.banner.guide') }}</a>
                </div>
            </div>
        </div>
    </div>
@endif
