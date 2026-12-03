<p><a href="{{ $page['urls']['orders'] }}">&larr; {{ __('tlypay_bg::app.admin.orders.back') }}</a></p>
@if ($page['detail'] === null)
    <div class="tlypay-bg-notice tlypay-bg-notice--warning">{{ __('tlypay_bg::app.admin.orders.not-found') }}</div>
@else
    <div class="tlypay-bg-detail">
        <section class="tlypay-bg-panel" id="tlypay-bg-order">
            @if ($page['detail']['row']['order_increment_id'] !== null)
                <h2 class="tlypay-bg-panel__title">{{ __('tlypay_bg::app.admin.orders.order-title', ['number' => $page['detail']['row']['order_increment_id']]) }}</h2>
            @else
                <h2 class="tlypay-bg-panel__title">{{ __('tlypay_bg::app.admin.orders.order-title-cart', ['ref' => $page['detail']['row']['order_ref']]) }}</h2>
            @endif
            <dl class="tlypay-bg-facts">
                <dt>{{ __('tlypay_bg::app.admin.orders.reference') }}</dt>
                <dd><code>{{ $page['detail']['row']['order_ref'] }}</code></dd>
                <dt>{{ __('tlypay_bg::app.admin.orders.checkout') }}</dt>
                <dd>{{ $page['detail']['row']['embedded'] ? __('tlypay_bg::app.admin.orders.embedded') : __('tlypay_bg::app.admin.orders.hosted') }}</dd>
                @if ($page['detail']['row']['checkout_origin'] !== null)
                    <dt>{{ __('tlypay_bg::app.admin.orders.checkout-origin') }}</dt>
                    <dd><code>{{ $page['detail']['row']['checkout_origin'] }}</code></dd>
                @endif
                <dt>{{ __('tlypay_bg::app.admin.orders.created') }}</dt>
                <dd>{{ gmdate('Y-m-d H:i', (int) $page['detail']['row']['created_at']) }} UTC</dd>
            </dl>
            <p class="tlypay-bg-muted">{{ __('tlypay_bg::app.admin.orders.reference-hint') }}</p>
            @if ($page['detail']['row']['order_url'] !== '')
                <p><a class="secondary-button" href="{{ $page['detail']['row']['order_url'] }}">{{ __('tlypay_bg::app.admin.orders.view-order') }}</a></p>
            @endif
        </section>
        <section class="tlypay-bg-panel" id="tlypay-bg-payment">
            <h2 class="tlypay-bg-panel__title">{{ __('tlypay_bg::app.admin.orders.payment') }}</h2>
            @if ($page['detail']['row']['payment_id'] === null)
                <span class="{{ $page['detail']['row']['badge']['class'] }}">{{ $page['detail']['row']['badge']['text'] }}</span>
                @if ($page['detail']['row']['err'] !== null)
                    <p>{{ __('tlypay_bg::app.admin.orders.rejected', ['err' => $page['detail']['row']['err']]) }}</p>
                @else
                    <p>{{ __('tlypay_bg::app.admin.orders.creating-text') }}</p>
                @endif
            @else
                <dl class="tlypay-bg-facts">
                    <dt>{{ __('tlypay_bg::app.admin.orders.payment-id') }}</dt>
                    <dd><code>{{ $page['detail']['row']['payment_id'] }}</code></dd>
                    <dt>{{ __('tlypay_bg::app.admin.orders.local-status') }}</dt>
                    <dd><span class="{{ $page['detail']['row']['badge']['class'] }}">{{ $page['detail']['row']['badge']['text'] }}</span>@if ($page['detail']['row']['applied_version'] > 0)<span class="tlypay-bg-meta">{{ __('tlypay_bg::app.admin.orders.version', ['version' => $page['detail']['row']['applied_version']]) }}</span>@endif</dd>
                    <dt>{{ __('tlypay_bg::app.admin.orders.amount') }}</dt>
                    <dd>{{ $page['detail']['row']['amount'] }}</dd>
                    <dt>{{ __('tlypay_bg::app.admin.orders.last-update') }}</dt>
                    <dd>{{ gmdate('Y-m-d H:i', (int) $page['detail']['row']['updated_at']) }} UTC</dd>
                </dl>
                @if ($page['detail']['console_url'] !== '')
                    <p><a class="primary-button" href="{{ $page['detail']['console_url'] }}" target="_blank" rel="noopener noreferrer">{{ __('tlypay_bg::app.admin.orders.open-in-console') }}</a> <span class="tlypay-bg-muted">{{ __('tlypay_bg::app.admin.orders.console-hint') }}</span></p>
                @endif
                <h3 class="tlypay-bg-panel__subtitle">{{ __('tlypay_bg::app.admin.orders.live') }}</h3>
                @if ($page['detail']['live'] !== null)
                    <dl class="tlypay-bg-facts" id="tlypay-bg-live">
                        <dt>{{ __('tlypay_bg::app.admin.orders.status') }}</dt>
                        <dd><span class="{{ $page['detail']['live_badge']['class'] }}">{{ $page['detail']['live_badge']['text'] }}</span><span class="tlypay-bg-meta">{{ __('tlypay_bg::app.admin.orders.version', ['version' => $page['detail']['live']['status_version']]) }}</span></dd>
                        @if ($page['detail']['live']['activated_at'] !== null)
                            <dt>{{ __('tlypay_bg::app.admin.orders.activated') }}</dt>
                            <dd>{{ $page['detail']['live']['activated_at'] }}</dd>
                        @endif
                        <dt>{{ __('tlypay_bg::app.admin.orders.expires') }}</dt>
                        <dd>{{ $page['detail']['live']['payment_expires_at'] }}</dd>
                        <dt>{{ __('tlypay_bg::app.admin.orders.updated') }}</dt>
                        <dd>{{ $page['detail']['live']['updated_at'] }}</dd>
                    </dl>
                    @if ($page['detail']['live']['status_version'] > $page['detail']['row']['applied_version'] && $page['detail']['row']['order_id'] !== null)
                        <div class="tlypay-bg-notice tlypay-bg-notice--warning" id="tlypay-bg-stale">{{ __('tlypay_bg::app.admin.orders.stale') }}</div>
                        @if ($page['can_reconcile'])
                            <form method="post" action="{{ $page['urls']['reconcile'] }}">
                                @csrf
                                <input type="hidden" name="channel" value="{{ $page['channel'] }}">
                                <input type="hidden" name="payment" value="{{ $page['detail']['row']['id'] }}">
                                <p><button type="submit" class="secondary-button">{{ __('tlypay_bg::app.admin.orders.reconcile') }}</button></p>
                            </form>
                        @endif
                    @endif
                @elseif ($page['detail']['live_state'] === 'disconnected')
                    <p class="tlypay-bg-muted">{{ __('tlypay_bg::app.admin.orders.live-disconnected') }}</p>
                @else
                    <p class="tlypay-bg-muted" id="tlypay-bg-live-unavailable">{{ __('tlypay_bg::app.admin.orders.live-unavailable') }}</p>
                @endif
            @endif
        </section>
        @if ($page['detail']['row']['payment_id'] !== null)
            <section class="tlypay-bg-panel tlypay-bg-detail__wide" id="tlypay-bg-history">
                <h2 class="tlypay-bg-panel__title">{{ __('tlypay_bg::app.admin.orders.history') }}</h2>
                @if ($page['detail']['history'] === [])
                    <p>{{ __('tlypay_bg::app.admin.orders.history-empty') }}</p>
                @else
                    <ol class="tlypay-bg-timeline">
                        @foreach ($page['detail']['history'] as $event)
                            <li>
                                <span class="{{ $event['badge']['class'] }}">{{ $event['badge']['text'] }}</span>
                                <span class="tlypay-bg-meta">{{ __('tlypay_bg::app.admin.orders.version', ['version' => $event['signed_version']]) }}</span>
                                <span>{{ gmdate('Y-m-d H:i', (int) $event['created_at']) }} UTC</span>
                                <span class="tlypay-bg-muted">{{ $event['state'] }}{{ $event['outcome'] !== null ? ' (' . $event['outcome'] . ')' : '' }}{{ $event['state'] === 'pending' && $event['err'] !== null ? ' ' . $event['err'] : '' }}</span>
                            </li>
                        @endforeach
                    </ol>
                @endif
            </section>
        @endif
    </div>
@endif
