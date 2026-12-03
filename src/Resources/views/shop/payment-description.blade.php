{{-- Rendered before the description of each payment method card (a Vue template). Without coin names the tly_pay card has no text under its title: this marks the empty paragraph that follows, and checkout.css hides it. --}}
@if ($hidden === true)
    <span class="tlypay-bg-no-description" v-if="payment.method === '{{ \TlyPay\Bagisto\Checkout\CheckoutView::METHOD_CODE }}'" hidden></span>
@endif
