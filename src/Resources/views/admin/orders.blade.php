@if (array_sum($page['list']['counts']) === 0)
    {{-- The empty state only explains: until the Channel is connected the header holds the one Connect TLY Pay. --}}
    <section class="tlypay-bg-panel tlypay-bg-empty" id="tlypay-bg-orders-empty">
        <h2 class="tlypay-bg-panel__title">{{ __('tlypay_bg::app.admin.orders.empty-title') }}</h2>
        <p>{{ __('tlypay_bg::app.admin.orders.empty-text') }}</p>
    </section>
@else
    <ul class="tlypay-bg-filters">
        @foreach ($page['list']['filters'] as $key => $filter)
            <li><a href="{{ $filter['url'] }}"@if ($key === $page['list']['filter']) aria-current="page"@endif>{{ $filter['label'] }} ({{ $filter['count'] }})</a></li>
        @endforeach
    </ul>
    <div class="tlypay-bg-orders-scroll">
    <table class="tlypay-bg-table" id="tlypay-bg-orders">
        <thead>
            <tr>
                <th scope="col">{{ __('tlypay_bg::app.admin.orders.order') }}</th>
                <th scope="col">{{ __('tlypay_bg::app.admin.orders.status') }}</th>
                <th scope="col">{{ __('tlypay_bg::app.admin.orders.amount') }}</th>
                <th scope="col">{{ __('tlypay_bg::app.admin.orders.checkout') }}</th>
                <th scope="col">{{ __('tlypay_bg::app.admin.orders.payment-id') }}</th>
                <th scope="col">{{ __('tlypay_bg::app.admin.orders.updated') }}</th>
                <th scope="col"><span class="tlypay-bg-sr">{{ __('tlypay_bg::app.admin.orders.actions') }}</span></th>
            </tr>
        </thead>
        <tbody>
            @if ($page['list']['rows'] === [])
                <tr><td colspan="7">{{ __('tlypay_bg::app.admin.orders.no-match') }}</td></tr>
            @endif
            @foreach ($page['list']['rows'] as $row)
                <tr>
                    <td>
                        @if ($row['order_url'] !== '')
                            <a href="{{ $row['order_url'] }}"><strong>#{{ $row['order_increment_id'] }}</strong></a>
                        @else
                            <strong>{{ __('tlypay_bg::app.admin.orders.no-order') }}</strong>
                        @endif
                        <span class="tlypay-bg-ref">{{ __('tlypay_bg::app.admin.orders.cart-ref', ['ref' => $row['order_ref']]) }}</span>
                    </td>
                    <td><span class="{{ $row['badge']['class'] }}">{{ $row['badge']['text'] }}</span></td>
                    <td>{{ $row['amount'] }}</td>
                    <td>{{ $row['embedded'] ? __('tlypay_bg::app.admin.orders.embedded') : __('tlypay_bg::app.admin.orders.hosted') }}</td>
                    <td>
                        @if ($row['payment_id'] === null)
                            &mdash;
                        @elseif ($row['console_url'] !== '')
                            <a href="{{ $row['console_url'] }}" target="_blank" rel="noopener noreferrer"><code>{{ $row['payment_id'] }}</code></a>
                        @else
                            <code>{{ $row['payment_id'] }}</code>
                        @endif
                    </td>
                    <td>{{ gmdate('Y-m-d H:i', (int) $row['updated_at']) }} UTC</td>
                    <td><a class="transparent-button" href="{{ $row['detail_url'] }}">{{ __('tlypay_bg::app.admin.orders.details') }}</a></td>
                </tr>
            @endforeach
        </tbody>
    </table>
    </div>
    @if ($page['list']['pages'] > 1)
        <nav class="tlypay-bg-pager" aria-label="{{ __('tlypay_bg::app.admin.orders.pages') }}">
            @if ($page['list']['previous_url'] !== '')
                <a class="secondary-button" href="{{ $page['list']['previous_url'] }}">{{ __('tlypay_bg::app.admin.orders.previous') }}</a>
            @endif
            <span>{{ __('tlypay_bg::app.admin.orders.page-of', ['page' => $page['list']['page'], 'pages' => $page['list']['pages']]) }}</span>
            @if ($page['list']['next_url'] !== '')
                <a class="secondary-button" href="{{ $page['list']['next_url'] }}">{{ __('tlypay_bg::app.admin.orders.next') }}</a>
            @endif
        </nav>
    @endif
@endif
@if ($page['pending_notifications'] > 0)
    <div class="tlypay-bg-notice" id="tlypay-bg-pending">{{ __('tlypay_bg::app.admin.orders.pending', ['count' => $page['pending_notifications']]) }}</div>
@endif
