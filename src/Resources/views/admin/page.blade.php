{{-- Sales > TLY Pay. v-pre keeps Bagisto's Vue app from compiling this server-rendered content. --}}
<x-admin::layouts>
    <x-slot:title>{{ __('tlypay_bg::app.admin.title') }}</x-slot>

    @push('styles')
        <style>{!! \TlyPay\Bagisto\Assets::text('admin.css') !!}</style>
    @endpush

    @push('scripts')
        <script type="application/json" id="tlypay-bg-admin-config">{!! \TlyPay\Bagisto\Assets::json($page['script']) !!}</script>
        <script>{!! \TlyPay\Bagisto\Assets::text('admin.js') !!}</script>
    @endpush

    <div class="tlypay-bg" v-pre>
        <header class="tlypay-bg-hero">
            <div class="tlypay-bg-brand">
                <span class="tlypay-bg-mark"><img src="{{ $page['mark'] }}" alt="" width="48" height="23"></span>
                <div>
                    <h1 class="tlypay-bg-title">{{ __('tlypay_bg::app.admin.title') }}</h1>
                    <p class="tlypay-bg-subtitle">{{ __('tlypay_bg::app.admin.subtitle') }}</p>
                </div>
            </div>
            <div class="tlypay-bg-hero__status">
                <span class="tlypay-bg-pill tlypay-bg-pill--{{ $page['status'][0] }}" id="tlypay-bg-status"><span class="tlypay-bg-pill__dot" aria-hidden="true"></span>{{ $page['status'][1] }}</span>
                {{-- Until the Channel is connected the header starts the connection (the Settings tab form, popup included); then it opens the TLY Pay app. --}}
                @if (! $page['configured'])
                    @if ($page['can_manage'])
                        <form id="tlypay-bg-header-connect" method="post" action="{{ $page['urls']['connect'] }}">
                            @csrf
                            <input type="hidden" name="channel" value="{{ $page['channel'] }}">
                            <input type="hidden" name="popup" value="0">
                            <button type="submit" class="primary-button">{{ __('tlypay_bg::app.admin.settings.connect') }}</button>
                        </form>
                    @endif
                @elseif ($page['console_url'] !== '')
                    <a class="secondary-button" href="{{ $page['console_url'] }}" target="_blank" rel="noopener noreferrer">{{ __('tlypay_bg::app.admin.open-account') }}</a>
                @endif
            </div>
        </header>

        <div class="tlypay-bg-toolbar">
            <nav class="tlypay-bg-tabs" aria-label="{{ __('tlypay_bg::app.admin.tabs.label') }}">
                <a href="{{ $page['urls']['orders'] }}"@if ($page['tab'] === 'orders') aria-current="page"@endif>{{ __('tlypay_bg::app.admin.tabs.orders') }}</a>
                <a href="{{ $page['urls']['settings'] }}"@if ($page['tab'] === 'settings') aria-current="page"@endif>{{ __('tlypay_bg::app.admin.tabs.settings') }}</a>
            </nav>
            @if (count($page['channels']) > 1)
                <form class="tlypay-bg-channel" method="get" action="{{ $page['urls']['page'] }}">
                    <label for="tlypay-bg-channel-select">{{ __('tlypay_bg::app.admin.channel') }}</label>
                    <input type="hidden" name="tab" value="{{ $page['tab'] }}">
                    <select id="tlypay-bg-channel-select" name="channel">
                        @foreach ($page['channels'] as $code => $name)
                            <option value="{{ $code }}"@if ($code === $page['channel']) selected @endif>{{ $name }}</option>
                        @endforeach
                    </select>
                    <noscript><button type="submit" class="secondary-button">{{ __('tlypay_bg::app.admin.channel-switch') }}</button></noscript>
                </form>
            @endif
        </div>

        @if ($page['feedback'] !== null)
            <div class="tlypay-bg-notice tlypay-bg-notice--{{ $page['feedback']['kind'] }}" id="tlypay-bg-feedback" role="status">{{ $page['feedback']['text'] }}</div>
        @endif

        @if ($page['tab'] === 'settings')
            @include('tlypay_bg::admin.settings')
        @elseif (isset($page['detail_id']))
            @include('tlypay_bg::admin.detail')
        @else
            @include('tlypay_bg::admin.orders')
        @endif
    </div>
</x-admin::layouts>
