{{-- Onepage checkout only, while crypto payment is available: icon styles and the embedded checkout script. --}}
@if ($config !== false)
    <style>{!! \TlyPay\Bagisto\Assets::text('checkout.css') !!}</style>
@endif
@if ($config !== null && $config !== false)
    <script type="application/json" id="tlypay-bg-checkout-config">{!! \TlyPay\Bagisto\Assets::json($config) !!}</script>
    <script>{!! \TlyPay\Bagisto\Assets::text('checkout.js') !!}</script>
@endif
