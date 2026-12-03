{{-- Rendered inside Bagisto's payment method loop (a Vue template): only the tly_pay card shows the icons. --}}
@if ($icons !== null && $icons !== [])
    <div class="tlypay-bg-asset-icons" v-if="payment.method === '{{ \TlyPay\Bagisto\Checkout\CheckoutView::METHOD_CODE }}'">
        <span v-pre>
            @foreach ($icons as $icon)
                <img src="{{ $icon['src'] }}" alt="{{ $icon['alt'] }}" title="{{ $icon['alt'] }}" width="20" height="20">
            @endforeach
        </span>
    </div>
@endif
